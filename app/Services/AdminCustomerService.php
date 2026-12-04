<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\HoSoXacThuc;
use App\Models\KhachHang;
use App\Models\TaiKhoan;
use Illuminate\Support\Facades\DB;

/**
 * PB21 - Quản lý người dùng (tài khoản khách hàng - Admin).
 * Phụ trách: Nguyễn Văn Tài.
 */
class AdminCustomerService
{
    private const PAID_STATUSES = ['PAID', 'CONFIRMED', 'IN_PROGRESS', 'COMPLETED'];

    public function list(array $filters): array
    {
        $query = TaiKhoan::leftJoin('khach_hangs', 'tai_khoans.maTaiKhoan', '=', 'khach_hangs.maTaiKhoan')
            ->where('tai_khoans.vaiTro', 'khach_hang')
            ->select(
                'tai_khoans.maTaiKhoan',
                'tai_khoans.tenDangNhap',
                'tai_khoans.vaiTro',
                'tai_khoans.trangThai',
                'tai_khoans.created_at',
                'tai_khoans.updated_at',
                'khach_hangs.maKhachHang',
                'khach_hangs.hoTen',
                'khach_hangs.ngaySinh',
                'khach_hangs.soDienThoai',
                'khach_hangs.email',
                'khach_hangs.diaChi'
            )
            ->orderBy('tai_khoans.maTaiKhoan', 'desc');

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($search, $like) {
                if (is_numeric($search)) {
                    $q->orWhere('tai_khoans.maTaiKhoan', (int) $search);
                }
                $q->orWhere('tai_khoans.tenDangNhap', 'like', $like)
                    ->orWhere('khach_hangs.hoTen', 'like', $like)
                    ->orWhere('khach_hangs.soDienThoai', 'like', $like)
                    ->orWhere('khach_hangs.email', 'like', $like);
            });
        }

        $trangThai = strtolower(trim((string) ($filters['trangThai'] ?? '')));
        if (in_array($trangThai, ['1', 'true', 'active', 'hoat_dong'], true)) {
            $query->where('tai_khoans.trangThai', true);
        } elseif (in_array($trangThai, ['0', 'false', 'locked', 'bi_khoa'], true)) {
            $query->where('tai_khoans.trangThai', false);
        }

        $kycFilter = strtolower(trim((string) ($filters['kyc_status'] ?? '')));
        if ($kycFilter !== '' && $kycFilter !== 'all') {
            $latestProfiles = $this->latestProfileStatusesByKhachHang();
            if ($kycFilter === 'chua_gui') {
                $withProfiles = array_keys($latestProfiles);
                $query->where(function ($q) use ($withProfiles) {
                    $q->whereNull('khach_hangs.maKhachHang');
                    if (! empty($withProfiles)) {
                        $q->orWhereNotIn('khach_hangs.maKhachHang', $withProfiles);
                    }
                });
            } else {
                $matchedKhIds = [];
                foreach ($latestProfiles as $khId => $status) {
                    if ($status === $kycFilter) {
                        $matchedKhIds[] = $khId;
                    }
                }
                $query->whereIn('khach_hangs.maKhachHang', empty($matchedKhIds) ? [-1] : $matchedKhIds);
            }
        }

        $perPage = max(1, min(50, (int) ($filters['per_page'] ?? 10)));
        $paginator = $query->paginate($perPage);

        $rows = collect($paginator->items());
        $accountIds = $rows->pluck('maTaiKhoan')->all();
        $khachHangIds = $rows->pluck('maKhachHang')->filter()->all();

        $profilesByKh = HoSoXacThuc::whereIn('maKhachHang', $khachHangIds)
            ->orderBy('maHoSo', 'desc')
            ->get()
            ->unique('maKhachHang')
            ->keyBy('maKhachHang');

        $bookingsByUser = Booking::whereIn('user_id', $accountIds)
            ->select('user_id', 'status', 'total_amount')
            ->get()
            ->groupBy('user_id');

        $items = $rows->map(function ($row) use ($profilesByKh, $bookingsByUser) {
            $profile = $row->maKhachHang ? $profilesByKh->get($row->maKhachHang) : null;
            $userBookings = $bookingsByUser->get($row->maTaiKhoan, collect());

            return [
                'maTaiKhoan' => (int) $row->maTaiKhoan,
                'tenDangNhap' => $row->tenDangNhap,
                'vaiTro' => $row->vaiTro,
                'trangThai' => (bool) $row->trangThai,
                'hoTen' => $row->hoTen,
                'ngaySinh' => $row->ngaySinh ? substr((string) $row->ngaySinh, 0, 10) : null,
                'soDienThoai' => $row->soDienThoai,
                'email' => $row->email,
                'diaChi' => $row->diaChi,
                'kyc_status' => $profile?->trangThai ?? 'chua_gui',
                'stats' => [
                    'tong_don' => $userBookings->count(),
                    'don_hoan_thanh' => $userBookings->where('status', 'COMPLETED')->count(),
                    'tong_chi_tieu' => (float) $userBookings->whereIn('status', self::PAID_STATUSES)->sum('total_amount'),
                ],
                'created_at' => $row->created_at?->toISOString(),
            ];
        })->values();

        $totalCustomers = TaiKhoan::where('vaiTro', 'khach_hang')->count();
        $activeCustomers = TaiKhoan::where('vaiTro', 'khach_hang')->where('trangThai', true)->count();
        $latestMap = $this->latestProfileStatusesByKhachHang();
        $verifiedCustomers = count(array_filter($latestMap, fn ($s) => in_array($s, ['da_duyet', 'approved'], true)));

        return $this->ok('Lấy danh sách tài khoản khách hàng thành công.', [
            'items' => $items,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'summary' => [
                'total' => $totalCustomers,
                'active' => $activeCustomers,
                'locked' => $totalCustomers - $activeCustomers,
                'verified' => $verifiedCustomers,
            ],
        ]);
    }

    public function detail(int $accountId): array
    {
        $taiKhoan = TaiKhoan::where('maTaiKhoan', $accountId)
            ->where('vaiTro', 'khach_hang')
            ->first();

        if (! $taiKhoan) {
            return $this->fail(404, 'Không tìm thấy tài khoản khách hàng.');
        }

        $khachHang = KhachHang::where('maTaiKhoan', $taiKhoan->maTaiKhoan)->first();
        $hoSo = $khachHang
            ? HoSoXacThuc::where('maKhachHang', $khachHang->maKhachHang)->orderBy('maHoSo', 'desc')->first()
            : null;

        $bookings = Booking::leftJoin('xes', 'bookings.car_id', '=', 'xes.maXe')
            ->where('bookings.user_id', $taiKhoan->maTaiKhoan)
            ->select(
                'bookings.*',
                'xes.maXe as xe_maXe',
                'xes.tenXe as xe_tenXe',
                'xes.bienSo as xe_bienSo'
            )
            ->orderBy('bookings.id', 'desc')
            ->get();

        return $this->ok('Lấy chi tiết khách hàng thành công.', [
            'taiKhoan' => [
                'maTaiKhoan' => $taiKhoan->maTaiKhoan,
                'tenDangNhap' => $taiKhoan->tenDangNhap,
                'vaiTro' => $taiKhoan->vaiTro,
                'trangThai' => (bool) $taiKhoan->trangThai,
                'created_at' => $taiKhoan->created_at?->toISOString(),
            ],
            'khachHang' => $khachHang,
            'hoSoXacThuc' => $hoSo,
            'stats' => [
                'tong_don' => $bookings->count(),
                'don_hoan_thanh' => $bookings->where('status', 'COMPLETED')->count(),
                'don_dang_thue' => $bookings->where('status', 'IN_PROGRESS')->count(),
                'don_da_huy' => $bookings->where('status', 'CANCELLED')->count(),
                'tong_chi_tieu' => (float) $bookings->whereIn('status', self::PAID_STATUSES)->sum('total_amount'),
            ],
            'bookings' => $bookings->map(fn ($b) => [
                'id' => $b->id,
                'transfer_code' => $b->transfer_code,
                'status' => $b->status,
                'start_date' => $b->start_date?->toISOString(),
                'end_date' => $b->end_date?->toISOString(),
                'total_amount' => (float) $b->total_amount,
                'vehicle' => $b->xe_maXe ? [
                    'maXe' => 'MX' . str_pad((string) $b->xe_maXe, 3, '0', STR_PAD_LEFT),
                    'tenXe' => $b->xe_tenXe,
                    'bienSo' => $b->xe_bienSo,
                ] : null,
                'created_at' => $b->created_at?->toISOString(),
            ])->values(),
        ]);
    }

    public function update(int $accountId, array $data): array
    {
        return DB::transaction(function () use ($accountId, $data) {
            $taiKhoan = TaiKhoan::where('maTaiKhoan', $accountId)
                ->where('vaiTro', 'khach_hang')
                ->lockForUpdate()
                ->first();

            if (! $taiKhoan) {
                return $this->fail(404, 'Không tìm thấy tài khoản khách hàng.');
            }

            $khachHang = KhachHang::firstOrCreate(
                ['maTaiKhoan' => $taiKhoan->maTaiKhoan],
                ['hoTen' => $data['hoTen'] ?? $taiKhoan->tenDangNhap]
            );

            $payload = [];
            foreach (['hoTen', 'ngaySinh', 'soDienThoai', 'email', 'diaChi'] as $field) {
                if (array_key_exists($field, $data)) {
                    $payload[$field] = $data[$field];
                }
            }

            if (! empty($payload)) {
                KhachHang::where('maKhachHang', $khachHang->maKhachHang)->update($payload);
            }

            return $this->ok('Cập nhật thông tin khách hàng thành công.', [
                'maTaiKhoan' => $taiKhoan->maTaiKhoan,
                'tenDangNhap' => $taiKhoan->tenDangNhap,
                'trangThai' => (bool) $taiKhoan->trangThai,
                'khachHang' => KhachHang::find($khachHang->maKhachHang),
            ]);
        });
    }

    public function updateStatus(int $accountId, bool $trangThai): array
    {
        return DB::transaction(function () use ($accountId, $trangThai) {
            $taiKhoan = TaiKhoan::where('maTaiKhoan', $accountId)
                ->where('vaiTro', 'khach_hang')
                ->lockForUpdate()
                ->first();

            if (! $taiKhoan) {
                return $this->fail(404, 'Không tìm thấy tài khoản khách hàng.');
            }

            TaiKhoan::where('maTaiKhoan', $taiKhoan->maTaiKhoan)->update([
                'trangThai' => $trangThai,
            ]);

            if (! $trangThai) {
                // Thu hồi toàn bộ token Sanctum đang đăng nhập để tài khoản bị khóa thoát ra ngay lập tức
                $taiKhoan->tokens()->delete();
            }

            $hasOngoingRental = Booking::where('user_id', $taiKhoan->maTaiKhoan)
                ->where('status', 'IN_PROGRESS')
                ->exists();

            $message = $trangThai
                ? 'Đã mở khóa tài khoản khách hàng ' . $taiKhoan->tenDangNhap . '.'
                : 'Đã khóa tài khoản khách hàng ' . $taiKhoan->tenDangNhap . ' và thu hồi phiên đăng nhập hiện hành.'
                    . ($hasOngoingRental ? ' (Lưu ý: khách hàng này hiện đang có chuyến thuê IN_PROGRESS).' : '');

            return $this->ok($message, [
                'maTaiKhoan' => $taiKhoan->maTaiKhoan,
                'tenDangNhap' => $taiKhoan->tenDangNhap,
                'vaiTro' => $taiKhoan->vaiTro,
                'trangThai' => $trangThai,
                'has_ongoing_rental' => $hasOngoingRental,
            ]);
        });
    }

    /**
     * Trả map [maKhachHang => trangThai mới nhất] chỉ cho các khách hàng (tương thích MySQL & SQLite).
     *
     * @return array<int, string>
     */
    private function latestProfileStatusesByKhachHang(): array
    {
        $rows = HoSoXacThuc::join('khach_hangs', 'ho_so_xac_thucs.maKhachHang', '=', 'khach_hangs.maKhachHang')
            ->join('tai_khoans', 'khach_hangs.maTaiKhoan', '=', 'tai_khoans.maTaiKhoan')
            ->where('tai_khoans.vaiTro', 'khach_hang')
            ->select('ho_so_xac_thucs.maKhachHang', 'ho_so_xac_thucs.trangThai', 'ho_so_xac_thucs.maHoSo')
            ->orderBy('ho_so_xac_thucs.maHoSo', 'desc')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            if (! array_key_exists((int) $row->maKhachHang, $map)) {
                $map[(int) $row->maKhachHang] = strtolower(trim((string) $row->trangThai));
            }
        }

        return $map;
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
