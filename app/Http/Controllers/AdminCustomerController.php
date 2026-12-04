<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAccountStatusRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Services\AdminCustomerService;
use Illuminate\Http\Request;

/**
 * PB21 - Quản lý người dùng (tài khoản khách hàng - Admin) - Phụ trách: Nguyễn Văn Tài.
 */
class AdminCustomerController extends Controller
{
    public function __construct(private AdminCustomerService $service)
    {
    }

    public function index(Request $request)
    {
        return $this->respond($this->service->list(
            $request->only(['search', 'trangThai', 'kyc_status', 'per_page'])
        ));
    }

    public function show(int $id)
    {
        return $this->respond($this->service->detail($id));
    }

    public function update(UpdateCustomerRequest $request, int $id)
    {
        return $this->respond($this->service->update($id, $request->validated()));
    }

    public function updateStatus(UpdateAccountStatusRequest $request, int $id)
    {
        return $this->respond($this->service->updateStatus($id, (bool) $request->validated('trangThai')));
    }
}
