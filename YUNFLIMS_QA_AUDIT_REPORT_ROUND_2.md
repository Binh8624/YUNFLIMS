# YUNFLIMS – Báo cáo QA Audit lượt 2: sửa lỗi và nâng cấp sản phẩm

- Nhánh: `qa/audit-round-2`, tạo từ `qa/audit-round-1` (9e41ac3). Chưa push.
- Ngày: 11/12/2026 (Asia/Ho_Chi_Minh).
- Môi trường kiểm thử: PHP 8.3, MariaDB 10.11, Laravel 12, Chromium (Playwright). Chạy local trong container, không chạm dữ liệu thật.
- Báo cáo lượt 1: `YUNFLIMS_QA_AUDIT_REPORT.md` (70/100).

---

## 1. Tóm tắt

| Hạng mục | Lượt 1 | Lượt 2 |
|---|---|---|
| Lỗi P0 còn mở | 2 (P0-4, P0-5) | 0 lỗi code. P0-5 (sandbox thật) **BLOCKED** vì thiếu khóa sandbox và mạng |
| Lỗi P1 còn mở | 9 | 0 |
| PHPUnit | 148 test, 1.180 assertion | **188 test, 1.471 assertion, 188 PASS** |
| Kiểm thử trình duyệt (Playwright) | 43 khách, 17 nhân viên, 48 bảo mật, 21 admin | 45 khách, 19 nhân viên, 48 bảo mật, 21 admin, 9 nghiệp vụ, **41 luồng mới**. Tất cả PASS |
| Điểm tổng | 70/100 | **83/100** |

Những điểm chính:

- Thanh toán giả lập (mock) không thể bật trên production nữa, kể cả khi `.env` ghi `true`.
- Ghế của khách bỏ dở cổng thanh toán được nhả sau giờ giữ + 5 phút. Tiền đến muộn được ghi `late_success` để hoàn tiền, không bị mất.
- Đã làm thêm:
  - Voucher (web và POS) và hạng thành viên có đổi điểm.
  - Vé PDF.
  - Khu nhân viên riêng, có mở ca, giao ca và hóa đơn 80mm.
  - Báo cáo admin đầy đủ (vé, đồ ăn, giảm giá, lấp đầy, nhân viên), có xuất CSV.
  - Giám sát hệ thống và sao lưu DB.
- Thanh toán VNPay/MoMo **chưa chạy với sandbox thật**. Code và checklist đã sẵn sàng (mục 7).

---

## 2. Lỗi đã sửa

| ID | Lỗi (lượt 1) | Cách sửa | Kiểm chứng |
|---|---|---|---|
| P0-4 | Cổng mock bật được ở production | `PaymentService::mockAllowed()` luôn trả `false` khi `APP_ENV=production`. `enabledGateways()` bỏ mock. `MockGateway::verifyCallback` coi chữ ký là sai. Trang checkout/simulate trả 404. `.env.example` đặt `PAYMENT_MOCK_ENABLED=false` | `MockPaymentProductionLockTest` (3 test): danh sách cổng, khởi tạo, checkout và webhook ký đúng đều bị chặn |
| P0-5 | Chưa xác minh VNPay/MoMo | Thêm lệnh `php artisan payments:check-config`: kiểm tra khóa, URL sandbox hay production, `APP_URL` public/https, return/IPN URL. Thêm `docs/PAYMENT_SANDBOX_CHECKLIST.md` (9 kịch bản). MoMo gửi `orderExpireTime` theo giờ giữ ghế | **BLOCKED** (mục 7). Không giả lập kết quả sandbox |
| P1-1 | Bỏ dở cổng làm ghế bị khóa tới 30 phút | `payments:reconcile` luôn hỏi cổng trước. Ghế chỉ được nhả khi cổng trả lời hợp lệ "đang chờ" và đã quá `hold_expires_at` + `PAYMENT_HOLD_GRACE_MINUTES` (mặc định 5 phút). Nếu cổng không trả lời, ghế giữ tới mốc 30 phút như cũ. Callback thành công đến sau khi đã nhả: outcome `late_success`, đơn vẫn hủy, admin thấy để hoàn tiền | `ReconcilePaymentsTest` (+3 test). Playwright nghiệp vụ: "Bỏ dở cổng thanh toán" ra `cancelled/timeout` |
| P1-2 | Tạo phim để trống Nhãn gây 500 | Nhãn mặc định theo trạng thái (ĐANG CHIẾU / SẮP CHIẾU / NGỪNG CHIẾU) | `Round2FixesTest` |
| P1-3 | Flash hiển thị 2 lần | Partial `partials/flash` chỉ render trong layout. Bỏ khối trùng ở 22 view con | `Round2FixesTest`, ảnh chụp |
| P1-4 | Biên lai POS thiếu tiền đồ ăn, tên khách sai | `Booking::grandTotal()` = vé + đồ ăn − giảm giá. `customerDisplayName()` dùng `customer_name` cho khách quầy. Áp dụng cho trang khách, nhân viên, admin, dashboard | `Round2FixesTest`, Playwright POS (270.000 = 160.000 + 110.000) |
| P1-5 | Thiếu header bảo mật | Đăng ký `SecurityHeaders` cho nhóm web: CSP, `X-Frame-Options: SAMEORIGIN`, nosniff, Referrer-Policy, `Permissions-Policy: camera=(self)` (máy soát QR vẫn dùng được camera), HSTS khi chạy https. CSP `form-action` cho phép host cổng thanh toán đang bật | `curl -I`, Playwright bảo mật |
| P1-6 | Thông báo validate tiếng Anh | Thêm `lang/vi` (validation, auth, passwords, pagination). Đặt `APP_LOCALE=vi` | `Round2FixesTest` |
| P1-7 | Quản lý chi nhánh không quản được phòng và suất chiếu | Quản lý chi nhánh có `manage_cinema`, **chỉ trong các rạp được phân công** (`cinema_user`). Trình tạo lịch tự động lọc phòng theo rạp và trả 403 nếu gửi phòng ngoài phạm vi. Không có quyền toàn hệ thống | `Round2FixesTest`, ma trận quyền (mục 5.3) |
| P1-8 | Trang chọn ghế: thanh tổng đè nội dung, mobile phải cuộn xa | Thẻ phim thu gọn. Chú thích dùng mẫu ghế thật kèm giá, đặt trên màn hình. Thêm đệm dưới cho thanh tổng. Ghế mobile 34px. Màu "người khác đang giữ" đổi sang tím | Ảnh `mobile-seats.jpg`: sơ đồ ghế hiện ngay màn hình đầu |
| P1-9 | Giới hạn đăng nhập theo IP | `RateLimiter::for('login')`: 5 lần/phút theo email + IP, 30 lần/phút theo IP | `QaAuditRegressionTest`, Playwright brute force (429 ở lần 6) |
| U4/U5/U8 (P2) | Bảng ghế đơn POS bị bóp. Khu nhân viên dùng header khách. Bán đồ ăn bắt chọn rạp | Mục 3.4 | `StaffAreaRound2Test` |
| P2-1 (một phần) | Phụ thuộc CDN | Bootstrap 5.3.3 và Bootstrap Icons 1.11.3 đóng gói qua Vite (`resources/css/vendor.css`). Không còn gọi jsdelivr | Build OK. Trang chạy không cần Internet |

---

## 3. Tính năng mới

### 3.1 Voucher (dùng lại bảng `promotions` và `promotion_usages`)

- Hỗ trợ:
  - Giảm theo % (có mức trần) hoặc số tiền cố định.
  - Giới hạn tổng lượt và lượt mỗi khách.
  - Ngày bắt đầu/kết thúc và đơn tối thiểu.
  - Phạm vi theo phim, sản phẩm đồ ăn, phần áp dụng (vé, đồ ăn, cả đơn).
  - Kênh: web, quầy hoặc cả hai. Hạng thành viên tối thiểu.
- Chống dùng vượt lượt:
  - Lượt dùng được giữ ngay khi áp mã, trong transaction có `lockForUpdate` trên dòng promotion.
  - Lượt được trả lại khi đơn hủy hoặc hết hạn.
  - Không đổi mã khi đang có giao dịch online chờ.
- Web: ô nhập mã ở trang thanh toán, nút chọn nhanh "Voucher của bạn". Số tiền gửi cổng = vé + đồ ăn − giảm.
- POS: ô mã giảm giá. Chỉ nhận mã kênh "quầy" hoặc "cả hai".
- Admin: trang "Mã giảm giá" (quyền `manage-content`). Sau khi mã đã được dùng thì khóa không cho sửa mã và loại giảm.

### 3.2 Hạng thành viên và điểm

- Hạng theo điểm tích lũy trọn đời (`users.lifetime_points`, được tính lại từ lịch sử điểm cũ):
  - Thành viên mới
  - Silver 300 (x1,1)
  - Gold 1.000 (x1,2)
  - Platinum 2.000 (x1,5)
- Đổi điểm không làm tụt hạng.
- Điểm tính trên số tiền thực trả, theo quy tắc làm tròn có sẵn (`round`, tối thiểu 10 điểm).
- Callback lặp không cộng điểm 2 lần (có test).
- Trang `/membership` gồm:
  - Điểm khả dụng, điểm trọn đời, tiến độ lên hạng, quyền lợi.
  - Lịch sử điểm.
  - Đổi quà: voucher 50k (300 điểm), combo miễn phí (400 điểm), giảm 20% (600 điểm). Mỗi lần đổi tạo voucher cá nhân `YFP-…`, dùng 1 lần, hạn 30 ngày.
  - Nút đổi bị khóa khi không đủ điểm.

### 3.3 Vé điện tử PDF

- Dùng `barryvdh/laravel-dompdf` ^3.1, font DejaVu Sans nên hiển thị đủ tiếng Việt.
- Nội dung vé:
  - Mã đặt vé, phim, rạp/phòng/địa chỉ, giờ chiếu, định dạng, phân loại tuổi.
  - Mỗi ghế một QR PNG kèm mã vé.
  - Đồ ăn kèm QR nhận hàng riêng.
  - Bảng tiền: vé, đồ ăn, giảm giá, tổng.
- QR trỏ đúng URL soát vé hiện có, nên mỗi vé vẫn chỉ quét được 1 lần.
- Tải vé:
  - Khách: `/bookings/{id}/ticket.pdf`, chỉ chủ đơn và chỉ đơn đã thanh toán.
  - Nhân viên: `/staff/bookings/{id}/ticket.pdf`, chỉ rạp được phân công.
- Nút "Gửi lại email" giữ nguyên.

### 3.4 Khu vực nhân viên

- Layout riêng `layouts/staff`:
  - Thanh điều hướng theo quyền: Tổng quan, Bán vé, Đồ ăn, Soát vé, Đơn vé, Lịch chiếu, Báo cáo ca, Giao ca.
  - Hiển thị rạp được phân công.
  - Không có menu và nút đặt vé của khách.
- POS nhanh hơn:
  - Tự chọn rạp khi nhân viên chỉ có 1 rạp.
  - Đổi rạp, ngày hoặc suất là tự tải sơ đồ ghế, không cần bấm nút.
- Mở ca / giao ca (bảng mới `staff_shifts`):
  - Mở ca: nhập tiền đầu ca. Mỗi người chỉ mở được 1 ca (khóa dòng).
  - Trong ca: số liệu trực tiếp (đơn vé, vé, đồ ăn, giảm giá, tiền mặt, vé đã soát).
  - Đóng ca: nhập tiền đếm thực tế, chọn người nhận ca cùng rạp. Hệ thống chốt số liệu và tính chênh lệch, rồi in phiếu bàn giao.
  - Tiền mặt dự kiến = đầu ca + (vé tại quầy − giảm giá) + đồ ăn thu tại quầy.
  - Quyền: người bán vé hoặc đồ ăn. Soát vé không có ca thu ngân. Quản lý xem các ca trong rạp mình.
- Hóa đơn nhiệt 80mm `/staff/bookings/{id}/receipt`: tự mở hộp thoại in, có tiền vé, đồ ăn, giảm giá, phương thức.
- Báo cáo ca:
  - Thêm "Giảm giá voucher" và "Thực thu".
  - Thêm bảng **doanh thu đồ ăn theo sản phẩm** (số lượng, doanh thu, tỷ trọng).
  - Lịch sử bán và lịch sử soát vé đã có từ trước.
- Bảng ghế trang chi tiết đơn: mã vé không làm vỡ dòng, cột "Soát" hiển thị 2 dòng.

### 3.5 Báo cáo và dashboard admin (chỉ dữ liệu thật)

- Service `App\Services\Reports\BusinessReport`, mọi truy vấn giới hạn trong rạp được phân công:
  - Thẻ tổng: thực thu, tiền vé (số vé, số đơn), tiền đồ ăn, giảm giá, giá trị trung bình.
  - Biểu đồ xếp chồng vé + đồ ăn theo **ngày / tuần / tháng**, có nút chọn nhanh (hôm nay, 7 ngày, tháng này, 12 tuần, 12 tháng).
  - Theo rạp: vé, đồ ăn, giảm giá, thực thu.
  - Top phim (đơn, vé, tiền) và top đồ ăn.
  - Lấp đầy theo phòng và theo suất chiếu: ghế đã bán chia sức chứa của các suất trong kỳ.
  - Hoạt động nhân viên: đơn vé quầy, đơn đồ ăn, vé đã soát.
  - **Giao dịch cần chú ý**: online đang chờ (có cảnh báo quá 30 phút) và `late_success` cần hoàn tiền.
  - Xuất CSV (UTF-8 BOM, mở được bằng Excel) với 7 mục, có chống CSV injection.
- Dashboard:
  - "Thực thu hôm nay/tháng" = vé + đồ ăn − giảm giá.
  - Thêm thẻ "Giao dịch online đang chờ".
  - Panel "Tình trạng hệ thống", chỉ super admin thấy.

---

## 4. Kỹ thuật

| Hạng mục | Đã làm |
|---|---|
| Đóng gói tài nguyên | Bootstrap và Icons qua Vite (mục 2) |
| Ảnh poster | Thêm `loading="lazy" decoding="async"` cho danh sách. Ảnh nền hero đổi từ `original` sang `w1280` (TMDB). Poster vẫn là link ngoài, xem đề xuất |
| N+1 | Bật `Model::preventLazyLoading()`: ném lỗi khi chạy test, chỉ ghi log ở dev, tắt ở production. Quét 50 trang với dữ liệu dev, tìm và sửa 3 chỗ N+1: `/admin/bookings` (đổi sang `withCount`), `/` (thiếu `format`), `/staff/reports` (thiếu `user`). Sau khi sửa không còn cảnh báo |
| Phân trang | Đã rà các trang danh sách. Danh sách lớn đều đã `paginate`. Lịch sử ca mới phân trang 15 |
| Cache | `CatalogCache` cache thể loại, thành phố, định dạng dùng ở bộ lọc trong 10 phút. Tự xóa khi Movie, Cinema hoặc Format thay đổi. **Cố ý không cache** ghế, suất chiếu và giá để tránh bán sai |
| Hàng đợi email | Giữ nguyên `SendConfirmationEmail` qua queue. `system:health` báo job chờ quá 10 phút, job thất bại, email lỗi hoặc treo |
| Scheduler | `payments:reconcile` ghi nhịp tim. `system:health` báo LỖI nếu quá 5 phút không chạy |
| Sao lưu DB | Lệnh `php artisan db:backup` (mysqldump `--single-transaction` + gzip, giữ 14 bản), lịch chạy 02:00 mỗi ngày. Cấu hình `BACKUP_PATH`, `BACKUP_MYSQLDUMP` (Laragon: đường dẫn `mysqldump.exe`). **Đã thử khôi phục** bản sao lưu vào DB tạm: số bản ghi khớp (22 booking, 10 user, 12 payment) |
| Logging | Kênh `payments` (file theo ngày, giữ 90 ngày) ghi mỗi sự kiện thanh toán: cổng, nguồn, mã đơn, trạng thái, chữ ký hợp lệ, kết quả. Không ghi payload hay chữ ký |
| Giám sát | Lệnh `php artisan system:health` (exit code khác 0 khi có LỖI) và panel trên dashboard |
| Chia nhỏ code | Tách CSS dùng chung ra `partials/base-styles` để 2 layout cùng dùng. **Không tách `BookingController`** (khoảng 800 dòng): việc tách không đổi hành vi, rủi ro hỏi quy cao trong lượt có nhiều thay đổi thanh toán. Đề xuất làm ở lượt riêng (mục 9) |

---

## 5. Kết quả kiểm thử

### 5.1 PHPUnit

`php artisan test`: **188/188 PASS, 1.471 assertion** (khoảng 14 giây). Toàn bộ test cũ vẫn chạy và không bỏ test nào. Đã chạy lại sau mỗi bước.

| Bộ test mới / mở rộng | Số test | Nội dung |
|---|---|---|
| MockPaymentProductionLockTest | 3 | P0-4 |
| ReconcilePaymentsTest (+3) | 7 | P1-1: nhả ghế sau thời gian ân hạn, cổng không trả lời thì giữ ghế, `late_success` |
| Round2FixesTest | 8 | P1-2 đến P1-9 |
| VoucherAndLoyaltyTest | 10 | %, trần, kênh, giới hạn lượt, trả lượt khi hủy, POS, tier, đổi điểm, không cộng điểm 2 lần |
| TicketPdfTest | 4 | PDF thật (`%PDF-`, có ảnh QR), IDOR, đơn chưa thanh toán, phạm vi rạp của nhân viên |
| StaffAreaRound2Test | 5 | Layout nhân viên, tự chọn rạp, tính tiền ca (voucher + đồ ăn), quyền ca, hóa đơn, báo cáo đồ ăn |
| AdminBusinessReportTest | 3 | Tổng vé + đồ ăn − giảm giá trong phạm vi rạp, lấp đầy, nhân viên, giao dịch chờ, CSV |
| OperationsHealthTest | 4 | Nhịp tim scheduler, `db:backup` thật và xoay vòng, xóa cache, panel chỉ cho super admin |
| QaAuditRegressionTest (lượt 1) | 5 | Vẫn PASS |

Migration mới đã chạy migrate, rollback rồi migrate lại trên DB test, và migrate trên DB dev (giữ nguyên 22 booking, 10 user). Đã dump DB dev trước khi migrate.

### 5.2 Trình duyệt (Playwright, server `php artisan serve`, dữ liệu dev)

| Bộ | Kết quả | Ghi chú |
|---|---|---|
| Khách (desktop + iPhone 13) | 45/45 PASS | Tìm phim, giữ ghế, thêm combo, thanh toán mock, QR, gửi lại email, mobile không tràn ngang, không lỗi JS/5xx |
| Nhân viên | 19/19 PASS | POS 2 vé + đồ ăn (UI 270.000 = server). Hai nhân viên chọn cùng ghế: người thứ 2 bị chặn. Tự cập nhật ghế qua polling. Đồ ăn (chuẩn bị, sẵn sàng). Soát vé sai suất, lần 1, lần 2 báo "ĐÃ SỬ DỤNG", mã giả, sai loại mã. Giao đồ ăn 1 lần. Checker bị chặn POST POS |
| Bảo mật | 48 PASS | IDOR, CSRF, brute force (429), lộ file, input lạ, giá giả từ client, double-click giữ ghế và thanh toán, giả webhook, XSS, mass assignment. Header CSP/XFO đã có |
| Admin | 21/21 PASS | Chặn poster `javascript:`, upload file PHP giả ảnh, tạo phim/phòng/suất |
| Nghiệp vụ | 9 PASS | Nhả ghế hết hạn, giá chốt khi admin đổi giá, snapshot combo, tổng = vé + đồ ăn, bỏ dở cổng thì nhả ghế, chặn xóa phim/phòng đang dùng |
| **Luồng mới lượt 2** | **41/41 PASS** | Xem dưới |

Luồng mới đã chạy thật trên trình duyệt:

1. Khách và voucher:
   - Admin tạo 2 voucher qua giao diện (web 20% trần 50k, quầy 15k).
   - Khách áp mã quầy trên web bị từ chối ("Mã chỉ dùng tại quầy").
   - Áp mã web: 160.000 → giảm 32.000. Số tiền gửi cổng 128.000.
   - Sau khi thanh toán, điểm 161 → 174 (128.000đ làm tròn 13 điểm theo quy tắc có sẵn).
2. PDF và thành viên:
   - Tải PDF (1,1 MB, `%PDF-`). Khách khác tải PDF vé đó: 403.
   - Trang thành viên hiển thị đúng điểm. Nút đổi quà bị khóa khi chưa đủ điểm.
3. Nhân viên:
   - Mở ca 300.000. POS tự chọn rạp và tự tải ghế khi chọn suất.
   - Bán 2 vé + 1 đồ ăn + voucher quầy (giảm 15.000), in hóa đơn 80mm.
   - Đóng ca: dự kiến 540.000, đếm 540.000, chênh lệch 0. In phiếu bàn giao.
4. Mobile: 7 trang nhân viên/khách không tràn ngang.
5. Admin:
   - Báo cáo tuần đủ các phần. CSV có đủ mục.
   - Dashboard có panel tình trạng hệ thống. Không lỗi JS/5xx.
6. Quyền trang mới:
   - Checker, content staff, khách vào `/staff/shifts`: 403.
   - Quản lý chi nhánh, người bán vào `/admin/promotions`: 403.
   - Content staff vào `/admin/promotions`: 200. Quản lý vào `/staff/shifts`: 200.

Ảnh chụp trong `docs/qa/screenshots/round2/`.

### 5.3 Ma trận quyền (chạy lại, 6 tài khoản × 26 trang)

Kết quả khớp thiết kế. Thay đổi so với lượt 1: quản lý chi nhánh vào được `/admin/cinemas`, `/admin/rooms`, `/admin/showtimes`, `/admin/showtimes/auto` (chỉ thấy rạp của mình). Người bán vé, soát vé, content staff vẫn không vào được trang admin ngoài phạm vi.

### 5.4 Laravel log

Trong các lượt chạy trình duyệt không có lỗi `ERROR`. Các dòng `testing.ERROR` trong log đều đến từ test cố ý mô phỏng lỗi (SMTP từ chối, MoMo từ chối).

### 5.5 Đã kiểm chứng điều kiện hoàn thành

| Điều kiện | Kết quả |
|---|---|
| Không còn P0 | Không còn lỗi P0 trong code. P0-5 là kiểm thử sandbox, **BLOCKED** do điều kiện bên ngoài |
| P1 sửa hết hoặc BLOCKED có lý do | 9/9 đã sửa và có test |
| Thanh toán không làm giả được | Chữ ký, số tiền, chống lặp, mock khóa ở production, giả IPN bị chặn |
| Không bán trùng ghế | Unique index `active_seat_key`, khóa dòng. Playwright 2 nhân viên và double-click |
| QR dùng 1 lần | Vé và đồ ăn: lần 2 báo "ĐÃ SỬ DỤNG" |
| Đơn hàng chính xác | Tổng = vé + đồ ăn − giảm giá, khớp ở trang khách, POS, hóa đơn, PDF, cổng, báo cáo, ca |
| Mobile dùng được | Không tràn ngang. Sơ đồ ghế hiện ngay màn hình đầu |
| Không làm hỏng tính năng cũ | 148 test cũ và toàn bộ kịch bản trình duyệt lượt 1 vẫn PASS |

---

## 6. File thay đổi và migration

10 commit trên `qa/audit-round-2`: 1682e1b, 7e78541, 9c4218b, 7b6ad64, 956dd49, 7f9c8f3, 3040636, 9aa45d1, 953b47a, b942f19.

117 file: 42 file mới, 75 file sửa (không tính ảnh chụp).

**Migration mới (chỉ thêm, không xóa hay sửa dữ liệu cũ, có `hasColumn`/`hasTable` guard):**

- `2026_12_11_000001_add_vouchers_and_member_tiers.php`:
  - `promotions` thêm `movie_id`, `concession_product_id`, `channel`, `min_member_tier`, `owner_user_id`, `source`.
  - `bookings` thêm `promotion_id`, `discount_amount`.
  - `users` thêm `lifetime_points` (tính lại từ lịch sử điểm).
  - `loyalty_point_transactions` thêm `promotion_id`.
- `2026_12_11_000002_create_staff_shifts_table.php`: bảng `staff_shifts`.

**Gói mới:**

- Composer: `barryvdh/laravel-dompdf` ^3.1.
- npm: `bootstrap` 5.3.3, `bootstrap-icons` 1.11.3.

**File mới chính:**

- `app/Services/Promotion/PromotionService.php`
- `app/Services/Reports/BusinessReport.php`
- `app/Services/Staff/ShiftSummary.php`
- `app/Services/Ticket/TicketPdfService.php`
- `app/Support/CatalogCache.php`, `app/Support/SystemHealth.php`
- Controllers: `BookingPromotionController`, `MembershipController`, `Admin/PromotionController`, `Staff/ShiftController`
- Lệnh: `payments:check-config`, `system:health`, `db:backup`
- Config: `config/loyalty.php`, `config/backup.php`
- `lang/vi/*`
- Views: `layouts/staff`, `partials/base-styles`, `partials/flash`, `tickets/pdf`, `staff/shifts/*`, `staff/bookings/receipt`, `membership/index`, `admin/promotions/*`
- `docs/PAYMENT_SANDBOX_CHECKLIST.md`

**Sửa chính:**

- Thanh toán: `PaymentService`, `MockGateway`, `MomoGateway`, `ReconcilePayments`.
- Booking: `Booking`, `BookingController`, `BookingReleaser`, `LoyaltyService`, `User`.
- Nhân viên và quản trị: `Staff/PosController`, `Staff/ReportController`, `Staff/BookingController`, `Admin/ReportController`, `Admin/DashboardController`, `Admin/MovieController`, `Admin/ScheduleGeneratorController`.
- Hạ tầng: `SecurityHeaders`, `AppServiceProvider`, `bootstrap/app.php`, `routes/web.php`, `routes/console.php`, `config/payment.php`, `config/logging.php`.
- Giao diện: `layouts/app`, `bookings/seats|payment|show`, `resources/css/app.css`, `vite.config.js`, `.env.example`.

---

## 7. BLOCKED

| Hạng mục | Lý do | Cần gì |
|---|---|---|
| VNPay sandbox | Chưa có `VNPAY_TMN_CODE`/`VNPAY_HASH_SECRET` sandbox. Container không ra được Internet | Khóa sandbox, URL public (ngrok/Cloudflare Tunnel), rồi chạy `payments:check-config` và 9 kịch bản trong `docs/PAYMENT_SANDBOX_CHECKLIST.md` |
| MoMo sandbox | Thiếu `MOMO_PARTNER_CODE`/`ACCESS_KEY`/`SECRET_KEY`. `orderExpireTime` chưa được xác minh trên sandbox | Như trên |
| Email thật | Không có SMTP ngoài (đã thử bằng log mailer và SMTP sink nội bộ ở lượt trước) | SMTP (Mailtrap/Gmail App Password) và `php artisan queue:work` |
| Quét QR bằng camera | Không có camera. Đã thử nhập mã và gửi POST. Header đã cho phép `camera=(self)` | Mở `/staff/scanner` qua HTTPS trên điện thoại |
| Máy in nhiệt thật | Không có máy in. Đã kiểm tra trang hóa đơn 80mm và hộp thoại in | In thử trên máy in quầy |
| Tải đồng thời lớn | Chỉ đo 1 người dùng (khoảng 50–100ms/trang) | k6/JMeter trên máy chủ thử |

---

## 8. Lỗi và hạn chế còn lại

| ID | Mức | Nội dung | Ghi chú |
|---|---|---|---|
| R2-1 | P2 | `BookingController` khoảng 800 dòng, layout khách khoảng 300 dòng CSS inline (đã tách ra partial) | Nên tách ở lượt riêng, có test bao quanh |
| R2-2 | P2 | Poster là link ngoài (wikimedia/tmdb, một số `example.com` trong dữ liệu dev bị hỏng) | Nên cho upload poster và tạo WebP nhiều kích thước |
| R2-3 | P2 | Thẻ quà tặng (`gift_cards`) chưa dùng | Chưa nằm trong phạm vi lượt 2 |
| R2-4 | P3 | Điểm thưởng làm tròn `round` (12,8 điểm thành 13), trong khi mô tả ghi "1 điểm mỗi 10.000đ" | Giữ quy tắc cũ để không đổi nghiệp vụ. Nếu muốn làm tròn xuống thì đổi 1 dòng trong `LoyaltyService::pointsFor` |
| R2-5 | P3 | Tiền mặt hoàn trả tại quầy (nếu có) chưa trừ vào két khi đóng ca | Hiện hoàn tiền chỉ đi qua cổng online. Ca đã ghi rõ công thức |
| R2-6 | Vận hành | `public/storage` cần `php artisan storage:link`, nếu không ảnh đồ ăn trả 403 | Đã có trong README |
| R2-7 | P3 | Thanh điều hướng nhân viên ở màn hình 1200–1399px ẩn icon và tên người dùng để vừa một dòng | Có chủ ý |

---

## 9. Bảng điểm: lượt 1 so với lượt 2

| # | Tiêu chí | Lượt 1 | Lượt 2 | Lý do thay đổi |
|---|---|---|---|---|
| 1 | Chức năng đặt vé khách hàng | 8 | 9 | Voucher, PDF, nhả ghế khi bỏ dở cổng |
| 2 | Thanh toán và đối soát | 6 | 7 | Mock khóa ở production, xử lý ân hạn và `late_success`, kiểm tra cấu hình, log riêng. Chưa sandbox thật |
| 3 | Vận hành nhân viên | 8 | 9 | Layout riêng, ca/giao ca, hóa đơn, báo cáo đồ ăn, POS nhanh |
| 4 | Quản trị và phân quyền | 6 | 8 | Quản lý chi nhánh có quyền theo phạm vi rạp, voucher, báo cáo đầy đủ |
| 5 | Toàn vẹn dữ liệu và đồng thời | 9 | 9 | Thêm khóa dòng cho voucher và ca |
| 6 | Bảo mật | 7 | 9 | Header bảo mật, giới hạn đăng nhập theo email + IP, mock không thể bật ở production |
| 7 | UI/UX desktop | 7 | 8 | Hết flash lặp, chú thích ghế rõ, khu nhân viên gọn |
| 8 | UI/UX mobile | 6 | 8 | Sơ đồ ghế ở màn hình đầu, không tràn ngang trang mới |
| 9 | Hiệu năng và hạ tầng | 6 | 8 | Không CDN, sửa N+1, cache an toàn, heartbeat, backup đã thử khôi phục |
| 10 | Chất lượng code và kiểm thử | 7 | 8 | 188 test, service tách bạch. Controller lớn vẫn còn |
| | **Tổng** | **70/100** | **83/100** | |

---

## 10. Hướng dẫn chạy sau khi tải về (Windows/Laragon)

```bash
composer install
npm install && npm run build
php artisan migrate          # 2 migration mới, chỉ thêm cột/bảng
php artisan storage:link     # nếu chưa có
php artisan config:clear
php artisan test             # cần DB yunflims_test đã migrate
php artisan schedule:work    # cửa sổ riêng: đối soát thanh toán + backup 02:00
php artisan queue:work       # cửa sổ riêng: gửi email
php artisan system:health    # kiểm tra nhanh
```

Trong `.env` nên đặt:

- `APP_LOCALE=vi`
- `PAYMENT_MOCK_ENABLED=true` chỉ khi chạy local
- `BACKUP_MYSQLDUMP=C:\laragon\bin\mysql\<phiên bản>\bin\mysqldump.exe`
