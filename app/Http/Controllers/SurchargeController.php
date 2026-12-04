<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSurchargeRequest;
use App\Services\SurchargeService;
use Illuminate\Http\Request;

/**
 * PB17 - Xử lý phụ phí - Phụ trách: Kiều Văn Quốc.
 */
class SurchargeController extends Controller
{
    public function __construct(private SurchargeService $service)
    {
    }

    public function index(Request $request, int $id)
    {
        return $this->respond($this->service->list($request->user(), $id));
    }

    public function store(StoreSurchargeRequest $request, int $id)
    {
        return $this->respond($this->service->store($request->user(), $id, $request->validated()));
    }

    public function destroy(int $surchargeId)
    {
        return $this->respond($this->service->cancel($surchargeId));
    }

    public function confirmCash(int $id)
    {
        return $this->respond($this->service->confirmCash($id));
    }

    public function verifyPayment(Request $request, int $id)
    {
        return $this->respond($this->service->verifyPayment($request->user(), $id));
    }
}
