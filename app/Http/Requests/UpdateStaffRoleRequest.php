<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PB22 - Admin phân quyền vai trò tài khoản nhân viên (nhan_vien <-> admin).
 */
class UpdateStaffRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'vaiTro' => ['required', 'in:nhan_vien,admin'],
        ];
    }

    public function messages(): array
    {
        return [
            'vaiTro.in' => 'Vai trò phân quyền chỉ chấp nhận nhan_vien hoặc admin.',
        ];
    }
}
