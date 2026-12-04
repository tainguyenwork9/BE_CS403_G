<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\DanhGia;
use App\Models\TaiKhoan;
use App\Models\Xe;
use Illuminate\Support\Facades\DB;

/**
 * PB18 - Đánh giá dịch vụ & PB19 - Quản lý đánh giá.
 * Phụ trách: Đồng Sỹ Trọng.
 */
class ReviewService
{
    public function listByVehicle(string|int $maXe): array
    {
        $normalized = (int) preg_replace('/^MX0*/i', '', (string) $maXe, 1);
        $xe = Xe::where('maXe', $normalized)->first();

        if (! $xe) {
            return $this->fail(404, 'Không tìm thấy xe.');
        }

        $rows = DanhGia::leftJoin('tai_khoans as tk', 'danh_gias.user_id', '=', 'tk.maTaiKhoan')
            ->leftJoin('khach_hangs as kh', 'danh_gias.user_id', '=', 'kh.maTaiKhoan')
            ->leftJoin('khach_hangs as nv', 'danh_gias.nhan_vien_phan_hoi_id', '=', 'nv.maTaiKhoan')
            ->where('danh_gias.car_id', $xe->maXe)
            ->where('danh_gias.trang_thai_hien_thi', true)
            ->select(
                'danh_gias.*',
                'tk.tenDangNhap as kh_tenDangNhap',
                'kh.hoTen as kh_hoTen',
                'nv.hoTen as nv_hoTen'
            )
            ->orderBy('danh_gias.id', 'desc')
            ->get();

        $total = $rows->count();
        $avg = $total > 0 ? round((float) $rows->avg('so_sao'), 1) : 0.0;
        $breakdown = [];
        for ($star = 5; $star >= 1; $star--) {
            $breakdown[(string) $star] = $rows->where('so_sao', $star)->count();
        }

        return $this->ok('Lấy danh sách đánh giá xe thành công.', [
            'vehicle' => [
                'maXe' => 'MX' . str_pad((string) $xe->maXe, 3, '0', STR_PAD_LEFT),
                'tenXe' => $xe->tenXe,
                'bienSo' => $xe->bienSo,
            ],
            'summary' => [
                'total_reviews' => $total,
                'average_rating' => $avg,
                'rating_breakdown' => $breakdown,
            ],
            'items' => $rows->map(fn ($row) => $this->formatRow($row, false))->values(),
        ]);
    }

    public function create(TaiKhoan $user, int $bookingId, array $data): array
    {
        return DB::transaction(function () use ($user, $bookingId, $data) {
            $booking = Booking::where('id', $bookingId)->lockForUpdate()->first();
            if (! $booking) {
                return $this->fail(404, 'Không tìm thấy đơn đặt xe.');
            }

            if ((int) $booking->user_id !== (int) $user->maTaiKhoan) {
                return $this->fail(403, 'Bạn không có quyền đánh giá đơn đặt xe này.');
            }

            if ($booking->status !== 'COMPLETED') {
                return $this->fail(409, 'Chỉ có thể đánh giá sau khi đơn thuê xe đã hoàn thành (COMPLETED).');
            }

            if (DanhGia::where('booking_id', $booking->id)->exists()) {
                return $this->fail(409, 'Bạn đã đánh giá đơn thuê xe này trước đó rồi.');
            }

            $review = DanhGia::create([
                'booking_id' => $booking->id,
                'user_id' => $user->maTaiKhoan,
                'car_id' => $booking->car_id,
                'so_sao' => (int) $data['so_sao'],
                'noi_dung' => isset($data['noi_dung']) ? trim((string) $data['noi_dung']) : null,
                'trang_thai_hien_thi' => true,
            ]);

            $joined = $this->findJoinedReview($review->id);

            return [
                'status' => true,
                'code' => 201,
                'message' => 'Cảm ơn bạn đã gửi đánh giá dịch vụ!',
                'data' => $this->formatRow($joined, true),
            ];
        });
    }

    public function staffList(array $filters): array
    {
        $query = DanhGia::leftJoin('xes', 'danh_gias.car_id', '=', 'xes.maXe')
            ->leftJoin('tai_khoans as tk', 'danh_gias.user_id', '=', 'tk.maTaiKhoan')
            ->leftJoin('khach_hangs as kh', 'danh_gias.user_id', '=', 'kh.maTaiKhoan')
            ->leftJoin('khach_hangs as nv', 'danh_gias.nhan_vien_phan_hoi_id', '=', 'nv.maTaiKhoan')
            ->select(
                'danh_gias.*',
                'tk.tenDangNhap as kh_tenDangNhap',
                'kh.hoTen as kh_hoTen',
                'kh.soDienThoai as kh_soDienThoai',
                'nv.hoTen as nv_hoTen',
                'xes.maXe as xe_maXe',
                'xes.tenXe as xe_tenXe',
                'xes.bienSo as xe_bienSo',
                'xes.hinhAnh as xe_hinhAnh'
            )
            ->orderBy('danh_gias.id', 'desc');

        if (! empty($filters['so_sao']) && is_numeric($filters['so_sao'])) {
            $query->where('danh_gias.so_sao', (int) $filters['so_sao']);
        }

        $replied = strtolower(trim((string) ($filters['replied'] ?? '')));
        if (in_array($replied, ['1', 'true', 'replied', 'da_phan_hoi'], true)) {
            $query->whereNotNull('danh_gias.phan_hoi')->where('danh_gias.phan_hoi', '!=', '');
        } elseif (in_array($replied, ['0', 'false', 'unreplied', 'chua_phan_hoi'], true)) {
            $query->where(function ($q) {
                $q->whereNull('danh_gias.phan_hoi')->orWhere('danh_gias.phan_hoi', '');
            });
        }

        $visible = strtolower(trim((string) ($filters['visible'] ?? '')));
        if (in_array($visible, ['1', 'true', 'hien_thi'], true)) {
            $query->where('danh_gias.trang_thai_hien_thi', true);
        } elseif (in_array($visible, ['0', 'false', 'da_an'], true)) {
            $query->where('danh_gias.trang_thai_hien_thi', false);
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($search, $like) {
                if (is_numeric($search)) {
                    $q->orWhere('danh_gias.booking_id', (int) $search)
                        ->orWhere('danh_gias.id', (int) $search);
                }
                $q->orWhere('danh_gias.noi_dung', 'like', $like)
                    ->orWhere('danh_gias.phan_hoi', 'like', $like)
                    ->orWhere('kh.hoTen', 'like', $like)
                    ->orWhere('tk.tenDangNhap', 'like', $like)
                    ->orWhere('xes.tenXe', 'like', $like)
                    ->orWhere('xes.bienSo', 'like', $like);
            });
        }

        $perPage = max(1, min(50, (int) ($filters['per_page'] ?? 10)));
        $paginator = $query->paginate($perPage);

        $total = DanhGia::count();
        $visibleCount = DanhGia::where('trang_thai_hien_thi', true)->count();
        $repliedCount = DanhGia::whereNotNull('phan_hoi')->where('phan_hoi', '!=', '')->count();
        $avgRating = $total > 0 ? round((float) DanhGia::avg('so_sao'), 1) : 0.0;

        return $this->ok('Lấy danh sách đánh giá hệ thống thành công.', [
            'items' => collect($paginator->items())->map(fn ($row) => $this->formatRow($row, true))->values(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'summary' => [
                'total' => $total,
                'visible' => $visibleCount,
                'hidden' => $total - $visibleCount,
                'replied' => $repliedCount,
                'unreplied' => $total - $repliedCount,
                'average_rating' => $avgRating,
            ],
        ]);
    }

    public function reply(TaiKhoan $staff, int $reviewId, string $phanHoi): array
    {
        return DB::transaction(function () use ($staff, $reviewId, $phanHoi) {
            $review = DanhGia::where('id', $reviewId)->lockForUpdate()->first();
            if (! $review) {
                return $this->fail(404, 'Không tìm thấy đánh giá.');
            }

            DanhGia::where('id', $review->id)->update([
                'phan_hoi' => trim($phanHoi),
                'nhan_vien_phan_hoi_id' => $staff->maTaiKhoan,
                'ngay_phan_hoi' => now(),
            ]);

            return $this->ok(
                'Đã gửi phản hồi đánh giá thành công.',
                $this->formatRow($this->findJoinedReview($review->id), true)
            );
        });
    }

    public function updateVisibility(int $reviewId, bool $visible): array
    {
        return DB::transaction(function () use ($reviewId, $visible) {
            $review = DanhGia::where('id', $reviewId)->lockForUpdate()->first();
            if (! $review) {
                return $this->fail(404, 'Không tìm thấy đánh giá.');
            }

            DanhGia::where('id', $review->id)->update([
                'trang_thai_hien_thi' => $visible,
            ]);

            return $this->ok(
                $visible ? 'Đã hiển thị đánh giá công khai.' : 'Đã ẩn đánh giá khỏi trang công khai.',
                $this->formatRow($this->findJoinedReview($review->id), true)
            );
        });
    }

    private function findJoinedReview(int $id): ?DanhGia
    {
        return DanhGia::leftJoin('xes', 'danh_gias.car_id', '=', 'xes.maXe')
            ->leftJoin('tai_khoans as tk', 'danh_gias.user_id', '=', 'tk.maTaiKhoan')
            ->leftJoin('khach_hangs as kh', 'danh_gias.user_id', '=', 'kh.maTaiKhoan')
            ->leftJoin('khach_hangs as nv', 'danh_gias.nhan_vien_phan_hoi_id', '=', 'nv.maTaiKhoan')
            ->where('danh_gias.id', $id)
            ->select(
                'danh_gias.*',
                'tk.tenDangNhap as kh_tenDangNhap',
                'kh.hoTen as kh_hoTen',
                'kh.soDienThoai as kh_soDienThoai',
                'nv.hoTen as nv_hoTen',
                'xes.maXe as xe_maXe',
                'xes.tenXe as xe_tenXe',
                'xes.bienSo as xe_bienSo',
                'xes.hinhAnh as xe_hinhAnh'
            )
            ->first();
    }

    private function formatRow(DanhGia $row, bool $includeVehicle): array
    {
        $payload = [
            'id' => $row->id,
            'booking_id' => $row->booking_id,
            'user_id' => $row->user_id,
            'car_id' => $row->car_id,
            'so_sao' => (int) $row->so_sao,
            'noi_dung' => $row->noi_dung,
            'phan_hoi' => $row->phan_hoi,
            'nhan_vien_phan_hoi_id' => $row->nhan_vien_phan_hoi_id,
            'nhan_vien_phan_hoi_ten' => $row->nv_hoTen ?? null,
            'ngay_phan_hoi' => $row->ngay_phan_hoi?->toISOString(),
            'da_phan_hoi' => ! empty($row->phan_hoi),
            'trang_thai_hien_thi' => (bool) $row->trang_thai_hien_thi,
            'customer' => [
                'maTaiKhoan' => $row->user_id,
                'tenDangNhap' => $row->kh_tenDangNhap ?? null,
                'hoTen' => $row->kh_hoTen ?? $row->kh_tenDangNhap ?? ('Khách #' . $row->user_id),
                'soDienThoai' => $row->kh_soDienThoai ?? null,
            ],
            'created_at' => $row->created_at?->toISOString(),
            'updated_at' => $row->updated_at?->toISOString(),
        ];

        if ($includeVehicle) {
            $payload['vehicle'] = ! empty($row->xe_maXe) ? [
                'maXe' => 'MX' . str_pad((string) $row->xe_maXe, 3, '0', STR_PAD_LEFT),
                'tenXe' => $row->xe_tenXe,
                'bienSo' => $row->xe_bienSo,
                'hinhAnh' => $row->xe_hinhAnh,
            ] : null;
        }

        return $payload;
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
