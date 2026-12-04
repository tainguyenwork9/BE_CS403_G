<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreVehicleRequest;
use App\Http\Requests\UpdateVehicleRequest;
use App\Http\Requests\UpdateVehicleStatusRequest;
use App\Services\StaffVehicleService;
use Illuminate\Http\Request;

/**
 * PB20 - Quản lý xe (Nhân viên vận hành) - Phụ trách: Nguyễn Lê Minh Tuấn.
 */
class StaffVehicleController extends Controller
{
    public function __construct(private StaffVehicleService $service)
    {
    }

    public function index(Request $request)
    {
        return $this->respond($this->service->list($request->only(['search', 'loaiXe', 'tinhTrang'])));
    }

    public function show(string $maXe)
    {
        return $this->respond($this->service->detail($maXe));
    }

    public function store(StoreVehicleRequest $request)
    {
        return $this->respond($this->service->create(
            $request->safe()->except('file_hinh_anh'),
            $request->file('file_hinh_anh'),
            $request->getSchemeAndHttpHost()
        ));
    }

    public function update(UpdateVehicleRequest $request, string $maXe)
    {
        return $this->respond($this->service->update(
            $maXe,
            $request->safe()->except('file_hinh_anh'),
            $request->file('file_hinh_anh'),
            $request->getSchemeAndHttpHost()
        ));
    }

    public function updateStatus(UpdateVehicleStatusRequest $request, string $maXe)
    {
        return $this->respond($this->service->updateStatus($maXe, $request->validated('tinhTrang')));
    }

    public function destroy(string $maXe)
    {
        return $this->respond($this->service->delete($maXe));
    }
}
