<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BienBanGiaoNhan extends Model
{
    protected $table = 'bien_ban_giao_nhans';

    protected $primaryKey = 'id';

    public $timestamps = true;

    protected $fillable = [
        'booking_id',
        'nhan_vien_giao_id',
        'so_km_nhan',
        'muc_xang_nhan',
        'phu_kien_giao',
        'tinh_trang_nhan',
        'hinh_anh_nhan',
        'nv_xac_nhan_giao',
        'kh_xac_nhan_nhan',
        'thoi_gian_nhan_thuc_te',
        'kh_yeu_cau_tra',
        'thoi_gian_yeu_cau_tra',
        'nhan_vien_nhan_tra_id',
        'thoi_gian_tra_thuc_te',
        'so_gio_tre',
        'so_km_tra',
        'muc_xang_tra',
        'phu_kien_tra_du',
        'tinh_trang_tra',
        'hinh_anh_tra',
        'ket_luan_kiem_tra',
        'da_kiem_tra_tra_xe',
    ];

    protected $casts = [
        'so_km_nhan' => 'integer',
        'so_km_tra' => 'integer',
        'so_gio_tre' => 'integer',
        'phu_kien_giao' => 'array',
        'nv_xac_nhan_giao' => 'boolean',
        'kh_xac_nhan_nhan' => 'boolean',
        'kh_yeu_cau_tra' => 'boolean',
        'phu_kien_tra_du' => 'boolean',
        'da_kiem_tra_tra_xe' => 'boolean',
        'thoi_gian_nhan_thuc_te' => 'datetime',
        'thoi_gian_yeu_cau_tra' => 'datetime',
        'thoi_gian_tra_thuc_te' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id', 'id');
    }
}
