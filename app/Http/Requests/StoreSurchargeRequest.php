<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PB17 - Nhân viên ghi nhận khoản phụ phí phát sinh.
 */
class StoreSurchargeRequest extends FormRequest
{
    public const LOAI_PHU_PHI = ['qua_gio', 'thieu_xang', 'hu_hong', 've_sinh', 'vi_pham_hop_dong', 'khac'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'loai_phu_phi' => ['required', 'in:' . implode(',', self::LOAI_PHU_PHI)],
            'ten_phu_phi' => ['sometimes', 'nullable', 'string', 'max:255'],
            'so_tien' => ['required', 'numeric', 'min:1000'],
            'ghi_chu' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'loai_phu_phi' => 'loại phụ phí',
            'ten_phu_phi' => 'tên phụ phí',
            'so_tien' => 'số tiền',
        ];
    }
}
