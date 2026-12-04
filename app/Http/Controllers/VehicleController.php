<?php

namespace App\Http\Controllers;

use App\Models\DanhGia;
use App\Models\Xe;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VehicleController extends Controller
{
    public function index(Request $request)
    {
        $query = Xe::where(function ($q) {
            $q->where('tinhTrang', 'san_sang')->orWhere('tinhTrang', 'Sẵn sàng');
        });

        if (! empty($request->tenXe)) {
            $query->where('tenXe', 'like', '%' . $request->tenXe . '%');
        }

        if (! empty($request->loaiXe)) {
            $query->where('loaiXe', 'like', '%' . $request->loaiXe . '%');
        }

        if (! empty($request->hangXe)) {
            $query->where('hangXe', 'like', '%' . $request->hangXe . '%');
        }

        if ($request->giaThue_min !== null && $request->giaThue_min !== '') {
            $query->where('giaThue', '>=', (float) $request->giaThue_min);
        }

        if ($request->giaThue_max !== null && $request->giaThue_max !== '') {
            $query->where('giaThue', '<=', (float) $request->giaThue_max);
        }

        $vehicles = $query->orderBy('maXe', 'asc')->get();
        $ratingMap = DanhGia::whereIn('car_id', $vehicles->pluck('maXe')->all())
            ->where('trang_thai_hien_thi', true)
            ->select('car_id', DB::raw('COUNT(*) as review_count'), DB::raw('AVG(so_sao) as avg_rating'))
            ->groupBy('car_id')
            ->get()
            ->keyBy('car_id');

        $data = $vehicles->map(function ($vehicle) use ($ratingMap) {
            return $this->formatVehicle($vehicle, $ratingMap->get($vehicle->maXe));
        });

        return response()->json([
            'status' => 1,
            'data' => $data,
        ], 200);
    }

    public function show(Request $request, $maXe)
    {
        $normalized = preg_replace('/^MX0*/i', '', (string) $maXe, 1);
        $vehicle = Xe::where('maXe', (int) $normalized)->first();

        if (! $vehicle) {
            return response()->json([
                'status' => 0,
                'message' => 'Không tìm thấy xe.',
            ], 404);
        }

        $rating = DanhGia::where('car_id', $vehicle->maXe)
            ->where('trang_thai_hien_thi', true)
            ->select(DB::raw('COUNT(*) as review_count'), DB::raw('AVG(so_sao) as avg_rating'))
            ->first();

        return response()->json([
            'status' => 1,
            'data' => $this->formatVehicle($vehicle, $rating),
            'message' => 'Lấy thông tin chi tiết xe thành công.',
        ], 200);
    }

    private function formatVehicle(Xe $vehicle, $rating = null)
    {
        $payload = $vehicle->toArray();
        $payload['maXe'] = 'MX' . str_pad((string) $vehicle->maXe, 3, '0', STR_PAD_LEFT);
        $payload['tinhTrang'] = $payload['tinhTrang'] === 'san_sang' ? 'Sẵn sàng' : $payload['tinhTrang'];
        $payload['review_count'] = (int) ($rating->review_count ?? 0);
        $payload['average_rating'] = ($rating && (int) ($rating->review_count ?? 0) > 0)
            ? round((float) $rating->avg_rating, 1)
            : 0.0;

        return $payload;
    }
}
