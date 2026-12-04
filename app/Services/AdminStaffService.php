<?php

namespace App\Services;

use App\Models\KhachHang;
use App\Models\TaiKhoan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * PB22 - Quản lý nhân viên vận hành & phân quyền (Admin).
 * Phụ trách: Trần Công Lâm.
 */
class AdminStaffService
{
    private const STAFF_ROLES = ['nhan_vien', 'admin'];

    public function list(array $filters): array
    {
        $query = TaiKhoan::leftJoin('khach_hangs', 'tai_khoans.maTaiKhoan', '=', 'khach_hangs.maTaiKhoan')
            ->whereIn('tai_khoans.vaiTro', self::STAFF_ROLES)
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

        $vaiTro = trim((string) ($filters['vaiTro'] ?? ''));
        if (in_array($vaiTro, self::STAFF_ROLES, true)) {
            $query->where('tai_khoans.vaiTro', $vaiTro);
        }

        $trangThai = strtolower(trim((string) ($filters['trangThai'] ?? '')));
        if (in_array($trangThai, ['1', 'true', 'active', 'hoat_dong'], true)) {
            $query->where('tai_khoans.trangThai', true);
        } elseif (in_array($trangThai, ['0', 'false', 'locked', 'bi_khoa'], true)) {
            $query->where('tai_khoans.trangThai', false);
        }

        $perPage = max(1, min(50, (int) ($filters['per_page'] ?? 10)));
        $paginator = $query->paginate($perPage);

        $totalStaff = TaiKhoan::whereIn('vaiTro', self::STAFF_ROLES)->count();
        $nhanVienCount = TaiKhoan::where('vaiTro', 'nhan_vien')->count();
        $adminCount = TaiKhoan::where('vaiTro', 'admin')->count();
        $activeCount = TaiKhoan::whereIn('vaiTro', self::STAFF_ROLES)->where('trangThai', true)->count();

        return $this->ok('Lấy danh sách nhân viên thành công.', [
            'items' => collect($paginator->items())->map(fn ($row) => $this->formatRow($row))->values(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'summary' => [
                'total' => $totalStaff,
                'nhan_vien' => $nhanVienCount,
                'admin' => $adminCount,
                'active' => $activeCount,
                'locked' => $totalStaff - $activeCount,
            ],
        ]);
    }

    public function detail(int $accountId): array
    {
        $row = $this->findJoinedStaff($accountId);
        if (! $row) {
            return $this->fail(404, 'Không tìm thấy tài khoản nhân viên.');
        }

        return $this->ok('Lấy thông tin nhân viên thành công.', $this->formatRow($row));
    }

    public function create(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $taiKhoan = TaiKhoan::create([
                'tenDangNhap' => trim($data['tenDangNhap']),
                'matKhau' => Hash::make($data['matKhau']),
                'vaiTro' => $data['vaiTro'] ?? 'nhan_vien',
                'trangThai' => true,
            ]);

            KhachHang::create([
                'maTaiKhoan' => $taiKhoan->maTaiKhoan,
                'hoTen' => trim($data['hoTen']),
                'ngaySinh' => $data['ngaySinh'] ?? null,
                'soDienThoai' => $data['soDienThoai'] ?? null,
                'email' => $data['email'] ?? null,
                'diaChi' => $data['diaChi'] ?? null,
            ]);

            return [
                'status' => true,
                'code' => 201,
                'message' => 'Tạo tài khoản nhân viên ' . $taiKhoan->tenDangNhap . ' thành công.',
                'data' => $this->formatRow($this->findJoinedStaff($taiKhoan->maTaiKhoan)),
            ];
        });
    }

    public function update(int $accountId, array $data): array
    {
        return DB::transaction(function () use ($accountId, $data) {
            $taiKhoan = TaiKhoan::where('maTaiKhoan', $accountId)
                ->whereIn('vaiTro', self::STAFF_ROLES)
                ->lockForUpdate()
                ->first();

            if (! $taiKhoan) {
                return $this->fail(404, 'Không tìm thấy tài khoản nhân viên.');
            }

            if (! empty($data['matKhau'])) {
                TaiKhoan::where('maTaiKhoan', $taiKhoan->maTaiKhoan)->update([
                    'matKhau' => Hash::make($data['matKhau']),
                ]);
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

            return $this->ok(
                'Cập nhật thông tin nhân viên thành công.',
                $this->formatRow($this->findJoinedStaff($taiKhoan->maTaiKhoan))
            );
        });
    }

    public function updateStatus(TaiKhoan $admin, int $accountId, bool $trangThai): array
    {
        if ((int) $admin->maTaiKhoan === $accountId && ! $trangThai) {
            return $this->fail(409, 'Bạn không thể tự khóa tài khoản quản trị đang đăng nhập.');
        }

        return DB::transaction(function () use ($accountId, $trangThai) {
            $taiKhoan = TaiKhoan::where('maTaiKhoan', $accountId)
                ->whereIn('vaiTro', self::STAFF_ROLES)
                ->lockForUpdate()
                ->first();

            if (! $taiKhoan) {
                return $this->fail(404, 'Không tìm thấy tài khoản nhân viên.');
            }

            TaiKhoan::where('maTaiKhoan', $taiKhoan->maTaiKhoan)->update([
                'trangThai' => $trangThai,
            ]);

            if (! $trangThai) {
                $taiKhoan->tokens()->delete();
            }

            return $this->ok(
                $trangThai
                    ? 'Đã mở khóa tài khoản nhân viên ' . $taiKhoan->tenDangNhap . '.'
                    : 'Đã khóa tài khoản nhân viên ' . $taiKhoan->tenDangNhap . ' và thu hồi phiên đăng nhập.',
                $this->formatRow($this->findJoinedStaff($taiKhoan->maTaiKhoan))
            );
        });
    }

    public function updateRole(TaiKhoan $admin, int $accountId, string $vaiTro): array
    {
        if ((int) $admin->maTaiKhoan === $accountId && $vaiTro !== $admin->vaiTro) {
            return $this->fail(409, 'Bạn không thể tự thay đổi quyền của chính tài khoản đang đăng nhập.');
        }

        return DB::transaction(function () use ($accountId, $vaiTro) {
            $taiKhoan = TaiKhoan::where('maTaiKhoan', $accountId)
                ->whereIn('vaiTro', self::STAFF_ROLES)
                ->lockForUpdate()
                ->first();

            if (! $taiKhoan) {
                return $this->fail(404, 'Không tìm thấy tài khoản nhân viên.');
            }

            TaiKhoan::where('maTaiKhoan', $taiKhoan->maTaiKhoan)->update([
                'vaiTro' => $vaiTro,
            ]);

            $roleLabel = $vaiTro === 'admin' ? 'Quản trị viên (admin)' : 'Nhân viên vận hành (nhan_vien)';

            return $this->ok(
                'Đã cập nhật quyền tài khoản ' . $taiKhoan->tenDangNhap . ' thành ' . $roleLabel . '.',
                $this->formatRow($this->findJoinedStaff($taiKhoan->maTaiKhoan))
            );
        });
    }

    private function findJoinedStaff(int $accountId): ?TaiKhoan
    {
        return TaiKhoan::leftJoin('khach_hangs', 'tai_khoans.maTaiKhoan', '=', 'khach_hangs.maTaiKhoan')
            ->where('tai_khoans.maTaiKhoan', $accountId)
            ->whereIn('tai_khoans.vaiTro', self::STAFF_ROLES)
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
            ->first();
    }

    private function formatRow(TaiKhoan $row): array
    {
        return [
            'maTaiKhoan' => (int) $row->maTaiKhoan,
            'tenDangNhap' => $row->tenDangNhap,
            'vaiTro' => $row->vaiTro,
            'vaiTro_label' => $row->vaiTro === 'admin' ? 'Quản trị viên' : 'Nhân viên vận hành',
            'trangThai' => (bool) $row->trangThai,
            'hoTen' => $row->hoTen,
            'ngaySinh' => $row->ngaySinh ? substr((string) $row->ngaySinh, 0, 10) : null,
            'soDienThoai' => $row->soDienThoai,
            'email' => $row->email,
            'diaChi' => $row->diaChi,
            'created_at' => $row->created_at?->toISOString(),
            'updated_at' => $row->updated_at?->toISOString(),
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
