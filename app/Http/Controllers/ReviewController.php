<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReplyReviewRequest;
use App\Http\Requests\StoreReviewRequest;
use App\Http\Requests\UpdateReviewVisibilityRequest;
use App\Services\ReviewService;
use Illuminate\Http\Request;

/**
 * PB18 - Đánh giá dịch vụ & PB19 - Quản lý đánh giá - Phụ trách: Đồng Sỹ Trọng.
 */
class ReviewController extends Controller
{
    public function __construct(private ReviewService $service)
    {
    }

    public function byVehicle(string $maXe)
    {
        return $this->respond($this->service->listByVehicle($maXe));
    }

    public function store(StoreReviewRequest $request, int $id)
    {
        return $this->respond($this->service->create($request->user(), $id, $request->validated()));
    }

    public function staffIndex(Request $request)
    {
        return $this->respond($this->service->staffList(
            $request->only(['so_sao', 'replied', 'visible', 'search', 'per_page'])
        ));
    }

    public function reply(ReplyReviewRequest $request, int $id)
    {
        return $this->respond($this->service->reply($request->user(), $id, $request->validated('phan_hoi')));
    }

    public function updateVisibility(UpdateReviewVisibilityRequest $request, int $id)
    {
        return $this->respond($this->service->updateVisibility($id, (bool) $request->validated('trang_thai_hien_thi')));
    }
}
