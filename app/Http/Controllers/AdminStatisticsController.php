<?php

namespace App\Http\Controllers;

use App\Services\AdminStatisticsService;
use Illuminate\Http\Request;

/**
 * PB23 - Thống kê doanh thu, số lượng đơn thuê và tình trạng xe (Admin) - Phụ trách: Kiều Văn Quốc.
 */
class AdminStatisticsController extends Controller
{
    public function __construct(private AdminStatisticsService $service)
    {
    }

    public function index(Request $request)
    {
        return $this->respond($this->service->getStatistics(
            $request->only(['year', 'from_date', 'to_date'])
        ));
    }
}
