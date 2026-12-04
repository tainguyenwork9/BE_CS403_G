<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\DanhGia;
use App\Models\HoSoXacThuc;
use App\Models\PhuPhi;
use App\Models\TaiKhoan;
use App\Models\Xe;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PB23 - Thống kê doanh thu, số lượng đơn thuê và tình trạng xe (Admin).
 * Phụ trách: Kiều Văn Quốc.
 */
class AdminStatisticsService
{
    private const REVENUE_BOOKING_STATUSES = ['PAID', 'CONFIRMED', 'IN_PROGRESS', 'COMPLETED'];

    private const ALL_BOOKING_STATUSES = [
        'PENDING_PAYMENT',
        'PAID',
        'CONFIRMED',
        'IN_PROGRESS',
        'COMPLETED',
        'CANCELLED',
        'EXPIRED',
        'PAYMENT_MISMATCH',
    ];

    public function getStatistics(array $filters = []): array
    {
        $year = ! empty($filters['year']) && is_numeric($filters['year'])
            ? (int) $filters['year']
            : (int) now()->year;

        $fromDate = ! empty($filters['from_date']) ? Carbon::parse($filters['from_date'])->startOfDay() : null;
        $toDate = ! empty($filters['to_date']) ? Carbon::parse($filters['to_date'])->endOfDay() : null;

        if ($fromDate && $toDate && $toDate->lessThan($fromDate)) {
            return [
                'status' => false,
                'code' => 422,
                'message' => 'Ngày kết thúc (to_date) không được nhỏ hơn ngày bắt đầu (from_date).',
                'data' => null,
            ];
        }

        // 1. Tài khoản & Hồ sơ (giữ nguyên các key cũ để tương thích FE Sprint 1-2)
        $totalAccounts = TaiKhoan::count();
        $activeAccounts = TaiKhoan::where('trangThai', true)->count();

        $accountsStats = [
            'total' => $totalAccounts,
            'customers' => TaiKhoan::where('vaiTro', 'khach_hang')->count(),
            'staff' => TaiKhoan::where('vaiTro', 'nhan_vien')->count(),
            'admins' => TaiKhoan::where('vaiTro', 'admin')->count(),
            'active' => $activeAccounts,
            'locked' => $totalAccounts - $activeAccounts,
        ];

        $profilesStats = [
            'total' => HoSoXacThuc::count(),
            'pending' => HoSoXacThuc::where('trangThai', 'cho_duyet')->count(),
            'approved' => HoSoXacThuc::where('trangThai', 'da_duyet')->count(),
            'rejected' => HoSoXacThuc::where('trangThai', 'tu_choi')->count(),
        ];

        // 2. Tình trạng đội xe (3 trạng thái chuẩn: san_sang, dang_thue, bao_tri)
        $vehiclesStats = [
            'total' => Xe::count(),
            'available' => Xe::where('tinhTrang', 'san_sang')->count(),
            'rented' => Xe::where('tinhTrang', 'dang_thue')->count(),
            'maintenance' => Xe::where('tinhTrang', 'bao_tri')->count(),
        ];

        // 3. Thống kê đơn thuê (có lọc khoảng thời gian nếu truyền from_date / to_date)
        $bookingQuery = Booking::query();
        if ($fromDate) {
            $bookingQuery->where('created_at', '>=', $fromDate);
        }
        if ($toDate) {
            $bookingQuery->where('created_at', '<=', $toDate);
        }

        $statusCounts = (clone $bookingQuery)
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $totalBookings = (int) $statusCounts->sum();
        $completedCount = (int) ($statusCounts['COMPLETED'] ?? 0);
        $cancelledCount = (int) ($statusCounts['CANCELLED'] ?? 0);

        $bookingsStats = ['total' => $totalBookings];
        foreach (self::ALL_BOOKING_STATUSES as $st) {
            $bookingsStats[$st] = (int) ($statusCounts[$st] ?? 0);
        }
        $bookingsStats['completion_rate'] = $totalBookings > 0 ? round(($completedCount / $totalBookings) * 100, 1) : 0.0;
        $bookingsStats['cancellation_rate'] = $totalBookings > 0 ? round(($cancelledCount / $totalBookings) * 100, 1) : 0.0;

        // 4. Báo cáo doanh thu (tiền thuê đơn + tiền phụ phí đã thu)
        $bookingRevenue = (float) (clone $bookingQuery)
            ->whereIn('status', self::REVENUE_BOOKING_STATUSES)
            ->sum('total_amount');

        $surchargePaidQuery = PhuPhi::where('trang_thai_thanh_toan', 'da_thanh_toan');
        if ($fromDate) {
            $surchargePaidQuery->where(function ($q) use ($fromDate) {
                $q->where('thoi_gian_thanh_toan', '>=', $fromDate)
                    ->orWhere(function ($q2) use ($fromDate) {
                        $q2->whereNull('thoi_gian_thanh_toan')->where('created_at', '>=', $fromDate);
                    });
            });
        }
        if ($toDate) {
            $surchargePaidQuery->where(function ($q) use ($toDate) {
                $q->where('thoi_gian_thanh_toan', '<=', $toDate)
                    ->orWhere(function ($q2) use ($toDate) {
                        $q2->whereNull('thoi_gian_thanh_toan')->where('created_at', '<=', $toDate);
                    });
            });
        }
        $surchargeRevenue = (float) $surchargePaidQuery->sum('so_tien');
        $unpaidSurcharges = (float) PhuPhi::where('trang_thai_thanh_toan', 'chua_thanh_toan')->sum('so_tien');

        $monthlyChart = $this->buildMonthlyRevenueChart($year);

        $revenueStats = [
            'booking_revenue' => $bookingRevenue,
            'surcharge_revenue' => $surchargeRevenue,
            'total_revenue' => $bookingRevenue + $surchargeRevenue,
            'unpaid_surcharges' => $unpaidSurcharges,
            'year' => $year,
            'monthly_chart' => $monthlyChart,
        ];

        // 5. Top 5 xe được thuê & có doanh thu cao nhất
        $topVehicles = $this->buildTopVehicles($fromDate, $toDate);

        // 6. Tổng quan đánh giá dịch vụ
        $totalReviews = DanhGia::count();
        $visibleReviews = DanhGia::where('trang_thai_hien_thi', true)->count();
        $repliedReviews = DanhGia::whereNotNull('phan_hoi')->where('phan_hoi', '!=', '')->count();

        $reviewsStats = [
            'total' => $totalReviews,
            'visible' => $visibleReviews,
            'replied' => $repliedReviews,
            'unreplied' => $totalReviews - $repliedReviews,
            'average_rating' => $totalReviews > 0 ? round((float) DanhGia::avg('so_sao'), 1) : 0.0,
            'reply_rate' => $totalReviews > 0 ? round(($repliedReviews / $totalReviews) * 100, 1) : 0.0,
        ];

        return [
            'status' => true,
            'code' => 200,
            'message' => 'Lấy báo cáo thống kê hệ thống thành công.',
            'data' => [
                'filters' => [
                    'year' => $year,
                    'from_date' => $fromDate?->toDateString(),
                    'to_date' => $toDate?->toDateString(),
                ],
                'accounts' => $accountsStats,
                'profiles' => $profilesStats,
                'vehicles' => $vehiclesStats,
                'bookings' => $bookingsStats,
                'revenue' => $revenueStats,
                'top_vehicles' => $topVehicles,
                'reviews' => $reviewsStats,
            ],
        ];
    }

    /**
     * Tổng hợp doanh thu 12 tháng bằng Carbon (tương thích 100% cả MySQL và SQLite).
     */
    private function buildMonthlyRevenueChart(int $year): array
    {
        $yearStart = Carbon::create($year, 1, 1, 0, 0, 0);
        $yearEnd = Carbon::create($year, 12, 31, 23, 59, 59);

        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[$m] = [
                'month' => $m,
                'label' => 'T' . $m,
                'booking_revenue' => 0.0,
                'surcharge_revenue' => 0.0,
                'total_revenue' => 0.0,
                'booking_count' => 0,
            ];
        }

        $bookings = Booking::whereIn('status', self::REVENUE_BOOKING_STATUSES)
            ->whereBetween('created_at', [$yearStart, $yearEnd])
            ->select('total_amount', 'created_at')
            ->get();

        foreach ($bookings as $booking) {
            if (! $booking->created_at) {
                continue;
            }
            $m = (int) $booking->created_at->month;
            $months[$m]['booking_revenue'] += (float) $booking->total_amount;
            $months[$m]['booking_count']++;
        }

        $surcharges = PhuPhi::where('trang_thai_thanh_toan', 'da_thanh_toan')
            ->select('so_tien', 'thoi_gian_thanh_toan', 'created_at')
            ->get();

        foreach ($surcharges as $surcharge) {
            $dt = $surcharge->thoi_gian_thanh_toan ?? $surcharge->created_at;
            if (! $dt || (int) $dt->year !== $year) {
                continue;
            }
            $m = (int) $dt->month;
            $months[$m]['surcharge_revenue'] += (float) $surcharge->so_tien;
        }

        foreach ($months as $m => $entry) {
            $months[$m]['total_revenue'] = $entry['booking_revenue'] + $entry['surcharge_revenue'];
        }

        return array_values($months);
    }

    private function buildTopVehicles(?Carbon $fromDate, ?Carbon $toDate): array
    {
        $query = Booking::join('xes', 'bookings.car_id', '=', 'xes.maXe')
            ->whereIn('bookings.status', self::REVENUE_BOOKING_STATUSES)
            ->select(
                'xes.maXe',
                'xes.tenXe',
                'xes.bienSo',
                'xes.loaiXe',
                'xes.tinhTrang',
                'xes.hinhAnh',
                DB::raw('COUNT(bookings.id) as rental_count'),
                DB::raw('SUM(bookings.total_amount) as booking_revenue')
            )
            ->groupBy('xes.maXe', 'xes.tenXe', 'xes.bienSo', 'xes.loaiXe', 'xes.tinhTrang', 'xes.hinhAnh')
            ->orderByDesc('booking_revenue')
            ->orderByDesc('rental_count')
            ->limit(5);

        if ($fromDate) {
            $query->where('bookings.created_at', '>=', $fromDate);
        }
        if ($toDate) {
            $query->where('bookings.created_at', '<=', $toDate);
        }

        $rows = $query->get();
        $carIds = $rows->pluck('maXe')->all();

        $ratingMap = DanhGia::whereIn('car_id', $carIds)
            ->where('trang_thai_hien_thi', true)
            ->select('car_id', DB::raw('COUNT(*) as review_count'), DB::raw('AVG(so_sao) as avg_rating'))
            ->groupBy('car_id')
            ->get()
            ->keyBy('car_id');

        return $rows->map(function ($row) use ($ratingMap) {
            $rating = $ratingMap->get($row->maXe);

            return [
                'maXe' => 'MX' . str_pad((string) $row->maXe, 3, '0', STR_PAD_LEFT),
                'tenXe' => $row->tenXe,
                'bienSo' => $row->bienSo,
                'loaiXe' => $row->loaiXe,
                'tinhTrang' => $row->tinhTrang,
                'hinhAnh' => $row->hinhAnh,
                'rental_count' => (int) $row->rental_count,
                'booking_revenue' => (float) $row->booking_revenue,
                'review_count' => (int) ($rating->review_count ?? 0),
                'average_rating' => $rating ? round((float) $rating->avg_rating, 1) : 0.0,
            ];
        })->values()->all();
    }
}
