<?php

namespace App\Http\Controllers;

use App\Http\Requests\InspectReturnRequest;
use App\Http\Requests\RequestReturnRequest;
use App\Services\VehicleReturnService;
use Illuminate\Http\Request;

/**
 * PB15 - Trả xe & PB16 - Kiểm tra xe - Phụ trách: Nguyễn Đàm Minh Tài.
 */
class VehicleReturnController extends Controller
{
    public function __construct(private VehicleReturnService $service)
    {
    }

    public function index(Request $request)
    {
        return $this->respond($this->service->listReturns($request->only(['filter'])));
    }

    public function requestReturn(RequestReturnRequest $request, int $id)
    {
        return $this->respond($this->service->requestReturn($request->user(), $id, $request->validated('ghi_chu')));
    }

    public function inspect(InspectReturnRequest $request, int $id)
    {
        return $this->respond($this->service->inspect(
            $request->user(),
            $id,
            $request->safe()->except('file_hinh_anh_tra'),
            $request->file('file_hinh_anh_tra'),
            $request->getSchemeAndHttpHost()
        ));
    }

    public function finalize(int $id)
    {
        return $this->respond($this->service->finalize($id));
    }
}
