# API Contract — Sprint 2 (PB08 - PB13): Đặt xe, Thanh toán VietQR, Quản lý đơn & Thuê lại

Mọi API đều trả về định dạng JSON chuẩn:
```json
{
  "status": true,
  "message": "string",
  "data": {}
}
```

---

## 1. Tạo đơn đặt xe (PB08)
- **Endpoint:** `POST /api/bookings`
- **Auth:** `Bearer Token` (`auth:sanctum`)
- **Ràng buộc xác thực hồ sơ thủ công:** Nếu user có `vaiTro = khach_hang`, bắt buộc đã có bản ghi `khach_hangs` và `ho_so_xac_thucs` với `trangThai` là `da_duyet` hoặc `approved` (được nhân viên duyệt thủ công). Nếu chưa đạt -> trả về `403 Forbidden`:
  ```json
  {
    "status": 0,
    "message": "Tài khoản chưa hoàn tất xác thực CCCD/GPLX hoặc hồ sơ chưa được nhân viên duyệt. Vui lòng hoàn tất xác thực trước khi đặt xe.",
    "data": { "verification_required": true, "verification_status": "cho_duyet" }
  }
  ```
- **Request Body:**
  ```json
  {
    "car_id": "MX001",
    "start_date": "2026-11-22T09:00:00",
    "end_date": "2026-11-24T09:00:00",
    "options": [
      { "id": "helmet_pair", "name": "2 Mũ bảo hiểm đạt chuẩn + Áo mưa", "price": 0 },
      { "id": "insurance", "name": "Gói bảo hiểm chuyến đi toàn diện", "price": 30000 }
    ]
  }
  ```
- **Logic:** Kiểm tra `Xe.tinhTrang == 'san_sang'` và không trùng lịch với các đơn ở trạng thái `PENDING_PAYMENT`, `PAID`, `CONFIRMED`, `IN_PROGRESS`. Tính tiền theo ngày 24h (`ceil(seconds / 86400)`, tối thiểu 1 ngày) + phí `options`. Tạo đơn `PENDING_PAYMENT`, mã `THUEXE{id}`, hạn thanh toán **5 phút**, link ảnh QR `https://vietqr.app/img?bank=MBBank&acc=6352083860228&...`.
- **Responses:** `200 OK`, `403 Forbidden` (chưa duyệt hồ sơ), `404 Not Found`, `409 Conflict` (trùng lịch/xe không sẵn sàng), `422 Unprocessable Entity`.

---

## 2. Kiểm tra trạng thái đơn & Thanh toán QR (PB09)
- **Endpoint:** `GET /api/bookings/{id}/status`
- **Auth:** Optional `Bearer Token` (nếu có token, chỉ chủ đơn hoặc `nhan_vien`/`admin` mới xem được)
- **Logic:** Tự động chuyển `PENDING_PAYMENT` quá hạn (`expires_at < now`) sang `EXPIRED` và giải phóng xe. Trả về đầy đủ `payment_info` (`bank_code: "MBBank"`, `account_number: "6352083860228"`, `account_name: "NGUYEN LE MINH TUAN"`, `amount`, `description`, `qr_url` từ `vietqr.app`) và `remaining_seconds`.
- **Responses:** `200 OK`, `403 Forbidden`, `404 Not Found`.

---

## 3. Xác thực đã thanh toán (Quét lịch sử chuyển khoản SePay) & Webhook (PB09)
- **Endpoint chính:** `POST /api/bookings/{id}/verify-payment`
- **Auth:** Optional `Bearer Token`
- **Logic:**
  - Gọi API SePay (`GET https://my.sepay.vn/userapi/transactions/list?account_number=6352083860228`) với `SEPAY_API_TOKEN`.
  - Quét danh sách giao dịch nhận tiền (`amount_in > 0`), kiểm tra nội dung khớp mã đơn `THUEXE{id}` và chưa bị đơn khác sử dụng (`SEPAY_{tx_id}`).
  - Nếu `amount_in >= total_amount` -> cập nhật `Booking.status = 'PAID'`, `Xe.tinhTrang = 'dang_thue'`, lưu log vào `payment_transactions` (`status = 'SUCCESS'`).
  - Nếu `amount_in < total_amount` -> cập nhật `PAYMENT_MISMATCH` (`422`).
- **Endpoint phụ (Webhook đẩy tự động):** `POST /api/payments/webhook`
- **Request Body:**
  ```json
  {
    "bank_trans_id": "MB_12_1732150000000",
    "amount": 350000,
    "trans_description": "Chuyen khoan THUEXE12",
    "booking_id": 12
  }
  ```
- **Logic:**
  - Idempotency theo `bank_trans_id`.
  - Khớp `THUEXE_{id}` / `booking_id`.
  - Nếu `amount < total_amount` -> `PAYMENT_MISMATCH` (`422`).
  - Nếu `amount >= total_amount` -> cập nhật `Booking.status = 'PAID'`, `Xe.tinhTrang = 'dang_thue'`, lưu `payment_transactions`.
- **Responses:** `200 OK`, `400 Bad Request`, `409 Conflict` (hết hạn), `422 Unprocessable Entity`.

---

## 4. Danh sách đơn cá nhân & Lịch sử thuê xe (PB10, PB13)
- **Endpoint:** `GET /api/bookings`
- **Auth:** `Bearer Token` (`auth:sanctum`)
- **Query Params:**
  - `status` (optional): `ALL` | `PENDING_PAYMENT` | `PAID` | `CONFIRMED` | `IN_PROGRESS` | `COMPLETED` | `CANCELLED` | `EXPIRED` | `PAYMENT_MISMATCH`
  - `history` (optional, boolean): `true` / `1` để lọc riêng lịch sử (`COMPLETED`, `CANCELLED`, `EXPIRED`)
- **Responses:** `200 OK` với danh sách đơn kèm `vehicle`, `payment_info`, `ghi_chu`.

---

## 5. Hủy đơn đặt xe — Khách hàng (PB10)
- **Endpoint:** `POST /api/bookings/{id}/cancel`
- **Auth:** `Bearer Token` (`auth:sanctum`)
- **Request Body (optional):**
  ```json
  {
    "ghi_chu": "Thay đổi lịch trình"
  }
  ```
- **Chính sách hủy đơn:**
  1. `PENDING_PAYMENT` / `PAYMENT_MISMATCH`: Hủy tự do, giải phóng xe về `san_sang`.
  2. `PAID` / `CONFIRMED`:
     - Hủy trong vòng 1 giờ đầu sau khi đặt HOẶC trước giờ nhận xe `start_date` >= 7 ngày: **Hoàn 100%**.
     - Hủy trước giờ nhận xe `start_date` >= 24 giờ: **Hoàn 70%**.
     - Còn dưới 24 giờ trước `start_date` (và đã quá 1 giờ sau khi đặt): Trả `409 Conflict`, yêu cầu liên hệ hotline nhân viên.
     - Giải phóng `Xe.tinhTrang = 'san_sang'` và lưu ghi chú hoàn tiền vào `ghi_chu` + trả `data.refund_info`.
  3. `IN_PROGRESS` / `COMPLETED` / `CANCELLED` / `EXPIRED`: Không cho hủy (`409 Conflict`).
- **Responses:** `200 OK`, `403 Forbidden`, `404 Not Found`, `409 Conflict`.

---

## 6. Lấy thông tin thuê lại xe (PB12)
- **Endpoint:** `GET /api/bookings/{id}/rebook-info`
- **Auth:** `Bearer Token` (`auth:sanctum`)
- **Response (`200 OK`):**
  ```json
  {
    "status": true,
    "message": "Xe sẵn sàng để thuê lại.",
    "data": {
      "can_rebook": true,
      "reason": null,
      "source_booking_id": 12,
      "car_id": "MX001",
      "raw_car_id": 1,
      "options": [
        { "id": "helmet_pair", "name": "2 Mũ bảo hiểm đạt chuẩn + Áo mưa", "price": 0 }
      ],
      "vehicle": {
        "maXe": "MX001",
        "tenXe": "Honda Air Blade 160",
        "hangXe": "Honda",
        "bienSo": "43C1-12345",
        "loaiXe": "Tay ga",
        "giaThue": 150000,
        "tinhTrang": "san_sang",
        "hinhAnh": "..."
      }
    }
  }
  ```
- Chỉ cho phép thuê lại (`can_rebook: true`) khi xe còn tồn tại và `tinhTrang === 'san_sang'`. Nếu xe đang được thuê, đang bảo trì hoặc không còn tồn tại -> `can_rebook: false` kèm `reason` cụ thể (`Xe [Tên xe - Biển số] hiện không sẵn sàng để thuê lại...`).

---

## 7. Quản lý toàn bộ đơn đặt xe — Nhân viên vận hành (PB11)
- **Phân quyền:** `auth:sanctum` + `role:nhan_vien,admin`

### 7.1. Danh sách toàn bộ đơn
- **Endpoint:** `GET /api/staff/bookings`
- **Query Params:**
  - `status` (optional): `ALL` hoặc một trạng thái cụ thể
  - `search` (optional): tìm theo mã đơn, `transfer_code`, tên khách (`hoTen`), SĐT (`soDienThoai`), tên xe (`tenXe`), biển số (`bienSo`)
  - `per_page` (optional, default `10`, max `50`)
  - `page` (optional, default `1`)
- **Response (`200 OK`):**
  ```json
  {
    "status": true,
    "message": "Lấy danh sách đơn đặt xe thành công.",
    "data": {
      "items": [
        {
          "id": 12,
          "status": "PAID",
          "transfer_code": "THUEXE_12",
          "total_amount": 300000,
          "ghi_chu": null,
          "customer": {
            "maTaiKhoan": 3,
            "tenDangNhap": "khach1",
            "hoTen": "Nguyễn Văn A",
            "soDienThoai": "0901234567",
            "email": "a@example.com"
          },
          "vehicle": { "maXe": "MX001", "tenXe": "Honda Vision", "bienSo": "43C1-12345" }
        }
      ],
      "pagination": {
        "current_page": 1,
        "last_page": 1,
        "per_page": 10,
        "total": 1
      },
      "summary": {
        "total": 1,
        "PENDING_PAYMENT": 0,
        "PAID": 1,
        "CONFIRMED": 0,
        "IN_PROGRESS": 0,
        "COMPLETED": 0,
        "CANCELLED": 0,
        "EXPIRED": 0,
        "PAYMENT_MISMATCH": 0
      }
    }
  }
  ```

### 7.2. Cập nhật trạng thái đơn
- **Endpoint:** `PATCH /api/staff/bookings/{id}/status`
- **Request Body:**
  ```json
  {
    "status": "CONFIRMED",
    "ghi_chu": "Đã xác nhận thanh toán và chuẩn bị xe giao khách."
  }
  ```
- **Logic:**
  - Không cho chuyển trạng thái đối với đơn đã kết thúc (`COMPLETED`, `CANCELLED`, `EXPIRED`) -> `409 Conflict`.
  - Khi chuyển sang `CANCELLED`, `EXPIRED`, `COMPLETED`: tự động trả `Xe.tinhTrang = 'san_sang'` nếu xe không còn đơn hoạt động nào khác.
  - Khi chuyển sang `PAID`, `CONFIRMED`, `IN_PROGRESS`: cập nhật `Xe.tinhTrang = 'dang_thue'` (nếu xe không ở trạng thái `bao_tri`).
- **Responses:** `200 OK`, `403 Forbidden`, `404 Not Found`, `409 Conflict`, `422 Unprocessable Entity`.


---

# API Contract — Sprint 3 Đợt 1 (PB14, PB15, PB16, PB17, PB20)

Toàn bộ API Sprint 3 tuân thủ kiến trúc `Controller -> FormRequest -> Service -> Model` và format JSON chuẩn theo `.github/instructions.md`:
```json
{
  "status": true,
  "message": "string",
  "data": {}
}
```

---

## 8. Quản lý xe — Nhân viên vận hành (PB20 — Nguyễn Lê Minh Tuấn)
- **Phân quyền:** `auth:sanctum` + `role:nhan_vien,admin`
- **Giá trị `tinhTrang` chuẩn:** `san_sang`, `dang_thue`, `bao_tri`.

### 8.1. Danh sách toàn bộ đội xe
- **Endpoint:** `GET /api/staff/vehicles`
- **Query Params:** `search` (tên xe / biển số / hãng xe), `loaiXe`, `tinhTrang` (`ALL` | `san_sang` | `dang_thue` | `bao_tri`).
- **Response (`200 OK`):** Trả về `data.items` (mỗi xe kèm `maXe`, `ma_xe_so`, `tinhTrang_label`, `tong_luot_thue`, `so_don_dang_hoat_dong`) và `data.summary` (`total`, `san_sang`, `dang_thue`, `bao_tri`).

### 8.2. Chi tiết 1 xe
- **Endpoint:** `GET /api/staff/vehicles/{maXe}` (nhận cả `MX001` hoặc `1`).
- **Responses:** `200 OK`, `404 Not Found`.

### 8.3. Thêm xe mới
- **Endpoint:** `POST /api/staff/vehicles`
- **Request Body (`application/json` hoặc `multipart/form-data`):**
  - `tenXe`, `hangXe`, `bienSo` (unique), `mauSac`, `namSanXuat` (`1990..năm+1`), `giaThue` (`>= 1000`), `loaiXe` (bắt buộc).
  - `tinhTrang` (optional: `san_sang` | `bao_tri`, mặc định `san_sang`), `hinhAnh` (URL) hoặc `file_hinh_anh` (file ảnh tối đa 4MB).
- **Responses:** `201 Created`, `422 Unprocessable Entity`.

### 8.4. Cập nhật thông tin xe
- **Endpoint:** `PUT /api/staff/vehicles/{maXe}` hoặc `POST /api/staff/vehicles/{maXe}` (khi upload `file_hinh_anh`).
- **Request Body:** Các trường tùy chọn `tenXe`, `hangXe`, `bienSo` (unique trừ chính xe đó), `mauSac`, `namSanXuat`, `giaThue`, `loaiXe`, `hinhAnh`, `file_hinh_anh`.
- **Responses:** `200 OK`, `404 Not Found`, `422 Unprocessable Entity`.

### 8.5. Cập nhật nhanh trạng thái xe
- **Endpoint:** `PATCH /api/staff/vehicles/{maXe}/status`
- **Request Body:** `{ "tinhTrang": "san_sang" | "bao_tri" }` (`dang_thue` do hệ thống tự cập nhật theo đơn thuê).
- **Logic:** Chặn `409 Conflict` nếu chuyển sang `bao_tri` khi xe còn đơn đang hoạt động, hoặc chuyển sang `san_sang` khi xe đang được giữ bởi đơn `PAID`/`CONFIRMED`/`IN_PROGRESS`.
- **Responses:** `200 OK`, `404 Not Found`, `409 Conflict`, `422 Unprocessable Entity`.

### 8.6. Xóa xe
- **Endpoint:** `DELETE /api/staff/vehicles/{maXe}`
- **Logic:** Chỉ xóa được xe **chưa từng phát sinh đơn thuê**; nếu xe đã có đơn trong `bookings` thì trả `409 Conflict` và hướng dẫn chuyển sang `bao_tri` để bảo toàn lịch sử đơn & doanh thu.
- **Responses:** `200 OK`, `404 Not Found`, `409 Conflict`.

---

## 9. Nhận xe — Xác nhận bàn giao 2 chiều (PB14 — Nguyễn Văn Tài)

### 9.1. Xem biên bản giao nhận của đơn
- **Endpoint:** `GET /api/bookings/{id}/handover`
- **Auth:** `auth:sanctum` (Chủ đơn hoặc `nhan_vien`/`admin`)
- **Responses:** `200 OK` (gồm `data.booking` và `data.handover` chia 2 nhóm `giao_xe` & `tra_xe`), `403 Forbidden`, `404 Not Found`.

### 9.2. Nhân viên lập biên bản bàn giao xe
- **Endpoint:** `POST /api/staff/bookings/{id}/handover`
- **Auth:** `auth:sanctum` + `role:nhan_vien,admin`
- **Request Body (`application/json` hoặc `multipart/form-data`):**
  ```json
  {
    "so_km_nhan": 12400,
    "muc_xang_nhan": "100%",
    "phu_kien_giao": ["2 mũ bảo hiểm", "Áo mưa", "Giấy đăng ký xe photo"],
    "tinh_trang_nhan": "Xe nguyên vẹn, không trầy xước",
    "hinh_anh_nhan": null,
    "xac_nhan_tai_quay": false
  }
  ```
  - Hỗ trợ `file_hinh_anh_nhan` (ảnh tối đa 4MB).
  - Nếu `xac_nhan_tai_quay = false` (mặc định): Đơn chuyển `CONFIRMED`, chờ khách bấm xác nhận nhận xe.
  - Nếu `xac_nhan_tai_quay = true`: Ghi nhận đồng thời `kh_xac_nhan_nhan = true`, `thoi_gian_nhan_thuc_te = now()`, đơn chuyển thẳng `IN_PROGRESS`.
- **Responses:** `200 OK`, `404 Not Found`, `409 Conflict`, `422 Unprocessable Entity`.

### 9.3. Khách hàng xác nhận đã nhận xe
- **Endpoint:** `POST /api/bookings/{id}/confirm-pickup`
- **Auth:** `auth:sanctum` (Chủ đơn)
- **Logic:** Yêu cầu nhân viên đã lập biên bản (`nv_xac_nhan_giao = true`), cập nhật `kh_xac_nhan_nhan = true`, `thoi_gian_nhan_thuc_te = now()`, chuyển đơn sang `IN_PROGRESS` và giữ `Xe.tinhTrang = 'dang_thue'`.
- **Responses:** `200 OK`, `403 Forbidden`, `404 Not Found`, `409 Conflict`.

---

## 10. Trả xe & Kiểm tra xe khi trả (PB15 & PB16 — Nguyễn Đàm Minh Tài)

### 10.1. Khách hàng gửi yêu cầu trả xe (PB15)
- **Endpoint:** `POST /api/bookings/{id}/request-return`
- **Auth:** `auth:sanctum` (Chủ đơn, đơn đang `IN_PROGRESS`)
- **Request Body (optional):** `{ "ghi_chu": "Tôi đang mang xe ra điểm trả." }`
- **Responses:** `200 OK`, `403 Forbidden`, `404 Not Found`, `409 Conflict`.

### 10.2. Danh sách đơn đang thuê / chờ kiểm tra trả xe (PB15 & PB16)
- **Endpoint:** `GET /api/staff/returns`
- **Auth:** `auth:sanctum` + `role:nhan_vien,admin`
- **Query Params:** `filter` (`ALL` | `cho_kiem_tra` | `cho_thu_phu_phi` | `qua_han`).
- **Response (`200 OK`):** `data.items` (kèm `handover`, `qua_han_tra_xe`, `tong_phu_phi_chua_thu`) và `data.summary`.

### 10.3. Nhân viên kiểm tra xe khi trả (PB16)
- **Endpoint:** `POST /api/staff/bookings/{id}/inspect-return`
- **Auth:** `auth:sanctum` + `role:nhan_vien,admin`
- **Request Body (`application/json` hoặc `multipart/form-data`):**
  ```json
  {
    "so_km_tra": 12550,
    "muc_xang_tra": "75%",
    "phu_kien_tra_du": true,
    "tinh_trang_tra": "Xe sạch đẹp, thiếu 1 mức xăng",
    "ket_luan_kiem_tra": "phat_sinh_phu_phi"
  }
  ```
  - `ket_luan_kiem_tra`: `binh_thuong` | `phat_sinh_phu_phi` | `hu_hong_can_bao_tri`.
  - Hỗ trợ `file_hinh_anh_tra` (ảnh tối đa 4MB) và `thoi_gian_tra_thuc_te` (optional, mặc định `now()`).
  - Tự động tính `so_gio_tre` (miễn phí 30 phút đầu) và trả `data.goi_y_phu_phi` (quá giờ, thiếu xăng, thiếu phụ kiện, hư hỏng).
  - Nếu `ket_luan_kiem_tra === 'binh_thuong'` và không có phụ phí chưa thanh toán -> tự động chuyển đơn sang `COMPLETED` và mở lại `Xe.tinhTrang = 'san_sang'`.
- **Responses:** `200 OK`, `404 Not Found`, `409 Conflict`, `422 Unprocessable Entity` (ví dụ `so_km_tra < so_km_nhan`).

### 10.4. Nhân viên chốt hoàn tất đơn sau kiểm tra
- **Endpoint:** `POST /api/staff/bookings/{id}/finalize-return`
- **Auth:** `auth:sanctum` + `role:nhan_vien,admin`
- **Logic:** Yêu cầu đã kiểm tra xe (`da_kiem_tra_tra_xe = true`) và không còn phụ phí chưa thanh toán. Chuyển đơn sang `COMPLETED`; xe sang `bao_tri` nếu kết luận `hu_hong_can_bao_tri`, ngược lại giải phóng về `san_sang`.
- **Responses:** `200 OK`, `404 Not Found`, `409 Conflict`.

---

## 11. Xử lý phụ phí phát sinh (PB17 — Kiều Văn Quốc)

### 11.1. Xem danh sách phụ phí & mã VietQR phụ phí
- **Endpoint:** `GET /api/bookings/{id}/surcharges`
- **Auth:** `auth:sanctum` (Chủ đơn hoặc `nhan_vien`/`admin`)
- **Response (`200 OK`):** Trả về `items`, `tong_phu_phi`, `da_thanh_toan`, `chua_thanh_toan`, và `payment_info` (chứa `qr_url` VietQR nội dung `PHUPHI{id}` khi còn khoản chưa thanh toán).

### 11.2. Nhân viên ghi nhận khoản phụ phí
- **Endpoint:** `POST /api/staff/bookings/{id}/surcharges`
- **Auth:** `auth:sanctum` + `role:nhan_vien,admin`
- **Request Body:**
  ```json
  {
    "loai_phu_phi": "thieu_xang",
    "ten_phu_phi": "Phụ phí thiếu 1 mức xăng",
    "so_tien": 25000,
    "ghi_chu": "Giao 100%, trả 75%"
  }
  ```
  - `loai_phu_phi`: `qua_gio` | `thieu_xang` | `hu_hong` | `ve_sinh` | `vi_pham_hop_dong` | `khac`.
- **Responses:** `201 Created`, `404 Not Found`, `409 Conflict`, `422 Unprocessable Entity`.

### 11.3. Nhân viên hủy khoản phụ phí nhập nhầm
- **Endpoint:** `DELETE /api/staff/surcharges/{surchargeId}`
- **Auth:** `auth:sanctum` + `role:nhan_vien,admin`
- **Logic:** Chỉ hủy được khoản ở trạng thái `chua_thanh_toan` (chuyển thành `da_huy`).
- **Responses:** `200 OK`, `404 Not Found`, `409 Conflict`.

### 11.4. Nhân viên xác nhận thu phụ phí tiền mặt tại quầy
- **Endpoint:** `POST /api/staff/bookings/{id}/surcharges/confirm-cash`
- **Auth:** `auth:sanctum` + `role:nhan_vien,admin`
- **Logic:** Đánh dấu toàn bộ phụ phí `chua_thanh_toan` của đơn thành `da_thanh_toan` (`tien_mat`); nếu đã kiểm tra trả xe ở PB16 thì tự động hoàn tất đơn (`COMPLETED`) và cập nhật `Xe.tinhTrang` (`bao_tri` hoặc `san_sang`).
- **Responses:** `200 OK`, `404 Not Found`, `409 Conflict`.

### 11.5. Đối soát thanh toán phụ phí qua VietQR / SePay
- **Endpoint:** `POST /api/bookings/{id}/surcharges/verify-payment`
- **Auth:** `auth:sanctum` (Chủ đơn hoặc `nhan_vien`/`admin`)
- **Logic:** Quét giao dịch SePay khớp mã `PHUPHI{id}` và `amount_in >= chua_thanh_toan`, lưu log `PaymentTransaction` (chống trùng lặp `SEPAY_{tx_id}`), đánh dấu `da_thanh_toan` (`chuyen_khoan_qr`) và tự động hoàn tất đơn nếu đã kiểm tra trả xe.
- **Responses:** `200 OK` (`status: true` khi đã thu đủ, `status: false` khi chưa thấy giao dịch), `403 Forbidden`, `404 Not Found`, `422 Unprocessable Entity` (chuyển thiếu tiền), `502 Bad Gateway`.


---

# API Contract — Sprint 3 Đợt 2 (PB18, PB19, PB21, PB22, PB23)

---

## 12. Đánh giá dịch vụ & Quản lý đánh giá (PB18 & PB19 — Đồng Sỹ Trọng)

### 12.1. Xem đánh giá công khai theo xe (Public)
- **Endpoint:** `GET /api/vehicles/{maXe}/reviews`
- **Auth:** Không bắt buộc
- **Response (`200 OK`):** Trả về `vehicle`, `summary` (`total_reviews`, `average_rating`, `rating_breakdown` từ `"5"` đến `"1"`) và `items` (chỉ các đánh giá có `trang_thai_hien_thi = true`, kèm `phan_hoi` của nhân viên nếu có).
- *(Lưu ý: `GET /api/vehicles` và `GET /api/vehicles/{maXe}` cũng đã bổ sung sẵn `average_rating` và `review_count`.)*

### 12.2. Khách hàng gửi đánh giá dịch vụ (PB18)
- **Endpoint:** `POST /api/bookings/{id}/review`
- **Auth:** `auth:sanctum` (Chủ đơn thuê)
- **Request Body:**
  ```json
  {
    "so_sao": 5,
    "noi_dung": "Xe chạy êm, nhân viên hỗ trợ rất nhiệt tình."
  }
  ```
- **Logic:** Chỉ cho phép chủ đơn có `Booking.status === 'COMPLETED'` và chưa từng đánh giá (`unique(booking_id)`).
- **Responses:** `201 Created`, `403 Forbidden`, `404 Not Found`, `409 Conflict` (chưa hoàn thành hoặc đã đánh giá rồi), `422 Unprocessable Entity`.

### 12.3. Nhân viên xem toàn bộ đánh giá (PB19)
- **Endpoint:** `GET /api/staff/reviews`
- **Auth:** `auth:sanctum` + `role:nhan_vien,admin`
- **Query Params:** `so_sao` (`1..5`), `replied` (`replied` | `unreplied`), `visible` (`true` | `false`), `search` (mã đơn, tên khách, tên xe, biển số, nội dung), `per_page` (mặc định `10`, tối đa `50`).
- **Response (`200 OK`):** Trả về `items`, `pagination`, và `summary` (`total`, `visible`, `hidden`, `replied`, `unreplied`, `average_rating`).

### 12.4. Nhân viên phản hồi đánh giá (PB19)
- **Endpoint:** `POST /api/staff/reviews/{id}/reply`
- **Auth:** `auth:sanctum` + `role:nhan_vien,admin`
- **Request Body:** `{ "phan_hoi": "Cảm ơn quý khách đã tin tưởng MotoRent!" }`
- **Responses:** `200 OK`, `404 Not Found`, `422 Unprocessable Entity`.

### 12.5. Nhân viên ẩn / hiện đánh giá công khai (PB19)
- **Endpoint:** `PATCH /api/staff/reviews/{id}/visibility`
- **Auth:** `auth:sanctum` + `role:nhan_vien,admin`
- **Request Body:** `{ "trang_thai_hien_thi": false }`
- **Responses:** `200 OK`, `404 Not Found`, `422 Unprocessable Entity`.

---

## 13. Quản lý người dùng — Khách hàng (PB21 — Nguyễn Văn Tài)
- **Phân quyền:** `auth:sanctum` + `role:admin`

### 13.1. Danh sách khách hàng
- **Endpoint:** `GET /api/admin/customers`
- **Query Params:** `search` (mã TK, tên đăng nhập, họ tên, SĐT, email), `trangThai` (`active` | `locked`), `kyc_status` (`chua_gui` | `cho_duyet` | `da_duyet` | `tu_choi`), `per_page`.
- **Response (`200 OK`):** Trả về `items` (mỗi khách kèm `kyc_status` và `stats`: `tong_don`, `don_hoan_thanh`, `tong_chi_tieu`), `pagination`, và `summary` (`total`, `active`, `locked`, `verified`).

### 13.2. Chi tiết khách hàng & lịch sử đơn
- **Endpoint:** `GET /api/admin/customers/{id}`
- **Responses:** `200 OK` (gồm `taiKhoan`, `khachHang`, `hoSoXacThuc`, `stats`, `bookings`), `404 Not Found`.

### 13.3. Cập nhật thông tin khách hàng
- **Endpoint:** `PUT /api/admin/customers/{id}`
- **Request Body:** Các trường tùy chọn `hoTen`, `ngaySinh`, `soDienThoai`, `email`, `diaChi`.
- **Responses:** `200 OK`, `404 Not Found`, `422 Unprocessable Entity`.

### 13.4. Khóa / Mở khóa tài khoản khách hàng
- **Endpoint:** `PATCH /api/admin/customers/{id}/status`
- **Request Body:** `{ "trangThai": false }` (`false`: khóa, `true`: mở khóa)
- **Logic:** Khi khóa tài khoản (`trangThai = false`), tự động xóa toàn bộ token Sanctum hiện hành để buộc đăng xuất tức thì và trả cờ `has_ongoing_rental` cảnh báo nếu khách đang có đơn `IN_PROGRESS`.
- **Responses:** `200 OK`, `404 Not Found`, `422 Unprocessable Entity`.

---

## 14. Quản lý nhân viên & Phân quyền (PB22 — Trần Công Lâm)
- **Phân quyền:** `auth:sanctum` + `role:admin`

### 14.1. Danh sách nhân viên & quản trị viên
- **Endpoint:** `GET /api/admin/staff`
- **Query Params:** `search`, `vaiTro` (`nhan_vien` | `admin`), `trangThai` (`active` | `locked`), `per_page`.
- **Response (`200 OK`):** `items`, `pagination`, và `summary` (`total`, `nhan_vien`, `admin`, `active`, `locked`).

### 14.2. Chi tiết nhân viên
- **Endpoint:** `GET /api/admin/staff/{id}`
- **Responses:** `200 OK`, `404 Not Found`.

### 14.3. Thêm mới nhân viên vận hành
- **Endpoint:** `POST /api/admin/staff`
- **Request Body:**
  ```json
  {
    "tenDangNhap": "nhanvien03",
    "matKhau": "NhanVien@123",
    "vaiTro": "nhan_vien",
    "hoTen": "Nguyễn Văn Vận Hành",
    "ngaySinh": "1997-05-10",
    "soDienThoai": "0909888777",
    "email": "nv3@motorent.vn",
    "diaChi": "Quận 1, TP.HCM"
  }
  ```
- **Responses:** `201 Created`, `422 Unprocessable Entity`.

### 14.4. Cập nhật thông tin & đặt lại mật khẩu nhân viên
- **Endpoint:** `PUT /api/admin/staff/{id}`
- **Request Body:** Các trường tùy chọn `hoTen`, `ngaySinh`, `soDienThoai`, `email`, `diaChi`, `matKhau` (nếu muốn đặt lại mật khẩu).
- **Responses:** `200 OK`, `404 Not Found`, `422 Unprocessable Entity`.

### 14.5. Khóa / Mở khóa tài khoản nhân viên
- **Endpoint:** `PATCH /api/admin/staff/{id}/status`
- **Request Body:** `{ "trangThai": false }`
- **Logic:** Chặn Admin tự khóa chính tài khoản đang đăng nhập (`409 Conflict`). Khi khóa sẽ thu hồi toàn bộ Sanctum tokens.
- **Responses:** `200 OK`, `404 Not Found`, `409 Conflict`, `422 Unprocessable Entity`.

### 14.6. Phân quyền vai trò tài khoản
- **Endpoint:** `PATCH /api/admin/staff/{id}/role`
- **Request Body:** `{ "vaiTro": "admin" | "nhan_vien" }`
- **Logic:** Chặn Admin tự thay đổi quyền của chính tài khoản đang đăng nhập (`409 Conflict`).
- **Responses:** `200 OK`, `404 Not Found`, `409 Conflict`, `422 Unprocessable Entity`.

---

## 15. Thống kê báo cáo hệ thống (PB23 — Kiều Văn Quốc)
- **Endpoint:** `GET /api/admin/statistics`
- **Auth:** `auth:sanctum` + `role:admin`
- **Query Params (optional):**
  - `year`: Năm vẽ biểu đồ 12 tháng (mặc định năm hiện tại)
  - `from_date`, `to_date` (`YYYY-MM-DD`): Lọc doanh thu, số lượng đơn và top xe theo khoảng ngày
- **Response (`200 OK`):**
  - `filters`: `{ year, from_date, to_date }`
  - `accounts`: `{ total, customers, staff, admins, active, locked }`
  - `profiles`: `{ total, pending, approved, rejected }`
  - `vehicles`: `{ total, available, rented, maintenance }`
  - `bookings`: `{ total, PENDING_PAYMENT, PAID, CONFIRMED, IN_PROGRESS, COMPLETED, CANCELLED, EXPIRED, PAYMENT_MISMATCH, completion_rate, cancellation_rate }`
  - `revenue`: `{ booking_revenue, surcharge_revenue, total_revenue, unpaid_surcharges, year, monthly_chart[12] }`
  - `top_vehicles`: Top 5 xe doanh thu & lượt thuê cao nhất (kèm `review_count`, `average_rating`)
  - `reviews`: `{ total, visible, replied, unreplied, average_rating, reply_rate }`
- **Responses:** `200 OK`, `403 Forbidden`, `422 Unprocessable Entity` (nếu `to_date < from_date`).
