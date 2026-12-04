<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sprint 3 - PB17 (Xử lý phụ phí).
     * Cú pháp tương thích cả MySQL và SQLite.
     */
    public function up(): void
    {
        Schema::create('phu_phis', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('booking_id');
            $table->unsignedBigInteger('nhan_vien_id')->nullable();
            $table->string('loai_phu_phi', 50);
            $table->string('ten_phu_phi');
            $table->double('so_tien');
            $table->text('ghi_chu')->nullable();
            $table->string('phuong_thuc_thanh_toan', 50)->nullable();
            $table->string('ma_chuyen_khoan', 100)->nullable();
            $table->string('trang_thai_thanh_toan', 50)->default('chua_thanh_toan');
            $table->dateTime('thoi_gian_thanh_toan')->nullable();
            $table->timestamps();

            $table->index('booking_id');
            $table->foreign('booking_id')->references('id')->on('bookings')->onDelete('cascade');
            $table->foreign('nhan_vien_id')->references('maTaiKhoan')->on('tai_khoans')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('phu_phis');
    }
};
