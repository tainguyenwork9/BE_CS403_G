<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PB22 - Admin thêm mới tài khoản nhân viên vận hành / quản trị viên.
 */
class StoreStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tenDangNhap' => ['required', 'string', 'min:4', 'max:255', 'alpha_dash', 'unique:tai_khoans,tenDangNhap'],
            'matKhau' => ['required', 'string', 'min:6', 'max:255'],
            'vaiTro' => ['sometimes', 'nullable', 'in:nhan_vien,admin'],
            'hoTen' => ['required', 'string', 'max:255'],
            'ngaySinh' => ['sometimes', 'nullable', 'date'],
            'soDienThoai' => ['sometimes', 'nullable', 'string', 'max:20'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'diaChi' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'tenDangNhap.unique' => 'Tên đăng nhập đã tồn tại trong hệ thống.',
            'vaiTro.in' => 'Vai trò tài khoản nội bộ chỉ được là nhan_vien hoặc admin.',
        ];
    }
}
