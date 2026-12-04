<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\PaymentTransaction;
use App\Models\PhuPhi;
use App\Models\TaiKhoan;
use App\Models\Xe;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Sprint3Wave1Test extends TestCase
{
    use DatabaseTransactions;

    private TaiKhoan $staff;

    private TaiKhoan $customer;

    private TaiKhoan $otherCustomer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->staff = TaiKhoan::where('tenDangNhap', 'nhanvien01')->firstOrFail();
        $this->customer = TaiKhoan::where('tenDangNhap', 'khach01')->firstOrFail();
        $this->otherCustomer = TaiKhoan::where('tenDangNhap', 'khach02')->firstOrFail();
    }

    public function test_pb20_staff_vehicle_crud_and_safety_constraints(): void
    {
        // Khách hàng bị chặn 403
        Sanctum::actingAs($this->customer);
        $this->getJson('/api/staff/vehicles')->assertStatus(403);

        // Nhân viên thêm xe mới
        Sanctum::actingAs($this->staff);
        $createRes = $this->postJson('/api/staff/vehicles', [
            'tenXe' => 'Honda SH Mode 2025',
            'hangXe' => 'Honda',
            'bienSo' => '59-T9 999.99',
            'mauSac' => 'Xám xi măng',
            'namSanXuat' => 2025,
            'giaThue' => 220000,
            'loaiXe' => 'Xe tay ga',
            'tinhTrang' => 'san_sang',
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.bienSo', '59-T9 999.99')
            ->assertJsonPath('data.tinhTrang', 'san_sang');

        $maXe = $createRes->json('data.maXe');
        $rawId = $createRes->json('data.ma_xe_so');

        // Trùng biển số -> 422
        $this->postJson('/api/staff/vehicles', [
            'tenXe' => 'Trùng biển số',
            'hangXe' => 'Honda',
            'bienSo' => '59-T9 999.99',
            'mauSac' => 'Đen',
            'namSanXuat' => 2025,
            'giaThue' => 150000,
            'loaiXe' => 'Xe tay ga',
        ])->assertStatus(422)->assertJsonPath('status', false);

        // Cập nhật thông tin xe
        $this->putJson("/api/staff/vehicles/{$maXe}", [
            'giaThue' => 250000,
            'mauSac' => 'Đỏ đô',
        ])->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.giaThue', 250000);

        // Không được đặt tay sang dang_thue -> 422
        $this->patchJson("/api/staff/vehicles/{$maXe}/status", [
            'tinhTrang' => 'dang_thue',
        ])->assertStatus(422);

        // Đổi sang bao_tri khi không có đơn active -> 200
        $this->patchJson("/api/staff/vehicles/{$maXe}/status", [
            'tinhTrang' => 'bao_tri',
        ])->assertStatus(200)->assertJsonPath('data.tinhTrang', 'bao_tri');

        // Đổi lại san_sang
        $this->patchJson("/api/staff/vehicles/{$maXe}/status", [
            'tinhTrang' => 'san_sang',
        ])->assertStatus(200)->assertJsonPath('data.tinhTrang', 'san_sang');

        // Gắn 1 đơn đang thuê -> chặn đổi bao_tri (409) và chặn xóa (409)
        $booking = Booking::create([
            'user_id' => $this->customer->maTaiKhoan,
            'car_id' => $rawId,
            'start_date' => now(),
            'end_date' => now()->addDays(2),
            'options' => [],
            'total_amount' => 500000,
            'status' => 'PAID',
            'transfer_code' => 'THUEXETEST_PB20_' . uniqid(),
            'expires_at' => now()->addMinutes(5),
        ]);

        $this->patchJson("/api/staff/vehicles/{$maXe}/status", [
            'tinhTrang' => 'bao_tri',
        ])->assertStatus(409)->assertJsonPath('status', false);

        $this->deleteJson("/api/staff/vehicles/{$maXe}")
            ->assertStatus(409)
            ->assertJsonPath('status', false);

        // Xóa đơn giả rồi xóa xe chưa từng có đơn -> 200
        $booking->delete();
        $this->deleteJson("/api/staff/vehicles/{$maXe}")
            ->assertStatus(200)
            ->assertJsonPath('status', true);
    }

    public function test_pb14_pb15_pb16_pb17_full_lifecycle_two_way_and_cash_surcharge(): void
    {
        $xe = Xe::where('tinhTrang', 'san_sang')->firstOrFail();

        $booking = Booking::create([
            'user_id' => $this->customer->maTaiKhoan,
            'car_id' => $xe->maXe,
            'start_date' => now()->subDays(2),
            'end_date' => now()->subHours(2), // Đã quá hạn 2 giờ để test tính giờ trễ khi trả
            'options' => [],
            'total_amount' => 240000,
            'status' => 'PAID',
            'transfer_code' => 'THUEXETEST_FLOW1_' . uniqid(),
            'expires_at' => now()->subDays(2)->addMinutes(5),
        ]);

        // Để test PB14, tạm đặt end_date trong tương lai khi nhận xe
        $booking->update(['end_date' => now()->addDay()]);

        // 1. Khách chưa thể xác nhận nhận xe khi nhân viên chưa lập biên bản -> 409
        Sanctum::actingAs($this->customer);
        $this->postJson("/api/bookings/{$booking->id}/confirm-pickup")
            ->assertStatus(409)
            ->assertJsonPath('status', false);

        // 2. PB14: Nhân viên lập biên bản bàn giao (chế độ 2 chiều)
        Sanctum::actingAs($this->staff);
        $this->postJson("/api/staff/bookings/{$booking->id}/handover", [
            'so_km_nhan' => 10000,
            'muc_xang_nhan' => '100%',
            'phu_kien_giao' => ['2 mũ bảo hiểm', 'Giấy đăng ký xe photo'],
            'tinh_trang_nhan' => 'Xe tốt, không trầy xước.',
            'xac_nhan_tai_quay' => false,
        ])->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.booking.status', 'CONFIRMED')
            ->assertJsonPath('data.handover.giao_xe.nv_xac_nhan_giao', true)
            ->assertJsonPath('data.handover.giao_xe.kh_xac_nhan_nhan', false);

        // Khách khác không được xác nhận nhận xe -> 403
        Sanctum::actingAs($this->otherCustomer);
        $this->postJson("/api/bookings/{$booking->id}/confirm-pickup")->assertStatus(403);

        // 3. PB14: Chủ đơn xác nhận nhận xe -> chuyển sang IN_PROGRESS
        Sanctum::actingAs($this->customer);
        $this->postJson("/api/bookings/{$booking->id}/confirm-pickup")
            ->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.booking.status', 'IN_PROGRESS')
            ->assertJsonPath('data.handover.giao_xe.kh_xac_nhan_nhan', true);

        // 4. PB15: Khách bấm yêu cầu trả xe (lùi end_date 2 tiếng để test trễ giờ)
        $booking->update(['end_date' => now()->subHours(2)]);
        $this->postJson("/api/bookings/{$booking->id}/request-return", [
            'ghi_chu' => 'Mình đang mang xe ra cửa hàng.',
        ])->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.handover.tra_xe.kh_yeu_cau_tra', true);

        // 5. PB16: Nhân viên kiểm tra xe (km trả < km nhận -> 422)
        Sanctum::actingAs($this->staff);
        $this->postJson("/api/staff/bookings/{$booking->id}/inspect-return", [
            'so_km_tra' => 9999,
            'muc_xang_tra' => '50%',
            'phu_kien_tra_du' => true,
            'ket_luan_kiem_tra' => 'phat_sinh_phu_phi',
        ])->assertStatus(422);

        // Kiểm tra xe hợp lệ: thiếu xăng + hư hỏng cần bảo trì -> gợi ý phụ phí, chưa COMPLETED
        $inspectRes = $this->postJson("/api/staff/bookings/{$booking->id}/inspect-return", [
            'so_km_tra' => 10150,
            'muc_xang_tra' => '50%',
            'phu_kien_tra_du' => true,
            'tinh_trang_tra' => 'Trầy yếm trái, thiếu 2 vạch xăng.',
            'ket_luan_kiem_tra' => 'hu_hong_can_bao_tri',
        ]);

        $inspectRes->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.completed', false)
            ->assertJsonPath('data.handover.tra_xe.so_km_da_di', 150)
            ->assertJsonPath('data.handover.tra_xe.so_gio_tre', 2);

        $this->assertNotEmpty($inspectRes->json('data.goi_y_phu_phi'));

        // 6. PB17: Nhân viên thêm 2 khoản phụ phí & hủy 1 khoản nhập nhầm
        $add1 = $this->postJson("/api/staff/bookings/{$booking->id}/surcharges", [
            'loai_phu_phi' => 'thieu_xang',
            'so_tien' => 50000,
            'ghi_chu' => 'Thiếu 2 mức xăng',
        ])->assertStatus(201)->assertJsonPath('data.chua_thanh_toan', 50000);

        $add2 = $this->postJson("/api/staff/bookings/{$booking->id}/surcharges", [
            'loai_phu_phi' => 'hu_hong',
            'ten_phu_phi' => 'Thay ốp yếm trái',
            'so_tien' => 200000,
        ])->assertStatus(201)->assertJsonPath('data.chua_thanh_toan', 250000);

        $firstSurchargeId = $add1->json('data.items.0.id');
        $this->deleteJson("/api/staff/surcharges/{$firstSurchargeId}")
            ->assertStatus(200)
            ->assertJsonPath('data.chua_thanh_toan', 200000);

        // Chưa thu phụ phí -> không được finalize (409)
        $this->postJson("/api/staff/bookings/{$booking->id}/finalize-return")
            ->assertStatus(409);

        // Xác nhận thu tiền mặt -> tự động COMPLETED & chuyển xe sang bao_tri (do kết luận hư hỏng)
        $this->postJson("/api/staff/bookings/{$booking->id}/surcharges/confirm-cash")
            ->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.completed', true)
            ->assertJsonPath('data.booking_status', 'COMPLETED')
            ->assertJsonPath('data.chua_thanh_toan', 0);

        $this->assertSame('bao_tri', $xe->fresh()->tinhTrang);
    }

    public function test_pb14_counter_handover_and_pb17_sepay_verify_payment(): void
    {
        $xe = Xe::where('tinhTrang', 'san_sang')->firstOrFail();

        $booking = Booking::create([
            'user_id' => $this->customer->maTaiKhoan,
            'car_id' => $xe->maXe,
            'start_date' => now()->subHours(5),
            'end_date' => now()->addDay(),
            'options' => [],
            'total_amount' => 120000,
            'status' => 'PAID',
            'transfer_code' => 'THUEXETEST_QR_' . uniqid(),
            'expires_at' => now()->subHours(4),
        ]);

        // Bàn giao nhanh tại quầy -> IN_PROGRESS ngay lập tức
        Sanctum::actingAs($this->staff);
        $this->postJson("/api/staff/bookings/{$booking->id}/handover", [
            'so_km_nhan' => 5000,
            'muc_xang_nhan' => '100%',
            'xac_nhan_tai_quay' => true,
        ])->assertStatus(200)
            ->assertJsonPath('data.booking.status', 'IN_PROGRESS')
            ->assertJsonPath('data.handover.giao_xe.kh_xac_nhan_nhan', true);

        // Kiểm tra xe phát sinh phụ phí (không hư hỏng)
        $this->postJson("/api/staff/bookings/{$booking->id}/inspect-return", [
            'so_km_tra' => 5080,
            'muc_xang_tra' => '75%',
            'phu_kien_tra_du' => true,
            'ket_luan_kiem_tra' => 'phat_sinh_phu_phi',
        ])->assertStatus(200)->assertJsonPath('data.completed', false);

        $this->postJson("/api/staff/bookings/{$booking->id}/surcharges", [
            'loai_phu_phi' => 'thieu_xang',
            'so_tien' => 25000,
        ])->assertStatus(201);

        // Mock SePay: chưa có giao dịch -> status: false, paid: false
        Http::fake([
            'https://my.sepay.vn/userapi/transactions/list*' => Http::sequence()
                ->push(['transactions' => []], 200)
                ->push([
                    'transactions' => [
                        [
                            'id' => 'MOCK_SURCHARGE_LOW_' . $booking->id,
                            'amount_in' => 10000,
                            'transaction_content' => 'Chuyen khoan PHUPHI' . $booking->id,
                            'account_number' => config('services.sepay.account_number', '6352083860228'),
                        ],
                    ],
                ], 200)
                ->push([
                    'transactions' => [
                        [
                            'id' => 'MOCK_SURCHARGE_OK_' . $booking->id,
                            'amount_in' => 25000,
                            'transaction_content' => 'Chuyen khoan PHUPHI' . $booking->id,
                            'account_number' => config('services.sepay.account_number', '6352083860228'),
                        ],
                    ],
                ], 200),
        ]);

        Sanctum::actingAs($this->customer);

        // Lần 1: Chưa thấy giao dịch
        $this->postJson("/api/bookings/{$booking->id}/surcharges/verify-payment")
            ->assertStatus(200)
            ->assertJsonPath('status', false)
            ->assertJsonPath('data.paid', false);

        // Lần 2: Chuyển thiếu tiền -> 422
        $this->postJson("/api/bookings/{$booking->id}/surcharges/verify-payment")
            ->assertStatus(422)
            ->assertJsonPath('status', false);

        // Lần 3: Chuyển đủ -> SUCCESS, đơn COMPLETED, xe về san_sang, ghi PaymentTransaction
        $this->postJson("/api/bookings/{$booking->id}/surcharges/verify-payment")
            ->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.paid', true)
            ->assertJsonPath('data.completed', true)
            ->assertJsonPath('data.booking_status', 'COMPLETED');

        $this->assertSame('san_sang', $xe->fresh()->tinhTrang);
        $this->assertTrue(
            PaymentTransaction::where('bank_trans_id', 'SEPAY_MOCK_SURCHARGE_OK_' . $booking->id)->exists()
        );
        $this->assertSame(
            'chuyen_khoan_qr',
            PhuPhi::where('booking_id', $booking->id)->first()->phuong_thuc_thanh_toan
        );
    }

    public function test_pb16_normal_return_completes_booking_immediately(): void
    {
        $xe = Xe::where('tinhTrang', 'san_sang')->firstOrFail();

        $booking = Booking::create([
            'user_id' => $this->customer->maTaiKhoan,
            'car_id' => $xe->maXe,
            'start_date' => now()->subDay(),
            'end_date' => now()->addHour(),
            'options' => [],
            'total_amount' => 120000,
            'status' => 'IN_PROGRESS',
            'transfer_code' => 'THUEXETEST_NORM_' . uniqid(),
            'expires_at' => now()->subDay()->addMinutes(5),
        ]);
        $xe->update(['tinhTrang' => 'dang_thue']);

        Sanctum::actingAs($this->staff);
        $this->postJson("/api/staff/bookings/{$booking->id}/inspect-return", [
            'so_km_tra' => 1000,
            'muc_xang_tra' => '100%',
            'phu_kien_tra_du' => true,
            'tinh_trang_tra' => 'Xe sạch đẹp, đầy đủ phụ kiện.',
            'ket_luan_kiem_tra' => 'binh_thuong',
        ])->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.completed', true)
            ->assertJsonPath('data.booking.status', 'COMPLETED');

        $this->assertSame('san_sang', $xe->fresh()->tinhTrang);
    }
}
