# YUNFLIMS — Báo cáo kiểm thử toàn diện và đề xuất nâng cấp (Lượt 1)

- Ngày kiểm thử: 10–11/12/2026 (giờ Việt Nam)
- Phiên bản: `main` @ 907b30e + nhánh `qa/audit-round-1` (commit fc9d5f3)
- Vai trò thực hiện: QA Engineer, Senior Laravel Developer, Software Architect, Product Analyst
- Quy ước kết quả: **PASS** là đã chạy thật và đạt. **FAIL** là đã chạy thật và lỗi. **BLOCKED** là chưa chạy được do thiếu điều kiện (ghi rõ cách mở khóa). **INFO** là số liệu quan sát.

---

## 1. Tóm tắt điều hành

| Hạng mục | Kết quả |
|---|---|
| Kịch bản đã chạy thật (trình duyệt + HTTP) | 180+ bước, gồm 3 vai trò và 6 tài khoản |
| Lỗi nghiêm trọng (P0) tìm thấy | 4. Đã sửa 3 lỗi chặn website (429 thanh toán, 500 Rạp/Phòng, 403 Giá vé/Định dạng/Nhật ký). Còn 1 lỗi cấu hình (cổng mock có thể bật ở production) |
| Lỗi P1 | 9 |
| Đề xuất P2 | 12 |
| Bộ test tự động | 148/148 PASS (1.180 assertion), thêm 5 test hồi quy mới |
| BLOCKED | VNPay/MoMo sandbox, gửi email thật qua SMTP ngoài, camera quét QR thật, nhiều rạp |
| Điểm tổng | **70/100** (xem mục 11) |

Kết luận: luồng cốt lõi (chọn ghế, giữ ghế, đồ ăn, thanh toán mô phỏng, QR, soát vé, POS) chạy đúng và chống trùng tốt. Tuy nhiên, **trước khi kiểm thử lượt này website không dùng được ở 2 chỗ quan trọng**:

1. Khách đang chọn ghế bị **429 Too Many Requests** khi bấm thanh toán.
2. Super admin bị **500/403** ở các trang Rạp, Phòng, Giá vé, Định dạng và Nhật ký.

Cả hai lỗi đều do merge và do giới hạn tần suất dùng chung một bộ đếm. Chúng đã được sửa trên nhánh `qa/audit-round-1` và có test hồi quy. Trước khi chạy thật còn phải kiểm chứng VNPay/MoMo trên sandbox và khóa cổng mock ở production.

---

## 2. Phạm vi và môi trường kiểm thử

- Container Linux, PHP 8.3, MariaDB 10.11, Laravel 12. Server được chạy bằng `php artisan serve` với 4 worker, `QUEUE_CONNECTION=sync`, `MAIL_MAILER=log`.
- Dữ liệu: `migrate --seed` gồm 36 phim, 1 rạp, 6 phòng và 360 ghế. Lệnh `showtimes:generate-test --force` tạo 96 suất từ 11 đến 16/12. Có thêm 3 sản phẩm bắp nước.
- Tài khoản thử (mật khẩu `Password@123`, chỉ có trong DB local):
  - `admin@qa.local` (super_admin)
  - `manager@qa.local`
  - `seller@qa.local` và `seller2@qa.local`
  - `checker@qa.local`
  - `content@qa.local`
  - `a@qa.local` và `b@qa.local` (khách)
- Công cụ:
  - Playwright Chromium chạy desktop 1366×900 và iPhone 13.
  - Request API của Playwright cho kiểm thử HTTP và bảo mật.
  - Lệnh `mysql` để đối chiếu dữ liệu.
  - Bộ test PHPUnit.
- Môi trường chặn mạng ra ngoài. Bootstrap và icon từ cdn.jsdelivr.net được phục vụ lại từ bản npm cục bộ. Poster từ tmdb và wikimedia được thay bằng ảnh xám. Vì vậy 2 lỗi console "ERR_TUNNEL_CONNECTION_FAILED/403" chỉ do môi trường, không tính là lỗi website.
- Chỉ kiểm thử trên DB local `yunflims` và DB test `yunflims_test`. Không đụng dữ liệu thật.

---

## 3. Tổng quan mã nguồn và kiến trúc (Phần 1)

| Thành phần | Số file | Số dòng |
|---|---|---|
| Controllers | 34 | 6.214 |
| Models | 26 | 1.717 |
| Services (Booking, Payment, Mail, Pricing, Loyalty…) | 18 | 2.242 |
| Views Blade | 77 | 10.217 |
| Migrations (38 bảng) | 43 | 2.120 |
| Tests | 29 | 4.673 |
| Routes | 137 | — |

**Điểm mạnh**

- Giữ ghế dùng cột sinh `booking_seats.active_seat_key` với unique index. Cơ sở dữ liệu tự chặn việc bán trùng ghế, không phụ thuộc vào code.
- Thanh toán được tách theo gateway (`config/payment.php`, gồm driver và các key bắt buộc). Bảng `payment_events` lưu outcome nên callback xử lý idempotent.
- Có các service nghiệp vụ riêng: `BookingReleaser`, `BookingCancellationService`, `BookingConfirmationService`, `SeatOccupancy`, `TicketPriceCalculator`, `LoyaltyService`.
- Phân quyền bằng Gate theo permission, cộng với pivot `cinema_user` cho nhân viên theo rạp.
- Giá vé và giá đồ ăn được chụp lại (snapshot) vào đơn.

**Điểm yếu**

- `BookingController` dài khoảng 800 dòng, gộp việc chọn ghế, giữ ghế, đồ ăn, thanh toán và lịch sử.
- `layouts/app.blade.php` dài hơn 550 dòng và gộp cả layout khách lẫn layout admin. Thông báo flash bị render ở cả layout lẫn từng trang.
- Merge trước đó (a956e06) để lại 3 Gate không được định nghĩa và code dùng `users.cinema_id` cũ. Bộ test không có ca nào mở các trang đó nên không phát hiện.
- Có bảng `promotions`/`promotion_usages` nhưng không có luồng nào sử dụng (schema chết).
- Website phụ thuộc CDN ngoài cho CSS/JS và hotlink poster.

---

## 4. Kết quả kiểm thử theo vai trò (Phần 2)

### 4.1 Khách hàng (trình duyệt thật, desktop và mobile): 43 PASS / 0 FAIL chức năng

| # | Bước | Desktop | Mobile |
|---|---|---|---|
| 1 | Trang chủ, /movies, /showtimes, /concessions, /login | PASS | PASS |
| 2 | Tìm phim, xem chi tiết phim | PASS | PASS |
| 3 | Đăng nhập | PASS | PASS |
| 4 | Danh sách suất chiếu (16 suất) | PASS | PASS |
| 5 | Chọn 2 ghế, giữ ghế, sang trang thanh toán có đồng hồ đếm ngược | PASS | PASS |
| 6 | Thêm combo đồ ăn vào đơn | PASS | PASS |
| 7 | Cổng mô phỏng báo thành công, đơn được xác nhận | PASS (sau khi sửa lỗi 429) | PASS |
| 8 | QR riêng từng ghế, gửi lại email xác nhận | PASS | PASS |
| 9 | Lịch sử vé, lịch sử thanh toán, hồ sơ, yêu thích, đơn đồ ăn | PASS | PASS |
| 10 | Không tràn ngang trên mobile (/, /movies, /showtimes, /bookings, /profile) | — | PASS (0px) |

**Ca bất thường**

| Ca | Kết quả |
|---|---|
| Đặt 11 ghế trong một lần | PASS: bị chặn với thông báo tối đa 10 ghế |
| Đặt ghế cho suất đã bắt đầu | PASS: bị chặn |
| Ghế vừa bị người khác đặt | PASS: thông báo "Ghế vừa được đặt bởi người khác" |
| Giữ ghế hết hạn | PASS: ghế được nhả khi trang trạng thái ghế được tải |
| Khách tự hủy đơn giữ chỗ | PASS: ghế trống lại |
| Double-click giữ ghế (2 request song song) | PASS: chỉ tạo 1 đơn pending |
| Double-click thanh toán | PASS: chỉ tạo 1 giao dịch pending |
| Bỏ dở ở trang cổng thanh toán rồi hết giờ giữ | **FAIL (P1-1)**: ghế vẫn bị khóa thêm tới 30 phút, đến khi `payments:reconcile` hết hạn giao dịch |
| Mất kết nối khi trang ghế đang polling | Đã có xử lý 401/419/429 trong JS từ PR #4. Chưa giả lập mất mạng trên trình duyệt (INFO) |

Ảnh chụp: `docs/qa/screenshots/desktop-seats-selected.jpg`, `mobile-seats.jpg`, `desktop-payment-with-food.jpg`, `desktop-booking-paid.jpg`.

### 4.2 Nhân viên (seller, seller2, checker): 17 PASS

| Bước | Kết quả |
|---|---|
| POS bán 2 vé kèm 2 phần bắp. Tổng trên giao diện 270.000đ, server ghi 160.000đ vé + 110.000đ đồ ăn | PASS |
| Hai nhân viên mở cùng suất. Màn hình seller2 tự chuyển ghế sang "booked" sau 5 giây polling | PASS |
| seller2 cố gửi form cũ với ghế đã bán | PASS: bị chặn |
| In lại vé (ghi nhận lần in lại) | PASS |
| Tra cứu theo mã đơn | PASS |
| Bán đồ ăn riêng thu tiền mặt, chuyển Đang chuẩn bị, rồi Sẵn sàng | PASS |
| Soát vé sai suất chiếu | PASS: "SAI SUẤT CHIẾU" |
| Soát vé lần 1, rồi lần 2 | PASS: "HỢP LỆ", rồi "ĐÃ SỬ DỤNG lúc … bởi QA Checker" |
| Mã vé giả | PASS: "KHÔNG HỢP LỆ" |
| Quét mã đồ ăn ở chế độ vé và ngược lại | PASS: "SAI LOẠI MÃ" |
| Giao đồ ăn bằng QR, rồi quét lại | PASS: hợp lệ, rồi "ĐÃ SỬ DỤNG" |
| Báo cáo ca, lịch chiếu, sơ đồ ghế theo suất | PASS |
| Checker gửi POST /staff/pos | PASS: 403 |
| POS trên mobile 390px | PASS: không tràn ngang |
| 8 tiến trình cùng quét 1 vé (bằng chứng từ PR #4) | PASS: đúng 1 hợp lệ, 7 "đã dùng" |
| Quét bằng camera thật | **BLOCKED**: container không có camera. Cần thử trên điện thoại hoặc laptop thật qua HTTPS |

Ảnh chụp: `staff-pos.jpg`, `staff-booking-show.jpg`, `staff-scan-ok.jpg`, `staff-scan-used.jpg`, `staff-food-order.jpg`, `mobile-staff-pos.jpg`.

### 4.3 Quản trị và ma trận phân quyền (6 tài khoản × 26 trang, chạy thật)

Kết quả sau khi sửa:

| Trang | admin | manager | seller | checker | content | khách |
|---|---|---|---|---|---|---|
| /admin (dashboard), bookings, payments, reports | 200 | 200 | 403 | 403 | 403 | 403 |
| cinemas, rooms, showtimes, users | 200 | 403 | 403 | 403 | 403 | 403 |
| movies, concession-products, reviews, formats, pricing | 200 | 403 | 403 | 403 | 200 | 403 |
| activity-logs | 200 | 403 | 403 | 403 | 403 | 403 |
| /staff | 200 | 200 | 200 | 200 | 200 | 403 |
| staff pos, bookings, concessions | 200 | 200 | 200 | 403 | 403 | 403 |
| staff scanner, reports, schedule | 200 | 200 | 200 | 200 | 403 | 403 |

**Trước khi sửa** (lỗi P0 do merge):

- Super admin nhận **500** ở `/admin/cinemas`, `/admin/rooms`, `/admin/rooms/create`. Code gọi `canManageCinema(null)` trong khi tham số có kiểu `int`.
- Super admin nhận **403** ở `/admin/pricing`, `/admin/formats`, `/admin/activity-logs`. Các Gate `manage-pricing`, `manage-formats`, `view-audit-logs` chưa từng được định nghĩa.

**Thao tác CRUD admin**

| Thao tác | Kết quả |
|---|---|
| Tạo phim (có poster URL) | PASS |
| Tạo phim, để trống "Nhãn" (form ghi là tùy chọn) | **FAIL (P1-2)**: lỗi 500 `Column 'label' cannot be null` |
| Poster `javascript:alert(1)` | PASS: bị từ chối (thông báo bằng tiếng Anh, xem P1-6) |
| Upload ảnh sản phẩm là file PHP đổi đuôi .jpg | PASS: bị từ chối |
| Upload ảnh PNG hợp lệ | PASS: lưu vào `storage/concessions` |
| Tạo phòng, mở trình sửa sơ đồ ghế | PASS. Dashboard cảnh báo "1 phòng chưa có sơ đồ ghế" |
| Tạo suất chiếu: slot giờ trống tải qua AJAX (61 khung giờ, tính cả 15 phút vệ sinh) | PASS |
| Mở giá vé, định dạng, rạp, người dùng, báo cáo, nhật ký, đơn, thanh toán | PASS |
| Xuất báo cáo CSV có UTF-8 BOM | PASS |
| Tạo tài khoản nhân viên bán vé gắn với rạp | PASS |
| Xóa phim đang có suất chiếu, xóa phòng đang có lịch | PASS: bị chặn |
| Quản lý chi nhánh tự quản suất chiếu và phòng của rạp mình | **FAIL về sản phẩm (P1-7)**: vai trò này không có quyền `manage_cinema` |

Ảnh chụp: `admin-dashboard.jpg`, `admin-room-seats.jpg`, `admin-pricing.jpg`.

---

## 5. Nghiệp vụ và toàn vẹn dữ liệu (Phần 3, 15 kịch bản)

| # | Kịch bản | Kết quả | Bằng chứng |
|---|---|---|---|
| 1 | Nhiều khách cùng giành 1 ghế | PASS | 7 tiến trình song song cho đúng 1 đơn thành công (PR #4). Unique index `active_seat_key` |
| 2 | Hai nhân viên bán cùng ghế | PASS | Mục 4.2 |
| 3 | Khách online và POS cùng ghế | PASS | POS báo "Ghế vừa được khách khác đặt hoặc giữ" (cùng cơ chế khóa) |
| 4 | Callback chậm sau khi giữ ghế hết hạn | PASS | outcome `late_success` (test OnlinePaymentGatewayTest) |
| 5 | Callback thành công lặp lại | PASS | Lần 2 bị từ chối. Đơn confirmed/paid, `payment_events` = processed, đúng 1 email |
| 6 | Hủy đơn hoặc hết hạn thì nhả ghế | PASS | Mục 4.1 |
| 7 | Bỏ dở cổng thanh toán | **FAIL (P1-1)** | Ghế khóa tới khi giao dịch pending quá 30 phút |
| 8 | Combo lưu cùng đơn, giá chụp lại | PASS | "Bắp rang bơ ×2 @55.000". Đổi giá sản phẩm sau đó không ảnh hưởng đơn |
| 9 | Giá vé chụp lại khi admin đổi giá suất | PASS | 80.000 trước và sau |
| 10 | Tổng trang thanh toán = vé + đồ ăn = số tiền giao dịch | PASS | 190.000 = 190.000 |
| 11 | QR vé và QR đồ ăn tách biệt | PASS | "SAI LOẠI MÃ" |
| 12 | Hai nhân viên quét 1 QR | PASS | 1 hợp lệ / 7 đã dùng |
| 13 | Xóa hoặc khóa dữ liệu đang dùng (phim, phòng, suất có vé) | PASS | Bị chặn, có hướng dẫn chuyển sang Ẩn hoặc vô hiệu hóa |
| 14 | Email gửi trùng | PASS | 1 email dù callback lặp. Gửi lại có cooldown 60 giây, tối đa 5 lần/24h |
| 15 | Giá do client gửi lên (price, total_amount) | PASS | Server tính lại 160.000 cho 2 ghế |

Ghi chú hiển thị (P1-4):

- Trang chi tiết đơn POS và biên lai chỉ ghi "Tổng tiền vé 160.000đ", dù khách trả 270.000đ gồm đồ ăn.
- Dashboard admin ghi khách của đơn POS là "Tài khoản đã xóa", vì đơn POS không có `user_id`. Nên hiển thị `customer_name`.

---

## 6. Bảo mật (Phần 4)

| Hạng mục | Kết quả | Chi tiết |
|---|---|---|
| IDOR (8 endpoint: đơn, thanh toán, hủy, email, đơn đồ ăn, mock checkout/simulate) | PASS | Khách B nhận 403/404 với dữ liệu của khách A |
| CSRF | PASS | 419 khi thiếu token (login, profile) |
| Brute force đăng nhập | PASS / P1-9 | 429 từ lần thứ 6. Nhưng khóa theo IP, nên một quầy nhiều nhân viên dùng chung NAT dễ bị chặn |
| SQL injection, input lạ (8 URL) | PASS | Không có lỗi 500. Truy vấn dùng binding |
| XSS (tên phim, mô tả, tên hồ sơ, đánh giá) | PASS | Đều được escape. Chỉ có `{!! qrSvg() !!}`, do server tự sinh |
| Mass assignment (`role=super_admin` qua form hồ sơ) | PASS | Role không đổi |
| Leo quyền (seller gọi POST /admin/users, /admin/movies, export) | PASS | 403 |
| Sửa giá phía client | PASS | Mục 5 |
| Giả mạo callback (mock sai chữ ký, VNPay return, MoMo IPN) | PASS | `invalid_signature`. Gateway chưa bật thì trả 404 |
| QR giả, khách tự check-in | PASS | 404 / 403 |
| Upload file độc | PASS | Kiểm tra mimes và nội dung ảnh |
| Lộ file (.env, log, composer.json, .git, vendor) | PASS | 403/404 |
| Header bảo mật | **FAIL (P1-5)** | Không có X-Frame-Options, CSP, X-Content-Type-Options, Referrer-Policy. Middleware `SecurityHeaders` có sẵn nhưng chưa được đăng ký |
| Cookie phiên | INFO | HttpOnly, SameSite=Lax. Production cần `SESSION_SECURE_COOKIE=true` |
| Cổng mock ở production | **P0-4** | `.env.example` có `PAYMENT_MOCK_ENABLED=true`. Nếu chép file này lên production, khách có thể tự "thanh toán thành công" mà không trả tiền |
| Trang xác minh vé công khai | PASS | Không lộ số điện thoại hoặc email. Mã vé dài, ngẫu nhiên |

---

## 7. Giao diện và trải nghiệm (Phần 5)

| # | Vấn đề | Mức | Ảnh |
|---|---|---|---|
| U1 | Thông báo flash hiển thị 2 lần (layout và trang con cùng render `session('success')`). Xảy ra ở trang đơn khách, đơn POS và khoảng 13 trang admin | P1 | desktop-booking-paid, staff-booking-show |
| U2 | Thanh tổng tiền cố định ở trang chọn ghế đè lên dòng chú thích giá và các hàng ghế cuối | P1 | desktop-seats-selected |
| U3 | Mobile: thẻ thông tin phim và màn hình chiếm gần hết màn hình đầu, sơ đồ ghế nằm quá xa phía dưới | P1 | mobile-seats |
| U4 | Bảng ghế trong trang chi tiết đơn POS bị bóp cột ("Soát bởi lúc" bị cắt), mã vé dài làm vỡ dòng | P2 | staff-booking-show |
| U5 | Khu vực nhân viên dùng header/footer của khách (có nút "ĐẶT VÉ NGAY", menu Dịch vụ) | P2 | staff-pos |
| U6 | Mobile: nút mũi tên carousel trang chủ đè lên chữ mô tả. Nhãn tuổi hiện "Chưa xác nhận" | P2 | mobile-home |
| U7 | Thông báo validate bằng tiếng Anh (`APP_LOCALE=en`, chưa có thư mục `lang/vi`) | P1 | — |
| U8 | Bán đồ ăn tại quầy bắt chọn rạp dù nhân viên chỉ thuộc 1 rạp | P2 | — |

Điểm tốt: giao diện tối nhất quán, có đồng hồ giữ ghế, trạng thái ghế cập nhật trực tiếp, chú thích loại ghế rõ, admin có cảnh báo vận hành.

---

## 8. So sánh với website rạp chuyên nghiệp (Phần 6)

So sánh dựa trên tính năng công khai của CGV, Lotte Cinema và Galaxy Cinema, ở mức tính năng, không so giao diện chi tiết. Cả ba đều bán vé qua web/app riêng và qua ví điện tử như MoMo, và đều có ưu đãi U22 ([MoMo – CGV](https://www.momo.vn/cinema/rap/cgv), [MoMo – Lotte](https://www.momo.vn/cinema/rap/lotte-cinema), [MoMo – Galaxy](https://www.momo.vn/cinema/rap/galaxy-cinema), [Ưu đãi U22](https://www.momo.vn/tin-tuc/khuyen-mai/uu-dai-danh-rieng-cho-u22-mua-ve-xem-phim-gia-hoi-6684)).

| # | Nhóm | CGV / Lotte / Galaxy | YUNFLIMS | Khoảng cách |
|---|---|---|---|---|
| 1 | Tìm phim, lọc theo rạp/ngày/định dạng | Có | Có | Nhỏ |
| 2 | Sơ đồ ghế, loại ghế, ghế đôi | Có | Có (thường/VIP/đôi, cập nhật trực tiếp) | Nhỏ. Thiếu zoom/mini-map trên mobile |
| 3 | Thời gian giữ ghế | Có | Có (10 phút) | Không |
| 4 | Combo bắp nước khi đặt vé | Có | Có, cả bán riêng | Không |
| 5 | Ví điện tử, thẻ, QR ngân hàng | Đa dạng | VNPay/MoMo đã code nhưng **chưa xác minh sandbox** | Lớn tới khi có sandbox |
| 6 | Thành viên, điểm, hạng | Có (CGV, L.POINT, G-Star) | Có `LoyaltyService` cộng điểm, chưa có hạng/đổi điểm | Trung bình |
| 7 | Mã giảm giá, voucher, U22 | Có | Chỉ có trang tĩnh, bảng `promotions` chưa dùng | Lớn |
| 8 | Thẻ quà tặng | Có | Trang giới thiệu tĩnh | Lớn |
| 9 | Vé điện tử QR, email | Có | Có QR từng ghế, email kèm QR | Nhỏ. Thiếu PDF/Wallet |
| 10 | Hủy, hoàn vé | Hạn chế | Có hoàn tiền qua gateway (theo cutoff) | Ngang |
| 11 | App di động, PWA | Có app | Web responsive | Trung bình |
| 12 | Trailer, đánh giá, phân loại tuổi | Có | Có trailer và đánh giá. Phân loại tuổi chưa nhập đủ | Nhỏ |
| 13 | Vận hành quầy (POS, soát vé, đồ ăn) | Có | Có, chống trùng tốt | Nhỏ |
| 14 | Báo cáo, đa chi nhánh | Có | Có báo cáo, CSV, phân quyền theo rạp | Nhỏ. Quản lý chi nhánh còn thiếu quyền |

---

## 9. Danh sách lỗi

| ID | Mức | Lỗi | Trạng thái |
|---|---|---|---|
| P0-1 | P0 | Mọi route `throttle:N,M` dùng chung 1 bộ đếm theo user. Polling ghế (12 lần/phút) làm route thanh toán, đồ ăn, POS và soát vé trả **429** | **Đã sửa** (fc9d5f3) |
| P0-2 | P0 | 500 ở `/admin/cinemas`, `/admin/rooms`, `/admin/rooms/create` | **Đã sửa** |
| P0-3 | P0 | 403 cho mọi vai trò ở Giá vé, Định dạng, Nhật ký (Gate chưa định nghĩa) | **Đã sửa** |
| P0-4 | P0 (khi lên production) | Cổng mock có thể bật ở production qua `PAYMENT_MOCK_ENABLED=true` | Đề xuất sửa ở lượt 2 |
| P1-1 | P1 | Bỏ dở cổng thanh toán làm ghế bị khóa quá thời gian giữ (tới 30 phút) | Mở |
| P1-2 | P1 | Tạo phim để trống Nhãn gây lỗi 500 | Mở |
| P1-3 | P1 | Thông báo flash hiển thị 2 lần (U1) | Mở |
| P1-4 | P1 | Đơn POS: biên lai và trang chi tiết không cộng đồ ăn. Dashboard ghi "Tài khoản đã xóa" | Mở |
| P1-5 | P1 | Thiếu header bảo mật | Mở |
| P1-6 | P1 | Thông báo validate bằng tiếng Anh | Mở |
| P1-7 | P1 | Quản lý chi nhánh không quản được suất chiếu và phòng của rạp mình | Cần quyết định sản phẩm |
| P1-8 | P1 | UI trang chọn ghế: thanh tổng đè chú thích, mobile phải cuộn xa (U2, U3) | Mở |
| P1-9 | P1 | Giới hạn đăng nhập theo IP, không theo email+IP | Mở |

---

## 10. Đã sửa và kiểm thử hồi quy trong lượt 1 (Phần 10)

Theo yêu cầu "Lượt 1 chưa tự ý thay đổi chức năng lớn", lượt này chỉ sửa 3 lỗi P0 chặn việc kiểm thử. Mỗi thay đổi đều nhỏ và có test:

| Thay đổi | File |
|---|---|
| Thêm tiền tố riêng cho 24 middleware throttle (vd. `throttle:10,1,bookings.payment.process`) | `routes/web.php` |
| Định nghĩa Gate `manage-formats` và `manage-pricing` (theo quyền nội dung, đúng nhóm route) và `view-audit-logs` (theo quyền quản lý người dùng) | `app/Providers/AppServiceProvider.php` |
| Thay `canManageCinema(null)` và `users.cinema_id` bằng `managesAllCinemas()` và `assignedCinemaIds()` | `Admin/CinemaController.php`, `Admin/RoomController.php` |
| Test hồi quy (5 test, 37 assertion). Đã xác nhận 4/5 test **fail trên code cũ** và pass sau khi sửa | `tests/Feature/QaAuditRegressionTest.php` |

Chạy lại toàn bộ: **148/148 PASS** (1.180 assertion). Các luồng khách, nhân viên và admin trên trình duyệt đã chạy lại sau khi sửa.

---

## 11. Bảng điểm (Phần 8)

| # | Tiêu chí | Điểm /10 | Lý do chính |
|---|---|---|---|
| 1 | Chức năng đặt vé khách hàng | 8 | Đủ luồng, chống trùng tốt. Còn lỗi khóa ghế khi bỏ dở cổng |
| 2 | Thanh toán và đối soát | 6 | Kiến trúc tốt, idempotent. Chưa xác minh sandbox thật. Rủi ro cấu hình mock |
| 3 | Vận hành nhân viên (POS, soát vé, đồ ăn) | 8 | Hoạt động đúng, cập nhật trực tiếp. Biên lai thiếu tiền đồ ăn |
| 4 | Quản trị và phân quyền | 6 | Trước khi sửa có 6 trang lỗi. Ma trận quyền chưa phù hợp với quản lý chi nhánh |
| 5 | Toàn vẹn dữ liệu và đồng thời | 9 | Unique index, khóa dòng, snapshot giá, chặn xóa dữ liệu đang dùng |
| 6 | Bảo mật | 7 | IDOR, CSRF, XSS, giả mạo đều đạt. Thiếu header bảo mật, rủi ro mock |
| 7 | UI/UX desktop | 7 | Đẹp, nhất quán. Flash lặp, thanh tổng đè nội dung |
| 8 | UI/UX mobile | 6 | Không tràn ngang. Trang ghế phải cuộn xa, carousel đè chữ |
| 9 | Hiệu năng và hạ tầng | 6 | Khoảng 45ms mỗi trang (local). Phụ thuộc CDN, hotlink ảnh. Chưa có cache và giám sát queue |
| 10 | Chất lượng code và kiểm thử | 7 | 148 test, service rõ ràng. Controller và layout quá lớn, schema chết |
| | **Tổng** | **70/100** | |

---

## 12. Đề xuất nâng cấp (Phần 7)

1. **Mã giảm giá và voucher**: dùng lại bảng `promotions`/`promotion_usages`. Hỗ trợ giảm theo % hoặc số tiền, U22, giới hạn lượt dùng, áp dụng ở trang thanh toán và tại POS.
2. **Hạng thành viên và đổi điểm**: thêm hạng thành viên, đổi điểm lấy vé hoặc combo, hiển thị lịch sử điểm.
3. **Vé điện tử nâng cao**: PDF vé, Apple/Google Wallet, nút "Thêm vào lịch".
4. **Trang chọn ghế mobile**: thu gọn thẻ phim, sơ đồ ghế có zoom, thanh tổng dạng bottom sheet.
5. **Khu nhân viên riêng**: layout tối giản, phím tắt cho POS, chế độ kiosk, in biên lai nhiệt.
6. **Ảnh và tài nguyên tự host**: upload poster vào storage hoặc S3, bundle Bootstrap/icon qua Vite.
7. **Thông báo**: nhắc lịch trước suất chiếu qua email, tùy chọn Zalo OA hoặc SMS.
8. **Giám sát**: dashboard queue, scheduler heartbeat (`payments:reconcile`), cảnh báo giao dịch treo.
9. **Báo cáo**: tỷ lệ lấp đầy theo phim và khung giờ, doanh thu đồ ăn theo ca, xuất Excel.
10. **Thẻ quà tặng thật**: phát hành mã, số dư, dùng thanh toán một phần.

---

## 13. Kế hoạch triển khai P0 / P1 / P2 (Phần 9)

| ID | Tên | Vấn đề | Lợi ích | Cách làm | File ảnh hưởng | Ưu tiên | Độ phức tạp |
|---|---|---|---|---|---|---|---|
| P0-1..3 | Sửa 429 và trang admin | Mục 9 | Website dùng được | Đã sửa (fc9d5f3) | routes/web.php, AppServiceProvider, Admin/Cinema, Admin/Room | P0 | Thấp (xong) |
| P0-4 | Khóa cổng mock ở production | Khách có thể tự thanh toán giả | Chặn thất thoát doanh thu | Luôn tắt mock khi `app()->environment('production')`, bất kể env. Đặt `.env.example` thành `false`. Thêm test | config/payment.php, PaymentService, BookingController, .env.example | P0 | Thấp |
| P0-5 | Xác minh VNPay/MoMo sandbox | Chưa chạy thật | Thanh toán online đáng tin | Chạy checklist sandbox (mục 14) | — (cấu hình) | P0 | Trung bình |
| P1-1 | Nhả ghế khi bỏ dở cổng | Ghế khóa tới 30 phút | Không mất ghế bán | Hết hạn giao dịch pending tại `hold_expires_at` + vài phút ân hạn, truy vấn trạng thái cổng trước khi nhả. Nhận callback muộn qua `late_success` (đã có) | PaymentService, BookingReleaser, ReconcilePayments | P1 | Trung bình |
| P1-2 | Nhãn phim tùy chọn | Lỗi 500 | Admin không gặp lỗi | Mặc định `''` hoặc cho cột nullable (migration an toàn) | Admin/MovieController (+ migration) | P1 | Thấp |
| P1-3 | Flash lặp | Hiển thị 2 lần | Gọn giao diện | Chỉ render ở layout, bỏ khối trùng ở view con | layouts/app.blade.php, khoảng 15 view | P1 | Thấp |
| P1-4 | Tổng tiền POS và tên khách | Biên lai sai tổng, nhãn sai | Đối soát quầy đúng | Hiện "Tổng thanh toán = vé + đồ ăn". Dùng `customer_name` khi không có user | staff/bookings/show, admin/dashboard, admin/bookings | P1 | Thấp |
| P1-5 | Header bảo mật | Thiếu CSP, XFO… | Chống clickjacking, MIME sniff | Đăng ký `SecurityHeaders` cho nhóm web, `Permissions-Policy: camera=(self)` | bootstrap/app.php, Middleware/SecurityHeaders | P1 | Thấp |
| P1-6 | Tiếng Việt cho validate | Thông báo tiếng Anh | UX nhất quán | `APP_LOCALE=vi`, thêm `lang/vi/validation.php` | lang/, .env.example | P1 | Thấp |
| P1-7 | Quyền quản lý chi nhánh | Không quản được suất và phòng | Vận hành chi nhánh tự chủ | Thêm quyền `manage_cinema` giới hạn theo `cinema_user` (controller đã kiểm `canManageCinema`) | User::hasPermission, test phân quyền | P1 | Thấp (cần Bình đồng ý) |
| P1-8 | UI trang ghế | Đè nội dung, mobile cuộn xa | Chuyển đổi tốt hơn | Đệm cuối trang bằng chiều cao thanh tổng. Mobile thu gọn thẻ phim, tự cuộn tới sơ đồ | bookings/seats.blade.php, CSS | P1 | Thấp |
| P1-9 | Giới hạn đăng nhập theo email+IP | Quầy dùng chung IP bị chặn | Không chặn nhầm nhân viên | `RateLimiter::for('login')` theo email+IP | AppServiceProvider, routes/web.php | P1 | Thấp |
| P2-1 | Tự host CSS/JS và ảnh | Phụ thuộc CDN, hotlink | Ổn định, nhanh | Bundle qua Vite, upload poster | layouts, Admin/MovieController | P2 | Trung bình |
| P2-2 | Layout nhân viên riêng | Dùng header khách | Thao tác nhanh | Tạo `layouts/staff.blade.php` | views/staff/* | P2 | Thấp |
| P2-3 | Chia nhỏ BookingController và layout | Khó bảo trì | Giảm lỗi khi merge | Tách SeatHold/Checkout/BookingHistory controller, partial layout | Controllers, views | P2 | Trung bình |
| P2-4 | Voucher và khuyến mãi | Chưa có | Cạnh tranh | Mục 12.1 | mới | P2 | Cao |
| P2-5 | Hạng thành viên và đổi điểm | Chỉ cộng điểm | Giữ chân khách | Mục 12.2 | LoyaltyService, mới | P2 | Trung bình |
| P2-6 | Vé PDF/Wallet | Chỉ có QR HTML/email | Tiện dụng | Mục 12.3 | mới | P2 | Trung bình |
| P2-7 | Tự chọn rạp khi nhân viên có 1 rạp | Thêm thao tác | Nhanh hơn | `@selected` khi chỉ 1 rạp | staff/concessions/index, staff/pos | P2 | Thấp |
| P2-8 | Bảng ghế đơn POS, carousel mobile | Vỡ bố cục | Dễ đọc | CSS responsive | staff/bookings/show, home | P2 | Thấp |
| P2-9 | Escape ký tự `%` `_` khi tìm kiếm | Tìm kiếm sai | Chính xác | Hàm escape LIKE dùng chung | Controllers tìm kiếm | P2 | Thấp |
| P2-10 | Giám sát queue và scheduler | Không biết khi job chết | Ổn định | Heartbeat và cảnh báo | Console, config | P2 | Trung bình |
| P2-11 | Thông báo của reconcile | Ghi "giải phóng 0 đơn" dù đã hủy đơn qua đường hết hạn giao dịch | Log đúng | Đếm cả đơn bị nhả do hết hạn giao dịch | ReconcilePayments | P2 | Thấp |
| P2-12 | Dọn schema chết | `promotions` không dùng | Rõ ràng | Dùng cho P2-4 hoặc ghi chú | migrations | P2 | Thấp |

---

## 14. BLOCKED và cách cung cấp điều kiện kiểm thử

| Hạng mục | Lý do | Cách mở khóa |
|---|---|---|
| VNPay sandbox (thanh toán, IPN, querydr, refund) | Container bị chặn mạng (proxy 403), chưa có `VNPAY_TMN_CODE`/`VNPAY_HASH_SECRET` sandbox | Đăng ký sandbox tại sandbox.vnpayment.vn. Chạy trên máy có URL public (ngrok hoặc host thử nghiệm) để nhận IPN. Điền key vào `.env`, đặt `PAYMENT_GATEWAY=vnpay` |
| MoMo sandbox | Như trên, thiếu `MOMO_PARTNER_CODE`/`ACCESS_KEY`/`SECRET_KEY` | Lấy key test trên developers.momo.vn, cấu hình `ipnUrl` public |
| Email thật | Không có SMTP ngoài. Đã thử với SMTP sink nội bộ: đúng 1 email kèm QR PNG | Cấp SMTP (vd. Mailtrap sandbox hoặc Gmail App Password), chạy `php artisan queue:work` |
| Quét camera | Không có camera. Đã thử nhập mã thủ công và gửi POST | Mở `/staff/scanner` qua HTTPS trên điện thoại |
| Nhiều rạp (nhân viên rạp A không thấy rạp B) | Seed chỉ có 1 rạp | Đã có test tự động. Cần thêm rạp thứ 2 trong admin để thử bằng tay |
| Hiệu năng tải thật | Chỉ đo local một người dùng (khoảng 45ms mỗi trang) | Chạy k6 hoặc JMeter trên máy chủ thử nghiệm |

### Phụ lục: tái hiện

```bash
DB_DATABASE=yunflims_test php artisan migrate --force && php artisan test   # 148/148
php artisan test --filter=QaAuditRegressionTest                             # 5 test hồi quy
```

Script trình duyệt (Playwright) dùng cho lượt này: luồng khách, nhân viên, admin, bảo mật, nghiệp vụ. Có thể bổ sung vào `tests/e2e` ở lượt 2 nếu Bình muốn giữ lại.
