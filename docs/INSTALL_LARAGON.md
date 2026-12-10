# Cài đặt YUNFLIMS trên Windows với Laragon

Hướng dẫn cho người mới, đi từ máy trống tới lúc mở được trang web và đăng nhập bằng tài khoản demo.
Thư mục ví dụ: `C:\laragon\www\YUNFLIMS-main`. Đổi tên cho đúng máy bạn.

> Ghi chú trung thực: các bước dưới đây đã được chạy thử trên Linux (PHP 8.3, MariaDB 10.11, Apache 2.4) với một bản clone sạch.
> Chưa được chạy trực tiếp trên một máy Windows/Laragon trong vòng kiểm thử này. Lệnh `php artisan app:doctor` (bước 6)
> sẽ báo ngay chỗ nào trên máy bạn chưa đúng.

## 1. Chuẩn bị phần mềm

| Phần mềm | Yêu cầu | Kiểm tra |
|---|---|---|
| Laragon (bản Full) | có Apache, MySQL, Composer, Node | mở Laragon, bấm **Start All** |
| PHP | **8.2 trở lên** | `php -v` trong Terminal của Laragon |
| Composer | 2.x | `composer -V` |
| Node.js | 18 trở lên (khuyên 20/22) | `node -v`, `npm -v` |
| MySQL | 8.x (hoặc MariaDB 10.6+) | Laragon > Database |

Laragon cũ (6.0) đi kèm PHP 8.1, chưa đủ. Tải PHP 8.2/8.3 bản **Thread Safe x64** từ windows.php.net, giải nén vào
`C:\laragon\bin\php\`, rồi chọn trong **Menu > PHP > Version**. Node cũ thì cài Node LTS từ nodejs.org.

Bật các extension PHP (Menu > PHP > Extensions): `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `curl`, `gd`, `zip`.
Sau khi đổi PHP hoặc extension, bấm **Reload** trong Laragon.

Luôn mở **Terminal của Laragon** (nút Terminal) để chạy lệnh, vì nó đã có sẵn `php`, `composer`, `node`, `mysql` trong PATH.

## 2. Lấy mã nguồn

Giải nén hoặc `git clone` vào `C:\laragon\www\YUNFLIMS-main`, rồi:

```bash
cd C:\laragon\www\YUNFLIMS-main
composer install
npm ci
npm run build
```

- `npm run build` tạo `public/build`. Thiếu bước này mọi trang báo lỗi 500 "Vite manifest not found".
- Nếu từng chạy `npm run dev` rồi tắt, xóa file `public/hot` (doctor sẽ nhắc).

## 3. Tạo database

Laragon > **Database** (HeidiSQL) hoặc Terminal:

```bash
mysql -u root -e "CREATE DATABASE yunflims CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
```

Tài khoản mặc định của Laragon là `root`, mật khẩu trống.

## 4. Cấu hình `.env`

```bash
copy .env.example .env
php artisan key:generate
```

Mở `.env` và sửa các dòng sau (giá trị mẫu cho máy local):

```dotenv
APP_ENV=local
APP_DEBUG=true
APP_URL=http://yunflims-main.test

DB_DATABASE=yunflims
DB_USERNAME=root
DB_PASSWORD=

# Chỉ local: bật thanh toán mô phỏng để demo luồng đặt vé (bị khóa cứng ở production)
PAYMENT_MOCK_ENABLED=true

# Email: "log" ghi email vào storage/logs/laravel.log, không gửi thật
MAIL_MAILER=log

# Sao lưu/khôi phục: đường dẫn đầy đủ tới công cụ MySQL của Laragon (đổi đúng tên thư mục phiên bản)
BACKUP_MYSQLDUMP="C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysqldump.exe"
BACKUP_MYSQL="C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe"
```

Xem tên thư mục MySQL thật bằng cách mở `C:\laragon\bin\mysql\`.
Sau mỗi lần sửa `.env`: `php artisan config:clear`.

## 5. Tạo bảng và dữ liệu demo

```bash
php artisan migrate
php artisan storage:link
php artisan db:seed
php artisan db:seed --class="Database\Seeders\DemoSeeder"
php artisan showtimes:generate-test --force
```

- `migrate` chỉ thêm bảng còn thiếu, không xóa dữ liệu.
- `db:seed` thêm 36 phim mẫu, 1 rạp, 6 phòng, 360 ghế, 3 định dạng.
- `DemoSeeder` tạo 6 tài khoản demo theo vai trò, 4 món đồ ăn/combo và 2 voucher. Chạy lại nhiều lần không ghi đè tài khoản đã có.
- `showtimes:generate-test` tạo lịch chiếu 7 ngày tới (không xóa lịch cũ).
- Không chạy `migrate:fresh`, `db:wipe` trên dữ liệu cần giữ.

## 6. Kiểm tra môi trường

```bash
php artisan app:doctor
```

Lệnh chỉ đọc, không sửa gì. Mọi dòng `LỖI` phải xử lý; dòng `CẢNH BÁO` nên xem. Ví dụ hay gặp:

| Dòng báo | Cách sửa |
|---|---|
| Extension gd / zip | bật trong Menu > PHP > Extensions, Reload |
| Database trống, chưa chạy migration | `php artisan migrate` |
| Storage link | `php artisan storage:link` (chạy Terminal bằng quyền Administrator nếu Windows từ chối tạo link) |
| Vite manifest | `npm run build` |
| mysqldump / mysql client | sửa `BACKUP_MYSQLDUMP` / `BACKUP_MYSQL` như bước 4 |
| Cổng thanh toán | local: `PAYMENT_MOCK_ENABLED=true` |

## 7. Mở trang web

Bấm **Reload** trong Laragon để nó tạo virtual host, rồi mở **http://yunflims-main.test**
(Laragon trỏ thẳng vào thư mục `public`). Đăng nhập bằng tài khoản trong [DEMO.md](DEMO.md).

Không dùng địa chỉ `http://localhost/YUNFLIMS-main/`: cách này mở cả thư mục gốc dự án. Dự án đã có `.htaccess`
ở thư mục gốc để chặn tải `.env`, log và bản sao lưu, nhưng đường dẫn đúng vẫn là virtual host.

Cách khác không cần Apache: `php artisan serve` rồi mở http://127.0.0.1:8000 (đặt `APP_URL` tương ứng).

## 8. Hàng đợi và lịch chạy tự động

Email xác nhận vé được gửi qua hàng đợi; đối soát thanh toán, giải phóng ghế hết hạn và sao lưu chạy theo lịch.
Khi demo, mở thêm **hai cửa sổ Terminal** của Laragon và để chạy:

```bash
php artisan queue:work --tries=3
```

```bash
php artisan schedule:work
```

Không có `queue:work` thì email nằm ở trạng thái "queued". Không có `schedule:work` thì ghế giữ quá hạn chỉ được
giải phóng khi có người mở sơ đồ ghế, và không có bản sao lưu tự động lúc 02:00.

Để chạy ngầm lâu dài trên Windows: Task Scheduler tạo tác vụ chạy mỗi phút
`C:\laragon\bin\php\<php-8.x>\php.exe C:\laragon\www\YUNFLIMS-main\artisan schedule:run`.

## 9. Chạy bộ test (tùy chọn)

Test chỉ chạy trên database riêng `yunflims_test` để không đụng dữ liệu thật:

```bash
mysql -u root -e "CREATE DATABASE yunflims_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
cmd /C "set DB_DATABASE=yunflims_test&& php artisan migrate"
php artisan test
```

`cmd /C` chỉ đổi `DB_DATABASE` trong lệnh đó (chạy được cả trong PowerShell), nên các lệnh sau vẫn dùng database `yunflims`.
`php artisan test` tự dùng `yunflims_test` (khai báo trong `phpunit.xml`) và từ chối chạy trên database khác.

## 10. Lỗi thường gặp

| Hiện tượng | Nguyên nhân / cách sửa |
|---|---|
| 500 "Vite manifest not found" | chưa `npm run build` |
| Trang không có CSS sau khi tắt `npm run dev` | xóa `public/hot` |
| 419 "Phiên làm việc đã hết hạn" | trang mở quá lâu; tải lại. Nếu lặp lại: `APP_URL` khác địa chỉ đang mở |
| 429 khi đăng nhập | sai mật khẩu quá 5 lần/phút; đợi 1 phút |
| Ảnh đồ ăn không hiện | chưa `php artisan storage:link` |
| Poster hiện khung "YUNFLIMS" | link ảnh phim mẫu là link ngoài; máy không có mạng thì hiện ảnh thay thế |
| "Chưa bật cổng nào" ở trang thanh toán | `PAYMENT_MOCK_ENABLED=true` (chỉ local) |
| `db:backup` báo không chạy được mysqldump | sửa `BACKUP_MYSQLDUMP` |
| Sửa `.env` không có tác dụng | `php artisan config:clear` |
