# Checklist kiểm thử VNPay / MoMo sandbox

Trạng thái hiện tại: **BLOCKED**. Chưa có tài khoản sandbox, và máy chủ thử không ra được Internet. Code tích hợp đã có test tự động: chữ ký, IPN, số tiền sai, callback lặp, hủy, hết hạn, hoàn tiền. Nhưng **chưa có giao dịch sandbox thật nào được chạy**.

## 1. Thông tin cần cung cấp

| Cổng | Biến `.env` | Lấy ở đâu |
|---|---|---|
| VNPay | `VNPAY_ENABLED=true`, `VNPAY_TMN_CODE`, `VNPAY_HASH_SECRET` | Email đăng ký merchant sandbox của VNPay |
| MoMo | `MOMO_ENABLED=true`, `MOMO_PARTNER_CODE`, `MOMO_ACCESS_KEY`, `MOMO_SECRET_KEY` | Trang developers của MoMo (môi trường test) |
| Chung | `APP_URL=https://...` (URL public) | ngrok, Cloudflare Tunnel hoặc host thử nghiệm |

VNPay và MoMo phải gọi được IPN vào `APP_URL`. URL `localhost` hoặc `*.test` sẽ không nhận được IPN.

## 2. Chuẩn bị

1. Điền khóa vào `.env`, rồi chạy `php artisan config:clear`.
2. Chạy `php artisan payments:check-config`. Lệnh phải báo "Không phát hiện lỗi cấu hình".
3. Khai báo IPN URL trên cổng merchant:
   - VNPay: `{APP_URL}/payment/webhook/vnpay`
   - MoMo tự lấy `ipnUrl` từ request.
4. Chạy `php artisan queue:work` (gửi email) và `php artisan schedule:work` (đối soát giao dịch).

Thử trên máy local không có URL public: xem `docs/PAYMENT_LOCAL_TEST.md`.

## 3. Kịch bản phải chạy (ghi lại mã giao dịch và ảnh chụp)

| # | Kịch bản | Kết quả mong đợi |
|---|---|---|
| 1 | Thanh toán thành công bằng thẻ test NCB | Đơn `confirmed/paid`, 1 email, QR hiển thị, `payment_events` = processed |
| 2 | Khách bấm Hủy trên trang cổng | Payment `failed`, ghế vẫn giữ tới hết giờ, khách thử lại được |
| 3 | Đóng tab ở trang cổng, không thanh toán | Sau giờ giữ ghế cộng 5 phút, ghế được nhả, payment `timeout` |
| 4 | Gửi lại IPN thành công 2 lần (từ công cụ của cổng) | Lần 2: `duplicate`, không cộng điểm và không gửi email lần 2 |
| 5 | Thanh toán thành công sau khi ghế đã hết hạn | `late_success`, admin thấy cảnh báo, hoàn tiền hoặc xử lý thủ công |
| 6 | Sửa số tiền trong IPN | VNPay `RspCode=04`, đơn không đổi |
| 7 | Đơn có đồ ăn và voucher | Số tiền gửi cổng = vé + đồ ăn − giảm giá |
| 8 | Hoàn tiền từ admin | Refund `succeeded` theo phản hồi API refund |
| 9 | `payments:reconcile` với giao dịch pending | Truy vấn trạng thái qua querydr hoặc query, cập nhật đúng |

Chỉ đánh dấu PASS khi đã có giao dịch thật trên sandbox. Không được giả lập kết quả.
