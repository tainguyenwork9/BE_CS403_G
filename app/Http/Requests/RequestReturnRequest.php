<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PB15 - Khách hàng gửi yêu cầu trả xe.
 */
class RequestReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ghi_chu' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
