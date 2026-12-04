<?php

namespace App\Services;

use App\Models\BienBanGiaoNhan;
use App\Models\Booking;
use App\Models\TaiKhoan;
use App\Models\Xe;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * PB14 - Nhận xe: xác nhận bàn giao 2 chiều (Nhân viên lập biên bản -> Khách xác nhận).
 * Phụ trách: Nguyễn Văn Tài.
 */
class HandoverService
{
    private const STAFF_ROLES = ['nhan_vien', 'admin'];

    public function show(TaiKhoan $user, int $bookingId): array
    {
        $booking = $this->findBookingSummary($bookingId);
        if (! $booking) {
            return $this->fail(404, 'Không tìm thấy đơn đặt xe.');
        }

        if (! $this->canAccess($user, $booking)) {
            return $this->fail(403, 'Bạn không có quyền xem biên bản của đơn đặt xe này.');
        }

        $bienBan = BienBanGiaoNhan::where('booking_id', $bookingId)->first();

        return $this->ok(
            $bienBan ? 'Lấy biên bản giao nhận xe thành công.' : 'Đơn đặt xe chưa có biên bản giao nhận.',
            [
                'booking' => $this->formatBookingSummary($booking),
                'handover' => $bienBan ? $this->formatBienBan($bienBan) : null,
            ]
        );
    }

    public function staffHandover(TaiKhoan $staff, int $bookingId, array $data, ?UploadedFile $file, string $baseHost): array
    {
        $imageUrl = $file ? $baseHost . Storage::url($file->store('handovers', 'public')) : null;

        return DB::transaction(function () use ($staff, $bookingId, $data, $imageUrl) {
            $booking = Booking::where('id', $bookingId)->lockForUpdate()->first();
            if (! $booking) {
                return $this->fail(404, 'Không tìm thấy đơn đặt xe.');
            }

            if (! in_array($booking->status, ['PAID', 'CONFIRMED'], true)) {
                return $this->fail(409, 'Chỉ lập biên bản bàn giao cho đơn đã thanh toán (PAID) hoặc đã xác nhận (CONFIRMED). Trạng thái hiện tại: ' . $booking->status . '.');
            }

            if ($booking->end_date && now()->greaterThan($booking->end_date)) {
                return $this->fail(409, 'Đơn đặt xe đã quá thời gian trả xe dự kiến, không thể bàn giao xe.');
            }

            $xe = Xe::where('maXe', $booking->car_id)->lockForUpdate()->first();
            if (! $xe) {
                return $this->fail(404, 'Xe của đơn đặt xe không còn tồn tại.');
            }
            if ($xe->tinhTrang === 'bao_tri') {
                return $this->fail(409, 'Xe ' . $xe->tenXe . ' đang bảo trì, không thể bàn giao. Vui lòng liên hệ khách để đổi xe hoặc hủy đơn.');
            }

            $xacNhanTaiQuay = (bool) ($data['xac_nhan_tai_quay'] ?? false);

            $payload = [
                'nhan_vien_giao_id' => $staff->maTaiKhoan,
                'so_km_nhan' => (int) $data['so_km_nhan'],
                'muc_xang_nhan' => $data['muc_xang_nhan'],
                'phu_kien_giao' => $data['phu_kien_giao'] ?? [],
                'tinh_trang_nhan' => $data['tinh_trang_nhan'] ?? null,
                'nv_xac_nhan_giao' => true,
            ];
            if ($imageUrl) {
                $payload['hinh_anh_nhan'] = $imageUrl;
            } elseif (array_key_exists('hinh_anh_nhan', $data)) {
                $payload['hinh_anh_nhan'] = $data['hinh_anh_nhan'];
            }
            if ($xacNhanTaiQuay) {
                $payload['kh_xac_nhan_nhan'] = true;
                $payload['thoi_gian_nhan_thuc_te'] = now();
            }

            $bienBan = BienBanGiaoNhan::updateOrCreate(['booking_id' => $booking->id], $payload);

            $newStatus = $xacNhanTaiQuay ? 'IN_PROGRESS' : 'CONFIRMED';
            Booking::where('id', $booking->id)->update(['status' => $newStatus]);
            Xe::where('maXe', $xe->maXe)->update(['tinhTrang' => 'dang_thue']);

            $message = $xacNhanTaiQuay
                ? 'Bàn giao xe tại quầy thành công. Đơn chuyển sang Đang thuê (IN_PROGRESS).'
                : 'Đã lập biên bản bàn giao. Đang chờ khách hàng xác nhận nhận xe trên ứng dụng.';

            return $this->ok($message, [
                'booking' => $this->formatBookingSummary($this->findBookingSummary($booking->id)),
                'handover' => $this->formatBienBan($bienBan->fresh()),
            ]);
        });
    }

    public function customerConfirmPickup(TaiKhoan $user, int $bookingId): array
    {
        return DB::transaction(function () use ($user, $bookingId) {
            $booking = Booking::where('id', $bookingId)->lockForUpdate()->first();
            if (! $booking) {
                return $this->fail(404, 'Không tìm thấy đơn đặt xe.');
            }

            if ((int) $booking->user_id !== (int) $user->maTaiKhoan) {
                return $this->fail(403, 'Bạn không có quyền xác nhận nhận xe cho đơn này.');
            }

            if ($booking->status === 'IN_PROGRESS') {
                return $this->fail(409, 'Bạn đã xác nhận nhận xe trước đó.');
            }

            if (! in_array($booking->status, ['PAID', 'CONFIRMED'], true)) {
                return $this->fail(409, 'Đơn đặt xe ở trạng thái ' . $booking->status . ' nên không thể xác nhận nhận xe.');
            }

            if ($booking->end_date && now()->greaterThan($booking->end_date)) {
                return $this->fail(409, 'Đơn đặt xe đã quá thời gian trả xe dự kiến, không thể xác nhận nhận xe.');
            }

            $bienBan = BienBanGiaoNhan::where('booking_id', $booking->id)->lockForUpdate()->first();
            if (! $bienBan || ! $bienBan->nv_xac_nhan_giao) {
                return $this->fail(409, 'Nhân viên vận hành chưa lập biên bản bàn giao xe. Vui lòng nhận xe tại điểm giao dịch.');
            }

            BienBanGiaoNhan::where('id', $bienBan->id)->update([
                'kh_xac_nhan_nhan' => true,
                'thoi_gian_nhan_thuc_te' => now(),
            ]);
            Booking::where('id', $booking->id)->update(['status' => 'IN_PROGRESS']);
            Xe::where('maXe', $booking->car_id)->update(['tinhTrang' => 'dang_thue']);

            return $this->ok('Xác nhận nhận xe thành công. Chúc bạn có chuyến đi an toàn!', [
                'booking' => $this->formatBookingSummary($this->findBookingSummary($booking->id)),
                'handover' => $this->formatBienBan($bienBan->fresh()),
            ]);
        });
    }

    public function canAccess(TaiKhoan $user, Booking $booking): bool
    {
        return in_array($user->vaiTro, self::STAFF_ROLES, true)
            || (int) $booking->user_id === (int) $user->maTaiKhoan;
    }

    public function findBookingSummary(int $bookingId): ?Booking
    {
        return Booking::leftJoin('xes', 'bookings.car_id', '=', 'xes.maXe')
            ->leftJoin('khach_hangs', 'bookings.user_id', '=', 'khach_hangs.maTaiKhoan')
            ->where('bookings.id', $bookingId)
            ->select(
                'bookings.*',
                'xes.maXe as xe_maXe',
                'xes.tenXe as xe_tenXe',
                'xes.bienSo as xe_bienSo',
                'xes.giaThue as xe_giaThue',
                'xes.tinhTrang as xe_tinhTrang',
                'xes.hinhAnh as xe_hinhAnh',
                'khach_hangs.hoTen as kh_hoTen',
                'khach_hangs.soDienThoai as kh_soDienThoai'
            )
            ->first();
    }

    public function formatBookingSummary(?Booking $row): ?array
    {
        if (! $row) {
            return null;
        }

        return [
            'id' => $row->id,
            'status' => $row->status,
            'transfer_code' => $row->transfer_code,
            'start_date' => $row->start_date?->toISOString(),
            'end_date' => $row->end_date?->toISOString(),
            'total_amount' => (float) $row->total_amount,
            'ghi_chu' => $row->ghi_chu,
            'vehicle' => $row->xe_maXe ? [
                'maXe' => 'MX' . str_pad((string) $row->xe_maXe, 3, '0', STR_PAD_LEFT),
                'tenXe' => $row->xe_tenXe,
                'bienSo' => $row->xe_bienSo,
                'giaThue' => (float) $row->xe_giaThue,
                'tinhTrang' => $row->xe_tinhTrang,
                'hinhAnh' => $row->xe_hinhAnh,
            ] : null,
            'customer' => [
                'maTaiKhoan' => $row->user_id,
                'hoTen' => $row->kh_hoTen,
                'soDienThoai' => $row->kh_soDienThoai,
            ],
        ];
    }

    public function formatBienBan(BienBanGiaoNhan $bienBan): array
    {
        return [
            'id' => $bienBan->id,
            'booking_id' => $bienBan->booking_id,
            'giao_xe' => [
                'nhan_vien_giao_id' => $bienBan->nhan_vien_giao_id,
                'so_km_nhan' => $bienBan->so_km_nhan,
                'muc_xang_nhan' => $bienBan->muc_xang_nhan,
                'phu_kien_giao' => $bienBan->phu_kien_giao ?? [],
                'tinh_trang_nhan' => $bienBan->tinh_trang_nhan,
                'hinh_anh_nhan' => $bienBan->hinh_anh_nhan,
                'nv_xac_nhan_giao' => (bool) $bienBan->nv_xac_nhan_giao,
                'kh_xac_nhan_nhan' => (bool) $bienBan->kh_xac_nhan_nhan,
                'thoi_gian_nhan_thuc_te' => $bienBan->thoi_gian_nhan_thuc_te?->toISOString(),
            ],
            'tra_xe' => [
                'kh_yeu_cau_tra' => (bool) $bienBan->kh_yeu_cau_tra,
                'thoi_gian_yeu_cau_tra' => $bienBan->thoi_gian_yeu_cau_tra?->toISOString(),
                'nhan_vien_nhan_tra_id' => $bienBan->nhan_vien_nhan_tra_id,
                'thoi_gian_tra_thuc_te' => $bienBan->thoi_gian_tra_thuc_te?->toISOString(),
                'so_gio_tre' => (int) $bienBan->so_gio_tre,
                'so_km_tra' => $bienBan->so_km_tra,
                'so_km_da_di' => ($bienBan->so_km_tra !== null && $bienBan->so_km_nhan !== null)
                    ? $bienBan->so_km_tra - $bienBan->so_km_nhan
                    : null,
                'muc_xang_tra' => $bienBan->muc_xang_tra,
                'phu_kien_tra_du' => (bool) $bienBan->phu_kien_tra_du,
                'tinh_trang_tra' => $bienBan->tinh_trang_tra,
                'hinh_anh_tra' => $bienBan->hinh_anh_tra,
                'ket_luan_kiem_tra' => $bienBan->ket_luan_kiem_tra,
                'da_kiem_tra_tra_xe' => (bool) $bienBan->da_kiem_tra_tra_xe,
            ],
            'created_at' => $bienBan->created_at?->toISOString(),
            'updated_at' => $bienBan->updated_at?->toISOString(),
        ];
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
