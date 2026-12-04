<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\PhuPhi;
use App\Models\TaiKhoan;
use App\Models\Xe;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Sprint3Wave2Test extends TestCase
{
    use DatabaseTransactions;

    private TaiKhoan $admin;

    private TaiKhoan $staff;

    private TaiKhoan $customer;

    private TaiKhoan $otherCustomer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = TaiKhoan::where('tenDangNhap', 'admin01')->firstOrFail();
        $this->staff = TaiKhoan::where('tenDangNhap', 'nhanvien01')->firstOrFail();
        $this->customer = TaiKhoan::where('tenDangNhap', 'khach01')->firstOrFail();
        $this->otherCustomer = TaiKhoan::where('tenDangNhap', 'khach02')->firstOrFail();
    }

    public function test_pb18_and_pb19_review_lifecycle_and_moderation(): void
    {
        $xe = Xe::where('tinhTrang', 'san_sang')->firstOrFail();
        $formattedMaXe = 'MX' . str_pad((string) $xe->maXe, 3, '0', STR_PAD_LEFT);

        // Đơn chưa COMPLETED -> không được đánh giá (409)
        $activeBooking = Booking::create([
            'user_id' => $this->customer->maTaiKhoan,
            'car_id' => $xe->maXe,
            'start_date' => now()->subHours(4),
            'end_date' => now()->addDay(),
            'options' => [],
            'total_amount' => 120000,
            'status' => 'IN_PROGRESS',
            'transfer_code' => 'THUEXEREV_ACTIVE_' . uniqid(),
            'expires_at' => now()->subHours(3),
        ]);

        Sanctum::actingAs($this->customer);
        $this->postJson("/api/bookings/{$activeBooking->id}/review", [
            'so_sao' => 5,
            'noi_dung' => 'Chưa xong đơn',
        ])->assertStatus(409)->assertJsonPath('status', false);

        // Đơn COMPLETED
        $completedBooking = Booking::create([
            'user_id' => $this->customer->maTaiKhoan,
            'car_id' => $xe->maXe,
            'start_date' => now()->subDays(3),
            'end_date' => now()->subDay(),
            'options' => [],
            'total_amount' => 240000,
            'status' => 'COMPLETED',
            'transfer_code' => 'THUEXEREV_DONE_' . uniqid(),
            'expires_at' => now()->subDays(3)->addMinutes(5),
        ]);

        // Người khác không được đánh giá đơn của mình -> 403
        Sanctum::actingAs($this->otherCustomer);
        $this->postJson("/api/bookings/{$completedBooking->id}/review", [
            'so_sao' => 4,
            'noi_dung' => 'Đánh giá hộ',
        ])->assertStatus(403);

        // Số sao ngoài 1..5 -> 422
        Sanctum::actingAs($this->customer);
        $this->postJson("/api/bookings/{$completedBooking->id}/review", [
            'so_sao' => 6,
        ])->assertStatus(422)->assertJsonPath('status', false);

        // Chủ đơn đánh giá hợp lệ -> 201
        $createRes = $this->postJson("/api/bookings/{$completedBooking->id}/review", [
            'so_sao' => 4,
            'noi_dung' => 'Xe chạy ổn định, giao xe đúng hẹn.',
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.so_sao', 4)
            ->assertJsonPath('data.da_phan_hoi', false);

        $reviewId = $createRes->json('data.id');

        // Đánh giá lại lần 2 cùng đơn -> 409
        $this->postJson("/api/bookings/{$completedBooking->id}/review", [
            'so_sao' => 5,
        ])->assertStatus(409)->assertJsonPath('status', false);

        // Khách không vào được API quản lý đánh giá của nhân viên -> 403
        $this->getJson('/api/staff/reviews')->assertStatus(403);

        // PB19: Nhân viên xem danh sách, phản hồi và ẩn/hiện đánh giá
        Sanctum::actingAs($this->staff);
        $this->getJson('/api/staff/reviews?replied=unreplied')
            ->assertStatus(200)
            ->assertJsonPath('status', true);

        $this->postJson("/api/staff/reviews/{$reviewId}/reply", [
            'phan_hoi' => 'Cảm ơn quý khách đã góp ý, shop sẽ tiếp tục nâng cao chất lượng xe!',
        ])->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.da_phan_hoi', true);

        // Public API xem đánh giá của xe có chứa review vừa tạo
        $publicBeforeHide = $this->getJson("/api/vehicles/{$formattedMaXe}/reviews")
            ->assertStatus(200)
            ->assertJsonPath('status', true);
        $idsBefore = collect($publicBeforeHide->json('data.items'))->pluck('id')->all();
        $this->assertContains($reviewId, $idsBefore);

        // Ẩn đánh giá -> không còn xuất hiện ở trang công khai
        $this->patchJson("/api/staff/reviews/{$reviewId}/visibility", [
            'trang_thai_hien_thi' => false,
        ])->assertStatus(200)
            ->assertJsonPath('data.trang_thai_hien_thi', false);

        $publicAfterHide = $this->getJson("/api/vehicles/{$formattedMaXe}/reviews")->assertStatus(200);
        $idsAfter = collect($publicAfterHide->json('data.items'))->pluck('id')->all();
        $this->assertNotContains($reviewId, $idsAfter);
    }

    public function test_pb21_admin_customer_management_and_token_revocation(): void
    {
        // Nhân viên thường không có quyền Admin -> 403
        Sanctum::actingAs($this->staff);
        $this->getJson('/api/admin/customers')->assertStatus(403);

        // Tạo 1 Sanctum token thật cho khách để kiểm tra thu hồi token khi Admin khóa tài khoản
        $this->otherCustomer->createToken('test_session');
        $this->assertGreaterThan(0, $this->otherCustomer->tokens()->count());

        Sanctum::actingAs($this->admin);

        // Danh sách khách hàng + lọc KYC
        $this->getJson('/api/admin/customers?search=khach02&kyc_status=cho_duyet')
            ->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.items.0.tenDangNhap', 'khach02');

        // Chi tiết khách hàng
        $this->getJson("/api/admin/customers/{$this->otherCustomer->maTaiKhoan}")
            ->assertStatus(200)
            ->assertJsonPath('data.taiKhoan.tenDangNhap', 'khach02');

        // Không được dùng endpoint khách hàng để xem tài khoản nhân viên -> 404
        $this->getJson("/api/admin/customers/{$this->staff->maTaiKhoan}")
            ->assertStatus(404);

        // Cập nhật thông tin khách hàng
        $this->putJson("/api/admin/customers/{$this->otherCustomer->maTaiKhoan}", [
            'hoTen' => 'Lê Thị Hồng Updated',
            'diaChi' => '99 Cách Mạng Tháng 8, Quận 3, TP.HCM',
        ])->assertStatus(200)
            ->assertJsonPath('data.khachHang.hoTen', 'Lê Thị Hồng Updated');

        // Khóa tài khoản khách -> thu hồi toàn bộ token & chặn login (403)
        $this->patchJson("/api/admin/customers/{$this->otherCustomer->maTaiKhoan}/status", [
            'trangThai' => false,
        ])->assertStatus(200)
            ->assertJsonPath('data.trangThai', false);

        $this->assertSame(0, $this->otherCustomer->tokens()->count());

        $this->postJson('/api/login', [
            'tenDangNhap' => 'khach02',
            'matKhau' => 'Khach@456',
        ])->assertStatus(403);

        // Mở khóa -> login hoạt động trở lại
        $this->patchJson("/api/admin/customers/{$this->otherCustomer->maTaiKhoan}/status", [
            'trangThai' => true,
        ])->assertStatus(200)
            ->assertJsonPath('data.trangThai', true);

        $this->postJson('/api/login', [
            'tenDangNhap' => 'khach02',
            'matKhau' => 'Khach@456',
        ])->assertStatus(200);
    }

    public function test_pb22_admin_staff_crud_role_and_self_protection(): void
    {
        // Nhân viên không có quyền truy cập PB22 -> 403
        Sanctum::actingAs($this->staff);
        $this->getJson('/api/admin/staff')->assertStatus(403);

        Sanctum::actingAs($this->admin);

        // Admin tự khóa hoặc tự hạ quyền chính mình -> 409 Conflict
        $this->patchJson("/api/admin/staff/{$this->admin->maTaiKhoan}/status", [
            'trangThai' => false,
        ])->assertStatus(409)->assertJsonPath('status', false);

        $this->patchJson("/api/admin/staff/{$this->admin->maTaiKhoan}/role", [
            'vaiTro' => 'nhan_vien',
        ])->assertStatus(409)->assertJsonPath('status', false);

        // Tạo mới nhân viên vận hành -> 201
        $username = 'nv_test_' . uniqid();
        $createRes = $this->postJson('/api/admin/staff', [
            'tenDangNhap' => $username,
            'matKhau' => 'Staff@1234',
            'vaiTro' => 'nhan_vien',
            'hoTen' => 'Nguyễn Văn Vận Hành',
            'soDienThoai' => '0909888777',
            'email' => $username . '@motorent.vn',
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.tenDangNhap', $username)
            ->assertJsonPath('data.vaiTro', 'nhan_vien')
            ->assertJsonPath('data.hoTen', 'Nguyễn Văn Vận Hành');

        $staffId = $createRes->json('data.maTaiKhoan');

        // Trùng username -> 422
        $this->postJson('/api/admin/staff', [
            'tenDangNhap' => $username,
            'matKhau' => 'Staff@1234',
            'hoTen' => 'Trùng Tên',
        ])->assertStatus(422);

        // Cập nhật thông tin + đặt lại mật khẩu
        $this->putJson("/api/admin/staff/{$staffId}", [
            'hoTen' => 'Nguyễn Văn Vận Hành Pro',
            'matKhau' => 'NewPass@999',
        ])->assertStatus(200)
            ->assertJsonPath('data.hoTen', 'Nguyễn Văn Vận Hành Pro');

        // Đăng nhập bằng mật khẩu mới thành công
        $this->postJson('/api/login', [
            'tenDangNhap' => $username,
            'matKhau' => 'NewPass@999',
        ])->assertStatus(200);

        // Phân quyền lên admin rồi hạ lại nhan_vien
        $this->patchJson("/api/admin/staff/{$staffId}/role", [
            'vaiTro' => 'admin',
        ])->assertStatus(200)
            ->assertJsonPath('data.vaiTro', 'admin');

        $this->patchJson("/api/admin/staff/{$staffId}/role", [
            'vaiTro' => 'nhan_vien',
        ])->assertStatus(200)
            ->assertJsonPath('data.vaiTro', 'nhan_vien');

        // Khóa tài khoản nhân viên -> chặn login 403
        $this->patchJson("/api/admin/staff/{$staffId}/status", [
            'trangThai' => false,
        ])->assertStatus(200)
            ->assertJsonPath('data.trangThai', false);

        $this->postJson('/api/login', [
            'tenDangNhap' => $username,
            'matKhau' => 'NewPass@999',
        ])->assertStatus(403);
    }

    public function test_pb23_admin_statistics_revenue_bookings_vehicles_and_filters(): void
    {
        // Nhân viên bị chặn 403
        Sanctum::actingAs($this->staff);
        $this->getJson('/api/admin/statistics')->assertStatus(403);

        Sanctum::actingAs($this->admin);

        // Sai khoảng ngày -> 422
        $this->getJson('/api/admin/statistics?from_date=2026-12-10&to_date=2026-12-01')
            ->assertStatus(422)
            ->assertJsonPath('status', false);

        // Tạo 1 đơn + 1 phụ phí đã thu trong hôm nay để xác minh tính tổng doanh thu chính xác
        $xe = Xe::where('tinhTrang', 'san_sang')->firstOrFail();
        $beforeRes = $this->getJson('/api/admin/statistics?year=' . now()->year)->assertStatus(200);
        $beforeBookingRev = (float) $beforeRes->json('data.revenue.booking_revenue');
        $beforeSurchargeRev = (float) $beforeRes->json('data.revenue.surcharge_revenue');

        $booking = Booking::create([
            'user_id' => $this->customer->maTaiKhoan,
            'car_id' => $xe->maXe,
            'start_date' => now()->subDays(2),
            'end_date' => now()->subDay(),
            'options' => [],
            'total_amount' => 300000,
            'status' => 'COMPLETED',
            'transfer_code' => 'THUEXESTAT_' . uniqid(),
            'expires_at' => now()->subDays(2)->addMinutes(5),
        ]);

        PhuPhi::create([
            'booking_id' => $booking->id,
            'nhan_vien_id' => $this->staff->maTaiKhoan,
            'loai_phu_phi' => 'qua_gio',
            'ten_phu_phi' => 'Phụ phí quá giờ test',
            'so_tien' => 50000,
            'phuong_thuc_thanh_toan' => 'tien_mat',
            'ma_chuyen_khoan' => 'PHUPHI' . $booking->id,
            'trang_thai_thanh_toan' => 'da_thanh_toan',
            'thoi_gian_thanh_toan' => now(),
        ]);

        $afterRes = $this->getJson('/api/admin/statistics?year=' . now()->year);
        $afterRes->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonStructure([
                'status',
                'message',
                'data' => [
                    'filters' => ['year', 'from_date', 'to_date'],
                    'accounts' => ['total', 'customers', 'staff', 'admins', 'active', 'locked'],
                    'profiles' => ['total', 'pending', 'approved', 'rejected'],
                    'vehicles' => ['total', 'available', 'rented', 'maintenance'],
                    'bookings' => ['total', 'COMPLETED', 'CANCELLED', 'IN_PROGRESS', 'completion_rate'],
                    'revenue' => ['booking_revenue', 'surcharge_revenue', 'total_revenue', 'unpaid_surcharges', 'monthly_chart'],
                    'top_vehicles',
                    'reviews' => ['total', 'visible', 'replied', 'unreplied', 'average_rating', 'reply_rate'],
                ],
            ]);

        $this->assertEquals($beforeBookingRev + 300000, (float) $afterRes->json('data.revenue.booking_revenue'));
        $this->assertEquals($beforeSurchargeRev + 50000, (float) $afterRes->json('data.revenue.surcharge_revenue'));
        $this->assertEquals(
            $beforeBookingRev + $beforeSurchargeRev + 350000,
            (float) $afterRes->json('data.revenue.total_revenue')
        );
        $this->assertCount(12, $afterRes->json('data.revenue.monthly_chart'));
    }
}
