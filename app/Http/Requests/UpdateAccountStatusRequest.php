<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PB21 & PB22 - Admin khóa / mở khóa tài khoản (khách hàng hoặc nhân viên).
 */
class UpdateAccountStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('trangThai') && ! is_bool($this->input('trangThai'))) {
            $parsed = filter_var($this->input('trangThai'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed !== null) {
                $this->merge(['trangThai' => $parsed]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'trangThai' => ['required', 'boolean'],
        ];
    }
}
