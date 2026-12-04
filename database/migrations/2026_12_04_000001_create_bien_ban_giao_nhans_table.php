<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sprint 3 - PB14 (Nhận xe), PB15 (Trả xe), PB16 (Kiểm tra xe).
     * Cú pháp tương thích cả MySQL và SQLite.
     */
    public function up(): void
    {
        Schema::create('bien_ban_giao_nhans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('booking_id')->unique();

            // Bàn giao xe (PB14)
            $table->unsignedBigInteger('nhan_vien_giao_id')->nullable();
            $table->integer('so_km_nhan')->nullable();
            $table->string('muc_xang_nhan', 50)->nullable();
            $table->json('phu_kien_giao')->nullable();
            $table->text('tinh_trang_nhan')->nullable();
            $table->string('hinh_anh_nhan')->nullable();
            $table->boolean('nv_xac_nhan_giao')->default(false);
            $table->boolean('kh_xac_nhan_nhan')->default(false);
            $table->dateTime('thoi_gian_nhan_thuc_te')->nullable();

            // Trả xe (PB15)
            $table->boolean('kh_yeu_cau_tra')->default(false);
            $table->dateTime('thoi_gian_yeu_cau_tra')->nullable();

            // Kiểm tra xe khi trả (PB16)
            $table->unsignedBigInteger('nhan_vien_nhan_tra_id')->nullable();
            $table->dateTime('thoi_gian_tra_thuc_te')->nullable();
            $table->integer('so_gio_tre')->default(0);
            $table->integer('so_km_tra')->nullable();
            $table->string('muc_xang_tra', 50)->nullable();
            $table->boolean('phu_kien_tra_du')->default(true);
            $table->text('tinh_trang_tra')->nullable();
            $table->string('hinh_anh_tra')->nullable();
            $table->string('ket_luan_kiem_tra', 50)->nullable();
            $table->boolean('da_kiem_tra_tra_xe')->default(false);

            $table->timestamps();

            $table->foreign('booking_id')->references('id')->on('bookings')->onDelete('cascade');
            $table->foreign('nhan_vien_giao_id')->references('maTaiKhoan')->on('tai_khoans')->onDelete('set null');
            $table->foreign('nhan_vien_nhan_tra_id')->references('maTaiKhoan')->on('tai_khoans')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bien_ban_giao_nhans');
    }
};
