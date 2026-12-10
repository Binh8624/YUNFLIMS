# YUNFLIMS Cinema Booking

Website đặt vé xem phim Laravel 12 sử dụng Blade và Bootstrap. Hệ thống hỗ trợ duyệt phim/lịch chiếu, chọn ghế, giữ ghế tạm thời, thanh toán mô phỏng, vé điện tử và khu vực quản trị.

## Tài liệu

| Tài liệu | Nội dung |
|---|---|
| [docs/INSTALL_LARAGON.md](docs/INSTALL_LARAGON.md) | cài đặt từng bước trên Windows/Laragon, tạo DB, `.env`, lỗi thường gặp |
| [docs/OPERATIONS.md](docs/OPERATIONS.md) | queue, scheduler, `app:doctor`, `system:health`, sao lưu và khôi phục, triển khai production |
| [docs/DEMO.md](docs/DEMO.md) | tài khoản demo, kịch bản demo theo vai trò, ma trận quyền, giới hạn chưa kiểm chứng |
| [docs/PAYMENT_SANDBOX_CHECKLIST.md](docs/PAYMENT_SANDBOX_CHECKLIST.md) | các bước đối chiếu VNPay/MoMo sandbox |
| `YUNFLIMS_QA_AUDIT_REPORT*.md` | báo cáo kiểm thử các vòng 1, 2, 3 |

## Môi trường

- PHP 8.2+ (extension pdo_mysql, mbstring, openssl, fileinfo, curl, gd, zip), Composer 2
- Node.js 18+ (build giao diện bằng Vite)
- MySQL 8 / MariaDB 10.6+
- Laravel 12, Blade, Bootstrap 5 (đóng gói qua Vite, không dùng CDN)

## Cài đặt nhanh

```bash
composer install
npm ci && npm run build
cp .env.example .env            # Windows: copy .env.example .env
php artisan key:generate
# sửa DB_DATABASE / DB_USERNAME / DB_PASSWORD trong .env, local đặt PAYMENT_MOCK_ENABLED=true
php artisan migrate
php artisan storage:link
php artisan db:seed                                          # phim, rạp, phòng, ghế mẫu (từ chối chạy ở production)
php artisan db:seed --class="Database\Seeders\DemoSeeder"    # tài khoản demo, đồ ăn, voucher
php artisan showtimes:generate-test --force                  # lịch chiếu 7 ngày tới
php artisan app:doctor                                       # kiểm tra môi trường, phải không còn LỖI
php artisan serve
```

Chạy thêm `php artisan queue:work` (gửi email) và `php artisan schedule:work` (đối soát thanh toán, trả ghế hết hạn, sao lưu 02:00).
`migrate` chỉ thêm phần còn thiếu, không xóa dữ liệu. Không dùng `migrate:fresh` hoặc `db:wipe` trên dữ liệu cần giữ.

## Tài khoản demo

Tạo bởi `DemoSeeder`, mật khẩu thử nghiệm `Demo@12345` (đổi bằng `DEMO_PASSWORD`), seeder từ chối chạy ở production:
`admin@`, `manager@`, `seller@`, `checker@`, `content@`, `customer@yunflims.test`. Chi tiết trong [docs/DEMO.md](docs/DEMO.md).
Production: tạo quản trị viên bằng `php artisan admin:create-super-admin`.

## Chức năng chính

- Trang chủ với banner, tìm kiếm và danh sách phim
- Trang chi tiết và danh sách phim dùng chung cách hiển thị thể loại, định dạng và trạng thái xác minh phân loại tuổi
- Trang lịch chiếu tổng hợp lọc theo ngày có suất thực tế, thành phố, rạp, phim, thể loại và định dạng; giờ chiếu được nhóm theo rạp/phim và liên kết đúng suất chiếu
- Chọn suất chiếu trong tương lai, xem giá theo ghế và chọn ghế theo sơ đồ phòng
- Sơ đồ ghế giữ ghế ngay khi khách chọn, thời hạn giữ 5 phút không được làm mới khi tải lại trang hoặc mở tab mới; máy chủ kiểm tra quyền sở hữu, thời hạn và trạng thái ghế trong transaction trước khi xác nhận booking
- Tạo đơn đặt vé và thanh toán thử nghiệm
- Bộ đếm giữ ghế hiển thị trên trang chọn ghế, thanh toán và chi tiết booking; ghế hết hạn tự giải phóng theo thời điểm backend và được dọn trạng thái định kỳ
- Thanh toán mô phỏng (chỉ local/testing) cho phép chọn thành công/thất bại; đã có cổng VNPay và MoMo nhưng chưa được đối chiếu với sandbox. Không thu thập thông tin thẻ
- QR SVG tiêu chuẩn chứa liên kết xác minh vé; trang quét chỉ xác nhận đơn đã thanh toán, không hiển thị thông tin người mua
- Hồ sơ cá nhân và đổi mật khẩu
- Lịch sử đặt vé cho người dùng
- Dashboard admin, CRUD và tìm kiếm/phân trang cho phim, rạp, phòng, ghế, suất chiếu, định dạng, quy tắc giá, đánh giá, đơn vé, thanh toán và người dùng; lịch chiếu có thể lọc theo phim, ngày, rạp và phòng
- Tạo lịch hàng loạt có xem trước; giữ cách chọn phòng thủ công hoặc tự động phân bổ phòng. Có thêm chế độ lấp lịch liên tiếp cho một ngày/phòng theo thời lượng phim, khoảng nghỉ và giờ hoạt động cấu hình; lịch được kiểm tra xung đột và tính lại trong transaction trước khi lưu
- Lệnh `showtimes:generate-test` tạo lịch thử nghiệm best-effort trong 7 ngày, chỉ dùng rạp/phòng đang hoạt động có định dạng tương thích; lệnh giữ nguyên lịch cũ, tránh trùng lặp, ghi log các lần bỏ qua và từ chối chạy trên production
- Phim và phòng có thể hỗ trợ nhiều định dạng (2D, 3D, IMAX; bảng `movie_format`, `room_format`, cột `format_id` là định dạng chính); lịch chiếu và đặt vé chỉ chấp nhận định dạng mà cả phim và phòng cùng hỗ trợ
- Phim nổi bật lấy từ đặt vé đã xác nhận/đánh giá thực tế; khi chưa có thống kê, quản trị viên có thể chọn phim nổi bật trong form phim. Không tự tạo chỉ số phổ biến.
- Phân loại tuổi P/K/T13/T16/T18/C chỉ hiển thị mã sau khi quản trị viên xác nhận; dữ liệu cũ được gắn cờ cần xác minh, không tự suy đoán từ tên hoặc thể loại. C bị loại khỏi danh mục và luồng đặt vé công khai.
- Thể loại nhiều nhãn được tách thành các thể loại ngắn từ dữ liệu hiện có để hiển thị/lọc; chuỗi thể loại gốc trong database được giữ nguyên.
- Giá suất chiếu được cấu hình riêng cho ghế thường, VIP và ghế đôi; quy tắc giá không cộng dồn: ưu tiên `priority` cao nhất, sau đó quy tắc cụ thể hơn, rồi ID thấp hơn; giá theo từng ghế được lưu tại thời điểm đặt
- Phân quyền admin ở middleware phía server, khóa/mở khóa tài khoản và giữ lịch sử đơn vé

## Dữ liệu phim mẫu

32 phim mẫu bổ sung dùng tên, thể loại, thời lượng và tóm tắt từ [TMDB 5000 Movie Dataset](https://www.kaggle.com/datasets/tmdb/tmdb-movie-metadata). Ảnh bìa trỏ tới ảnh phim trên Wikipedia/Wikimedia, không phải ảnh stock. Trạng thái `now_showing`/`coming_soon` được giữ theo dữ liệu demo hiện có, không phải lịch phát hành hoặc lịch chiếu đã xác minh; cần cập nhật trạng thái và tạo suất chiếu thực tế trước khi vận hành. Nội dung phim và poster thuộc quyền của chủ sở hữu tương ứng; cần xác minh quyền sử dụng hình ảnh và dữ liệu trước khi triển khai website production.

## Quản trị

Tài khoản nhân viên (Super Admin, Quản lý chi nhánh, Nội dung) truy cập `/admin`; nhân viên bán vé và soát vé dùng `/staff`. Ma trận quyền ở [docs/DEMO.md](docs/DEMO.md). Dashboard liên kết đến quản lý phim, đánh giá, rạp, phòng/ghế, định dạng, lịch chiếu/tạo lịch tự động, bảng giá, đơn vé, thanh toán và người dùng. Tài khoản bị khóa sẽ bị từ chối đăng nhập và phiên đang hoạt động sẽ bị đăng xuất ở request kế tiếp.

Không xóa được phim, rạp hoặc phòng còn liên kết dữ liệu lịch sử; hãy chuyển sang trạng thái tạm ngưng/ẩn để bảo toàn đơn vé và lịch chiếu.

## Tạo lịch chiếu thử nghiệm

Trong môi trường local hoặc testing, xem lại kế hoạch trước khi xác nhận:

```bash
php artisan showtimes:generate-test
```

Lệnh yêu cầu xác nhận, tạo lịch trong 7 ngày từ phim `now_showing`, và báo cáo số phim/rạp/phòng, suất đã tạo/bỏ qua, phim chưa có suất hợp lệ cùng thống kê theo ngày/rạp. Mục tiêu là 3–5 suất mỗi phim mỗi ngày, nhưng lịch được tạo best-effort: giới hạn giờ 08:00–23:00, định dạng phòng/phim, thời lượng, lịch có sẵn và thời gian vệ sinh 15 phút luôn được ưu tiên. Nếu không đủ công suất, lệnh ghi rõ nguyên nhân bỏ qua thay vì tạo lịch không hợp lệ. Không xóa/sửa lịch cũ. Có thể dùng `php artisan showtimes:generate-test --force` để bỏ qua xác nhận tương tác; lệnh vẫn từ chối môi trường production.

## Giao diện & bảo mật

- Responsive trên desktop/tablet/mobile
- Trang lỗi tiếng Việt cho 403, 404, 419, 429, 500, 503 (500/503 không phụ thuộc layout, Vite hay database)
- CSRF được giữ trong form Laravel
- Validation và kiểm tra quyền người dùng
- Không lưu dữ liệu thẻ nhạy cảm trong hệ thống

## Cấu hình vận hành lịch và giữ ghế

- Giờ mở/đóng dùng chung được cấu hình qua `CINEMA_OPENING_TIME` và `CINEMA_CLOSING_TIME` trong `.env` (mặc định `08:00`–`23:00`, múi giờ `Asia/Ho_Chi_Minh`). Chế độ tạo lịch liên tiếp không tạo suất kết thúc sau giờ đóng cửa.
- Thời hạn giữ ghế hiện là 5 phút. Scheduler chạy `payments:reconcile` mỗi phút để đối soát giao dịch đang chờ và trả ghế của booking hết hạn; ở môi trường phát triển chạy `php artisan schedule:work`. Production cần cài cron chạy `php artisan schedule:run` mỗi phút; các request đặt vé cũng kiểm tra và giải phóng ghế hết hạn ngay.

## Đồ ăn, thức uống và combo

- Migration `2026_12_07_000001_create_concession_tables` bổ sung sản phẩm, đơn đồ ăn và chi tiết đơn với snapshot giá/tên. Migration `2026_12_07_000002_add_staff_operations` bổ sung phân công nhân viên–rạp, POS/idempotency, thông tin khách vãng lai, audit người thao tác và mã QR riêng từng ghế. Trước khi áp migration lên database đang có dữ liệu, chạy `php artisan db:backup`; không chạy `migrate:fresh` hoặc `db:wipe`.
- Quản lý sản phẩm tại khu vực quản trị; ảnh lưu trên public disk. Chạy `php artisan storage:link` nếu `public/storage` chưa được liên kết.
- Đồ ăn trong đơn vé được tính/lưu riêng với tiền vé và xác nhận cùng thao tác thanh toán booking. Khách cũng có thể mua riêng, chọn rạp nhận hàng và theo dõi QR đơn.
- Nhân viên được phân công rạp tại trang người dùng quản trị. Khu vực `/staff` hỗ trợ POS bán vé, bán đồ ăn riêng bằng tiền mặt, quản lý trạng thái chuẩn bị/nhận hàng, tra cứu đơn, soát QR và báo cáo ca theo phạm vi rạp. Giá lấy từ database, không nhận giá do trình duyệt gửi; đơn POS dùng khóa idempotency.
- QR vé xem phim có mã ngẫu nhiên riêng cho từng ghế; QR đồ ăn dùng mã đơn riêng. Soát vé và giao đồ ăn được xử lý độc lập trong transaction, chống quét lại. Mã đơn booking cũ vẫn được hỗ trợ như QR tương thích ngược.
- Đơn đồ ăn chờ thanh toán có thể bị hủy; đơn đã thu tiền không thể hủy qua giao diện nhân viên vì chưa có quy trình hoàn tiền. QR chỉ giao hàng khi đơn đã thanh toán và sẵn sàng nhận. Hệ thống hiện chưa có quản lý tồn kho.
- Email xác nhận dùng Laravel Mail/Queue. Cấu hình mail hiện có trong `.env`; nếu dùng queue bất đồng bộ, chạy worker bằng `php artisan queue:work`. Scheduler hết hạn booking cũng hủy các đơn đồ ăn còn chờ gắn với booking đó.
- POS cần nhân viên thuộc role phù hợp và được Super Admin phân công ít nhất một rạp. Sau khi có backup, áp dụng các migration còn thiếu bằng `php artisan migrate`.

## Kiểm thử

Bộ test chỉ chạy trên database MySQL/MariaDB riêng tên `yunflims_test` (`tests/TestCase.php` từ chối mọi database khác và từ chối chạy nếu database test đã có dữ liệu). Test dùng `DatabaseTransactions`, nên phải migrate database test trước:

```bash
mysql -u root -e "CREATE DATABASE yunflims_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
DB_DATABASE=yunflims_test php artisan migrate --force
npm ci && npm run build   # các view dùng @vite, thiếu manifest thì test giao diện lỗi 500
php artisan test
```

`tests/Feature/MergeRegressionTest.php` giữ các lỗi đã gặp sau lần merge `a956e06` (ghế bị khóa sau khi hết hạn giữ, phim nhiều định dạng không đặt được, route bị mất…) để không tái diễn.

`endroid/qr-code` tạo QR tiêu chuẩn ở định dạng SVG. Composer cần cài dependencies theo `composer.lock`.

## Cấu trúc nghiệp vụ đặt vé

- `app/Services/Booking/BookingReleaser.php`: nơi duy nhất trả ghế (đặt `booking_seats.released_at`, unique index `booking_seats_active_unique` dựa vào cột này), hủy đơn hết hạn giữ ghế và đơn bắp nước chưa trả tiền.
- `app/Services/Booking/BookingCancellationService.php`: khách / nhân viên / quản trị hủy đơn; đơn chờ thanh toán thì trả ghế, đơn đã thanh toán thì hoàn tiền qua cổng (`RefundService`).
- `app/Services/Booking/BookingConfirmationService.php`: xác nhận đơn đã thanh toán (mô phỏng hoặc callback cổng), chốt đơn bắp nước, cộng điểm và gửi email.
- `app/Services/Booking/SeatOccupancy.php`: trạng thái ghế (đã bán / đang giữ) của một suất chiếu, dùng chung cho website và POS.
- `app/Services/LoyaltyService.php`: cộng / thu hồi điểm, luôn ghi sổ `loyalty_point_transactions`.
- `app/Services/Payment/*`: cổng thanh toán (mock, VNPay, MoMo), IPN có chữ ký, chống xử lý lặp, đối soát (`php artisan payments:reconcile`, chạy mỗi phút qua scheduler) và hoàn tiền. Thêm cổng mới (ví dụ ZaloPay): viết class cài đặt `PaymentGateway` rồi khai báo trong `config/payment.php` (`driver`, `required`, `methods`).
- `app/Services/Mail/ConfirmationMailer.php` + `app/Jobs/SendConfirmationEmail.php`: email xác nhận vé/đồ ăn, ghi lịch sử vào bảng `email_logs`, không gửi trùng khi cổng gọi lại nhiều lần, giới hạn gửi lại (60 giây/lần, 5 lần/24 giờ).
- `app/Http/Controllers/Staff/*`: POS, tra cứu/hủy/in lại vé, lịch chiếu và sơ đồ ghế chỉ xem, soát QR, báo cáo ca.

## Thanh toán online và email

1. Chạy migration bổ sung: `php artisan migrate` (thêm `email_logs`, cột `payments.concession_order_id`, `payment_events.outcome`; không xóa dữ liệu).
2. VNPay sandbox: đăng ký tại sandbox.vnpayment.vn, điền `VNPAY_ENABLED=true`, `VNPAY_TMN_CODE`, `VNPAY_HASH_SECRET`. Khai báo IPN URL trên cổng: `https://<domain>/payment/webhook/vnpay`. Return URL do hệ thống gửi kèm: `/payment/return/vnpay`.
3. MoMo sandbox: điền `MOMO_ENABLED=true`, `MOMO_PARTNER_CODE`, `MOMO_ACCESS_KEY`, `MOMO_SECRET_KEY`. IPN URL gửi kèm mỗi giao dịch: `/payment/webhook/momo`.
4. Cổng phải gọi được IPN vào máy bạn: khi chạy local dùng tunnel (ngrok, cloudflared) và đặt `APP_URL` bằng địa chỉ tunnel.
5. Email: cấu hình `MAIL_MAILER=smtp` cùng `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`. Email gửi qua hàng đợi nên phải chạy `php artisan queue:work` (hoặc đặt `QUEUE_CONNECTION=sync` khi thử nghiệm).
6. Chạy scheduler (`php artisan schedule:work`) để đối soát giao dịch và trả ghế hết hạn.

## Lưu ý triển khai production

- Cổng VNPay chỉ bật khi đặt `VNPAY_ENABLED=true` cùng `VNPAY_TMN_CODE` và `VNPAY_HASH_SECRET`. Tắt cổng mô phỏng ở production bằng `PAYMENT_MOCK_ENABLED=false`; nút "Thanh toán mô phỏng" tức thì chỉ hoạt động khi `APP_ENV` là `local` hoặc `testing`.
- Webhook `payment/webhook/*` được miễn CSRF vì cổng gọi từ máy chủ; tính hợp lệ được kiểm tra bằng chữ ký.
- Cấu hình mail và SMTP nếu muốn gửi email xác nhận.
- Xem xét chính sách QR xác minh công khai, HTTPS, URL ứng dụng, cookie/session bảo mật, rate limit và logging trước khi triển khai.
- Cấu hình `APP_ENV=production`, `APP_DEBUG=false`, mail, cache, queue và URL ứng dụng; chạy `php artisan optimize` sau khi cấu hình.
- Backup database trước mọi thay đổi schema production; áp dụng migration đã rà soát bằng `php artisan migrate --force`.
