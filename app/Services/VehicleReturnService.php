<?php

namespace App\Services;

use App\Models\BienBanGiaoNhan;
use App\Models\Booking;
use App\Models\PhuPhi;
use App\Models\TaiKhoan;
use App\Models\Xe;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * PB15 - Trả xe & PB16 - Kiểm tra xe khi trả.
 * Phụ trách: Nguyễn Đàm Minh Tài.
 */
class VehicleReturnService
{
    /** Thời gian ân hạn trả xe trễ (phút) - chuẩn phổ biến của các nền tảng thuê xe. */
    public const GRACE_MINUTES = 30;

    /** Phụ phí quá giờ gợi ý: 10% giá thuê ngày / giờ; trễ quá 5 giờ tính tròn theo ngày. */
    public const LATE_FEE_PERCENT_PER_HOUR = 0.1;

    public const LATE_HOURS_TO_FULL_DAY = 5;

    /** Phụ phí xăng gợi ý cho mỗi mức 25% bình xăng bị thiếu (xe máy). */
    public const FUEL_FEE_PER_LEVEL = 25000;

    private const FUEL_LEVELS = ['0%' => 0, '25%' => 1, '50%' => 2, '75%' => 3, '100%' => 4];

    public function __construct(private HandoverService $handoverService)
    {
    }

    public function listReturns(array $filters): array
    {
        $query = Booking::leftJoin('bien_ban_giao_nhans', 'bookings.id', '=', 'bien_ban_giao_nhans.booking_id')
            ->where('bookings.status', 'IN_PROGRESS')
            ->select('bookings.id')
            ->orderByDesc('bien_ban_giao_nhans.kh_yeu_cau_tra')
            ->orderBy('bookings.end_date', 'asc');

        $filter = $filters['filter'] ?? 'ALL';
        if ($filter === 'cho_kiem_tra') {
            $query->where('bien_ban_giao_nhans.kh_yeu_cau_tra', true)
                ->where(function ($q) {
                    $q->whereNull('bien_ban_giao_nhans.da_kiem_tra_tra_xe')
                        ->orWhere('bien_ban_giao_nhans.da_kiem_tra_tra_xe', false);
                });
        } elseif ($filter === 'cho_thu_phu_phi') {
            $query->where('bien_ban_giao_nhans.da_kiem_tra_tra_xe', true);
        } elseif ($filter === 'qua_han') {
            $query->where('bookings.end_date', '<', now());
        }

        $items = $query->get()->map(function ($row) {
            $booking = $this->handoverService->findBookingSummary((int) $row->id);
            $bienBan = BienBanGiaoNhan::where('booking_id', $row->id)->first();

            return array_merge($this->handoverService->formatBookingSummary($booking), [
                'qua_han_tra_xe' => $booking->end_date ? now()->greaterThan($booking->end_date) : false,
                'handover' => $bienBan ? $this->handoverService->formatBienBan($bienBan) : null,
                'tong_phu_phi_chua_thu' => (float) PhuPhi::where('booking_id', $row->id)
                    ->where('trang_thai_thanh_toan', 'chua_thanh_toan')
                    ->sum('so_tien'),
            ]);
        })->values();

        $base = Booking::leftJoin('bien_ban_giao_nhans', 'bookings.id', '=', 'bien_ban_giao_nhans.booking_id')
            ->where('bookings.status', 'IN_PROGRESS');

        return $this->ok('Lấy danh sách đơn đang thuê / chờ trả xe thành công.', [
            'items' => $items,
            'summary' => [
                'dang_thue' => (clone $base)->count(),
                'khach_bao_tra' => (clone $base)->where('bien_ban_giao_nhans.kh_yeu_cau_tra', true)->count(),
                'da_kiem_tra_cho_thu_phu_phi' => (clone $base)->where('bien_ban_giao_nhans.da_kiem_tra_tra_xe', true)->count(),
                'qua_han_tra_xe' => (clone $base)->where('bookings.end_date', '<', now())->count(),
            ],
        ]);
    }

    public function requestReturn(TaiKhoan $user, int $bookingId, ?string $ghiChu): array
    {
        return DB::transaction(function () use ($user, $bookingId, $ghiChu) {
            $booking = Booking::where('id', $bookingId)->lockForUpdate()->first();
            if (! $booking) {
                return $this->fail(404, 'Không tìm thấy đơn đặt xe.');
            }

            if ((int) $booking->user_id !== (int) $user->maTaiKhoan) {
                return $this->fail(403, 'Bạn không có quyền trả xe cho đơn này.');
            }

            if ($booking->status !== 'IN_PROGRESS') {
                return $this->fail(409, 'Chỉ có thể trả xe khi đơn đang ở trạng thái Đang thuê (IN_PROGRESS).');
            }

            $bienBan = BienBanGiaoNhan::firstOrCreate(['booking_id' => $booking->id]);
            if ($bienBan->kh_yeu_cau_tra) {
                return $this->fail(409, 'Bạn đã gửi yêu cầu trả xe lúc ' . $bienBan->thoi_gian_yeu_cau_tra?->format('H:i d/m/Y') . '. Vui lòng mang xe tới điểm giao dịch để nhân viên kiểm tra.');
            }

            BienBanGiaoNhan::where('id', $bienBan->id)->update([
                'kh_yeu_cau_tra' => true,
                'thoi_gian_yeu_cau_tra' => now(),
            ]);

            $note = trim((string) $ghiChu);
            if ($note !== '') {
                Booking::where('id', $booking->id)->update([
                    'ghi_chu' => trim(($booking->ghi_chu ? $booking->ghi_chu . "\n" : '') . 'Khách báo trả xe: ' . $note),
                ]);
            }

            $isLate = $booking->end_date && now()->greaterThan($booking->end_date->copy()->addMinutes(self::GRACE_MINUTES));

            return $this->ok(
                $isLate
                    ? 'Đã gửi yêu cầu trả xe. Lưu ý: bạn đang trả xe trễ hạn, có thể phát sinh phụ phí quá giờ.'
                    : 'Đã gửi yêu cầu trả xe. Vui lòng mang xe tới điểm giao dịch để nhân viên kiểm tra.',
                [
                    'booking' => $this->handoverService->formatBookingSummary($this->handoverService->findBookingSummary($booking->id)),
                    'handover' => $this->handoverService->formatBienBan($bienBan->fresh()),
                ]
            );
        });
    }

    public function inspect(TaiKhoan $staff, int $bookingId, array $data, ?UploadedFile $file, string $baseHost): array
    {
        $imageUrl = $file ? $baseHost . Storage::url($file->store('returns', 'public')) : null;

        return DB::transaction(function () use ($staff, $bookingId, $data, $imageUrl) {
            $booking = Booking::where('id', $bookingId)->lockForUpdate()->first();
            if (! $booking) {
                return $this->fail(404, 'Không tìm thấy đơn đặt xe.');
            }

            if ($booking->status !== 'IN_PROGRESS') {
                return $this->fail(409, 'Chỉ kiểm tra trả xe cho đơn đang thuê (IN_PROGRESS). Trạng thái hiện tại: ' . $booking->status . '.');
            }

            // Đơn được bàn giao bằng nút nhanh của Sprint 2 có thể chưa có biên bản -> tạo mới
            $bienBan = BienBanGiaoNhan::where('booking_id', $booking->id)->lockForUpdate()->first()
                ?? BienBanGiaoNhan::create(['booking_id' => $booking->id]);

            $soKmTra = (int) $data['so_km_tra'];
            if ($bienBan->so_km_nhan !== null && $soKmTra < (int) $bienBan->so_km_nhan) {
                return $this->fail(422, sprintf(
                    'Số km lúc trả (%s) không được nhỏ hơn số km lúc giao (%s).',
                    number_format($soKmTra, 0, ',', '.'),
                    number_format((int) $bienBan->so_km_nhan, 0, ',', '.')
                ));
            }

            $thoiGianTra = ! empty($data['thoi_gian_tra_thuc_te'])
                ? Carbon::parse($data['thoi_gian_tra_thuc_te'])
                : now();
            $soGioTre = $this->calculateLateHours($booking->end_date, $thoiGianTra);

            $payload = [
                'nhan_vien_nhan_tra_id' => $staff->maTaiKhoan,
                'thoi_gian_tra_thuc_te' => $thoiGianTra,
                'so_gio_tre' => $soGioTre,
                'so_km_tra' => $soKmTra,
                'muc_xang_tra' => $data['muc_xang_tra'],
                'phu_kien_tra_du' => (bool) $data['phu_kien_tra_du'],
                'tinh_trang_tra' => $data['tinh_trang_tra'] ?? null,
                'ket_luan_kiem_tra' => $data['ket_luan_kiem_tra'],
                'da_kiem_tra_tra_xe' => true,
            ];
            if (! $bienBan->kh_yeu_cau_tra) {
                // Khách trả trực tiếp tại quầy mà chưa bấm "Trả xe" trên ứng dụng
                $payload['kh_yeu_cau_tra'] = true;
                $payload['thoi_gian_yeu_cau_tra'] = $thoiGianTra;
            }
            if ($imageUrl) {
                $payload['hinh_anh_tra'] = $imageUrl;
            } elseif (array_key_exists('hinh_anh_tra', $data)) {
                $payload['hinh_anh_tra'] = $data['hinh_anh_tra'];
            }

            BienBanGiaoNhan::where('id', $bienBan->id)->update($payload);
            $bienBan = $bienBan->fresh();

            $xe = Xe::find($booking->car_id);
            $suggestions = $this->buildSuggestions($bienBan, $xe);

            $completed = false;
            if ($data['ket_luan_kiem_tra'] === 'binh_thuong') {
                $completed = $this->completeIfReady($booking->id);
            }

            if ($completed) {
                $message = 'Kiểm tra xe hoàn tất: xe bình thường. Đơn đã chuyển sang Hoàn thành (COMPLETED).';
            } elseif ($data['ket_luan_kiem_tra'] === 'binh_thuong') {
                $message = 'Đã lưu kết quả kiểm tra. Đơn còn phụ phí chưa thanh toán nên chưa thể hoàn tất.';
            } else {
                $message = 'Đã lưu kết quả kiểm tra. Vui lòng ghi nhận và thu phụ phí phát sinh để hoàn tất đơn.';
            }

            return $this->ok($message, [
                'booking' => $this->handoverService->formatBookingSummary($this->handoverService->findBookingSummary($booking->id)),
                'handover' => $this->handoverService->formatBienBan($bienBan),
                'goi_y_phu_phi' => $suggestions,
                'completed' => $completed,
            ]);
        });
    }

    /**
     * Nhân viên chốt hoàn tất đơn sau kiểm tra (dùng khi kết luận có phụ phí/hư hỏng nhưng đã thu đủ hoặc miễn phụ phí).
     */
    public function finalize(int $bookingId): array
    {
        return DB::transaction(function () use ($bookingId) {
            $booking = Booking::where('id', $bookingId)->lockForUpdate()->first();
            if (! $booking) {
                return $this->fail(404, 'Không tìm thấy đơn đặt xe.');
            }

            if ($booking->status !== 'IN_PROGRESS') {
                return $this->fail(409, 'Đơn đặt xe không ở trạng thái Đang thuê (IN_PROGRESS).');
            }

            $bienBan = BienBanGiaoNhan::where('booking_id', $booking->id)->first();
            if (! $bienBan || ! $bienBan->da_kiem_tra_tra_xe) {
                return $this->fail(409, 'Nhân viên chưa kiểm tra tình trạng xe khi trả, không thể hoàn tất đơn.');
            }

            $unpaid = (float) PhuPhi::where('booking_id', $booking->id)
                ->where('trang_thai_thanh_toan', 'chua_thanh_toan')
                ->sum('so_tien');
            if ($unpaid > 0) {
                return $this->fail(409, 'Đơn còn ' . number_format($unpaid, 0, ',', '.') . 'đ phụ phí chưa thanh toán, không thể hoàn tất.');
            }

            $this->completeIfReady($booking->id);

            return $this->ok('Hoàn tất chuyến thuê thành công.', [
                'booking' => $this->handoverService->formatBookingSummary($this->handoverService->findBookingSummary($booking->id)),
                'handover' => $this->handoverService->formatBienBan($bienBan->fresh()),
            ]);
        });
    }

    /**
     * Hoàn tất đơn nếu đã kiểm tra xe và không còn phụ phí chưa thu.
     * Xe chuyển sang bao_tri nếu kết luận hư hỏng, ngược lại trả về san_sang (khi không còn đơn active khác).
     * Phải được gọi bên trong DB::transaction.
     */
    public function completeIfReady(int $bookingId): bool
    {
        $booking = Booking::where('id', $bookingId)->lockForUpdate()->first();
        if (! $booking || $booking->status !== 'IN_PROGRESS') {
            return false;
        }

        $bienBan = BienBanGiaoNhan::where('booking_id', $bookingId)->first();
        if (! $bienBan || ! $bienBan->da_kiem_tra_tra_xe) {
            return false;
        }

        $hasUnpaid = PhuPhi::where('booking_id', $bookingId)
            ->where('trang_thai_thanh_toan', 'chua_thanh_toan')
            ->exists();
        if ($hasUnpaid) {
            return false;
        }

        Booking::where('id', $bookingId)->update(['status' => 'COMPLETED']);

        if ($bienBan->ket_luan_kiem_tra === 'hu_hong_can_bao_tri') {
            Xe::where('maXe', $booking->car_id)->update(['tinhTrang' => 'bao_tri']);
        } else {
            $hasOtherActive = Booking::where('car_id', $booking->car_id)
                ->where('id', '!=', $bookingId)
                ->whereIn('status', ['PAID', 'CONFIRMED', 'IN_PROGRESS'])
                ->exists();
            if (! $hasOtherActive) {
                Xe::where('maXe', $booking->car_id)
                    ->where('tinhTrang', 'dang_thue')
                    ->update(['tinhTrang' => 'san_sang']);
            }
        }

        return true;
    }

    public function calculateLateHours(?Carbon $endDate, Carbon $returnedAt): int
    {
        if (! $endDate) {
            return 0;
        }

        $lateMinutes = (int) floor($endDate->diffInMinutes($returnedAt, false));
        if ($lateMinutes <= self::GRACE_MINUTES) {
            return 0;
        }

        return (int) ceil($lateMinutes / 60);
    }

    private function buildSuggestions(BienBanGiaoNhan $bienBan, ?Xe $xe): array
    {
        $suggestions = [];
        $giaThue = (float) ($xe->giaThue ?? 0);

        if ($bienBan->so_gio_tre > 0 && $giaThue > 0) {
            if ($bienBan->so_gio_tre > self::LATE_HOURS_TO_FULL_DAY) {
                $days = (int) ceil($bienBan->so_gio_tre / 24);
                $amount = $days * $giaThue;
                $detail = sprintf('Trễ %d giờ (> %d giờ) tính tròn %d ngày x %sđ.', $bienBan->so_gio_tre, self::LATE_HOURS_TO_FULL_DAY, $days, number_format($giaThue, 0, ',', '.'));
            } else {
                $hourly = round($giaThue * self::LATE_FEE_PERCENT_PER_HOUR, -3);
                $amount = $bienBan->so_gio_tre * $hourly;
                $detail = sprintf('Trễ %d giờ x %sđ/giờ (10%% giá thuê ngày).', $bienBan->so_gio_tre, number_format($hourly, 0, ',', '.'));
            }

            $suggestions[] = [
                'loai_phu_phi' => 'qua_gio',
                'ten_phu_phi' => 'Phụ phí trả xe trễ ' . $bienBan->so_gio_tre . ' giờ',
                'so_tien_goi_y' => $amount,
                'ghi_chu' => $detail,
            ];
        }

        $levelNhan = self::FUEL_LEVELS[$bienBan->muc_xang_nhan] ?? null;
        $levelTra = self::FUEL_LEVELS[$bienBan->muc_xang_tra] ?? null;
        if ($levelNhan !== null && $levelTra !== null && $levelTra < $levelNhan) {
            $missing = $levelNhan - $levelTra;
            $suggestions[] = [
                'loai_phu_phi' => 'thieu_xang',
                'ten_phu_phi' => sprintf('Phụ phí thiếu xăng (giao %s, trả %s)', $bienBan->muc_xang_nhan, $bienBan->muc_xang_tra),
                'so_tien_goi_y' => $missing * self::FUEL_FEE_PER_LEVEL,
                'ghi_chu' => sprintf('Thiếu %d mức x %sđ/mức 25%%.', $missing, number_format(self::FUEL_FEE_PER_LEVEL, 0, ',', '.')),
            ];
        }

        if (! $bienBan->phu_kien_tra_du) {
            $suggestions[] = [
                'loai_phu_phi' => 'vi_pham_hop_dong',
                'ten_phu_phi' => 'Đền bù phụ kiện thiếu khi trả xe',
                'so_tien_goi_y' => null,
                'ghi_chu' => 'Nhân viên nhập số tiền theo giá phụ kiện thực tế.',
            ];
        }

        if ($bienBan->ket_luan_kiem_tra === 'hu_hong_can_bao_tri') {
            $suggestions[] = [
                'loai_phu_phi' => 'hu_hong',
                'ten_phu_phi' => 'Đền bù hư hỏng xe',
                'so_tien_goi_y' => null,
                'ghi_chu' => 'Nhân viên nhập số tiền theo báo giá sửa chữa/phụ tùng chính hãng.',
            ];
        }

        return $suggestions;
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
