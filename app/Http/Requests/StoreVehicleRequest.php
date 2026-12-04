<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PB20 - Thêm xe mới (Nhân viên vận hành).
 */
class StoreVehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tenXe' => ['required', 'string', 'max:255'],
            'hangXe' => ['required', 'string', 'max:255'],
            'bienSo' => ['required', 'string', 'max:255', 'unique:xes,bienSo'],
            'mauSac' => ['required', 'string', 'max:255'],
            'namSanXuat' => ['required', 'integer', 'between:1990,' . ((int) date('Y') + 1)],
            'giaThue' => ['required', 'numeric', 'min:1000'],
            'loaiXe' => ['required', 'string', 'max:255'],
            'tinhTrang' => ['sometimes', 'nullable', 'in:san_sang,bao_tri'],
            'hinhAnh' => ['sometimes', 'nullable', 'string', 'max:255'],
            'file_hinh_anh' => ['sometimes', 'nullable', 'image', 'max:4096'],
        ];
    }

    public function messages(): array
    {
        return [
            'bienSo.unique' => 'Biển số xe đã tồn tại trong hệ thống.',
            'tinhTrang.in' => 'Khi thêm xe, tình trạng chỉ được là san_sang hoặc bao_tri.',
        ];
    }

    public function attributes(): array
    {
        return [
            'tenXe' => 'tên xe',
            'hangXe' => 'hãng xe',
            'bienSo' => 'biển số',
            'mauSac' => 'màu sắc',
            'namSanXuat' => 'năm sản xuất',
            'giaThue' => 'giá thuê',
            'loaiXe' => 'loại xe',
            'file_hinh_anh' => 'ảnh xe',
        ];
    }
}
