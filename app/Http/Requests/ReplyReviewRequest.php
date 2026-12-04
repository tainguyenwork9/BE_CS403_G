<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PB19 - Nhân viên vận hành gửi phản hồi cho đánh giá của khách hàng.
 */
class ReplyReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'phan_hoi' => ['required', 'string', 'min:2', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'phan_hoi.required' => 'Vui lòng nhập nội dung phản hồi đánh giá.',
        ];
    }
}
