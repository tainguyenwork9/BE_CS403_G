<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PB19 - Nhân viên vận hành ẩn/hiện đánh giá trên trang công khai.
 */
class UpdateReviewVisibilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('trang_thai_hien_thi') && ! is_bool($this->input('trang_thai_hien_thi'))) {
            $parsed = filter_var($this->input('trang_thai_hien_thi'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed !== null) {
                $this->merge(['trang_thai_hien_thi' => $parsed]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'trang_thai_hien_thi' => ['required', 'boolean'],
        ];
    }
}
