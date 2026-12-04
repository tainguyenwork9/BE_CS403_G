<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PB20 - Cập nhật thông tin xe (Nhân viên vận hành).
 * Trạng thái xe được đổi qua endpoint riêng (UpdateVehicleStatusRequest).
 */
class UpdateVehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $maXe = (int) preg_replace('/^MX0*/i', '', (string) $this->route('maXe'), 1);

        return [
            'tenXe' => ['sometimes', 'required', 'string', 'max:255'],
            'hangXe' => ['sometimes', 'required', 'string', 'max:255'],
            'bienSo' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('xes', 'bienSo')->ignore($maXe, 'maXe')],
            'mauSac' => ['sometimes', 'required', 'string', 'max:255'],
            'namSanXuat' => ['sometimes', 'required', 'integer', 'between:1990,' . ((int) date('Y') + 1)],
            'giaThue' => ['sometimes', 'required', 'numeric', 'min:1000'],
            'loaiXe' => ['sometimes', 'required', 'string', 'max:255'],
            'hinhAnh' => ['sometimes', 'nullable', 'string', 'max:255'],
            'file_hinh_anh' => ['sometimes', 'nullable', 'image', 'max:4096'],
        ];
    }

    public function messages(): array
    {
        return [
            'bienSo.unique' => 'Biển số xe đã tồn tại trong hệ thống.',
        ];
    }
}
