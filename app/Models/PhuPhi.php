<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PhuPhi extends Model
{
    protected $table = 'phu_phis';

    protected $primaryKey = 'id';

    public $timestamps = true;

    protected $fillable = [
        'booking_id',
        'nhan_vien_id',
        'loai_phu_phi',
        'ten_phu_phi',
        'so_tien',
        'ghi_chu',
        'phuong_thuc_thanh_toan',
        'ma_chuyen_khoan',
        'trang_thai_thanh_toan',
        'thoi_gian_thanh_toan',
    ];

    protected $casts = [
        'so_tien' => 'double',
        'thoi_gian_thanh_toan' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id', 'id');
    }
}
