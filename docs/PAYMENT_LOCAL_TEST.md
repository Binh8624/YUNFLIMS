# Chạy thử thanh toán online trên máy local (Laragon)

Code VNPay và MoMo đã có sẵn. Cổng chỉ hiện ở trang thanh toán khi `*_ENABLED=true` **và** đủ khóa.
Trên máy local, cổng **không gọi được IPN** về `127.0.0.1`, nên hệ thống xác nhận đơn theo 2 cách khác:

1. Khi cổng chuyển trình duyệt về `/payment/return/{gateway}`: kết quả được kiểm chữ ký rồi ghi nhận ngay.
2. Nếu khách đóng tab trước khi được chuyển về: trang vé có nút **"Kiểm tra lại thanh toán"**,
   hệ thống hỏi thẳng cổng (MoMo query / VNPay querydr) và cập nhật đơn.
   Lệnh `php artisan schedule:work` (mở ở một cửa sổ riêng) cũng tự đối soát mỗi phút.

## MoMo (test, không cần đăng ký)

Thêm vào `.env`:

```
MOMO_ENABLED=true
MOMO_PARTNER_CODE=MOMOBKUN20180529
MOMO_ACCESS_KEY=klm05TvNBzhg7h7j
MOMO_SECRET_KEY=at67qH6mk8w5Y1nAyMoYKMWACiEi2bsa
MOMO_ENDPOINT=https://test-payment.momo.vn
```

Rồi chạy `php artisan config:clear` và `php artisan payments:check-config`.
Cảnh báo "APP_URL là địa chỉ local" là bình thường khi thử trên máy (chỉ ảnh hưởng IPN).

Thanh toán thử: chọn "Thẻ ATM qua MoMo" rồi dùng thẻ test trên trang
https://developers.momo.vn (mục Test Instructions), hoặc "Ví MoMo" và quét QR bằng app MoMo bản test.
Số tiền MoMo nhận: từ 1.000 đ đến 50.000.000 đ.

## VNPay (cần đăng ký sandbox miễn phí)

Đăng ký tại https://sandbox.vnpayment.vn/devreg/ để nhận `vnp_TmnCode` và `vnp_HashSecret` qua email, rồi:

```
VNPAY_ENABLED=true
VNPAY_TMN_CODE=...
VNPAY_HASH_SECRET=...
```

Thẻ test thường dùng: ngân hàng NCB, số thẻ `9704198526191432198`, tên `NGUYEN VAN A`,
ngày phát hành `07/15`, OTP `123456` (kiểm tra lại trong email VNPay gửi).

## Tắt cổng mô phỏng khi đã thử thật

Đặt `PAYMENT_MOCK_ENABLED=false` để khách chỉ thấy VNPay/MoMo. Ở `APP_ENV=production` cổng mô phỏng luôn bị khóa.

## Lên môi trường thật

Cần `APP_URL` là HTTPS public (host thật, ngrok hoặc Cloudflare Tunnel) để nhận IPN, và khóa merchant thật.
Làm theo `docs/PAYMENT_SANDBOX_CHECKLIST.md`.
