# Vận hành YUNFLIMS

Tài liệu cho người chạy hệ thống hằng ngày: tiến trình nền, kiểm tra sức khỏe, sao lưu và khôi phục, cấu hình quan trọng.
Cài đặt lần đầu trên Windows xem [INSTALL_LARAGON.md](INSTALL_LARAGON.md).

## 1. Tiến trình phải luôn chạy

| Tiến trình | Lệnh | Làm gì | Thiếu thì sao |
|---|---|---|---|
| Hàng đợi | `php artisan queue:work --tries=3` | gửi email xác nhận vé/đồ ăn | email kẹt ở "queued" |
| Lịch chạy | `php artisan schedule:work` (dev) hoặc `schedule:run` mỗi phút (cron / Task Scheduler) | `payments:reconcile` mỗi phút, `db:backup --keep=14` lúc 02:00 | giao dịch online treo không được đối soát, ghế hết hạn chậm giải phóng, không có bản sao lưu |

Xem lịch: `php artisan schedule:list`.

Linux (production) dùng supervisor cho `queue:work` và cron:
```
* * * * * cd /var/www/yunflims && php artisan schedule:run >> /dev/null 2>&1
```
Sau mỗi lần cập nhật mã: `php artisan queue:restart`.

## 2. Kiểm tra sức khỏe

| Lệnh | Khi nào |
|---|---|
| `php artisan app:doctor` | sau khi cài, đổi máy, đổi `.env`. Kiểm tra PHP, extension, DB, migration, storage link, Vite build, mysqldump/mysql, queue, mail, cổng thanh toán. Chỉ đọc. Mã thoát 1 nếu có LỖI |
| `php artisan system:health` | hằng ngày. Kiểm tra scheduler có chạy, job lỗi, email lỗi, giao dịch treo, bản sao lưu mới nhất, log. Cùng nội dung có ở khung "Tình trạng hệ thống" trên Dashboard admin |
| `php artisan payments:check-config` | trước khi bật VNPay/MoMo thật. Xem [PAYMENT_SANDBOX_CHECKLIST.md](PAYMENT_SANDBOX_CHECKLIST.md) |
| `php artisan queue:failed` / `queue:retry all` | khi health báo job thất bại |

Log: `storage/logs/laravel.log`, log thanh toán riêng `storage/logs/payments-YYYY-MM-DD.log`.

## 3. Sao lưu

```bash
php artisan db:backup --keep=14
```

- Tạo `storage/app/backups/<database>-YYYYMMDD-HHMMSS.sql.gz` (đổi thư mục bằng `BACKUP_PATH`).
- Dùng `mysqldump --single-transaction`: không khóa bảng, không xóa dữ liệu. Giữ 14 bản mới nhất.
- Windows/Laragon: đặt `BACKUP_MYSQLDUMP` tới `mysqldump.exe`.
- Nên chép bản sao lưu ra ổ khác hoặc đám mây. Bản sao lưu nằm trong `storage/`, không truy cập được qua web.

## 4. Khôi phục

```bash
php artisan db:restore storage/app/backups/yunflims-20261211-020000.sql.gz --target=yunflims_restore
```

- Lệnh tạo database `yunflims_restore` (mặc định `<database hiện tại>_restore`) rồi nạp bản sao lưu vào đó.
- **Không bao giờ ghi vào database đã có bảng**, kể cả database đang chạy. Database đang dùng không bị đụng tới.
- In số dòng các bảng chính để đối chiếu. Kiểm tra xong, muốn dùng bản khôi phục thì:
  1. Dừng `queue:work` và `schedule:work`.
  2. Đổi `DB_DATABASE=yunflims_restore` trong `.env`, chạy `php artisan config:clear`.
  3. Chạy `php artisan migrate` (nếu bản sao lưu cũ hơn mã nguồn) và `php artisan app:doctor`.
  4. Bật lại hai tiến trình nền.
- Windows/Laragon: đặt `BACKUP_MYSQL` tới `mysql.exe`. Không cần gunzip.

Đã kiểm chứng (Linux): sao lưu `yunflims_clean` rồi khôi phục vào database mới, số dòng users/movies/showtimes/bookings/payments/
concession_orders/migrations khớp 100%.

## 5. Cấu hình quan trọng trong `.env`

| Biến | Ý nghĩa | Production |
|---|---|---|
| `APP_ENV` / `APP_DEBUG` | môi trường / hiện lỗi chi tiết | `production` / `false` (doctor báo LỖI nếu debug bật ở production) |
| `APP_URL` | địa chỉ web, dùng cho link email, callback thanh toán | đúng domain HTTPS |
| `PAYMENT_MOCK_ENABLED` | thanh toán mô phỏng | `false`. Ở production mock bị khóa cứng dù đặt true |
| `VNPAY_*`, `MOMO_*` | cổng thật | chỉ bật sau khi đối chiếu sandbox |
| `PAYMENT_HOLD_GRACE_MINUTES` | thời gian thêm cho khách đang ở cổng thanh toán | 5 |
| `PAYMENT_REFUND_CUTOFF_HOURS` | khách tự hủy vé online tối thiểu bao nhiêu giờ trước suất chiếu (quầy/quản trị không bị giới hạn, chỉ cần vé chưa soát) | mặc định 2 |
| `CINEMA_REMINDER_HOURS` | gửi email nhắc giờ chiếu trước suất bao nhiêu giờ (0 = tắt). Có scheduler thì chạy mỗi 5 phút (`bookings:send-reminders`); không có scheduler thì web tự chạy tối đa 5 phút/lần khi có người truy cập. Email đi qua hàng đợi nên cần `php artisan queue:work` (hoặc `QUEUE_CONNECTION=sync`) | mặc định 2 |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | đăng nhập bằng Google, xem [GOOGLE_LOGIN.md](GOOGLE_LOGIN.md). Để trống thì nút Google tự ẩn | trống |
| `CINEMA_CHECKIN_OPEN_MINUTES` | soát vé mở trước giờ chiếu bao nhiêu phút (0 = không giới hạn) | mặc định 60 |
| `MAIL_*` | gửi email xác nhận vé và **link đặt lại mật khẩu** (trang Quên mật khẩu) | cần SMTP thật để khách nhận được email; `MAIL_MAILER=log` chỉ ghi vào storage/logs |
| `MAIL_*` | SMTP | SMTP thật, `MAIL_FROM_ADDRESS` thuộc domain của rạp |
| `QUEUE_CONNECTION` | `database` (cần queue:work) hoặc `sync` | `database` |
| `BACKUP_PATH`, `BACKUP_MYSQLDUMP`, `BACKUP_MYSQL` | sao lưu/khôi phục | thư mục ngoài máy chủ web |
| `DEMO_PASSWORD` | mật khẩu tài khoản demo khi chạy DemoSeeder | không dùng (DemoSeeder từ chối chạy ở production) |

## 6. Triển khai production (tóm tắt)

1. DocumentRoot trỏ vào `public/` (không trỏ vào thư mục gốc dự án).
2. `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`.
3. `php artisan migrate --force`, `php artisan storage:link`.
4. `php artisan config:cache && php artisan route:cache && php artisan view:cache`.
5. Tạo tài khoản quản trị: `php artisan admin:create-super-admin` (không dùng DemoSeeder).
6. Chạy queue và scheduler như mục 1, HTTPS bắt buộc (camera quét QR trên điện thoại chỉ chạy trên HTTPS).
7. `php artisan app:doctor` và `php artisan system:health` phải không còn LỖI.
