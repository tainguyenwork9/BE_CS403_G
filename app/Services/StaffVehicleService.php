<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Xe;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * PB20 - Quản lý xe (Nhân viên vận hành) - Phụ trách: Nguyễn Lê Minh Tuấn.
 */
class StaffVehicleService
{
    /** Đơn đang giữ xe thực sự (đã thanh toán / đang thuê). */
    private const ACTIVE_RENTAL_STATUSES = ['PAID', 'CONFIRMED', 'IN_PROGRESS'];

    /** Đơn đang giữ lịch xe (kể cả đang chờ thanh toán). */
    private const ACTIVE_HOLD_STATUSES = ['PENDING_PAYMENT', 'PAYMENT_MISMATCH', 'PAID', 'CONFIRMED', 'IN_PROGRESS'];

    private const STATUS_LABELS = [
        'san_sang' => 'Sẵn sàng',
        'dang_thue' => 'Đang thuê',
        'bao_tri' => 'Bảo trì',
    ];

    public function list(array $filters): array
    {
        $query = Xe::query()
            ->withCount([
                'bookings as tong_luot_thue' => fn ($q) => $q->where('status', 'COMPLETED'),
                'bookings as so_don_dang_hoat_dong' => fn ($q) => $q->whereIn('status', self::ACTIVE_HOLD_STATUSES),
            ])
            ->orderBy('maXe', 'asc');

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->where('tenXe', 'like', $like)
                    ->orWhere('bienSo', 'like', $like)
                    ->orWhere('hangXe', 'like', $like);
            });
        }

        if (! empty($filters['loaiXe'])) {
            $query->where('loaiXe', 'like', '%' . $filters['loaiXe'] . '%');
        }

        if (! empty($filters['tinhTrang']) && $filters['tinhTrang'] !== 'ALL') {
            $query->where('tinhTrang', $filters['tinhTrang']);
        }

        $items = $query->get()->map(fn (Xe $xe) => $this->format($xe))->values();

        $counts = Xe::select('tinhTrang', DB::raw('COUNT(*) as total'))
            ->groupBy('tinhTrang')
            ->pluck('total', 'tinhTrang');

        return $this->ok('Lấy danh sách xe thành công.', [
            'items' => $items,
            'summary' => [
                'total' => (int) $counts->sum(),
                'san_sang' => (int) ($counts['san_sang'] ?? 0),
                'dang_thue' => (int) ($counts['dang_thue'] ?? 0),
                'bao_tri' => (int) ($counts['bao_tri'] ?? 0),
            ],
        ]);
    }

    public function detail(string|int $maXe): array
    {
        $xe = $this->findVehicle($maXe);
        if (! $xe) {
            return $this->fail(404, 'Không tìm thấy xe.');
        }

        $xe->loadCount([
            'bookings as tong_luot_thue' => fn ($q) => $q->where('status', 'COMPLETED'),
            'bookings as so_don_dang_hoat_dong' => fn ($q) => $q->whereIn('status', self::ACTIVE_HOLD_STATUSES),
        ]);

        return $this->ok('Lấy thông tin xe thành công.', $this->format($xe));
    }

    public function create(array $data, ?UploadedFile $file, string $baseHost): array
    {
        $payload = [
            'tenXe' => $data['tenXe'],
            'hangXe' => $data['hangXe'],
            'bienSo' => strtoupper(trim($data['bienSo'])),
            'mauSac' => $data['mauSac'],
            'namSanXuat' => (int) $data['namSanXuat'],
            'giaThue' => (float) $data['giaThue'],
            'loaiXe' => $data['loaiXe'],
            'tinhTrang' => $data['tinhTrang'] ?? 'san_sang',
            'hinhAnh' => $data['hinhAnh'] ?? null,
        ];

        if ($file) {
            $payload['hinhAnh'] = $this->storeImage($file, $baseHost);
        }

        $xe = Xe::create($payload);

        return [
            'status' => true,
            'code' => 201,
            'message' => 'Thêm xe ' . $xe->tenXe . ' (' . $xe->bienSo . ') thành công.',
            'data' => $this->format($xe->fresh()),
        ];
    }

    public function update(string|int $maXe, array $data, ?UploadedFile $file, string $baseHost): array
    {
        $xe = $this->findVehicle($maXe);
        if (! $xe) {
            return $this->fail(404, 'Không tìm thấy xe.');
        }

        $payload = [];
        foreach (['tenXe', 'hangXe', 'mauSac', 'loaiXe', 'hinhAnh'] as $field) {
            if (array_key_exists($field, $data)) {
                $payload[$field] = $data[$field];
            }
        }
        if (array_key_exists('bienSo', $data)) {
            $payload['bienSo'] = strtoupper(trim($data['bienSo']));
        }
        if (array_key_exists('namSanXuat', $data)) {
            $payload['namSanXuat'] = (int) $data['namSanXuat'];
        }
        if (array_key_exists('giaThue', $data)) {
            // Giá mới chỉ áp dụng cho các đơn tạo sau thời điểm cập nhật (đơn cũ đã chốt total_amount).
            $payload['giaThue'] = (float) $data['giaThue'];
        }
        if ($file) {
            $payload['hinhAnh'] = $this->storeImage($file, $baseHost);
        }

        if (! empty($payload)) {
            Xe::where('maXe', $xe->maXe)->update($payload);
        }

        return $this->ok('Cập nhật thông tin xe thành công.', $this->format(Xe::find($xe->maXe)));
    }

    public function updateStatus(string|int $maXe, string $tinhTrang): array
    {
        return DB::transaction(function () use ($maXe, $tinhTrang) {
            $normalized = $this->normalizeId($maXe);
            $xe = Xe::where('maXe', $normalized)->lockForUpdate()->first();
            if (! $xe) {
                return $this->fail(404, 'Không tìm thấy xe.');
            }

            if ($xe->tinhTrang === $tinhTrang) {
                return $this->ok('Xe đã ở trạng thái ' . self::STATUS_LABELS[$tinhTrang] . '.', $this->format($xe));
            }

            if ($tinhTrang === 'bao_tri') {
                // Không cho đưa xe vào bảo trì khi đang có khách giữ lịch / đang thuê
                $activeBooking = $this->findActiveBooking($xe->maXe, self::ACTIVE_HOLD_STATUSES);
                if ($activeBooking) {
                    return $this->fail(409, sprintf(
                        'Xe đang có đơn #%d (%s) chưa kết thúc, không thể chuyển sang bảo trì. Vui lòng xử lý đơn trước.',
                        $activeBooking->id,
                        $activeBooking->status
                    ));
                }
            }

            if ($tinhTrang === 'san_sang') {
                $activeBooking = $this->findActiveBooking($xe->maXe, self::ACTIVE_RENTAL_STATUSES);
                if ($activeBooking) {
                    return $this->fail(409, sprintf(
                        'Xe đang được giữ bởi đơn #%d (%s), không thể chuyển về sẵn sàng.',
                        $activeBooking->id,
                        $activeBooking->status
                    ));
                }
            }

            Xe::where('maXe', $xe->maXe)->update(['tinhTrang' => $tinhTrang]);

            return $this->ok(
                'Đã chuyển xe ' . $xe->tenXe . ' sang trạng thái ' . self::STATUS_LABELS[$tinhTrang] . '.',
                $this->format(Xe::find($xe->maXe))
            );
        });
    }

    public function delete(string|int $maXe): array
    {
        return DB::transaction(function () use ($maXe) {
            $xe = Xe::where('maXe', $this->normalizeId($maXe))->lockForUpdate()->first();
            if (! $xe) {
                return $this->fail(404, 'Không tìm thấy xe.');
            }

            // bookings.car_id đang cascade delete -> xóa xe đã có đơn sẽ làm mất lịch sử đơn & doanh thu
            $bookingCount = Booking::where('car_id', $xe->maXe)->count();
            if ($bookingCount > 0) {
                return $this->fail(409, sprintf(
                    'Xe %s đã phát sinh %d đơn thuê nên không thể xóa (để bảo toàn lịch sử đơn và doanh thu). Hãy chuyển xe sang trạng thái Bảo trì để ngừng cho thuê.',
                    $xe->tenXe,
                    $bookingCount
                ));
            }

            $tenXe = $xe->tenXe;
            $bienSo = $xe->bienSo;
            $this->deleteLocalImage($xe->hinhAnh);
            $xe->delete();

            return $this->ok('Đã xóa xe ' . $tenXe . ' (' . $bienSo . ').', null);
        });
    }

    private function findActiveBooking(int $carId, array $statuses): ?Booking
    {
        return Booking::where('car_id', $carId)
            ->whereIn('status', $statuses)
            ->where(function ($q) {
                // Đơn đã quá end_date mà chưa bàn giao sẽ bị hệ thống tự hết hạn -> không tính
                $q->where('status', 'IN_PROGRESS')->orWhere('end_date', '>=', now());
            })
            ->where(function ($q) {
                // Đơn chờ thanh toán đã quá hạn 5 phút -> không tính
                $q->where('status', '!=', 'PENDING_PAYMENT')
                    ->orWhereNull('expires_at')
                    ->orWhere('expires_at', '>=', now());
            })
            ->orderBy('id', 'desc')
            ->first();
    }

    private function storeImage(UploadedFile $file, string $baseHost): string
    {
        $path = $file->store('vehicles', 'public');

        return $baseHost . Storage::url($path);
    }

    private function deleteLocalImage(?string $url): void
    {
        if (! $url) {
            return;
        }
        $marker = '/storage/vehicles/';
        $pos = strpos($url, $marker);
        if ($pos !== false) {
            Storage::disk('public')->delete('vehicles/' . substr($url, $pos + strlen($marker)));
        }
    }

    private function findVehicle(string|int $maXe): ?Xe
    {
        return Xe::where('maXe', $this->normalizeId($maXe))->first();
    }

    private function normalizeId(string|int $maXe): int
    {
        return (int) preg_replace('/^MX0*/i', '', (string) $maXe, 1);
    }

    private function format(Xe $xe): array
    {
        if (! array_key_exists('tong_luot_thue', $xe->getAttributes())) {
            $xe->loadCount([
                'bookings as tong_luot_thue' => fn ($q) => $q->where('status', 'COMPLETED'),
                'bookings as so_don_dang_hoat_dong' => fn ($q) => $q->whereIn('status', self::ACTIVE_HOLD_STATUSES),
            ]);
        }

        $payload = $xe->toArray();
        $payload['ma_xe_so'] = $xe->maXe;
        $payload['maXe'] = 'MX' . str_pad((string) $xe->maXe, 3, '0', STR_PAD_LEFT);
        $payload['tinhTrang_label'] = self::STATUS_LABELS[$xe->tinhTrang] ?? $xe->tinhTrang;
        $payload['tong_luot_thue'] = (int) ($xe->tong_luot_thue ?? 0);
        $payload['so_don_dang_hoat_dong'] = (int) ($xe->so_don_dang_hoat_dong ?? 0);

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
