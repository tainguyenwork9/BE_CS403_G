<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\PaymentTransaction;
use App\Models\PhuPhi;
use App\Models\TaiKhoan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * PB17 - Xử lý phụ phí phát sinh (tiền mặt tại quầy hoặc VietQR đối soát SePay).
 * Phụ trách: Kiều Văn Quốc.
 */
class SurchargeService
{
    private const STAFF_ROLES = ['nhan_vien', 'admin'];

    private const DEFAULT_NAMES = [
        'qua_gio' => 'Phụ phí trả xe quá giờ',
        'thieu_xang' => 'Phụ phí thiếu xăng',
        'hu_hong' => 'Đền bù hư hỏng xe',
        've_sinh' => 'Phụ phí vệ sinh xe',
        'vi_pham_hop_dong' => 'Phụ phí vi phạm điều kiện thuê',
        'khac' => 'Phụ phí khác',
    ];

    public function __construct(private VehicleReturnService $returnService)
    {
    }

    public function list(TaiKhoan $user, int $bookingId): array
    {
        $booking = Booking::find($bookingId);
        if (! $booking) {
            return $this->fail(404, 'Không tìm thấy đơn đặt xe.');
        }

        if (! $this->canAccess($user, $booking)) {
            return $this->fail(403, 'Bạn không có quyền xem phụ phí của đơn đặt xe này.');
        }

        return $this->ok('Lấy danh sách phụ phí thành công.', $this->buildPayload($booking));
    }

    public function store(TaiKhoan $staff, int $bookingId, array $data): array
    {
        return DB::transaction(function () use ($staff, $bookingId, $data) {
            $booking = Booking::where('id', $bookingId)->lockForUpdate()->first();
            if (! $booking) {
                return $this->fail(404, 'Không tìm thấy đơn đặt xe.');
            }

            if ($booking->status !== 'IN_PROGRESS') {
                return $this->fail(409, 'Chỉ ghi nhận phụ phí cho đơn đang thuê / đang làm thủ tục trả xe (IN_PROGRESS).');
            }

            $tenPhuPhi = trim((string) ($data['ten_phu_phi'] ?? ''));

            $phuPhi = PhuPhi::create([
                'booking_id' => $booking->id,
                'nhan_vien_id' => $staff->maTaiKhoan,
                'loai_phu_phi' => $data['loai_phu_phi'],
                'ten_phu_phi' => $tenPhuPhi !== '' ? $tenPhuPhi : self::DEFAULT_NAMES[$data['loai_phu_phi']],
                'so_tien' => (float) $data['so_tien'],
                'ghi_chu' => $data['ghi_chu'] ?? null,
                'ma_chuyen_khoan' => $this->transferCode($booking->id),
                'trang_thai_thanh_toan' => 'chua_thanh_toan',
            ]);

            return [
                'status' => true,
                'code' => 201,
                'message' => 'Đã ghi nhận phụ phí "' . $phuPhi->ten_phu_phi . '" ' . number_format($phuPhi->so_tien, 0, ',', '.') . 'đ.',
                'data' => $this->buildPayload($booking),
            ];
        });
    }

    public function cancel(int $surchargeId): array
    {
        return DB::transaction(function () use ($surchargeId) {
            $phuPhi = PhuPhi::where('id', $surchargeId)->lockForUpdate()->first();
            if (! $phuPhi) {
                return $this->fail(404, 'Không tìm thấy khoản phụ phí.');
            }

            if ($phuPhi->trang_thai_thanh_toan !== 'chua_thanh_toan') {
                return $this->fail(409, 'Chỉ hủy được khoản phụ phí chưa thanh toán.');
            }

            PhuPhi::where('id', $phuPhi->id)->update(['trang_thai_thanh_toan' => 'da_huy']);

            return $this->ok('Đã hủy khoản phụ phí "' . $phuPhi->ten_phu_phi . '".', $this->buildPayload(Booking::find($phuPhi->booking_id)));
        });
    }

    public function confirmCash(int $bookingId): array
    {
        return DB::transaction(function () use ($bookingId) {
            $booking = Booking::where('id', $bookingId)->lockForUpdate()->first();
            if (! $booking) {
                return $this->fail(404, 'Không tìm thấy đơn đặt xe.');
            }

            if ($booking->status !== 'IN_PROGRESS') {
                return $this->fail(409, 'Đơn đặt xe không ở trạng thái Đang thuê (IN_PROGRESS).');
            }

            $unpaidQuery = PhuPhi::where('booking_id', $booking->id)->where('trang_thai_thanh_toan', 'chua_thanh_toan');
            $unpaidTotal = (float) (clone $unpaidQuery)->sum('so_tien');
            if ($unpaidTotal <= 0) {
                return $this->fail(409, 'Đơn đặt xe không có khoản phụ phí nào cần thu.');
            }

            $unpaidQuery->update([
                'trang_thai_thanh_toan' => 'da_thanh_toan',
                'phuong_thuc_thanh_toan' => 'tien_mat',
                'thoi_gian_thanh_toan' => now(),
            ]);

            $completed = $this->returnService->completeIfReady($booking->id);

            $payload = $this->buildPayload(Booking::find($booking->id));
            $payload['completed'] = $completed;

            return $this->ok(
                'Đã thu ' . number_format($unpaidTotal, 0, ',', '.') . 'đ phụ phí bằng tiền mặt.'
                    . ($completed ? ' Đơn đã chuyển sang Hoàn thành (COMPLETED).' : ' Đơn chưa hoàn tất do chưa kiểm tra trả xe.'),
                $payload
            );
        });
    }

    public function verifyPayment(TaiKhoan $user, int $bookingId): array
    {
        $booking = Booking::find($bookingId);
        if (! $booking) {
            return $this->fail(404, 'Không tìm thấy đơn đặt xe.');
        }

        if (! $this->canAccess($user, $booking)) {
            return $this->fail(403, 'Bạn không có quyền xác thực phụ phí của đơn đặt xe này.');
        }

        $unpaidTotal = (float) PhuPhi::where('booking_id', $booking->id)
            ->where('trang_thai_thanh_toan', 'chua_thanh_toan')
            ->sum('so_tien');
        if ($unpaidTotal <= 0) {
            return $this->ok('Đơn đặt xe không còn phụ phí cần thanh toán.', $this->buildPayload($booking));
        }

        $apiToken = (string) config('services.sepay.api_token');
        $accountNumber = (string) config('services.sepay.account_number', '6352083860228');
        if ($apiToken === '') {
            return $this->fail(500, 'Chưa cấu hình SEPAY_API_TOKEN trên hệ thống.');
        }

        $response = Http::withToken($apiToken)
            ->acceptJson()
            ->withoutVerifying()
            ->timeout(12)
            ->get('https://my.sepay.vn/userapi/transactions/list', [
                'account_number' => $accountNumber,
                'limit' => 50,
            ]);

        if (! $response->successful()) {
            return $this->fail(502, 'Không thể kết nối tới lịch sử giao dịch ngân hàng (SePay). Vui lòng thử lại sau ít giây.');
        }

        $transactions = $response->json('transactions');
        $transactions = is_array($transactions) ? $transactions : [];
        $pattern = '/PHUPHI[\s._-]*0*' . preg_quote((string) $booking->id, '/') . '(?!\d)/i';

        $matchedMismatchTx = null;

        foreach ($transactions as $tx) {
            $amountIn = (float) ($tx['amount_in'] ?? 0);
            if ($amountIn <= 0) {
                continue;
            }

            $txAcc = trim((string) ($tx['account_number'] ?? ''));
            if ($txAcc !== '' && $txAcc !== $accountNumber) {
                continue;
            }

            $content = (string) ($tx['transaction_content'] ?? '') . ' ' . (string) ($tx['code'] ?? '');
            if (preg_match($pattern, $content) !== 1) {
                continue;
            }

            $txKey = 'SEPAY_' . ($tx['id'] ?? ($tx['reference_number'] ?? ''));
            if ($txKey === 'SEPAY_' || PaymentTransaction::where('bank_trans_id', $txKey)->exists()) {
                continue;
            }

            if ($amountIn < $unpaidTotal) {
                if ($matchedMismatchTx === null) {
                    $matchedMismatchTx = $tx;
                }
                continue;
            }

            return DB::transaction(function () use ($booking, $tx, $txKey, $amountIn) {
                Booking::where('id', $booking->id)->lockForUpdate()->first();

                PhuPhi::where('booking_id', $booking->id)
                    ->where('trang_thai_thanh_toan', 'chua_thanh_toan')
                    ->update([
                        'trang_thai_thanh_toan' => 'da_thanh_toan',
                        'phuong_thuc_thanh_toan' => 'chuyen_khoan_qr',
                        'thoi_gian_thanh_toan' => now(),
                    ]);

                PaymentTransaction::create([
                    'booking_id' => $booking->id,
                    'amount' => $amountIn,
                    'bank_trans_id' => $txKey,
                    'trans_description' => (string) ($tx['transaction_content'] ?? ''),
                    'status' => 'SUCCESS',
                    'raw_payload' => array_merge($tx, ['loai_giao_dich' => 'PHU_PHI']),
                ]);

                $completed = $this->returnService->completeIfReady($booking->id);
                $payload = $this->buildPayload(Booking::find($booking->id));
                $payload['paid'] = true;
                $payload['completed'] = $completed;

                return $this->ok(
                    'Xác thực thanh toán phụ phí qua chuyển khoản thành công.'
                        . ($completed ? ' Đơn đã chuyển sang Hoàn thành (COMPLETED).' : ''),
                    $payload
                );
            });
        }

        if ($matchedMismatchTx !== null) {
            $amountIn = (float) ($matchedMismatchTx['amount_in'] ?? 0);

            return $this->fail(
                422,
                sprintf(
                    'Hệ thống tìm thấy giao dịch phụ phí %sđ nhưng nhỏ hơn tổng phụ phí cần thanh toán (%sđ).',
                    number_format($amountIn, 0, ',', '.'),
                    number_format($unpaidTotal, 0, ',', '.')
                ),
                array_merge($this->buildPayload($booking), ['paid' => false])
            );
        }

        return $this->fail(
            200,
            sprintf(
                'Chưa tìm thấy giao dịch nội dung "%s" với số tiền từ %sđ. Nếu bạn vừa chuyển khoản, vui lòng đợi 5–10 giây rồi thử lại.',
                $this->transferCode($booking->id),
                number_format($unpaidTotal, 0, ',', '.')
            ),
            array_merge($this->buildPayload($booking), ['paid' => false])
        );
    }

    private function buildPayload(Booking $booking): array
    {
        $items = PhuPhi::leftJoin('khach_hangs', 'phu_phis.nhan_vien_id', '=', 'khach_hangs.maTaiKhoan')
            ->where('phu_phis.booking_id', $booking->id)
            ->select('phu_phis.*', 'khach_hangs.hoTen as nhan_vien_hoTen')
            ->orderBy('phu_phis.id', 'asc')
            ->get();

        $paid = (float) $items->where('trang_thai_thanh_toan', 'da_thanh_toan')->sum('so_tien');
        $unpaid = (float) $items->where('trang_thai_thanh_toan', 'chua_thanh_toan')->sum('so_tien');

        $bankCode = (string) config('services.sepay.bank_code', 'MBBank');
        $accountNumber = (string) config('services.sepay.account_number', '6352083860228');
        $accountName = (string) config('services.sepay.account_name', 'NGUYEN LE MINH TUAN');
        $description = $this->transferCode($booking->id);

        return [
            'booking_id' => $booking->id,
            'booking_status' => $booking->status,
            'items' => $items->map(fn (PhuPhi $p) => [
                'id' => $p->id,
                'loai_phu_phi' => $p->loai_phu_phi,
                'ten_phu_phi' => $p->ten_phu_phi,
                'so_tien' => (float) $p->so_tien,
                'ghi_chu' => $p->ghi_chu,
                'trang_thai_thanh_toan' => $p->trang_thai_thanh_toan,
                'phuong_thuc_thanh_toan' => $p->phuong_thuc_thanh_toan,
                'thoi_gian_thanh_toan' => $p->thoi_gian_thanh_toan?->toISOString(),
                'nhan_vien_id' => $p->nhan_vien_id,
                'nhan_vien_hoTen' => $p->nhan_vien_hoTen,
                'created_at' => $p->created_at?->toISOString(),
            ])->values(),
            'tong_phu_phi' => $paid + $unpaid,
            'da_thanh_toan' => $paid,
            'chua_thanh_toan' => $unpaid,
            'payment_info' => $unpaid > 0 ? [
                'bank_code' => $bankCode,
                'account_number' => $accountNumber,
                'account_name' => $accountName,
                'amount' => (int) round($unpaid),
                'description' => $description,
                'qr_url' => sprintf(
                    'https://vietqr.app/img?bank=%s&acc=%s&template=compact&amount=%s&des=%s&showinfo=true&holder=%s',
                    rawurlencode($bankCode),
                    rawurlencode($accountNumber),
                    rawurlencode((string) (int) round($unpaid)),
                    rawurlencode($description),
                    rawurlencode($accountName)
                ),
            ] : null,
        ];
    }

    private function transferCode(int $bookingId): string
    {
        return 'PHUPHI' . $bookingId;
    }

    private function canAccess(TaiKhoan $user, Booking $booking): bool
    {
        return in_array($user->vaiTro, self::STAFF_ROLES, true)
            || (int) $booking->user_id === (int) $user->maTaiKhoan;
    }

    private function ok(string $message, mixed $data): array
    {
        return ['status' => true, 'code' => 200, 'message' => $message, 'data' => $data];
    }

    private function fail(int $code, string $message, mixed $data = null): array
    {
        return ['status' => false, 'code' => $code, 'message' => $message, 'data' => $data];
    }
}
