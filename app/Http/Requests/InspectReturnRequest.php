<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PB16 - Nhân viên kiểm tra tình trạng xe khi khách trả xe.
 */
class InspectReturnRequest extends FormRequest
{
    public const KET_LUAN = ['binh_thuong', 'phat_sinh_phu_phi', 'hu_hong_can_bao_tri'];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('phu_kien_tra_du')) {
            $this->merge([
                'phu_kien_tra_du' => filter_var($this->input('phu_kien_tra_du'), FILTER_VALIDATE_BOOLEAN),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'so_km_tra' => ['required', 'integer', 'min:0'],
            'muc_xang_tra' => ['required', 'in:' . implode(',', StaffHandoverRequest::MUC_XANG)],
            'phu_kien_tra_du' => ['required', 'boolean'],
            'tinh_trang_tra' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'hinh_anh_tra' => ['sometimes', 'nullable', 'string', 'max:255'],
            'file_hinh_anh_tra' => ['sometimes', 'nullable', 'image', 'max:4096'],
            'ket_luan_kiem_tra' => ['required', 'in:' . implode(',', self::KET_LUAN)],
            'thoi_gian_tra_thuc_te' => ['sometimes', 'nullable', 'date'],
        ];
    }

    public function attributes(): array
    {
        return [
            'so_km_tra' => 'số km lúc trả',
            'muc_xang_tra' => 'mức xăng lúc trả',
            'phu_kien_tra_du' => 'tình trạng hoàn trả phụ kiện',
            'ket_luan_kiem_tra' => 'kết luận kiểm tra',
        ];
    }
}
