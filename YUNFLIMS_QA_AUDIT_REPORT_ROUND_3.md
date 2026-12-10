# YUNFLIMS – Báo cáo QA Audit lượt 3: sẵn sàng vận hành (Production Readiness)

- Nhánh: `qa/audit-round-3`, tạo từ `qa/audit-round-2` (ea101da). Chưa push.
- Ngày: 11/12/2026 (Asia/Ho_Chi_Minh).
- Báo cáo trước: `YUNFLIMS_QA_AUDIT_REPORT.md` (70/100), `YUNFLIMS_QA_AUDIT_REPORT_ROUND_2.md` (83/100).
- Phạm vi: không thêm tính năng lớn. Kiểm tra cài đặt, cấu hình, DB, triển khai, nghiệp vụ xuyên suốt, bảo mật, tài liệu.

---

## 1. Môi trường kiểm thử (trung thực)

| Thành phần | Thực tế đã dùng |
|---|---|
| Hệ điều hành | Linux container (Ubuntu 24.04). **Không có máy Windows/Laragon nào được kết nối** |
| PHP | 8.3.6 (CLI và Apache mod_php) |
| DB | MariaDB 10.11.14 |
| Web server | `php artisan serve` (dev DB `yunflims`) và **Apache 2.4 + mod_rewrite** (giống Laragon) cho bản cài sạch |
| Node / Vite | Node 22, Vite 6 |
| Trình duyệt | Chromium (Playwright), desktop 1366px và mobile 390px |
| Mạng | Không ra được VNPay/MoMo, tmdb, wikimedia, SMTP ngoài |

Mọi việc trên Windows/Laragon được thay bằng: (1) chạy cài sạch trên Apache với cấu trúc thư mục giống `C:\laragon\www\YUNFLIMS-main`,
(2) lệnh `php artisan app:doctor` để Binh chạy trên máy thật, (3) hướng dẫn `docs/INSTALL_LARAGON.md`.
Hạng mục chỉ Windows mới kiểm được ghi **BLOCKED**.

## 2. Tóm tắt

| Hạng mục | Lượt 2 | Lượt 3 |
|---|---|---|
| P0 còn mở | 0 lỗi code (sandbox BLOCKED) | 0 lỗi code (sandbox vẫn BLOCKED) |
| P1 còn mở | 0 | 0 (tìm thêm 2 lỗi P1, đã sửa) |
| PHPUnit | 188 test | **195 test, 1.511 assertion, 195 PASS** (không xóa/giảm test cũ) |
| Cài sạch từ đầu | chưa làm | **PASS**: clone mới, DB trống, `app:doctor` hết LỖI |
| E2E trên bản cài sạch | — | **59 PASS, 0 FAIL, 1 INFO** |
| Chạy lại 7 bộ Playwright cũ | — | **0 FAIL ứng dụng** (chi tiết mục 5) |
| Điểm | 83/100 | **88/100** |

Kết luận ngắn: dự án **cài được từ đầu và demo được đầy đủ 3 vai trò** bằng thanh toán mô phỏng.
Chưa đủ điều kiện nhận tiền thật vì VNPay/MoMo chưa đối chiếu sandbox.

## 3. Lỗi phát hiện trong lượt 3

| ID | Mức | Lỗi | Tái hiện | Cách sửa / commit | Kiểm chứng |
|---|---|---|---|---|---|
| R3-1 | **P1** | Admin bấm "Khóa tài khoản" không có tác dụng, nhưng vẫn báo "Đã mở khóa tài khoản." Tài khoản nhân viên nghỉ việc không khóa được | Admin > Người dùng > Khóa: `is_active` không đổi, nhân viên vẫn đăng nhập. Nguyên nhân: `update(['is_active'=>…])` bị bỏ qua âm thầm vì `is_active` không nằm trong `$fillable` | `forceFill()->save()` trong `UserController::toggleActive` (35e43e5) | Test mới FAIL trên code cũ, PASS sau sửa; E2E: khóa xong nhân viên bị đăng xuất |
| R3-2 | **P1** | Mở dự án qua `http://localhost/YUNFLIMS-main/` (Laragon) tải được `.env`, `storage/logs/laravel.log`, `composer.json` | Apache, DocumentRoot là thư mục cha: `curl /YUNFLIMS-main/.env` trả **200** cùng APP_KEY, mật khẩu DB | Thêm `.htaccess` ở thư mục gốc chuyển mọi request vào `public/` (5df269f) | Sau sửa: `.env`, log, `.git/config`, `composer.json`, file trong `storage/app/backups` đều **404** |
| R3-3 | P2 | Trang 500 kế thừa layout chính (Vite, DB, menu), nên khi lỗi DB/Vite thì trang lỗi cũng lỗi | Đọc `errors/500.blade.php` | Trang `errors/minimal` độc lập, CSS inline; 500 và 503 dùng nó (dec534e) | Test render |
| R3-4 | P2 | Không có cách khôi phục bản sao lưu trên Windows (bản `.sql.gz`, Windows không có gunzip/pipe) | — | Lệnh `php artisan db:restore <file> --target=<db mới>`; không bao giờ ghi vào database đã có bảng (5afb584) | Khôi phục thật: số dòng 7 bảng chính khớp 100%. Test: từ chối DB đang chạy, tên DB lạ, file không có |
| R3-5 | P2 | `app:doctor` (mới) crash `QueryException` khi DB trống | Cài sạch, chạy doctor trước `migrate` | Báo LỖI "Database trống, chưa chạy migration" (adc4ac6) | Chạy lại trên DB trống |
| R3-6 | P3 | Thiếu trang 419 (hết phiên) và 429 (thao tác quá nhanh), người dùng thấy trang tiếng Anh mặc định | Để trang lâu rồi gửi form | Thêm 2 trang tiếng Việt (dec534e) | Test + ảnh `error-419.jpg` |
| R3-7 | P3 | `.env.example` thiếu `PAYMENT_HOLD_GRACE_MINUTES`, `PAYMENT_REFUND_CUTOFF_HOURS`, `HOLIDAYS_*`, `DEMO_PASSWORD`, `BACKUP_MYSQL` | So `env()` trong code với `.env.example` | Bổ sung có chú thích | — |
| R3-8 | P3 | Không có tài khoản demo theo vai trò, README hướng dẫn "sửa role bằng SQL" | — | `DemoSeeder`: 6 vai trò, đồ ăn, 2 voucher; không ghi đè, từ chối production | Test idempotent |
| R3-9 | P3 | Poster phim mẫu là link ngoài; khi không có mạng hiện ảnh vỡ (12/12 poster trang /movies) | Chặn mạng, mở /movies | Ảnh thay thế SVG nội bộ khi ảnh lỗi (b03d3ee) | Playwright: ảnh vỡ 12 → 0 |
| R3-10 | P3 | Khung "Thành viên" mới trong admin hiện "Đổi quà **+300**" | Xem khách đã đổi điểm | Hiện dấu theo loại giao dịch như trang khách (567b6a6). Lỗi nằm trong code mới của lượt 3, phát hiện qua ảnh chụp | Test `−300` |
| R3-11 | P3 | `resources/views/welcome.blade.php` không dùng | Không route nào gọi | Xóa | Test toàn bộ |

Lỗi trong script kiểm thử (không phải lỗi ứng dụng): `round2.js` kỳ vọng điểm = `floor(tiền/10000)`, còn quy tắc có sẵn là `round()`
(128.000đ → 13 điểm). Đã sửa script, chạy lại 41/41 PASS.

## 4. Kiểm tra cài đặt (mục 3 của yêu cầu)

Cài sạch: `git clone` nhánh mới vào thư mục trống, database `yunflims_clean` trống, làm đúng các bước trong `docs/INSTALL_LARAGON.md`.

| Bước | Kết quả | Ghi chú |
|---|---|---|
| PHP 8.2+ | PASS (8.3.6) | `app:doctor` kiểm tra |
| `composer install` | PASS | 11 phút trong container vì mạng tải từ git; máy thường nhanh hơn |
| `npm ci` / `npm run build` | PASS | 6 giây / 1 giây |
| `key:generate`, `.env` | PASS | |
| `app:doctor` trước migrate | PASS (báo đúng 2 LỖI: chưa migrate, chưa storage link) | |
| `migrate` trên DB trống | PASS | 45 migration, gồm 2 migration của lượt 2. Lượt 3 **không thêm migration** |
| `storage:link` + quyền ghi `storage/`, `bootstrap/cache` | PASS | Apache chạy user khác vẫn ghi được |
| `db:seed`, `DemoSeeder`, `showtimes:generate-test --force` | PASS | 36 phim, 6 phòng, 360 ghế, 7 tài khoản, 111 suất |
| `app:doctor` sau cài | PASS: 0 LỖI, 0 cảnh báo | |
| `php artisan test` từ bản clone | PASS | |
| mysqldump / mysql client | PASS trên Linux | Windows: đặt `BACKUP_MYSQLDUMP`, `BACKUP_MYSQL` (doctor báo nếu sai) |
| Queue (`database`) + email | PASS | Không chạy worker thì email "queued" (đúng); chạy `queue:work` thì "sent" |
| Scheduler | PASS | `schedule:list`: reconcile mỗi phút, backup 02:00. `system:health` báo LỖI khi scheduler chưa chạy (đúng) |
| Cache / session `database` | PASS | |
| Chạy trên Windows/Laragon thật | **BLOCKED** | Không có máy Windows. Nhờ Binh chạy `php artisan app:doctor` |

## 5. Kết quả kiểm thử nghiệp vụ và hồi quy

### 5.1 E2E trên bản cài sạch (Apache/serve, DB `yunflims_clean`, tài khoản demo): 59 PASS, 0 FAIL, 1 INFO

- **Khách (PASS):** đăng ký, đăng xuất, đăng nhập; tìm phim, chi tiết, lịch chiếu; giữ ghế và hủy đơn chờ; combo + `DEMO10` + thanh toán mô phỏng.
  Tiếp theo: số tiền gửi cổng đúng (vé + đồ ăn − giảm giá), email `sent` sau `queue:work`, QR, tải PDF, lịch sử, cộng điểm.
  Cuối cùng: hủy vé đã trả tiền thì hoàn tiền và thu hồi điểm; đổi 300 điểm lấy voucher.
- **Nhân viên (PASS):** mở ca; POS có `QUAY20K`; bán đồ ăn riêng, chuẩn bị rồi sẵn sàng; tra cứu, in lại (có nhật ký), hóa đơn 80mm.
  Soát vé: vé hợp lệ, quét lặp bị chặn, mã giả bị chặn. QR đồ ăn: giao được, quét lặp bị chặn. Báo cáo ca, kết ca chênh lệch 0.
- **Admin (PASS):** 9 trang quản trị, sơ đồ ghế; tạo nhân viên soát vé có rạp (POS 403, soát vé 200); khóa tài khoản (sau sửa R3-1); xem thành viên; sửa voucher; xuất CSV; khung tình trạng hệ thống.
- **Trang lỗi (PASS):** 404, 403, 419.
- **INFO:** hủy vé đã trả tiền không trả lại lượt dùng voucher (`DEMO10` 2 → 2). Đây là chính sách hiện tại, chỉ đơn chưa thanh toán mới trả lượt. Đã ghi vào giới hạn.

### 5.2 Hồi quy 7 bộ Playwright cũ (dev DB)

| Bộ | Kết quả |
|---|---|
| customer | 45 PASS |
| staff | 17 PASS, 3 INFO (ghi số liệu) |
| security | 48 PASS, 3 INFO (header, cookie, đánh giá). Mục "callback lặp lại" chỉ ghi số liệu: đơn `confirmed/paid`, 1 lần `processed`, 1 email, nên không xử lý 2 lần |
| admin | 21 PASS |
| business | 9 PASS, 8 INFO |
| round2 | 41 PASS (sau khi sửa kỳ vọng của script, xem mục 3) |
| roles | Super Admin 26/26 trang 200; Quản lý chi nhánh 17 trang 200, 9 trang 403; Bán vé 7/19; Soát vé 4/22; Nội dung 8/18; Khách 0/26 (toàn 403). Khớp ma trận quyền |

### 5.3 PHPUnit

195 test, 1.511 assertion, **195 PASS** (lượt 2: 188). Test mới nằm trong `tests/Feature/ProductionReadinessTest.php`.

## 6. Bảo mật (mục 5)

| Kiểm tra | Kết quả | Bằng chứng |
|---|---|---|
| IDOR, CSRF, XSS, SQLi, mass assignment, quyền Staff/Admin | PASS | Bộ security (48) và roles chạy lại |
| Callback giả, callback lặp, giá giả từ trình duyệt, voucher sai kênh | PASS | security, round2 |
| Mock không bật được ở production | PASS | `MockPaymentProductionLockTest` (3 test) |
| Đặt trùng ghế **đồng thời** | PASS | 30 khách đăng nhập cùng bấm giữ 1 ghế cùng lúc trên Apache: **1 giữ được, 29 bị trả về sơ đồ ghế**, DB chỉ 1 bản ghi |
| QR giả / QR đã dùng (vé và đồ ăn) | PASS | E2E 5.1 |
| Lộ `.env`, log, backup qua `php artisan serve` / DocumentRoot = `public` | PASS | 18 URL (`/.env`, `/storage/logs/*.log`, `/storage/app/backups/*`, `/../.env`, `/%2e%2e/.env`, `/.git/config`, `/composer.lock`…) đều 403/404 |
| Lộ `.env` khi phục vụ thư mục gốc (localhost/YUNFLIMS-main) | **FAIL → đã sửa** (R3-2) | 200 → 404 |
| Upload độc hại | PASS | bộ admin chạy lại: file `evil.jpg` chứa mã PHP bị từ chối, ảnh PNG thật được nhận |
| Tài khoản bị khóa | PASS sau sửa R3-1 | |

## 7. Hiệu năng (thử cục bộ, không phải load test thật)

Một máy 4 lõi chạy cả Apache + mod_php + MariaDB, `APP_DEBUG=false`, chưa `config:cache`/`route:cache`, 20 kết nối đồng thời:

| Trang | Request | Lỗi | req/giây | p50 | p95 |
|---|---|---|---|---|---|
| Trang chủ | 400 | 0 | 113 | 177 ms | 255 ms |
| Danh sách + chi tiết phim | 400 | 0 | 136 | 146 ms | 195 ms |
| Sơ đồ ghế (khách vãng lai, chuyển hướng đăng nhập) | 200 | 0 | 129 | 153 ms | 199 ms |

Load test thật với nhiều máy, cổng thanh toán và mạng thật: **BLOCKED** (không có hạ tầng).

## 8. Giao diện, mã thừa (mục 7)

- 8 trang công khai × 2 kích thước màn hình: **không tràn ngang**, không lỗi JS. Lỗi console còn lại chỉ do ảnh ngoài bị chặn mạng.
- Ảnh vỡ: 12/12 poster → 0 sau R3-9. Ảnh đồ ăn cần `storage:link` (doctor kiểm tra).
- Trang lỗi 403/404/419/429/500/503 tiếng Việt.
- Mã thừa:
  - Đã xóa `welcome.blade.php`.
  - Còn giữ, không xóa vì có thể chứa dữ liệu hoặc dùng sau:
    - Model `GiftCard` và `GiftCardTransaction`, chưa có luồng mua thẻ.
    - Bảng `loyalty_transactions`: không có model, 0 dòng, đã được thay bằng `loyalty_point_transactions`.
  - Mọi controller đều có route.
- N+1 và truy vấn báo cáo: đã xử lý ở lượt 2. `preventLazyLoading` bật trong test và 195 test không vi phạm.

## 9. File thay đổi (ea101da..HEAD)

| File | Thay đổi |
|---|---|
| `.htaccess` (mới) | chặn lộ file khi phục vụ thư mục gốc |
| `.env.example` | thêm biến còn thiếu, có chú thích |
| `app/Console/Commands/AppDoctor.php` (mới) | `php artisan app:doctor` |
| `app/Console/Commands/RestoreDatabase.php` (mới) | `php artisan db:restore` |
| `config/backup.php` | `BACKUP_MYSQL` |
| `app/Http/Controllers/Admin/UserController.php` | sửa khóa tài khoản; dữ liệu thành viên |
| `resources/views/admin/users/show.blade.php` | khung Thành viên + lịch sử điểm |
| `resources/views/errors/{minimal,419,429,500,503}.blade.php` | trang lỗi |
| `resources/views/welcome.blade.php` | xóa |
| `resources/js/app.js` | ảnh thay thế khi ảnh lỗi |
| `database/seeders/DemoSeeder.php` (mới) | dữ liệu demo |
| `tests/Feature/ProductionReadinessTest.php` (mới) | 7 test |
| `README.md`, `docs/INSTALL_LARAGON.md`, `docs/OPERATIONS.md`, `docs/DEMO.md` | tài liệu |
| `docs/qa/screenshots/round3/*` | ảnh bằng chứng |

**Migration mới: không có.** Không sửa migration cũ, không xóa dữ liệu, không chạy lệnh phá hủy trên DB dev.

Commit: dec534e, adc4ac6, 35e43e5, 5df269f, b03d3ee, 5afb584, 7e0e5b4, 567b6a6 và commit báo cáo này.

## 10. Tài liệu (mục 8)

| Yêu cầu | Nơi |
|---|---|
| README | `README.md` (cài nhanh, bảng tài liệu, tài khoản demo) |
| Cài trên Windows/Laragon, tạo DB, `.env`, lỗi thường gặp | `docs/INSTALL_LARAGON.md` |
| Queue, scheduler, backup, restore, health, production | `docs/OPERATIONS.md` |
| Tài khoản demo, kịch bản demo, ma trận quyền, giới hạn | `docs/DEMO.md` |
| Sandbox thanh toán | `docs/PAYMENT_SANDBOX_CHECKLIST.md` |

Không có mật khẩu thật hay thông tin thanh toán thật trong Git. `Demo@12345` là mật khẩu thử nghiệm công khai, DemoSeeder không chạy ở production.

## 11. BLOCKED (không tự nhận PASS)

| Hạng mục | Lý do | Cần gì để mở khóa |
|---|---|---|
| VNPay sandbox | không có TMN code/secret, container không ra được cổng | khóa sandbox + tunnel, làm theo checklist |
| MoMo sandbox | như trên | partner code/access/secret sandbox |
| Gửi email SMTP thật | không có SMTP, mạng chặn | tài khoản SMTP (Gmail App Password, Mailtrap…) |
| Quét QR bằng camera điện thoại | cần HTTPS + điện thoại | domain HTTPS hoặc tunnel |
| In máy in nhiệt 80mm | không có máy in | máy in thật |
| Chạy trên Windows/Laragon | không có máy Windows | Binh chạy `php artisan app:doctor` và gửi kết quả |
| Load test thật | không có hạ tầng | k6/JMeter trên máy chủ riêng |

## 12. Hạn chế còn lại

- `BookingController` vẫn lớn (~800 dòng), cố ý chưa tách để tránh rủi ro trước nghiệm thu.
- Hủy vé đã trả tiền không trả lượt voucher.
- Thẻ quà tặng chỉ có trang giới thiệu.
- Không có quản lý tồn kho đồ ăn.
- Poster phim mẫu là link ngoài, cần quyền sử dụng ảnh trước khi đưa lên production.
- Bảng `loyalty_transactions` thừa (0 dòng), có thể xóa bằng migration mới sau khi xác nhận DB thật cũng trống.

## 13. Bảng điểm

| # | Tiêu chí | Lượt 2 | Lượt 3 | Lý do |
|---|---|---|---|---|
| 1 | Chức năng đặt vé khách hàng | 9 | 9 | Toàn bộ luồng PASS trên bản cài sạch |
| 2 | Thanh toán và đối soát | 7 | 7 | Không đổi: chưa sandbox thật |
| 3 | Vận hành nhân viên | 9 | 9 | E2E ca/POS/soát vé PASS |
| 4 | Quản trị và phân quyền | 8 | 9 | Sửa khóa tài khoản, xem thành viên, ma trận quyền khớp |
| 5 | Toàn vẹn dữ liệu và đồng thời | 9 | 9 | 30 khách tranh 1 ghế: 1 người giữ được |
| 6 | Bảo mật | 9 | 9 | Chặn lộ `.env` khi phục vụ sai thư mục |
| 7 | UI/UX desktop | 8 | 8 | Trang lỗi đầy đủ, ảnh thay thế |
| 8 | UI/UX mobile | 8 | 8 | Không tràn ngang |
| 9 | Hiệu năng và hạ tầng / triển khai | 8 | 10 | Cài sạch PASS, `app:doctor`, backup + restore đã kiểm, tài liệu vận hành |
| 10 | Chất lượng code, kiểm thử, tài liệu | 8 | 10 | 195 test, tài liệu cài đặt/vận hành/demo đầy đủ |
| | **Tổng** | **83/100** | **88/100** | Còn trừ điểm vì thanh toán online, SMTP, camera, máy in, Windows thật đều chưa kiểm chứng |

## 14. Chạy trên Laragon sau khi tải về

Chi tiết: `docs/INSTALL_LARAGON.md`. Tóm tắt:

```bash
composer install
npm ci && npm run build
copy .env.example .env
php artisan key:generate
# sửa DB_*, PAYMENT_MOCK_ENABLED=true, BACKUP_MYSQLDUMP / BACKUP_MYSQL trong .env
php artisan migrate
php artisan storage:link
php artisan db:seed
php artisan db:seed --class="Database\Seeders\DemoSeeder"
php artisan showtimes:generate-test --force
php artisan app:doctor
```

Mở `http://yunflims-main.test` (không dùng `http://localhost/YUNFLIMS-main/`).
Để 2 cửa sổ chạy `php artisan queue:work` và `php artisan schedule:work`.
Đăng nhập `admin@yunflims.test` / `Demo@12345`.

Nếu DB trên máy đã có dữ liệu từ lượt trước, **chỉ** chạy `php artisan migrate` (không fresh).
Chạy `php artisan db:backup` trước.
