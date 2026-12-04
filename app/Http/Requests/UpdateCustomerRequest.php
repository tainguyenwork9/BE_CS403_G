<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PB21 - Admin cập nhật thông tin hồ sơ khách hàng.
 */
class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'hoTen' => ['sometimes', 'required', 'string', 'max:255'],
            'ngaySinh' => ['sometimes', 'nullable', 'date'],
            'soDienThoai' => ['sometimes', 'nullable', 'string', 'max:20'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'diaChi' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'hoTen' => 'họ tên',
            'ngaySinh' => 'ngày sinh',
            'soDienThoai' => 'số điện thoại',
            'email' => 'email',
            'diaChi' => 'địa chỉ',
        ];
    }
}
