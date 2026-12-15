# Kịch bản demo và nghiệm thu YUNFLIMS

## 1. Tài khoản demo (chỉ dữ liệu thử nghiệm)

Tạo bằng `php artisan db:seed --class="Database\Seeders\DemoSeeder"` (cần chạy `db:seed` trước để có rạp).
Mật khẩu mặc định **`Demo@12345`**, đổi được bằng `DEMO_PASSWORD` trong `.env` trước khi chạy seeder.
Đây là mật khẩu thử nghiệm công khai: seeder từ chối chạy khi `APP_ENV=production`, và không bao giờ ghi đè tài khoản đã tồn tại.

| Email | Vai trò | Vào đâu |
|---|---|---|
| `admin@yunflims.test` | Super Admin | `/admin` |
| `manager@yunflims.test` | Quản lý chi nhánh (rạp demo) | `/admin`, `/staff` |
| `seller@yunflims.test` | Nhân viên bán vé | `/staff/pos` |
| `checker@yunflims.test` | Nhân viên soát vé | `/staff/scanner` |
| `content@yunflims.test` | Nhân viên nội dung | `/admin/movies` |
| `customer@yunflims.test` | Khách hàng | trang chủ |

Dữ liệu kèm theo: Bắp rang bơ 55.000đ, Coca-Cola 32oz 35.000đ, Combo 1 bắp + 1 nước 79.000đ, Combo đôi 109.000đ;
voucher `DEMO10` (giảm 10%, tối đa 30.000đ, web và quầy) và `QUAY20K` (giảm 20.000đ cho đơn từ 100.000đ, chỉ tại quầy).

Trước buổi demo: `php artisan showtimes:generate-test --force` để có suất chiếu 7 ngày tới, `PAYMENT_MOCK_ENABLED=true`,
và để chạy `php artisan queue:work` cùng `php artisan schedule:work`.

## 2. Kịch bản theo vai trò (khoảng 15 phút)

### Khách hàng (customer@yunflims.test)
1. Trang chủ, tìm phim, xem chi tiết phim và lịch chiếu.
2. Chọn suất, chọn 2 ghế: ghế chuyển sang "đang giữ" với đồng hồ 10 phút. Mở tab ẩn danh bằng tài khoản khác để thấy ghế đã bị giữ.
3. Trang thanh toán: thêm combo, nhập `DEMO10`, tổng tiền tự tính lại.
4. Chọn "Thanh toán mô phỏng" > Thành công. Vé có mã QR, tải PDF, email nằm trong `storage/logs/laravel.log` (MAIL_MAILER=log).
5. Lịch sử đặt vé, trang Thành viên: điểm vừa tích, đổi điểm lấy voucher.
6. Hủy một vé đã trả tiền (trước giờ chiếu ít nhất 2 giờ): trạng thái hoàn tiền, điểm đã tích bị thu hồi, lượt voucher được trả lại. Nếu điểm của vé đó đã dùng để đổi quà thì khách phải hủy tại quầy.
7. Đăng xuất, bấm "Quên mật khẩu?" ở trang đăng nhập: với `MAIL_MAILER=log`, link đặt lại nằm trong `storage/logs/laravel.log`.

### Nhân viên bán vé (seller@yunflims.test)
1. Mở ca, nhập tiền đầu ca.
2. POS: chọn suất, ghế, thêm đồ ăn, nhập `QUAY20K`, thu tiền mặt, in hóa đơn 80mm.
3. Bán đồ ăn riêng, đánh dấu "đang chuẩn bị" rồi "sẵn sàng".
4. Tra cứu đơn, in lại hóa đơn (có ghi nhật ký in lại).
5. Báo cáo ca, kết ca với số tiền thực đếm.

### Nhân viên soát vé (checker@yunflims.test)
1. `/staff/scanner`: dán mã hoặc quét QR vé vừa bán: hợp lệ.
2. Quét lại cùng vé: báo đã sử dụng. Quét mã giả: báo không hợp lệ.
3. Quét QR đồ ăn đã "sẵn sàng": giao thành công; quét lại: báo đã giao.

### Quản trị (admin@yunflims.test)
1. Dashboard: doanh thu, khung "Tình trạng hệ thống".
2. Phim, rạp, phòng, sơ đồ ghế, suất chiếu.
3. Người dùng: tạo nhân viên, gán rạp, khóa/mở khóa tài khoản; xem hạng thành viên và lịch sử điểm của khách.
4. Voucher, báo cáo, xuất CSV, giao dịch đang chờ.
5. Terminal: `php artisan db:backup` rồi `php artisan db:restore <file> --target=yunflims_restore`.

## 3. Ma trận quyền

| Quyền | Super Admin | Quản lý chi nhánh | Bán vé | Soát vé | Nội dung | Khách |
|---|:-:|:-:|:-:|:-:|:-:|:-:|
| Vào khu quản trị/nhân viên (`access_admin`) | ✓ | ✓ | ✓ | ✓ | ✓ | |
| Rạp, phòng, ghế, suất chiếu (`manage_cinema`) | ✓ | ✓ rạp được gán | | | | |
| Phim, định dạng, giá, đánh giá (`manage_content`) | ✓ | | | | ✓ | |
| Đơn vé (`manage_bookings`) | ✓ | ✓ | | | | |
| Thanh toán, hoàn tiền (`manage_payments`) | ✓ | ✓ | | | | |
| Báo cáo quản trị, CSV (`manage_reports`) | ✓ | ✓ | | | | |
| Người dùng, phân quyền, nhật ký (`manage_users`) | ✓ | | | | | |
| Bán vé POS (`sell_tickets`) | ✓ | ✓ | ✓ | | | |
| Bán/giao đồ ăn (`manage_concessions`) | ✓ | ✓ | ✓ | | | |
| Soát vé, quét QR (`check_tickets`) | ✓ | ✓ | ✓ | ✓ | | |
| Báo cáo ca (`staff_reports`) | ✓ | ✓ | ✓ | ✓ | | |
| Xem lịch chiếu nhân viên (`view_schedule`) | ✓ | ✓ | ✓ | ✓ | | |
| Đặt vé online, thành viên, đổi điểm | | | | | | ✓ |

Nguồn: `App\Models\User::permissions()`. Nhân viên không phải Super Admin chỉ thao tác trong các rạp được gán (bảng `cinema_user`).
Tài khoản bị khóa bị đăng xuất ở lần truy cập kế tiếp.

## 4. Giới hạn và những gì chưa kiểm chứng

| Hạng mục | Trạng thái | Ghi chú |
|---|---|---|
| VNPay / MoMo sandbox | **Chưa kiểm chứng** | mã đã có, chưa có tài khoản sandbox; môi trường kiểm thử không kết nối được cổng. Làm theo [PAYMENT_SANDBOX_CHECKLIST.md](PAYMENT_SANDBOX_CHECKLIST.md) |
| Gửi email SMTP thật | **Chưa kiểm chứng** | đã kiểm với `MAIL_MAILER=log` (nội dung, QR đính kèm, trạng thái sent) |
| Quét QR bằng camera điện thoại | **Chưa kiểm chứng** | cần HTTPS; đã kiểm bằng nhập mã |
| In nhiệt 80mm | **Chưa kiểm chứng trên máy in** | đã kiểm bố cục trang in trên trình duyệt |
| Chạy trên Windows/Laragon | **Chưa chạy trực tiếp** | đã chạy cài sạch trên Linux + Apache; dùng `php artisan app:doctor` để kiểm trên máy Windows |
| Tải lớn | chỉ thử cục bộ | 1 máy, ~110–135 request/giây trang công khai; không phải load test thật |
| Thẻ quà tặng | chỉ trang giới thiệu | model GiftCard có nhưng chưa có luồng mua/dùng |
| Voucher khi hủy vé đã trả tiền | theo chính sách hiện tại | lượt dùng voucher không được trả lại (chỉ trả với đơn chưa thanh toán) |
| Ảnh poster phim mẫu | link ngoài (tmdb, wikimedia) | không có mạng thì hiện ảnh thay thế YUNFLIMS |
