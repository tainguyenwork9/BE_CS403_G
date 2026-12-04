<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PB20 - Đổi nhanh trạng thái xe.
 * Trạng thái 'dang_thue' do hệ thống tự đồng bộ theo đơn thuê, nhân viên không được đặt tay.
 */
class UpdateVehicleStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tinhTrang' => ['required', 'in:san_sang,bao_tri'],
        ];
    }

    public function messages(): array
    {
        return [
            'tinhTrang.in' => 'Nhân viên chỉ được chuyển xe sang san_sang hoặc bao_tri (dang_thue do hệ thống tự cập nhật theo đơn thuê).',
        ];
    }
}
