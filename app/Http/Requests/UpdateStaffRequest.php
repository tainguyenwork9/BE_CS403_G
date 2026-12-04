<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PB22 - Admin cập nhật thông tin / đặt lại mật khẩu tài khoản nhân viên.
 */
class UpdateStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'matKhau' => ['sometimes', 'nullable', 'string', 'min:6', 'max:255'],
            'hoTen' => ['sometimes', 'required', 'string', 'max:255'],
            'ngaySinh' => ['sometimes', 'nullable', 'date'],
            'soDienThoai' => ['sometimes', 'nullable', 'string', 'max:20'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'diaChi' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
