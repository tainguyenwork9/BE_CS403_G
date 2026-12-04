# ĐẶC TẢ KỸ THUẬT, PHÂN CÔNG & KẾ HOẠCH TRIỂN KHAI SPRINT 3 (PB14 – PB23)

Tài liệu này quy định toàn bộ kế hoạch chia **2 đợt triển khai**, **phân công 6 thành viên**, **thiết kế cơ sở dữ liệu mở rộng**, **luồng nghiệp vụ chuẩn thực tế** (tham khảo quy trình Mioto / Chungxe) và **API Contract** cho Sprint 3 của dự án **MotoRent (`BE_CS403_G`)**.

> **Quy chuẩn bắt buộc áp dụng xuyên suốt (theo `.github/instructions.md`):**
> - Kiến trúc phân tầng: `Controller -> FormRequest -> Service -> Model`. Controller chỉ nhận request, gọi Service và trả JSON; toàn bộ nghiệp vụ và `DB::transaction()` + `lockForUpdate()` đặt trong `app/Services/`.
> - Format JSON Response chuẩn: `{ "status": true | false, "message": "string", "data": mixed }` kèm HTTP status code chuẩn (`200`, `201`, `400`, `403`, `404`, `409`, `422`).
> - Giữ nguyên tuyệt đối tên bảng/cột và giá trị quy ước trong `.github/instructions.md` (riêng `xes.tinhTrang` chỉ gồm `san_sang`, `dang_thue`, `bao_tri`).
> - Migration viết tương thích cả MySQL (`.env` hiện tại) và SQLite.

---

## 1. Đánh giá hiện trạng Codebase trước Sprint 3

1. **Đã hoàn thành ở Sprint 1 & Sprint 2 (`PB01` – `PB13`):**
   - Xác thực Sanctum (`AuthController`), Hồ sơ cá nhân & Upload CCCD/GPLX (`ProfileController`), Duyệt hồ sơ thủ công (`AdminProfileController`).
   - Tìm kiếm & Xem chi tiết xe sẵn sàng (`VehicleController`).
   - Đặt xe chống trùng lịch (`BookingController`), Thanh toán VietQR + Đối soát giao dịch SePay (`PaymentController`), Quản lý đơn khách hàng & Hủy đơn hoàn tiền, Thuê lại (`rebookInfo`), Quản lý đơn phía Nhân viên vận hành (`StaffBookingController`).
2. **Các điểm kỹ thuật phát hiện khi review cần lưu ý cho Sprint 3:**
   - **Vòng đời đơn thuê hiện tại:** `StaffBookingController@updateStatus` đang chuyển thẳng `CONFIRMED -> IN_PROGRESS -> COMPLETED` chỉ bằng 1 nút bấm, chưa có biên bản bàn giao lúc nhận (`PB14`), yêu cầu trả xe (`PB15`), kiểm tra xe đối chiếu (`PB16`) và phụ phí phát sinh (`PB17`).
   - **Bảo toàn lịch sử đơn khi quản lý xe (`PB20`):** Trong migration `bookings`, khóa ngoại `car_id` đang cấu hình `onDelete('cascade')`. Do đó, với xe đã từng phát sinh đơn thuê, hệ thống **chặn xóa (`409 Conflict`)** và hướng dẫn nhân viên chuyển sang trạng thái `'bao_tri'` (giữ nguyên đúng 3 trạng thái `san_sang`, `dang_thue`, `bao_tri` theo `.github/instructions.md`) để không làm mất dữ liệu lịch sử đơn và thống kê doanh thu.
   - **Cấu trúc lưu thông tin tài khoản (`PB21`, `PB22`):** Cả 3 vai trò (`khach_hang`, `nhan_vien`, `admin`) đều lưu thông tin định danh (`hoTen`, `ngaySinh`, `soDienThoai`, `email`, `diaChi`) trong bảng `khach_hangs` liên kết 1–1 với `tai_khoans.maTaiKhoan`. Khi khóa tài khoản (`trangThai = false`), cần đồng thời thu hồi các token Sanctum đang hoạt động để chặn truy cập tức thời.
   - **Khung thống kê sẵn có (`PB23`):** `AdminStatisticsController@index` hiện mới đếm số lượng tài khoản, hồ sơ và xe (`san_sang`, `dang_thue`), cần nâng cấp bổ sung **Doanh thu (tiền thuê + phụ phí)**, **Số lượng đơn thuê theo trạng thái**, **Đội xe bảo trì/ngừng hoạt động** và **Top xe hiệu quả**.

---

## 2. Kế hoạch chia 2 Đợt triển khai (Wave 1 & Wave 2)

Sprint 3 gồm **10 Product Backlog Items (`PB14` – `PB23`)**, được chia đều thành **2 đợt (5 PB / đợt)** dựa trên độ ưu tiên và sự phụ thuộc dữ liệu:

### ĐỢT 1 (5 PB): Luồng Vận hành Xe & Giao – Trả – Kiểm tra – Phụ phí (Ưu tiên Cao & Trung bình)
> **Mục tiêu Đợt 1:** Khép kín 100% vòng đời vận hành thực tế của một chuyến thuê xe từ lúc chuẩn bị đội xe -> bàn giao xe 2 chiều -> khách trả xe -> nhân viên kiểm tra hiện trạng -> thu phụ phí phát sinh -> hoàn tất đơn `COMPLETED`.

| Mã PB | Tên chức năng | Tác nhân | Độ ưu tiên | Thành viên phụ trách | Controller chuyên trách |
|---|---|---|---|---|---|
| **PB20** | Quản lý xe | Nhân viên vận hành | **Cao** | **Nguyễn Lê Minh Tuấn** | `StaffVehicleController.php` |
| **PB14** | Nhận xe (Xác nhận bàn giao 2 chiều) | Khách hàng & Nhân viên | Trung bình | **Nguyễn Văn Tài** | `HandoverController.php` |
| **PB15** | Trả xe | Khách hàng & Nhân viên | Trung bình | **Nguyễn Đàm Minh Tài** | `VehicleReturnController.php` |
| **PB16** | Kiểm tra xe khi trả | Nhân viên vận hành | Trung bình | **Nguyễn Đàm Minh Tài** | `VehicleReturnController.php` |
| **PB17** | Xử lý & Thanh toán phụ phí | Nhân viên vận hành | Trung bình | **Kiều Văn Quốc** | `SurchargeController.php` |

### ĐỢT 2 (5 PB): Đánh giá Dịch vụ, Quản trị Tài khoản & Báo cáo Thống kê (Trung bình & Thấp)
> **Mục tiêu Đợt 2:** Sau khi đơn đã hoàn tất (`COMPLETED`) và có dữ liệu phụ phí/trạng thái đội xe từ Đợt 1, triển khai tiếp luồng Đánh giá sau chuyến thuê, Quản trị khách hàng/nhân viên cho Admin và chốt Báo cáo thống kê tổng hợp toàn hệ thống.

| Mã PB | Tên chức năng | Tác nhân | Độ ưu tiên | Thành viên phụ trách | Controller chuyên trách |
|---|---|---|---|---|---|
| **PB18** | Đánh giá dịch vụ | Khách hàng | Thấp | **Đồng Sỹ Trọng** | `ReviewController.php` |
| **PB19** | Quản lý & Phản hồi đánh giá | Nhân viên vận hành | Thấp | **Đồng Sỹ Trọng** | `ReviewController.php` |
| **PB21** | Quản lý người dùng (Khách hàng) | Admin | Trung bình | **Nguyễn Văn Tài** | `AdminCustomerController.php` |
| **PB22** | Quản lý & Phân quyền nhân viên | Admin | Trung bình | **Trần Công Lâm** | `AdminStaffController.php` |
| **PB23** | Thống kê doanh thu, đơn thuê & xe | Admin | Thấp | **Kiều Văn Quốc** | `AdminStatisticsController.php` |

---

## 3. Tổng hợp Phân công 6 Thành viên (Chuẩn bị Vấn đáp với Giảng viên)

Bảng dưới đây thiết kế nối tiếp trực tiếp phần việc từng thành viên đã đứng tên ở Sprint 2 (`docs/trello.md`), tách bạch riêng từng Controller để khi giảng viên hỏi vấn đáp hoặc kiểm tra Git, mỗi thành viên đều nắm trọn vẹn module của mình:

| STT | Thành viên | Đã làm ở Sprint 2 | Đảm nhiệm ở Sprint 3 | Lý do nối mạch & Điểm nhấn trả lời vấn đáp |
|---|---|---|---|---|
| 1 | **Nguyễn Lê Minh Tuấn** *(Tuấn)* | `PB08` (Đặt xe & khóa lịch xe) | **`PB20`** — Quản lý xe *(Đợt 1 - Cao)* | Nắm trọn logic bảng `xes`: CRUD xe, upload ảnh xe, cập nhật trạng thái (`san_sang`, `bao_tri`), chặn đổi trạng thái khi đang có đơn active và chặn xóa xe đã phát sinh đơn thuê. |
| 2 | **Nguyễn Văn Tài** *(Văn Tài)* | `PB10` (Quản lý đơn cá nhân KH) | **`PB14`** — Nhận xe *(Đợt 1)*<br>**`PB21`** — Quản lý người dùng *(Đợt 2)* | Nối tiếp màn Đơn cá nhân để làm xác nhận nhận xe 2 chiều (`PB14`); đồng thời nắm hồ sơ & tài khoản khách hàng ở phân hệ Admin (`PB21`). |
| 3 | **Nguyễn Đàm Minh Tài** *(Minh Tài)* | `PB11` (Quản lý đơn vận hành NV) | **`PB15`** — Trả xe *(Đợt 1)*<br>**`PB16`** — Kiểm tra xe *(Đợt 1)* | Nối tiếp màn Vận hành đơn của nhân viên: nhận yêu cầu trả xe từ khách (`PB15`), đối chiếu ODO/xăng/ngoại quan lúc trả so với lúc giao và tự động chuyển xe sang `bao_tri` nếu hư hỏng (`PB16`). |
| 4 | **Kiều Văn Quốc** *(Quốc)* | `PB09` (Thanh toán VietQR & SePay) | **`PB17`** — Xử lý phụ phí *(Đợt 1)*<br>**`PB23`** — Thống kê báo cáo *(Đợt 2)* | Tận dụng trực tiếp thế mạnh VietQR/SePay để thu phụ phí tiền mặt hoặc QR (`PB17`), từ đó tổng hợp chính xác Báo cáo Doanh thu = Tiền thuê đơn + Tiền phụ phí (`PB23`). |
| 5 | **Đồng Sỹ Trọng** *(Trọng)* | `PB13` (Xem lịch sử thuê xe) | **`PB18`** — Đánh giá dịch vụ *(Đợt 2)*<br>**`PB19`** — Quản lý đánh giá *(Đợt 2)* | Nút Đánh giá nằm ngay trên đơn `COMPLETED` ở màn Lịch sử thuê xe do Trọng làm ở Sprint 2; quản lý trọn vẹn bảng `danh_gias` từ phía khách đến phía nhân viên phản hồi. |
| 6 | **Trần Công Lâm** *(Lâm)* | `PB12` (Thuê lại xe từ đơn cũ) | **`PB22`** — Quản lý nhân viên *(Đợt 2)* | Phụ trách toàn bộ phân hệ quản trị nhân sự của Admin: thêm mới nhân viên vận hành, sửa thông tin, khóa tài khoản thu hồi token và phân quyền `nhan_vien` / `admin` (chặn tự khóa/hạ quyền chính mình). |

---

## 4. Thiết kế Cơ sở dữ liệu Mở rộng (Sprint 3 Migrations)

Giữ nguyên 6 bảng của Sprint 1–2 và bổ sung **3 bảng nghiệp vụ mới** (đồng thời đảm bảo middleware kiểm tra `tai_khoans.trangThai`):

### 4.1. Bảng `bien_ban_giao_nhans` (Phục vụ PB14, PB15, PB16 — Quan hệ 1–1 với `bookings`)
| Cột | Kiểu dữ liệu | Ràng buộc | Ý nghĩa nghiệp vụ |
|---|---|---|---|
| `id` | `bigint` | PK, auto increment | Khóa chính biên bản |
| `booking_id` | `bigint` | Unique, FK -> `bookings.id` | Đơn đặt xe liên kết |
| `nhan_vien_giao_id` | `bigint` | Nullable, FK -> `tai_khoans.maTaiKhoan` | Nhân viên lập biên bản bàn giao xe |
| `so_km_nhan` | `integer` | Nullable | Số công-tơ-mét (ODO) lúc giao xe |
| `muc_xang_nhan` | `varchar(50)` | Nullable | Mức nhiên liệu lúc giao (`100%`, `75%`, `50%`, `25%`) |
| `phu_kien_giao` | `json` | Nullable | Danh sách phụ kiện bàn giao (mũ bảo hiểm, áo mưa, giấy tờ xe) |
| `tinh_trang_nhan` | `text` | Nullable | Ghi chú ngoại quan / vết trầy xước sẵn có khi giao |
| `hinh_anh_nhan` | `varchar(255)` | Nullable | Ảnh chụp hiện trạng xe lúc giao |
| `nv_xac_nhan_giao` | `boolean` | Default `false` | Nhân viên đã xác nhận bàn giao |
| `kh_xac_nhan_nhan` | `boolean` | Default `false` | Khách hàng đã xác nhận nhận xe |
| `thoi_gian_nhan_thuc_te` | `datetime` | Nullable | Thời điểm cả 2 bên hoàn tất nhận xe (`IN_PROGRESS`) |
| `kh_yeu_cau_tra` | `boolean` | Default `false` | Khách hàng đã gửi thông báo trả xe (`PB15`) |
| `thoi_gian_yeu_cau_tra` | `datetime` | Nullable | Thời điểm khách bấm yêu cầu trả xe |
| `nhan_vien_nhan_tra_id` | `bigint` | Nullable, FK -> `tai_khoans.maTaiKhoan` | Nhân viên thực hiện kiểm tra khi khách trả xe (`PB16`) |
| `thoi_gian_tra_thuc_te` | `datetime` | Nullable | Thời điểm trả xe thực tế tại điểm giao dịch |
| `so_gio_tre` | `integer` | Default `0` | Số giờ trả xe trễ so với `bookings.end_date` (miễn phí 30 phút đầu) |
| `so_km_tra` | `integer` | Nullable | Số công-tơ-mét lúc trả (`>= so_km_nhan`) |
| `muc_xang_tra` | `varchar(50)` | Nullable | Mức nhiên liệu lúc trả xe |
| `phu_kien_tra_du` | `boolean` | Default `true` | Trạng thái hoàn trả đầy đủ phụ kiện đi kèm |
| `tinh_trang_tra` | `text` | Nullable | Ghi chú kiểm tra ngoại quan/kỹ thuật khi trả xe |
| `hinh_anh_tra` | `varchar(255)` | Nullable | Ảnh chụp hiện trạng xe lúc trả (bằng chứng hư hỏng nếu có) |
| `ket_luan_kiem_tra` | `varchar(50)` | Nullable | `'binh_thuong'` \| `'phat_sinh_phu_phi'` \| `'hu_hong_can_bao_tri'` |
| `da_kiem_tra_tra_xe` | `boolean` | Default `false` | Đánh dấu nhân viên đã hoàn thành bước kiểm tra xe |
| `created_at` / `updated_at` | `timestamp` | Nullable | Thời gian tạo / cập nhật |

### 4.2. Bảng `phu_phis` (Phục vụ PB17 — Quan hệ 1–N với `bookings`)
| Cột | Kiểu dữ liệu | Ràng buộc | Ý nghĩa nghiệp vụ |
|---|---|---|---|
| `id` | `bigint` | PK, auto increment | Mã khoản phụ phí |
| `booking_id` | `bigint` | FK -> `bookings.id` | Đơn đặt xe phát sinh phụ phí |
| `nhan_vien_id` | `bigint` | Nullable, FK -> `tai_khoans.maTaiKhoan` | Nhân viên ghi nhận khoản phụ phí |
| `loai_phu_phi` | `varchar(50)` | Not null | `'qua_gio'` \| `'thieu_xang'` \| `'hu_hong'` \| `'ve_sinh'` \| `'vi_pham_hop_dong'` \| `'khac'` |
| `ten_phu_phi` | `varchar(255)` | Not null | Tên hiển thị khoản thu (VD: *Phụ phí trả trễ 2 giờ*) |
| `so_tien` | `double` | Not null | Số tiền phụ phí (`> 0`) |
| `ghi_chu` | `text` | Nullable | Mô tả chi tiết lỗi vi phạm / hạng mục đền bù |
| `phuong_thuc_thanh_toan` | `varchar(50)` | Nullable | `'tien_mat'` \| `'chuyen_khoan_qr'` |
| `ma_chuyen_khoan` | `varchar(100)` | Nullable | Mã nội dung VietQR phụ phí (`PHUPHI{booking_id}`) |
| `trang_thai_thanh_toan` | `varchar(50)` | Default `'chua_thanh_toan'` | `'chua_thanh_toan'` \| `'da_thanh_toan'` \| `'da_huy'` |
| `thoi_gian_thanh_toan` | `datetime` | Nullable | Thời điểm xác nhận thu tiền thành công |
| `created_at` / `updated_at` | `timestamp` | Nullable | Thời gian tạo / cập nhật |

### 4.3. Bảng `danh_gias` (Phục vụ PB18, PB19 — Quan hệ 1–1 với `bookings`, N–1 với `xes`)
| Cột | Kiểu dữ liệu | Ràng buộc | Ý nghĩa nghiệp vụ |
|---|---|---|---|
| `id` | `bigint` | PK, auto increment | Mã đánh giá |
| `booking_id` | `bigint` | Unique, FK -> `bookings.id` | Mỗi đơn hoàn thành chỉ đánh giá tối đa 1 lần |
| `user_id` | `bigint` | FK -> `tai_khoans.maTaiKhoan` | Khách hàng gửi đánh giá |
| `car_id` | `bigint` | FK -> `xes.maXe` | Xe được đánh giá |
| `so_sao` | `integer` | Not null | Điểm đánh giá từ `1` đến `5` sao |
| `noi_dung` | `text` | Nullable | Nhận xét chi tiết của khách hàng |
| `phan_hoi` | `text` | Nullable | Phản hồi chính thức từ nhân viên vận hành (`PB19`) |
| `nhan_vien_phan_hoi_id` | `bigint` | Nullable, FK -> `tai_khoans.maTaiKhoan` | Nhân viên viết phản hồi |
| `ngay_phan_hoi` | `datetime` | Nullable | Thời điểm phản hồi |
| `trang_thai_hien_thi` | `boolean` | Default `true` | `true`: Hiển thị công khai trên trang xe; `false`: Ẩn do vi phạm |
| `created_at` / `updated_at` | `timestamp` | Nullable | Thời gian tạo / cập nhật |

---

## 5. Đặc tả Nghiệp vụ & API Contract Chi tiết từng Product Backlog

### ĐỢT 1 — VẬN HÀNH ĐỘI XE & VÒNG ĐỜI GIAO – TRẢ – KIỂM TRA – PHỤ PHÍ

---

#### PB20: Quản lý xe (Phụ trách: Nguyễn Lê Minh Tuấn — `StaffVehicleController` + `StaffVehicleService`)
- **Phân quyền:** `auth:sanctum` + `role:nhan_vien,admin`
- **Nghiệp vụ chuẩn:**
  - Nhân viên xem toàn bộ danh sách xe trong hệ thống (`san_sang`, `dang_thue`, `bao_tri`), tìm kiếm theo tên/biển số/hãng, lọc theo loại xe và tình trạng.
  - Thêm xe mới (`201 Created`): kiểm tra trùng `bienSo`, hỗ trợ cả truyền URL ảnh (`hinhAnh`) hoặc upload file ảnh trực tiếp (`file_hinh_anh` lưu vào `storage/app/public/vehicles`).
  - Cập nhật thông tin xe và cập nhật nhanh trạng thái xe:
    - Trạng thái `dang_thue` do hệ thống tự đồng bộ theo đơn thuê, nhân viên chỉ được chuyển tay giữa `san_sang` và `bao_tri`.
    - **Ràng buộc an toàn:** Nếu xe đang có đơn hoạt động (`PENDING_PAYMENT`, `PAYMENT_MISMATCH`, `PAID`, `CONFIRMED`, `IN_PROGRESS`), chặn `409 Conflict` không cho chuyển sang `bao_tri` (hoặc chuyển về `san_sang` khi còn đơn `PAID`/`CONFIRMED`/`IN_PROGRESS`).
    - Khi gọi xóa xe: chỉ xóa được xe **chưa từng phát sinh đơn thuê**; nếu xe đã có lịch sử đơn trong `bookings` thì trả `409 Conflict` và hướng dẫn chuyển sang `bao_tri` để bảo toàn lịch sử đơn & doanh thu.
- **Danh sách API:**
  - `GET /api/staff/vehicles` — Danh sách toàn bộ xe kèm thống kê nhanh số lượng theo từng trạng thái.
  - `GET /api/staff/vehicles/{maXe}` — Xem chi tiết 1 xe kèm số lượt thuê.
  - `POST /api/staff/vehicles` — Thêm mới xe (`tenXe`, `hangXe`, `bienSo`, `mauSac`, `namSanXuat`, `giaThue`, `loaiXe`, `tinhTrang`, `hinhAnh` / `file_hinh_anh`).
  - `PUT|POST /api/staff/vehicles/{maXe}` — Cập nhật thông tin xe (hỗ trợ cả JSON `PUT` và multipart `POST`).
  - `PATCH /api/staff/vehicles/{maXe}/status` — Đổi nhanh trạng thái xe (`san_sang`, `bao_tri`).
  - `DELETE /api/staff/vehicles/{maXe}` — Xóa xe chưa từng phát sinh đơn thuê.

---

#### PB14: Nhận xe — Xác nhận bàn giao 2 chiều (Phụ trách: Nguyễn Văn Tài — `HandoverController`)
- **Điều kiện tiên quyết:** Đơn đặt xe đang ở trạng thái `PAID` hoặc `CONFIRMED`.
- **Luồng nghiệp vụ 2 chiều linh hoạt:**
  1. **Nhân viên vận hành lập biên bản bàn giao (`POST /api/staff/bookings/{id}/handover`):**
     - Kiểm tra CCCD/GPLX gốc của khách tại quầy, nhập `so_km_nhan`, `muc_xang_nhan`, `phu_kien_giao`, `tinh_trang_nhan`, ảnh hiện trạng (nếu có).
     - Ghi nhận `nv_xac_nhan_giao = true`. Nếu đơn đang `PAID` thì tự động nâng lên `CONFIRMED`.
     - **Tùy chọn thực tế tại quầy (`xac_nhan_tai_quay = true`):** Trong trường hợp khách nhận trực tiếp tại quầy và ký xác nhận ngay cùng nhân viên (hoặc khi cần demo nhanh), hệ thống đồng thời ghi nhận `kh_xac_nhan_nhan = true`, `thoi_gian_nhan_thuc_te = now()` và chuyển thẳng đơn sang **`IN_PROGRESS`**.
     - Nếu `xac_nhan_tai_quay = false` (mặc định chuẩn 2 chiều): Đơn chờ khách hàng bấm xác nhận trên ứng dụng.
  2. **Khách hàng xác nhận nhận xe (`POST /api/bookings/{id}/confirm-pickup`):**
     - Chủ đơn xem thông tin biên bản bàn giao nhân viên đã lập (`GET /api/bookings/{id}/handover`), đối chiếu đúng tình trạng thực tế và bấm xác nhận.
     - Hệ thống cập nhật `kh_xac_nhan_nhan = true`, `thoi_gian_nhan_thuc_te = now()`, chuyển `Booking.status = 'IN_PROGRESS'` và đảm bảo `Xe.tinhTrang = 'dang_thue'`.
- **Danh sách API:**
  - `GET /api/bookings/{id}/handover` — Xem chi tiết biên bản giao/nhận xe của đơn (Chủ đơn hoặc Nhân viên/Admin).
  - `POST /api/staff/bookings/{id}/handover` — Nhân viên lập/cập nhật biên bản giao xe & xác nhận giao.
  - `POST /api/bookings/{id}/confirm-pickup` — Khách hàng xác nhận đã nhận bàn giao xe -> `IN_PROGRESS`.

---

#### PB15: Trả xe & PB16: Kiểm tra xe (Phụ trách: Nguyễn Đàm Minh Tài — `VehicleReturnController`)
- **Điều kiện tiên quyết:** Đơn đặt xe đang ở trạng thái `IN_PROGRESS`.
- **Luồng nghiệp vụ khép kín:**
  1. **Khách hàng báo trả xe (`PB15` — `POST /api/bookings/{id}/request-return`):**
     - Khi kết thúc chuyến đi, khách hàng nhấn **"Trả xe"** trên màn hình đơn đang thuê (kèm ghi chú nếu có).
     - Hệ thống cập nhật `kh_yeu_cau_tra = true`, `thoi_gian_yeu_cau_tra = now()` để nhân viên vận hành thấy thông báo khách mang xe tới trả. *(Lưu ý: Nhân viên cũng có thể tiếp nhận trả xe trực tiếp tại quầy ngay cả khi khách quên bấm trước trên web).*
  2. **Nhân viên kiểm tra xe khi trả (`PB16` — `POST /api/staff/bookings/{id}/inspect-return`):**
     - Nhân viên mở biên bản đối chiếu thông số lúc giao (`so_km_nhan`, `muc_xang_nhan`, `phu_kien_giao`, `tinh_trang_nhan`) và nhập thông số thực tế lúc trả:
       - `so_km_tra` (bắt buộc `>= so_km_nhan` nếu có nhập `so_km_nhan`), `muc_xang_tra`, `phu_kien_tra_du`, `tinh_trang_tra`, `hinh_anh_tra` (nếu có), `ket_luan_kiem_tra` (`'binh_thuong'`, `'phat_sinh_phu_phi'`, `'hu_hong_can_bao_tri'`).
     - Hệ thống tự động tính `so_gio_tre`: nếu `thoi_gian_tra_thuc_te` vượt quá `bookings.end_date` trên **30 phút** (thời gian ân hạn chuẩn thực tế), tính làm tròn lên theo giờ (`ceil((late_minutes - 30) / 60)` hoặc tính tổng số giờ trễ vượt mốc).
     - **Xử lý tự động sau kiểm tra:**
       - Nếu `ket_luan_kiem_tra === 'binh_thuong'` (và không có khoản phụ phí chưa thanh toán): Tự động chốt `Booking.status = 'COMPLETED'` và giải phóng `Xe.tinhTrang = 'san_sang'`.
       - Nếu `ket_luan_kiem_tra === 'phat_sinh_phu_phi'`: Giữ đơn ở `IN_PROGRESS` để chuyển sang bước ghi nhận & thu **Phụ phí (`PB17`)**.
       - Nếu `ket_luan_kiem_tra === 'hu_hong_can_bao_tri'`: Tự động đánh dấu khi đơn kết thúc sẽ chuyển `Xe.tinhTrang = 'bao_tri'` (đưa xe vào xưởng sửa chữa, không mở bán cho khách tiếp theo).
- **Danh sách API:**
  - `GET /api/staff/returns` — *(Nhân viên/Admin)* Danh sách đơn đang thuê (`IN_PROGRESS`) kèm bộ lọc `ALL` | `cho_kiem_tra` | `cho_thu_phu_phi` | `qua_han`.
  - `POST /api/bookings/{id}/request-return` — Khách hàng xác nhận yêu cầu trả xe (`PB15`).
  - `POST /api/staff/bookings/{id}/inspect-return` — Nhân viên ghi nhận kết quả kiểm tra xe khi trả (`PB16`), trả kèm gợi ý phụ phí tự động (`goi_y_phu_phi`).
  - `POST /api/staff/bookings/{id}/finalize-return` — Nhân viên chốt hoàn tất đơn sau khi kiểm tra (khi không còn phụ phí chưa thanh toán).

---

#### PB17: Xử lý phụ phí (Phụ trách: Kiều Văn Quốc — `SurchargeController`)
- **Phân quyền:** Nhân viên/Admin lập & xác nhận thu; Khách hàng (chủ đơn) xem được danh sách phụ phí & mã VietQR của đơn mình.
- **Luồng nghiệp vụ:**
  1. **Ghi nhận phụ phí (`POST /api/staff/bookings/{id}/surcharges`):**
     - Nhân viên thêm một hoặc nhiều khoản phụ phí cho đơn (`loai_phu_phi`: `qua_gio`, `thieu_xang`, `hu_hong`, `ve_sinh`, `vi_pham_hop_dong`, `khac`; `ten_phu_phi`; `so_tien`; `ghi_chu`).
     - Hệ thống tự động sinh mã chuyển khoản gộp cho toàn bộ phụ phí chưa thanh toán của đơn là `PHUPHI{booking_id}` và trả kèm link ảnh VietQR động (cùng tài khoản MBBank cấu hình SePay).
  2. **Hai phương thức thanh toán phụ phí linh hoạt:**
     - **Cách 1 — Thu tiền mặt trực tiếp tại quầy (`POST /api/staff/bookings/{id}/surcharges/confirm-cash`):** Nhân viên thu tiền mặt từ khách và bấm 1 click xác nhận -> chuyển toàn bộ phụ phí chưa thu của đơn sang `da_thanh_toan` (`phuong_thuc_thanh_toan = 'tien_mat'`).
     - **Cách 2 — Quét mã VietQR & Đối soát SePay (`POST /api/bookings/{id}/surcharges/verify-payment`):** Khách quét mã VietQR chuyển khoản với nội dung `PHUPHI{booking_id}` -> hệ thống quét lịch sử giao dịch SePay khớp số tiền tổng phụ phí chưa thu -> tự động chuyển sang `da_thanh_toan` (`phuong_thuc_thanh_toan = 'chuyen_khoan_qr'`) và lưu vết vào `payment_transactions`.
  3. **Hoàn tất đơn sau khi thu đủ phụ phí (`complete_booking = true`):**
     - Ngay khi toàn bộ phụ phí đã thanh toán (và xe đã được kiểm tra trả xe ở `PB16`), hệ thống tự động chuyển `Booking.status = 'COMPLETED'`, đồng thời cập nhật `Xe.tinhTrang` sang `'bao_tri'` (nếu biên bản `PB16` kết luận hư hỏng cần bảo trì) hoặc giải phóng về `'san_sang'`.
- **Danh sách API:**
  - `GET /api/bookings/{id}/surcharges` — Lấy danh sách phụ phí, tổng tiền phụ phí và thông tin VietQR `PHUPHI{id}`.
  - `POST /api/staff/bookings/{id}/surcharges` — Nhân viên thêm khoản phụ phí mới.
  - `DELETE /api/staff/surcharges/{surchargeId}` — Nhân viên xóa khoản phụ phí nhập nhầm (khi còn `chua_thanh_toan`).
  - `POST /api/staff/bookings/{id}/surcharges/confirm-cash` — Nhân viên xác nhận đã thu tiền mặt phụ phí & hoàn tất đơn.
  - `POST /api/bookings/{id}/surcharges/verify-payment` — Đối soát thanh toán phụ phí tự động qua VietQR / SePay & hoàn tất đơn.

---

### ĐỢT 2 — ĐÁNH GIÁ DỊCH VỤ, QUẢN TRỊ ADMIN & BÁO CÁO THỐNG KÊ

---

#### PB18: Đánh giá dịch vụ & PB19: Quản lý đánh giá (Phụ trách: Đồng Sỹ Trọng — `ReviewController`)
- **Luồng nghiệp vụ `PB18` (Khách hàng):**
  - Chỉ chủ sở hữu đơn thuê đã ở trạng thái **`COMPLETED`** mới được gửi đánh giá.
  - Mỗi `booking_id` chỉ được tạo **1 đánh giá duy nhất** (`so_sao` từ 1 đến 5, `noi_dung` nhận xét). Nếu đã đánh giá rồi -> trả `409 Conflict`.
  - Danh sách đánh giá công khai (`trang_thai_hien_thi = true`) và điểm sao trung bình (`average_rating`, `total_reviews`) được hiển thị trên trang Chi tiết xe.
- **Luồng nghiệp vụ `PB19` (Nhân viên vận hành):**
  - Nhân viên/Admin xem toàn bộ đánh giá trong hệ thống, lọc theo `so_sao`, lọc đánh giá chưa phản hồi (`unreplied`), tìm kiếm theo tên khách / tên xe / mã đơn.
  - Nhân viên gửi hoặc cập nhật `phan_hoi` chính thức của cửa hàng cho đánh giá của khách, hoặc ẩn/hiện đánh giá vi phạm tiêu chuẩn cộng đồng (`trang_thai_hien_thi`).
- **Danh sách API:**
  - `GET /api/vehicles/{maXe}/reviews` — *(Public)* Lấy danh sách đánh giá hiển thị và thống kê số sao của 1 xe.
  - `POST /api/bookings/{id}/review` — *(Khách hàng)* Gửi đánh giá cho đơn thuê đã hoàn thành (`PB18`).
  - `GET /api/staff/reviews` — *(Nhân viên/Admin)* Lấy toàn bộ đánh giá kèm thông tin khách, xe và bộ đếm thống kê (`PB19`).
  - `POST /api/staff/reviews/{id}/reply` — *(Nhân viên/Admin)* Phản hồi đánh giá của khách hàng (`PB19`).
  - `PATCH /api/staff/reviews/{id}/visibility` — *(Nhân viên/Admin)* Ẩn/hiện đánh giá trên trang công khai.

---

#### PB21: Quản lý người dùng — Khách hàng (Phụ trách: Nguyễn Văn Tài — `AdminCustomerController`)
- **Phân quyền:** `auth:sanctum` + `role:admin`
- **Luồng nghiệp vụ:**
  - Admin xem danh sách toàn bộ tài khoản có `vaiTro = 'khach_hang'` (nối bảng `tai_khoans`, `khach_hangs`, `ho_so_xac_thucs`), tìm kiếm theo tên đăng nhập, họ tên, SĐT, email; lọc theo trạng thái tài khoản (`trangThai`: hoạt động / bị khóa) và trạng thái KYC.
  - Xem chi tiết 1 khách hàng kèm lịch sử các đơn thuê xe và tổng chi tiêu của khách đó.
  - Cập nhật thông tin hồ sơ khách hàng (`hoTen`, `ngaySinh`, `soDienThoai`, `email`, `diaChi`).
  - Khóa hoặc mở khóa tài khoản khách hàng (`trangThai = false | true`). Khi khóa tài khoản, hệ thống xóa toàn bộ token đăng nhập hiện hành của tài khoản đó trong bảng `personal_access_tokens` để buộc đăng xuất ngay lập tức.
- **Danh sách API:**
  - `GET /api/admin/customers` — Danh sách tài khoản khách hàng, bộ lọc & thống kê tổng quan.
  - `GET /api/admin/customers/{id}` — Xem chi tiết thông tin khách hàng, giấy tờ KYC và lịch sử đơn thuê.
  - `PUT /api/admin/customers/{id}` — Admin cập nhật thông tin khách hàng.
  - `PATCH /api/admin/customers/{id}/status` — Khóa / Mở khóa tài khoản khách hàng.

---

#### PB22: Quản lý nhân viên (Phụ trách: Trần Công Lâm — `AdminStaffController`)
- **Phân quyền:** `auth:sanctum` + `role:admin`
- **Luồng nghiệp vụ:**
  - Admin xem danh sách các tài khoản nội bộ (`vaiTro IN ('nhan_vien', 'admin')`), tìm kiếm theo tên đăng nhập, họ tên, SĐT, email; lọc theo vai trò và trạng thái hoạt động.
  - **Thêm mới nhân viên vận hành:** Tạo đồng thời bản ghi `tai_khoans` (mã hóa `matKhau`, mặc định `vaiTro = 'nhan_vien'`, `trangThai = true`) và bản ghi thông tin cá nhân `khach_hangs` (`hoTen`, `ngaySinh`, `soDienThoai`, `email`, `diaChi`) trong `DB::transaction`.
  - **Sửa thông tin nhân viên:** Cập nhật thông tin cá nhân và hỗ trợ đặt lại mật khẩu mới (nếu truyền `matKhau`).
  - **Khóa / Mở khóa & Phân quyền tài khoản:**
    - Khóa/mở khóa tài khoản nhân viên (`trangThai = false | true`, thu hồi Sanctum tokens khi khóa).
    - Phân quyền tài khoản giữa `'nhan_vien'` và `'admin'`.
    - **Ràng buộc bảo vệ Admin:** Tuyệt đối chặn Admin tự khóa hoặc tự hạ quyền chính tài khoản đang đăng nhập của mình (`409 Conflict`).
- **Danh sách API:**
  - `GET /api/admin/staff` — Danh sách nhân viên vận hành & quản trị viên.
  - `GET /api/admin/staff/{id}` — Xem chi tiết 1 nhân viên.
  - `POST /api/admin/staff` — Thêm mới tài khoản nhân viên.
  - `PUT /api/admin/staff/{id}` — Sửa thông tin / đặt lại mật khẩu nhân viên.
  - `PATCH /api/admin/staff/{id}/status` — Khóa / Mở khóa tài khoản nhân viên.
  - `PATCH /api/admin/staff/{id}/role` — Phân quyền vai trò (`nhan_vien` / `admin`).

---

#### PB23: Thống kê báo cáo hệ thống (Phụ trách: Kiều Văn Quốc — `AdminStatisticsController`)
- **Phân quyền:** `auth:sanctum` + `role:admin`
- **Luồng nghiệp vụ:**
  - Mở rộng endpoint `GET /api/admin/statistics` (giữ nguyên các key cũ `accounts`, `profiles`, `vehicles` để không gãy giao diện cũ, đồng thời bổ sung đầy đủ dữ liệu báo cáo Sprint 3), hỗ trợ query params lọc thời gian `from_date`, `to_date`, `year` (mặc định năm hiện tại):
    1. **Báo cáo Doanh thu (`revenue`):**
       - `booking_revenue`: Tổng tiền thuê từ các đơn đã thanh toán/hoàn thành (`PAID`, `CONFIRMED`, `IN_PROGRESS`, `COMPLETED`).
       - `surcharge_revenue`: Tổng tiền phụ phí thực thu (`phu_phis.trang_thai_thanh_toan = 'da_thanh_toan'`).
       - `total_revenue = booking_revenue + surcharge_revenue`.
       - `monthly_chart`: Mảng doanh thu 12 tháng trong năm (tách rõ tiền thuê đơn và tiền phụ phí từng tháng để vẽ biểu đồ cột/đường).
    2. **Báo cáo Đơn thuê (`bookings`):**
       - Tổng số đơn thuê và chi tiết số lượng theo từng trạng thái (`PENDING_PAYMENT`, `PAID`, `CONFIRMED`, `IN_PROGRESS`, `COMPLETED`, `CANCELLED`, `EXPIRED`).
       - Tỷ lệ hoàn thành chuyến thuê và tỷ lệ hủy đơn.
    3. **Báo cáo Tình trạng đội xe & Top xe (`vehicles` & `top_vehicles`):**
       - Thống kê đội xe đầy đủ 3 trạng thái chuẩn: `available` (`san_sang`), `rented` (`dang_thue`), `maintenance` (`bao_tri`).
       - `top_vehicles`: Top 5 xe có số lượt thuê hoàn thành và tổng doanh thu cao nhất, kèm điểm đánh giá sao trung bình.
    4. **Chỉ số Chất lượng dịch vụ (`reviews`):**
       - Tổng số lượt đánh giá, điểm trung bình sao toàn hệ thống và tỷ lệ nhân viên đã phản hồi.
- **Endpoint:**
  - `GET /api/admin/statistics?year=2026&from_date=...&to_date=...`

---

## 6. Sơ đồ Luồng Vòng đời Đơn Thuê Hoàn chỉnh (Sprint 2 + Sprint 3)

```mermaid
flowchart LR
    A["PENDING_PAYMENT (Đặt xe - PB08)"] -->|Thanh toán VietQR / SePay - PB09| B["PAID / CONFIRMED"]
    B -->|NV lập biên bản giao & KH xác nhận nhận xe - PB14| C["IN_PROGRESS (Đang thuê)"]
    C -->|KH báo trả xe - PB15| D["Kiểm tra xe khi trả - PB16"]
    D -->|Bình thường, không phụ phí| F["COMPLETED (Mở xe san_sang)"]
    D -->|Có trễ giờ / thiếu xăng / hư hỏng| E["Ghi nhận & Thu phụ phí (Tiền mặt / QR) - PB17"]
    E -->|Đã thanh toán đủ phụ phí| F2["COMPLETED (Xe về san_sang hoặc bao_tri)"]
    F --> G["KH Đánh giá dịch vụ (1-5 sao) - PB18"]
    F2 --> G
    G --> H["NV Xem & Phản hồi đánh giá - PB19"]
```

---

## 7. Quy trình Triển khai & Kiểm thử từng Đợt

1. **Bước 1 — Triển khai Đợt 1 (`PB20`, `PB14`, `PB15`, `PB16`, `PB17`):**
   - Tạo migrations cho bảng `bien_ban_giao_nhans` và `phu_phis`.
   - Cập nhật Middleware kiểm tra tài khoản bị khóa (`trangThai == false`).
   - Xây dựng 4 Controller của Đợt 1 (`StaffVehicleController`, `HandoverController`, `VehicleReturnController`, `SurchargeController`), bổ sung thông tin `handover` & `surcharges` vào chi tiết đơn và đăng ký routes trong `routes/api.php`.
   - Cập nhật `DatabaseSeeder.php` (nạp sẵn dữ liệu mẫu biên bản giao/trả và phụ phí để test ngay) và chạy kiểm thử toàn bộ API Đợt 1.
2. **Bước 2 — Triển khai Đợt 2 (`PB18`, `PB19`, `PB21`, `PB22`, `PB23`):**
   - Tạo migration cho bảng `danh_gias`.
   - Xây dựng `ReviewController`, `AdminCustomerController`, `AdminStaffController` và nâng cấp `AdminStatisticsController` + bổ sung điểm sao trung bình vào `VehicleController`.
   - Nạp dữ liệu mẫu đánh giá & nhân viên bổ sung vào `DatabaseSeeder.php`, kiểm thử toàn diện end-to-end từ `PB14` đến `PB23`.
3. **Bước 3 — Đồng bộ sang `FE_CS403_G` & Chuẩn bị Demo / Git theo 6 thành viên:**
   - Dựa trên API Contract ở Mục 5 để ghép giao diện Vue 3 tương ứng theo từng Đợt.
   - Có thể chia commit theo đúng từng Controller của 6 thành viên để lịch sử đóng góp trên Git khớp 100% với bảng phân công báo cáo giảng viên.
