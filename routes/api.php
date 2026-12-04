<?php

use App\Http\Controllers\AdminCustomerController;
use App\Http\Controllers\AdminProfileController;
use App\Http\Controllers\AdminStaffController;
use App\Http\Controllers\AdminStatisticsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\HandoverController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\StaffBookingController;
use App\Http\Controllers\StaffVehicleController;
use App\Http\Controllers\SurchargeController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\VehicleReturnController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::get('/vehicles', [VehicleController::class, 'index']);
Route::get('/vehicles/{maXe}', [VehicleController::class, 'show']);
Route::get('/vehicles/{maXe}/reviews', [ReviewController::class, 'byVehicle']);

// Endpoint kiểm tra trạng thái đơn, xác thực giao dịch SePay và Webhook VietQR
Route::get('/bookings/{id}/status', [BookingController::class, 'status']);
Route::post('/bookings/{id}/verify-payment', [PaymentController::class, 'verifyPayment']);
Route::post('/payments/webhook', [PaymentController::class, 'webhook']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/change-password', [ProfileController::class, 'changePassword']);

    Route::get('/profile', [ProfileController::class, 'getProfile']);
    Route::put('/profile', [ProfileController::class, 'updateProfile']);
    Route::post('/profile/upload-docs', [ProfileController::class, 'uploadDocs']);

    // Endpoint quản lý & tạo đơn đặt xe cho khách hàng đã xác thực (PB08, PB10, PB12, PB13)
    Route::get('/bookings', [BookingController::class, 'index']);
    Route::post('/bookings', [BookingController::class, 'store']);
    Route::post('/bookings/{id}/cancel', [BookingController::class, 'cancel']);
    Route::get('/bookings/{id}/rebook-info', [BookingController::class, 'rebookInfo']);

    // Sprint 3 Đợt 1 — Nhận xe (PB14), Trả xe (PB15), Xem & Đối soát thanh toán phụ phí (PB17)
    Route::get('/bookings/{id}/handover', [HandoverController::class, 'show']);
    Route::post('/bookings/{id}/confirm-pickup', [HandoverController::class, 'confirmPickup']);
    Route::post('/bookings/{id}/request-return', [VehicleReturnController::class, 'requestReturn']);
    Route::get('/bookings/{id}/surcharges', [SurchargeController::class, 'index']);
    Route::post('/bookings/{id}/surcharges/verify-payment', [SurchargeController::class, 'verifyPayment']);

    // Sprint 3 Đợt 2 — PB18: Khách hàng đánh giá dịch vụ sau hoàn thành đơn (Đồng Sỹ Trọng)
    Route::post('/bookings/{id}/review', [ReviewController::class, 'store']);

    Route::middleware('role:nhan_vien,admin')->group(function () {
        Route::get('/admin/profiles', [AdminProfileController::class, 'getProfiles']);
        Route::get('/admin/profiles/pending', [AdminProfileController::class, 'getPendingProfiles']);
        Route::post('/admin/profiles/update-status', [AdminProfileController::class, 'updateStatus']);

        // Endpoint quản lý toàn bộ đơn đặt xe dành cho nhân viên vận hành (PB11)
        Route::get('/staff/bookings', [StaffBookingController::class, 'index']);
        Route::patch('/staff/bookings/{id}/status', [StaffBookingController::class, 'updateStatus']);

        // Sprint 3 Đợt 1 — PB20: Quản lý xe (Nguyễn Lê Minh Tuấn)
        Route::get('/staff/vehicles', [StaffVehicleController::class, 'index']);
        Route::get('/staff/vehicles/{maXe}', [StaffVehicleController::class, 'show']);
        Route::post('/staff/vehicles', [StaffVehicleController::class, 'store']);
        Route::match(['put', 'post'], '/staff/vehicles/{maXe}', [StaffVehicleController::class, 'update']);
        Route::patch('/staff/vehicles/{maXe}/status', [StaffVehicleController::class, 'updateStatus']);
        Route::delete('/staff/vehicles/{maXe}', [StaffVehicleController::class, 'destroy']);

        // Sprint 3 Đợt 1 — PB14: Nhân viên lập biên bản bàn giao xe (Nguyễn Văn Tài)
        Route::post('/staff/bookings/{id}/handover', [HandoverController::class, 'staffHandover']);

        // Sprint 3 Đợt 1 — PB15 & PB16: Quản lý trả xe & Kiểm tra xe (Nguyễn Đàm Minh Tài)
        Route::get('/staff/returns', [VehicleReturnController::class, 'index']);
        Route::post('/staff/bookings/{id}/inspect-return', [VehicleReturnController::class, 'inspect']);
        Route::post('/staff/bookings/{id}/finalize-return', [VehicleReturnController::class, 'finalize']);

        // Sprint 3 Đợt 1 — PB17: Xử lý phụ phí (Kiều Văn Quốc)
        Route::post('/staff/bookings/{id}/surcharges', [SurchargeController::class, 'store']);
        Route::delete('/staff/surcharges/{surchargeId}', [SurchargeController::class, 'destroy']);
        Route::post('/staff/bookings/{id}/surcharges/confirm-cash', [SurchargeController::class, 'confirmCash']);

        // Sprint 3 Đợt 2 — PB19: Quản lý & phản hồi đánh giá khách hàng (Đồng Sỹ Trọng)
        Route::get('/staff/reviews', [ReviewController::class, 'staffIndex']);
        Route::post('/staff/reviews/{id}/reply', [ReviewController::class, 'reply']);
        Route::patch('/staff/reviews/{id}/visibility', [ReviewController::class, 'updateVisibility']);
    });

    Route::middleware('role:admin')->group(function () {
        // Sprint 3 Đợt 2 — PB21: Quản lý người dùng / khách hàng (Nguyễn Văn Tài)
        Route::get('/admin/customers', [AdminCustomerController::class, 'index']);
        Route::get('/admin/customers/{id}', [AdminCustomerController::class, 'show']);
        Route::put('/admin/customers/{id}', [AdminCustomerController::class, 'update']);
        Route::patch('/admin/customers/{id}/status', [AdminCustomerController::class, 'updateStatus']);

        // Sprint 3 Đợt 2 — PB22: Quản lý & phân quyền nhân viên (Trần Công Lâm)
        Route::get('/admin/staff', [AdminStaffController::class, 'index']);
        Route::get('/admin/staff/{id}', [AdminStaffController::class, 'show']);
        Route::post('/admin/staff', [AdminStaffController::class, 'store']);
        Route::put('/admin/staff/{id}', [AdminStaffController::class, 'update']);
        Route::patch('/admin/staff/{id}/status', [AdminStaffController::class, 'updateStatus']);
        Route::patch('/admin/staff/{id}/role', [AdminStaffController::class, 'updateRole']);

        // Sprint 3 Đợt 2 — PB23: Thống kê doanh thu, đơn thuê & tình trạng xe (Kiều Văn Quốc)
        Route::get('/admin/statistics', [AdminStatisticsController::class, 'index']);
    });
});
