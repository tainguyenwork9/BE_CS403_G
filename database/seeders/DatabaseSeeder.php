<?php

namespace Database\Seeders;

use App\Models\BienBanGiaoNhan;
use App\Models\Booking;
use App\Models\DanhGia;
use App\Models\HoSoXacThuc;
use App\Models\KhachHang;
use App\Models\PhuPhi;
use App\Models\TaiKhoan;
use App\Models\Xe;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->seedAccountsAndCustomers();
        $this->seedProfiles();
        $this->seedVehicles();
        $this->seedSprint3Wave1Samples();
        $this->seedSprint3Wave2Samples();
    }

    protected function seedAccountsAndCustomers(): void
    {
        $accounts = [
            [
                'tenDangNhap' => 'admin01',
                'matKhau' => 'Admin@123',
                'vaiTro' => 'admin',
                'trangThai' => true,
                'hoTen' => 'Nguyễn Văn Quản Trị',
                'ngaySinh' => '1990-05-14',
                'soDienThoai' => '0901000001',
                'email' => 'admin@motorent.vn',
                'diaChi' => '120 Lê Lợi, Quận 1, TP.HCM',
            ],
            [
                'tenDangNhap' => 'nhanvien01',
                'matKhau' => 'NhanVien@123',
                'vaiTro' => 'nhan_vien',
                'trangThai' => true,
                'hoTen' => 'Trần Thị Nhân Viên',
                'ngaySinh' => '1994-08-24',
                'soDienThoai' => '0901000002',
                'email' => 'nhanvien@motorent.vn',
                'diaChi' => '88 Nguyễn Huệ, Quận 1, TP.HCM',
            ],
            [
                'tenDangNhap' => 'khach01',
                'matKhau' => 'Khach@123',
                'vaiTro' => 'khach_hang',
                'trangThai' => true,
                'hoTen' => 'Phạm Minh Khách',
                'ngaySinh' => '1998-11-02',
                'soDienThoai' => '0902000001',
                'email' => 'khach1@example.com',
                'diaChi' => '15 Trần Hưng Đạo, Quận 5, TP.HCM',
            ],
            [
                'tenDangNhap' => 'khach02',
                'matKhau' => 'Khach@456',
                'vaiTro' => 'khach_hang',
                'trangThai' => true,
                'hoTen' => 'Lê Thị Hồng',
                'ngaySinh' => '2000-03-18',
                'soDienThoai' => '0902000002',
                'email' => 'khach2@example.com',
                'diaChi' => '45 Võ Văn Tần, Quận 3, TP.HCM',
            ],
        ];

        foreach ($accounts as $account) {
            $taiKhoan = TaiKhoan::query()->firstOrCreate(
                ['tenDangNhap' => $account['tenDangNhap']],
                [
                    'matKhau' => Hash::make($account['matKhau']),
                    'vaiTro' => $account['vaiTro'],
                    'trangThai' => $account['trangThai'],
                ]
            );

            KhachHang::query()->firstOrCreate(
                ['maTaiKhoan' => $taiKhoan->maTaiKhoan],
                [
                    'hoTen' => $account['hoTen'],
                    'ngaySinh' => $account['ngaySinh'],
                    'soDienThoai' => $account['soDienThoai'],
                    'email' => $account['email'],
                    'diaChi' => $account['diaChi'],
                ]
            );
        }

        $this->seedBulkCustomers();
    }

    protected function seedBulkCustomers(): void
    {
        for ($index = 43; $index <= 50; $index++) {
            $number = str_pad((string) $index, 3, '0', STR_PAD_LEFT);
            $taiKhoan = TaiKhoan::query()->where('tenDangNhap', 'khach' . $number)->first();

            if ($taiKhoan) {
                $taiKhoan->delete();
            }
        }

        for ($index = 3; $index <= 10; $index++) {
            $number = str_pad((string) $index, 3, '0', STR_PAD_LEFT);
            $taiKhoan = TaiKhoan::query()->firstOrCreate(
                ['tenDangNhap' => 'khach' . $number],
                [
                    'matKhau' => Hash::make('Khach@' . $number),
                    'vaiTro' => 'khach_hang',
                    'trangThai' => true,
                ]
            );

            KhachHang::query()->firstOrCreate(
                ['maTaiKhoan' => $taiKhoan->maTaiKhoan],
                [
                    'hoTen' => 'Khách hàng ' . $number,
                    'ngaySinh' => now()->subYears(20 + ($index % 25))->subDays($index)->toDateString(),
                    'soDienThoai' => '090' . str_pad((string) $index, 7, '0', STR_PAD_LEFT),
                    'email' => 'khach' . $number . '@example.com',
                    'diaChi' => 'Địa chỉ khách hàng ' . $number . ', TP.HCM',
                ]
            );
        }
    }

    protected function seedProfiles(): void
    {
        $profiles = [
            [
                'tenDangNhap' => 'khach01',
                'soCCCD' => '052198001234',
                'anhCCCDMatTruoc' => 'https://images.unsplash.com/photo-1556740749-887f6717d7e4?auto=format&fit=crop&w=800&q=80',
                'anhCCCDMatSau' => 'https://images.unsplash.com/photo-1556740749-887f6717d7e4?auto=format&fit=crop&w=800&q=80',
                'soGPLX' => 'B2-20240001',
                'anhGPLX' => 'https://images.unsplash.com/photo-1525609004556-c46c7d6cf023?auto=format&fit=crop&w=800&q=80',
                'trangThai' => 'da_duyet',
                'ngayGui' => now()->subDays(8),
                'ngayXacThuc' => now()->subDays(3),
            ],
            [
                'tenDangNhap' => 'khach02',
                'soCCCD' => '052198007891',
                'anhCCCDMatTruoc' => 'https://images.unsplash.com/photo-1516321318423-f06f85e504b3?auto=format&fit=crop&w=800&q=80',
                'anhCCCDMatSau' => 'https://images.unsplash.com/photo-1516321318423-f06f85e504b3?auto=format&fit=crop&w=800&q=80',
                'soGPLX' => 'B2-20240002',
                'anhGPLX' => 'https://images.unsplash.com/photo-1503376780353-7e6692767b70?auto=format&fit=crop&w=800&q=80',
                'trangThai' => 'cho_duyet',
                'ngayGui' => now()->subDay(),
                'ngayXacThuc' => null,
            ],
        ];

        foreach ($profiles as $profile) {
            $taiKhoan = TaiKhoan::query()->where('tenDangNhap', $profile['tenDangNhap'])->firstOrFail();
            $khachHang = $taiKhoan->khachHang()->firstOrFail();

            HoSoXacThuc::query()->updateOrCreate(
                ['maKhachHang' => $khachHang->maKhachHang],
                [
                    'soCCCD' => $profile['soCCCD'],
                    'anhCCCDMatTruoc' => $profile['anhCCCDMatTruoc'],
                    'anhCCCDMatSau' => $profile['anhCCCDMatSau'],
                    'soGPLX' => $profile['soGPLX'],
                    'anhGPLX' => $profile['anhGPLX'],
                    'trangThai' => $profile['trangThai'],
                    'ngayGui' => $profile['ngayGui'],
                    'ngayXacThuc' => $profile['ngayXacThuc'],
                ]
            );
        }

        $this->seedBulkProfiles();
    }

    protected function seedBulkProfiles(): void
    {
        $defaultDocumentImage = 'https://images.unsplash.com/photo-1556740749-887f6717d7e4?auto=format&fit=crop&w=800&q=80';

        for ($index = 3; $index <= 10; $index++) {
            $number = str_pad((string) $index, 3, '0', STR_PAD_LEFT);
            $taiKhoan = TaiKhoan::query()->where('tenDangNhap', 'khach' . $number)->firstOrFail();
            $khachHang = $taiKhoan->khachHang()->firstOrFail();
            $statusIndex = $index % 3;
            $status = match ($statusIndex) {
                0 => 'cho_duyet',
                1 => 'da_duyet',
                default => 'tu_choi',
            };

            HoSoXacThuc::query()->updateOrCreate(
                ['maKhachHang' => $khachHang->maKhachHang],
                [
                    'soCCCD' => '079' . str_pad((string) $index, 9, '0', STR_PAD_LEFT),
                    'anhCCCDMatTruoc' => $defaultDocumentImage,
                    'anhCCCDMatSau' => $defaultDocumentImage,
                    'soGPLX' => 'B2-2024' . str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                    'anhGPLX' => $defaultDocumentImage,
                    'trangThai' => $status,
                    'ngayGui' => now()->subDays($index % 45),
                    'ngayXacThuc' => $status === 'cho_duyet' ? null : now()->subDays($index % 30),
                ]
            );
        }
    }

    protected function seedVehicles(): void
    {
        $vehicles = [
            [
                'tenXe' => 'Honda Vision',
                'hangXe' => 'Honda',
                'bienSo' => '59-H1 123.45',
                'mauSac' => 'Trắng',
                'namSanXuat' => 2024,
                'giaThue' => 120000,
                'loaiXe' => 'Xe tay ga',
                'tinhTrang' => 'san_sang',
                'hinhAnh' => 'https://cdn.honda.com.vn/motorbike-versions/Image360/December2025/1765585834/0.png',
            ],
            [
                'tenXe' => 'Yamaha Exciter 155',
                'hangXe' => 'Yamaha',
                'bienSo' => '59-H2 456.78',
                'mauSac' => 'Xanh đen',
                'namSanXuat' => 2023,
                'giaThue' => 180000,
                'loaiXe' => 'Xe côn tay',
                'tinhTrang' => 'san_sang',
                'hinhAnh' => 'https://yamaha-motor.com.vn/wp/wp-content/uploads/2026/10/D199_Exciter-155_SMY-Den-Xanh-Bong_Goc-4-hires-768x645.png',
            ],
            [
                'tenXe' => 'Honda Winner X',
                'hangXe' => 'Honda',
                'bienSo' => '59-H3 789.01',
                'mauSac' => 'Đỏ đen',
                'namSanXuat' => 2022,
                'giaThue' => 170000,
                'loaiXe' => 'Xe côn tay',
                'tinhTrang' => 'san_sang',
                'hinhAnh' => 'https://cdn.honda.com.vn/motorbike-versions/Image360/September2025/1757787378/0.png',
            ],
            [
                'tenXe' => 'Yamaha Janus',
                'hangXe' => 'Yamaha',
                'bienSo' => '59-H4 234.56',
                'mauSac' => 'Xám',
                'namSanXuat' => 2021,
                'giaThue' => 100000,
                'loaiXe' => 'Xe tay ga',
                'tinhTrang' => 'san_sang',
                'hinhAnh' => 'https://yamaha-motor.com.vn/wp/wp-content/uploads/2025/12/Janus_Limited_Xam-Bong_G4-768x645.png',
            ],
            [
                'tenXe' => 'Honda Air Blade 160',
                'hangXe' => 'Honda',
                'bienSo' => '59-H5 567.89',
                'mauSac' => 'Đen nhám',
                'namSanXuat' => 2024,
                'giaThue' => 160000,
                'loaiXe' => 'Xe tay ga',
                'tinhTrang' => 'san_sang',
                'hinhAnh' => 'https://cdn.honda.com.vn/motorbike-versions/Image360/November2025/1762148885/0.png',
            ],
            [
                'tenXe' => 'Honda Cub 50',
                'hangXe' => 'Honda',
                'bienSo' => '59-H6 345.67',
                'mauSac' => 'Xanh ngọc',
                'namSanXuat' => 2021,
                'giaThue' => 90000,
                'loaiXe' => 'Xe số',
                'tinhTrang' => 'dang_thue',
                'hinhAnh' => 'https://cdn.honda.com.vn/motorbike-versions/July2024/4mvfY4O7TXBSDullbfAZ.png',
            ],
        ];

        foreach ($vehicles as $vehicle) {
            Xe::query()->updateOrCreate(
                ['bienSo' => $vehicle['bienSo']],
                $vehicle
            );
        }
    }

    protected function seedSprint3Wave1Samples(): void
    {
        $khach01 = TaiKhoan::where('tenDangNhap', 'khach01')->first();
        $nhanVien01 = TaiKhoan::where('tenDangNhap', 'nhanvien01')->first();
        $xeVision = Xe::where('bienSo', '59-H1 123.45')->first();
        $xeCub = Xe::where('bienSo', '59-H6 345.67')->first();

        if (! $khach01 || ! $nhanVien01 || ! $xeVision || ! $xeCub) {
            return;
        }

        // 1. Đơn mẫu COMPLETED (kèm biên bản giao/trả đầy đủ + phụ phí đã thu) — không ảnh hưởng trạng thái san_sang của MX001
        $completedBooking = Booking::firstOrCreate(
            ['transfer_code' => 'THUEXESEED1'],
            [
                'user_id' => $khach01->maTaiKhoan,
                'car_id' => $xeVision->maXe,
                'start_date' => now()->subDays(5),
                'end_date' => now()->subDays(3),
                'options' => [
                    ['id' => 'helmet_pair', 'name' => '2 Mũ bảo hiểm đạt chuẩn + Áo mưa', 'price' => 0],
                ],
                'total_amount' => 240000,
                'status' => 'COMPLETED',
                'expires_at' => now()->subDays(5)->addMinutes(5),
                'ghi_chu' => 'Đơn mẫu hoàn thành Sprint 3.',
            ]
        );

        BienBanGiaoNhan::firstOrCreate(
            ['booking_id' => $completedBooking->id],
            [
                'nhan_vien_giao_id' => $nhanVien01->maTaiKhoan,
                'so_km_nhan' => 12400,
                'muc_xang_nhan' => '100%',
                'phu_kien_giao' => ['2 mũ bảo hiểm', '1 áo mưa', 'Giấy đăng ký xe photo'],
                'tinh_trang_nhan' => 'Xe sạch đẹp, hoạt động bình thường.',
                'nv_xac_nhan_giao' => true,
                'kh_xac_nhan_nhan' => true,
                'thoi_gian_nhan_thuc_te' => now()->subDays(5),
                'kh_yeu_cau_tra' => true,
                'thoi_gian_yeu_cau_tra' => now()->subDays(3)->addHours(2),
                'nhan_vien_nhan_tra_id' => $nhanVien01->maTaiKhoan,
                'thoi_gian_tra_thuc_te' => now()->subDays(3)->addHours(2),
                'so_gio_tre' => 2,
                'so_km_tra' => 12545,
                'muc_xang_tra' => '75%',
                'phu_kien_tra_du' => true,
                'tinh_trang_tra' => 'Xe nguyên vẹn, thiếu 1 mức xăng và trễ 2 giờ.',
                'ket_luan_kiem_tra' => 'phat_sinh_phu_phi',
                'da_kiem_tra_tra_xe' => true,
            ]
        );

        PhuPhi::firstOrCreate(
            [
                'booking_id' => $completedBooking->id,
                'loai_phu_phi' => 'thieu_xang',
            ],
            [
                'nhan_vien_id' => $nhanVien01->maTaiKhoan,
                'ten_phu_phi' => 'Phụ phí thiếu xăng (giao 100%, trả 75%)',
                'so_tien' => 25000,
                'ghi_chu' => 'Thiếu 1 mức xăng 25%.',
                'phuong_thuc_thanh_toan' => 'tien_mat',
                'ma_chuyen_khoan' => 'PHUPHI' . $completedBooking->id,
                'trang_thai_thanh_toan' => 'da_thanh_toan',
                'thoi_gian_thanh_toan' => now()->subDays(3)->addHours(2),
            ]
        );

        // 2. Đơn mẫu IN_PROGRESS gắn với MX006 (vốn đang ở trạng thái dang_thue) để demo ngay PB15/PB16/PB17
        $activeBooking = Booking::firstOrCreate(
            ['transfer_code' => 'THUEXESEED2'],
            [
                'user_id' => $khach01->maTaiKhoan,
                'car_id' => $xeCub->maXe,
                'start_date' => now()->subDay(),
                'end_date' => now()->addDay(),
                'options' => [
                    ['id' => 'helmet_pair', 'name' => '2 Mũ bảo hiểm đạt chuẩn + Áo mưa', 'price' => 0],
                ],
                'total_amount' => 180000,
                'status' => 'IN_PROGRESS',
                'expires_at' => now()->subDay()->addMinutes(5),
                'ghi_chu' => 'Đơn mẫu đang thuê để test trả xe, kiểm tra xe và phụ phí.',
            ]
        );

        BienBanGiaoNhan::firstOrCreate(
            ['booking_id' => $activeBooking->id],
            [
                'nhan_vien_giao_id' => $nhanVien01->maTaiKhoan,
                'so_km_nhan' => 5200,
                'muc_xang_nhan' => '100%',
                'phu_kien_giao' => ['2 mũ bảo hiểm', 'Giấy đăng ký xe photo'],
                'tinh_trang_nhan' => 'Xe nguyên vẹn, phanh và đèn hoạt động tốt.',
                'nv_xac_nhan_giao' => true,
                'kh_xac_nhan_nhan' => true,
                'thoi_gian_nhan_thuc_te' => now()->subDay(),
            ]
        );
    }

    protected function seedSprint3Wave2Samples(): void
    {
        // Thêm 1 tài khoản nhân viên vận hành mẫu thứ 2 phục vụ PB22 (Quản lý nhân viên)
        $nhanVien02 = TaiKhoan::query()->firstOrCreate(
            ['tenDangNhap' => 'nhanvien02'],
            [
                'matKhau' => Hash::make('NhanVien@456'),
                'vaiTro' => 'nhan_vien',
                'trangThai' => true,
            ]
        );

        KhachHang::query()->firstOrCreate(
            ['maTaiKhoan' => $nhanVien02->maTaiKhoan],
            [
                'hoTen' => 'Lê Minh Vận Hành',
                'ngaySinh' => '1996-02-12',
                'soDienThoai' => '0901000003',
                'email' => 'nhanvien2@motorent.vn',
                'diaChi' => '250 Hai Bà Trưng, Quận 3, TP.HCM',
            ]
        );

        // Đánh giá mẫu cho đơn COMPLETED (THUEXESEED1) phục vụ PB18, PB19 & PB23
        $completedBooking = Booking::where('transfer_code', 'THUEXESEED1')->first();
        $nhanVien01 = TaiKhoan::where('tenDangNhap', 'nhanvien01')->first();

        if ($completedBooking && $nhanVien01) {
            DanhGia::firstOrCreate(
                ['booking_id' => $completedBooking->id],
                [
                    'user_id' => $completedBooking->user_id,
                    'car_id' => $completedBooking->car_id,
                    'so_sao' => 5,
                    'noi_dung' => 'Xe chạy êm, sạch sẽ, nhân viên bàn giao và kiểm tra xe rất nhanh gọn.',
                    'phan_hoi' => 'MotoRent cảm ơn bạn đã tin tưởng sử dụng dịch vụ. Hẹn gặp lại bạn ở chuyến đi tiếp theo!',
                    'nhan_vien_phan_hoi_id' => $nhanVien01->maTaiKhoan,
                    'ngay_phan_hoi' => now()->subDays(2),
                    'trang_thai_hien_thi' => true,
                ]
            );
        }
    }
}
