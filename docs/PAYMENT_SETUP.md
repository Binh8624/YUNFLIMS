# Hướng dẫn cài đặt & thanh toán (Mock / VNPay / MoMo)

Tài liệu này dành cho người clone repo về chạy local và test thanh toán.

---

## 1. Cài đặt nhanh cho người mới clone

Yêu cầu: PHP 8.2+, Composer, Node.js 18+, npm.

```bash
composer install
cp .env.example .env        # Windows: copy .env.example .env
php artisan key:generate
```

### Dùng SQLite (nhanh nhất, giống môi trường local hiện tại)

```bash
# Windows
type nul > database\database.sqlite

# Linux / macOS
touch database/database.sqlite
```

Trong `.env`:

```env
DB_CONNECTION=sqlite
```

Sau đó:

```bash
php artisan migrate --seed
php artisan storage:link
npm install
npm run build
php artisan serve
```

Mở: `http://127.0.0.1:8000`

### Dùng MySQL / MariaDB

Tạo database rồi sửa `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=yunflims
DB_USERNAME=root
DB_PASSWORD=
```

Sau đó chạy lại:

```bash
php artisan migrate --seed
```

### Tài khoản sau khi seed

- Customer: `test@example.com` / `password`
- Hoặc tự đăng ký tài khoản mới trên giao diện.

Tạo tài khoản admin:

```bash
php artisan tinker --execute="App\Models\User::create(['name'=>'Admin','email'=>'admin@example.com','password'=>bcrypt('password'),'role'=>'super_admin']);"
```

Đăng nhập admin bằng `admin@example.com` / `password`.

### Gửi mail / queue

`.env.example` mặc định `QUEUE_CONNECTION=sync` để chạy local không cần worker.
Nếu đổi sang `QUEUE_CONNECTION=database`, cần chạy thêm:

```bash
php artisan queue:work
```

---

## 2. Thanh toán mô phỏng (mặc định, không cần credential)

Điều kiện:

```env
APP_ENV=local
PAYMENT_MOCK_ENABLED=true
```

Trên trang thanh toán của một vé đang chờ, nút **Thanh toán mô phỏng** sẽ hiện ra.

Quy trình test:

1. Đặt vé mới.
2. Bấm **Thanh toán mô phỏng** → xác nhận.
3. Vé chuyển `confirmed/paid`, có bản ghi `Payment` và điểm tích lũy.
4. Bấm **Hủy vé & hoàn tiền** để test hoàn tiền.

---

## 3. VNPay sandbox

### Bước 1: Tạo URL public

VNPay cần gọi được vào máy bạn, nên không dùng `127.0.0.1`.

```bash
ngrok http 8000
```

Ví dụ được `https://abc123.ngrok-free.app`.

### Bước 2: Đăng ký merchant sandbox

Mở: https://sandbox.vnpayment.vn/devreg/

Điền:

| Trường | Giá trị |
|---|---|
| Tên Website / Thương hiệu | `YUNFLIMS` |
| Địa chỉ Website | `https://abc123.ngrok-free.app` |
| Email đăng ký | email của bạn |
| IPN URL | `https://abc123.ngrok-free.app/payments/vnpay/webhook` |

Sau khi đăng ký, lấy:

- `vnp_TmnCode`
- `vnp_HashSecret`

### Bước 3: Cấu hình `.env`

```env
APP_URL=https://abc123.ngrok-free.app

VNPAY_ENABLED=true
VNPAY_TMN_CODE=...
VNPAY_HASH_SECRET=...
VNPAY_PAY_URL=https://sandbox.vnpayment.vn/paymentv2/vpcpay.html
VNPAY_API_URL=https://sandbox.vnpayment.vn/merchant_webapi/api/transaction
```

Chạy:

```bash
php artisan optimize:clear
```

### Bước 4: Test

1. Đặt vé → trang thanh toán.
2. Nút **VNPay** xuất hiện.
3. Bấm → chuyển sang cổng sandbox.
4. Dùng thẻ test hiển thị trên trang sandbox.
5. Quay về ứng dụng → vé `confirmed/paid`.

Callback của dự án:

- Return (trình duyệt quay về): `GET /payments/vnpay/return`
- IPN (server-to-server): `GET|POST /payments/vnpay/webhook`

---

## 4. MoMo sandbox

### Bước 1: Lấy credential sandbox

Đăng ký tài khoản merchant/developer MoMo để lấy:

- `partnerCode`
- `accessKey`
- `secretKey`

### Bước 2: Cấu hình `.env`

```env
APP_URL=https://abc123.ngrok-free.app

MOMO_ENABLED=true
MOMO_PARTNER_CODE=...
MOMO_ACCESS_KEY=...
MOMO_SECRET_KEY=...
MOMO_STORE_ID=YUNFLIMS
MOMO_PARTNER_NAME=YUNFLIMS
MOMO_ENDPOINT=https://test-payment.momo.vn/v2/gateway/api/create
MOMO_REFUND_ENDPOINT=https://test-payment.momo.vn/v2/gateway/api/refund
MOMO_QUERY_ENDPOINT=https://test-payment.momo.vn/v2/gateway/api/query
```

Chạy:

```bash
php artisan optimize:clear
```

### Bước 3: Test

1. Đặt vé → trang thanh toán.
2. Nút **Ví MoMo / Thẻ ATM / Thẻ quốc tế** xuất hiện tuỳ phương thức bật.
3. Bấm → chuyển sang MoMo sandbox.
4. Hoàn tất thanh toán test.
5. Quay về ứng dụng → vé `confirmed/paid`.

Callback của dự án:

- Return: `GET /payments/momo/return`
- IPN: `POST /payments/momo/webhook`

---

## 5. Biến môi trường thanh toán

```env
PAYMENT_GATEWAY=mock
PAYMENT_MOCK_ENABLED=true
PAYMENT_MOCK_SECRET=
PAYMENT_REFUND_CUTOFF_HOURS=0
PAYMENT_ONLINE_HOLD_MINUTES=15
```

- `PAYMENT_REFUND_CUTOFF_HOURS`: số giờ tối thiểu trước suất chiếu được phép hoàn tiền.
- `PAYMENT_ONLINE_HOLD_MINUTES`: khi bắt đầu thanh toán online, ghế được giữ thêm tối thiểu số phút này.

---

## 6. Lưu ý bảo mật khi đẩy code lên Git

**Không commit file `.env`.**

Repo đã ignore:

- `.env`
- `database/*.sqlite`
- `Yunfilms-services/`
- `smoke-result.json`, `smoke-post-result.json`

Mỗi người tự tạo `.env` từ `.env.example` và dùng credential sandbox của riêng mình.
Không chia sẻ `VNPAY_HASH_SECRET` hoặc `MOMO_SECRET_KEY` trong source code / chat công khai.

Nếu muốn dùng chung tài khoản sandbox nội bộ, hãy lưu trong password manager hoặc secret vault, không đưa vào Git.

---

## 7. Checklist kiểm tra sau khi pull

- [ ] `php artisan migrate` chạy không lỗi
- [ ] `npm run build` thành công
- [ ] `php artisan storage:link` đã chạy
- [ ] Đăng nhập được tài khoản customer
- [ ] Đặt vé và thấy trang thanh toán
- [ ] Nút **Thanh toán mô phỏng** hoạt động
- [ ] Nút VNPay/MoMo hiện khi đã bật + nhập credential
- [ ] Thanh toán xong vé thành `confirmed/paid`
- [ ] Hủy vé & hoàn tiền thành công
- [ ] Admin không tính đơn đã refund vào doanh thu

---

## 8. Lỗi thường gặp

| Lỗi | Nguyên nhân / cách xử lý |
|---|---|
| `sandbox.vnpayment.vn` ra 404 | Bình thường. Dùng `/devreg/` để đăng ký, `/merchantv2/` để đăng nhập |
| Không thấy nút VNPay/MoMo | Chưa `*_ENABLED=true`, thiếu credential, hoặc chưa `php artisan optimize:clear` |
| IPN không được gọi | Ngrok đã tắt, `APP_URL` sai, IPN URL sai route |
| Thanh toán xong nhưng vé chưa paid | Kiểm tra `storage/logs/laravel.log`, chữ ký callback, amount khớp |
| MoMo báo sai chữ ký | Sai `accessKey` / `secretKey` |
| VNPay báo sai chữ ký | Sai `vnp_HashSecret` hoặc `vnp_TmnCode` |
| Mail không gửi | Đang để `QUEUE_CONNECTION=database` nhưng không chạy `queue:work` |
