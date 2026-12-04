<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DanhGia extends Model
{
    protected $table = 'danh_gias';

    protected $primaryKey = 'id';

    public $timestamps = true;

    protected $fillable = [
        'booking_id',
        'user_id',
        'car_id',
        'so_sao',
        'noi_dung',
        'phan_hoi',
        'nhan_vien_phan_hoi_id',
        'ngay_phan_hoi',
        'trang_thai_hien_thi',
    ];

    protected $casts = [
        'so_sao' => 'integer',
        'trang_thai_hien_thi' => 'boolean',
        'ngay_phan_hoi' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id', 'id');
    }

    public function taiKhoan(): BelongsTo
    {
        return $this->belongsTo(TaiKhoan::class, 'user_id', 'maTaiKhoan');
    }

    public function xe(): BelongsTo
    {
        return $this->belongsTo(Xe::class, 'car_id', 'maXe');
    }
}
