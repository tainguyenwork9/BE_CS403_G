<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PB14 - Nhân viên lập biên bản bàn giao xe.
 */
class StaffHandoverRequest extends FormRequest
{
    public const MUC_XANG = ['100%', '75%', '50%', '25%', '0%'];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('xac_nhan_tai_quay')) {
            $this->merge([
                'xac_nhan_tai_quay' => filter_var($this->input('xac_nhan_tai_quay'), FILTER_VALIDATE_BOOLEAN),
            ]);
        }

        // Cho phép gửi phu_kien_giao dạng chuỗi JSON khi dùng multipart/form-data
        if (is_string($this->input('phu_kien_giao'))) {
            $decoded = json_decode($this->input('phu_kien_giao'), true);
            if (is_array($decoded)) {
                $this->merge(['phu_kien_giao' => $decoded]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'so_km_nhan' => ['required', 'integer', 'min:0'],
            'muc_xang_nhan' => ['required', 'in:' . implode(',', self::MUC_XANG)],
            'phu_kien_giao' => ['sometimes', 'nullable', 'array'],
            'phu_kien_giao.*' => ['string', 'max:255'],
            'tinh_trang_nhan' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'hinh_anh_nhan' => ['sometimes', 'nullable', 'string', 'max:255'],
            'file_hinh_anh_nhan' => ['sometimes', 'nullable', 'image', 'max:4096'],
            'xac_nhan_tai_quay' => ['sometimes', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'so_km_nhan' => 'số km lúc giao',
            'muc_xang_nhan' => 'mức xăng lúc giao',
            'phu_kien_giao' => 'phụ kiện bàn giao',
            'tinh_trang_nhan' => 'tình trạng xe lúc giao',
        ];
    }
}
