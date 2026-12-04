<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStaffRequest;
use App\Http\Requests\UpdateAccountStatusRequest;
use App\Http\Requests\UpdateStaffRequest;
use App\Http\Requests\UpdateStaffRoleRequest;
use App\Services\AdminStaffService;
use Illuminate\Http\Request;

/**
 * PB22 - Quản lý nhân viên vận hành & phân quyền (Admin) - Phụ trách: Trần Công Lâm.
 */
class AdminStaffController extends Controller
{
    public function __construct(private AdminStaffService $service)
    {
    }

    public function index(Request $request)
    {
        return $this->respond($this->service->list(
            $request->only(['search', 'vaiTro', 'trangThai', 'per_page'])
        ));
    }

    public function show(int $id)
    {
        return $this->respond($this->service->detail($id));
    }

    public function store(StoreStaffRequest $request)
    {
        return $this->respond($this->service->create($request->validated()));
    }

    public function update(UpdateStaffRequest $request, int $id)
    {
        return $this->respond($this->service->update($id, $request->validated()));
    }

    public function updateStatus(UpdateAccountStatusRequest $request, int $id)
    {
        return $this->respond($this->service->updateStatus($request->user(), $id, (bool) $request->validated('trangThai')));
    }

    public function updateRole(UpdateStaffRoleRequest $request, int $id)
    {
        return $this->respond($this->service->updateRole($request->user(), $id, $request->validated('vaiTro')));
    }
}
