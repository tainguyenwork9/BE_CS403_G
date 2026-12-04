<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Xe extends Model
{
    protected $table = 'xes';

    protected $primaryKey = 'maXe';

    public $timestamps = true;

    protected $fillable = [
        'tenXe',
        'hangXe',
        'bienSo',
        'mauSac',
        'namSanXuat',
        'giaThue',
        'loaiXe',
        'tinhTrang',
        'hinhAnh',
    ];

    protected $casts = [
        'namSanXuat' => 'integer',
        'giaThue' => 'double',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'car_id', 'maXe');
    }

    public function danhGias(): HasMany
    {
        return $this->hasMany(DanhGia::class, 'car_id', 'maXe');
    }
}
