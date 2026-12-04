<?php

namespace App\Http\Controllers;

use App\Http\Requests\StaffHandoverRequest;
use App\Services\HandoverService;
use Illuminate\Http\Request;

/**
 * PB14 - Nhận xe (xác nhận bàn giao 2 chiều) - Phụ trách: Nguyễn Văn Tài.
 */
class HandoverController extends Controller
{
    public function __construct(private HandoverService $service)
    {
    }

    public function show(Request $request, int $id)
    {
        return $this->respond($this->service->show($request->user(), $id));
    }

    public function staffHandover(StaffHandoverRequest $request, int $id)
    {
        return $this->respond($this->service->staffHandover(
            $request->user(),
            $id,
            $request->safe()->except('file_hinh_anh_nhan'),
            $request->file('file_hinh_anh_nhan'),
            $request->getSchemeAndHttpHost()
        ));
    }

    public function confirmPickup(Request $request, int $id)
    {
        return $this->respond($this->service->customerConfirmPickup($request->user(), $id));
    }
}
