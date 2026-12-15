# YUNFLIMS – Báo cáo QA vòng 4 (kiểm thử lại toàn bộ, "bới lông tìm vết")

Ngày: 16/12/2026 · Nhánh: `claude/project-thread-y364aj` (từ `main` a410359)
Môi trường: PHP 8.3, MariaDB, Laravel 12, `php artisan serve`, Playwright/Chromium, dữ liệu DemoSeeder + `showtimes:generate-test` (111 suất).

## 1. Tóm tắt

| | Kết quả |
|---|---|
| Test tự động trước khi sửa | 209/209 pass |
| Test tự động sau khi sửa | **224/224 pass** (thêm 15 test; 10 test hồi quy lỗi đều **fail trên code cũ**) |
| Quét 85 trang GET × 7 vai trò (khách vãng lai, khách, bán vé, soát vé, quản lý, nội dung, super admin) | 0 lỗi 500, không trang nào lộ quyền ngoài ma trận trong DEMO.md |
| Luồng khách thật qua HTTP: đăng nhập → chọn ghế → giữ ghế → thêm đồ ăn → thanh toán → xem vé | OK |
| Lỗi mới tìm được | **9** (2 nghiêm trọng mất tiền, 4 cao, 1 trung bình, 2 thấp), đã sửa cả 9 |
| Điểm | 92/100 (vòng 3: 88). Chưa lên cao hơn vì các mục BLOCKED (cổng thanh toán thật, SMTP, máy in, chạy thật trên Laragon) vẫn chưa kiểm chứng. |

## 2. Lỗi tìm được và đã sửa

### P0-1. Đổi ghế sau khi đã sang cổng thanh toán: trả tiền 2 ghế, nhận 4 ghế
**Tái hiện:** chọn 2 ghế (160.000đ) → bấm thanh toán MoMo/VNPay (giao dịch 160.000đ được tạo) → quay lại trang chọn ghế, chọn thêm 2 ghế → hoàn tất thanh toán 160.000đ trên cổng.
**Kết quả cũ:** đơn được xác nhận với **4 ghế**, tổng tiền đơn 320.000đ nhưng chỉ thu 160.000đ.
**Sửa:** `BookingController::checkSeatSelection` từ chối đổi ghế khi đơn có giao dịch cổng đang chờ (giống cách voucher và đồ ăn đã chặn).

### P0-2. Áp voucher rồi bỏ bớt ghế: vé miễn phí
**Tái hiện:** voucher giảm 150.000đ cho đơn từ 160.000đ → chọn 2 ghế (160.000đ), áp mã → quay lại bỏ 1 ghế.
**Kết quả cũ:** tiền vé 80.000đ, giảm giá vẫn 150.000đ, **phải trả 0đ**, đơn vẫn xác nhận.
**Sửa:** sau mỗi lần đổi ghế gọi `PromotionService::recalculate` (tính lại số tiền giảm, gỡ mã và trả lượt nếu không còn đủ điều kiện); trang chọn ghế hiện thông báo "Mã ... đã được gỡ".

### P1-1. Vượt giới hạn 3 đơn giữ ghế
API kiểm tra ghế (gọi mỗi lần bấm ghế) tạo đơn giữ chỗ mà không kiểm tra `MAX_ACTIVE_HOLDS_PER_USER`. Một tài khoản giữ được ghế ở **mọi** suất chiếu (đã thử 5/3). Đã thêm kiểm tra.

### P1-2. Lỗi 500 khi chọn ghế của đơn đang chờ cổng thanh toán
Khách A sang MoMo rồi bỏ dở. Sau 10 phút hết giờ giữ ghế, sơ đồ ghế báo các ghế đó **trống**, nhưng khách B bấm vào thì **HTTP 500** (trùng khóa `booking_seats_active_unique`); bán tại quầy POS cũng 500. Trên Laragon không chạy scheduler nên tình trạng này kéo dài mãi.
**Sửa:** đơn chờ thanh toán còn giao dịch cổng đang chờ vẫn được tính là "đang giữ" (`Booking::scopeOccupyingSeats`); giao dịch bị bỏ quá `PAYMENT_PENDING_TIMEOUT_MINUTES` (30 phút) được đánh dấu hết hạn và trả ghế ngay khi có người mở trang (không cần scheduler). Nếu sau đó cổng báo thành công, hệ thống ghi "late_success" để hoàn tiền như trước. API kiểm tra ghế bắt lỗi trùng khóa và trả thông báo tiếng Việt thay vì 500.

### P1-3. Không hủy/hoàn được vé bán tại quầy (tiền mặt)
Thu ngân bán nhầm ghế thì quản trị bấm hủy sẽ báo "Không tìm thấy giao dịch thành công để hoàn tiền" vì đơn tiền mặt không có giao dịch cổng. **Sửa:** `RefundService` xử lý đơn `cash_counter` như hoàn tiền mặt tại quầy (trả ghế, hủy đồ ăn kèm, ghi nhật ký `booking.counter_cash_refund`), vẫn áp dụng các điều kiện: chưa soát vé, chưa nhận đồ ăn, trước giờ chiếu.

### P1-4. Cày voucher bằng điểm rồi hoàn vé
Thanh toán vài đơn → đủ điểm đổi voucher → tự hủy các đơn (hoàn 100% tiền). Điểm bị trừ không xuống dưới 0 nên **voucher vẫn giữ nguyên mà không tốn đồng nào**. **Sửa:** khách không tự hủy online được đơn mà điểm của đơn đó đã được dùng; thông báo liên hệ quầy. Quầy/quản trị vẫn hoàn được.

### P2-1. Hủy suất chiếu không trả ghế, voucher, đồ ăn của đơn đang chờ
`ShowtimeController::destroy` cập nhật hàng loạt trạng thái đơn nên voucher (kể cả voucher đổi bằng điểm) mất lượt, đồ ăn chưa thanh toán vẫn "chờ". **Sửa:** đi qua `BookingReleaser::releaseLocked`.

### P3-1. Khách đã soát một phần vé không đánh giá được phim
Điều kiện đánh giá chỉ nhận `ticket_status = used`; đơn 2 ghế mới soát 1 ghế (`partial`) bị chặn. Đã nhận cả `partial`.

### P3-2. Bỏ chọn hết ghế để lại đơn 0 ghế, đồng hồ đếm ngược vẫn chạy
Đơn 0 ghế vẫn chiếm 1/3 lượt giữ và vẫn thanh toán được (0đ). Nay bỏ chọn hết ghế sẽ hủy đơn giữ chỗ và ẩn đồng hồ. Mặc định thời gian giữ ghế trong đồng hồ (5 phút) cũng sửa cho khớp cấu hình (10 phút).

## 3. Những gì đã kiểm tra và không thấy lỗi
- Phân quyền: 7 vai trò × 85 trang; khách không vào được khu nhân viên/quản trị; soát vé không vào POS; nhân viên nội dung chỉ thấy phim, đồ ăn, giá, khuyến mãi, đánh giá.
- Quét QR: vé sai suất, vé đã dùng, vé đã hủy, đơn chưa thanh toán, suất đã kết thúc, QR tổng hợp, mã đồ ăn quét nhầm ô vé.
- Ca làm: chống mở 2 ca song song, chỉ người mở ca mới đóng, tiền mặt dự kiến = đầu ca + vé (sau giảm giá) + đồ ăn thu tại quầy.
- Thanh toán: chữ ký sai, sai số tiền, callback lặp, thanh toán về muộn sau khi hết hạn (ghi nhận để hoàn tiền).
- Không có XSS qua `{!! !!}` (chỉ dùng cho SVG QR do hệ thống tạo).

## 4. Việc còn mở đã làm thêm (theo yêu cầu "làm toàn bộ việc chưa giải quyết")
| Mục | Đã làm |
|---|---|
| **Quên mật khẩu** | Link "Quên mật khẩu?" ở trang đăng nhập → nhập email → email tiếng Việt có link đặt lại (hiệu lực 60 phút, bảng `password_reset_tokens` có sẵn) → đặt mật khẩu mới. Luôn báo cùng một câu dù email có tồn tại hay không (không lộ tài khoản). Tài khoản bị khóa không nhận được link. Giới hạn 5 lần/phút. |
| **Hạn tự hủy vé** | `PAYMENT_REFUND_CUTOFF_HOURS` mặc định **2 giờ**. Trang vé của khách ghi rõ "tự hủy được đến HH:mm"; quá hạn thì ẩn nút và hướng dẫn liên hệ quầy. Quầy/quản trị vẫn hoàn được bất cứ lúc nào nếu vé chưa soát (ví dụ suất chiếu gặp sự cố). |
| **Cửa sổ soát vé** | `CINEMA_CHECKIN_OPEN_MINUTES` mặc định **60 phút** trước giờ chiếu (0 = không giới hạn). Quét sớm báo "CHƯA ĐẾN GIỜ SOÁT", vé không bị đánh dấu đã dùng. Áp dụng cho máy quét nhân viên, QR tổng hợp và trang check-in qua link. |
| **Voucher khi hoàn tiền** | Đơn đã thanh toán được hoàn tiền (cổng hoặc tiền mặt tại quầy) trả lại lượt dùng voucher cho khách; số tiền giảm vẫn lưu trên đơn để báo cáo không bị sai. |

Test sau phần này: **224/224 pass** (thêm 5 test: quên mật khẩu, không lộ tài khoản, hạn tự hủy, cửa sổ soát vé, trả lượt voucher).

**Lưu ý khi cập nhật trên Laragon:** thêm vào `.env` nếu muốn khác mặc định: `PAYMENT_REFUND_CUTOFF_HOURS=2`, `CINEMA_CHECKIN_OPEN_MINUTES=60`. Nếu `.env` cũ đang ghi `PAYMENT_REFUND_CUTOFF_HOURS=0` thì sửa thành 2. Muốn khách nhận được email đặt lại mật khẩu thật cần cấu hình SMTP (`MAIL_*`); với `MAIL_MAILER=log` link nằm trong `storage/logs/laravel.log`.

### Vẫn BLOCKED (cần môi trường thật, không làm được trong máy thử)
VNPay/MoMo sandbox thật, SMTP thật, camera điện thoại (cần HTTPS), máy in 80mm, chạy thật trên Laragon, load test thật.

## 5. Chạy lại
```
php artisan migrate                              # không có migration mới
DB_DATABASE=yunflims_test php artisan migrate
php artisan test                                 # 224 passed
php artisan test --filter=QaRound4RegressionTest # 15 test của vòng này
```
