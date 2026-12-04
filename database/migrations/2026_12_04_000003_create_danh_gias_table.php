<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sprint 3 - PB18 (Đánh giá dịch vụ) & PB19 (Quản lý đánh giá).
     * Cú pháp tương thích cả MySQL và SQLite.
     */
    public function up(): void
    {
        Schema::create('danh_gias', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('booking_id')->unique();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('car_id');
            $table->integer('so_sao');
            $table->text('noi_dung')->nullable();
            $table->text('phan_hoi')->nullable();
            $table->unsignedBigInteger('nhan_vien_phan_hoi_id')->nullable();
            $table->dateTime('ngay_phan_hoi')->nullable();
            $table->boolean('trang_thai_hien_thi')->default(true);
            $table->timestamps();

            $table->index('car_id');
            $table->index('user_id');
            $table->foreign('booking_id')->references('id')->on('bookings')->onDelete('cascade');
            $table->foreign('user_id')->references('maTaiKhoan')->on('tai_khoans')->onDelete('cascade');
            $table->foreign('car_id')->references('maXe')->on('xes')->onDelete('cascade');
            $table->foreign('nhan_vien_phan_hoi_id')->references('maTaiKhoan')->on('tai_khoans')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('danh_gias');
    }
};
