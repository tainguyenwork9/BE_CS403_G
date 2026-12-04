<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PB18 - Khách hàng gửi đánh giá dịch vụ sau khi hoàn thành đơn thuê.
 */
class StoreReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'so_sao' => ['required', 'integer', 'between:1,5'],
            'noi_dung' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'so_sao.required' => 'Vui lòng chọn số sao đánh giá (từ 1 đến 5).',
            'so_sao.between' => 'Số sao đánh giá phải nằm trong khoảng từ 1 đến 5.',
        ];
    }
}
