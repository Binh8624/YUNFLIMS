# Thanh toán chuyển khoản bằng mã QR ngân hàng (VietQR)

Khách chọn **Chuyển khoản ngân hàng (quét mã QR)** ở trang thanh toán. Web hiện mã QR có sẵn
ngân hàng, số tài khoản, số tiền và nội dung chuyển khoản. Khách quét bằng ứng dụng ngân hàng bất kỳ.
Tiền vào thẳng tài khoản của rạp, không qua bên trung gian, không mất phí.

## 1. Điền tài khoản nhận tiền vào tệp `.env`

```
VIETQR_ENABLED=true
VIETQR_BANK=BIDV
VIETQR_ACCOUNT_NO=0123456789
VIETQR_ACCOUNT_NAME="NGUYEN VAN BINH"
```

- `VIETQR_BANK` là mã viết tắt: VCB, BIDV, CTG (VietinBank), AGRIBANK, MB, TCB, ACB, VPB, TPB,
  STB (Sacombank), VIB, HDB, SHB, MSB, OCB, SEAB, EIB, LPB.
  Ngân hàng khác: bỏ trống `VIETQR_BANK`, điền `VIETQR_BANK_BIN` (mã 6 số NAPAS) và `VIETQR_BANK_NAME`.
- Tên chủ tài khoản viết HOA, không dấu, **đặt trong ngoặc kép** (vì có dấu cách).
- Lưu tệp rồi chạy `php artisan config:clear`. Kiểm tra bằng `php artisan payments:check-config`.

## 2. Xác nhận khách đã chuyển tiền

**Cách 1 – nhân viên bấm tay (không cần đăng ký gì thêm).**
Khu nhân viên → mục **Chuyển khoản**. Mở ứng dụng ngân hàng của rạp, thấy khoản tiền vào có
nội dung trùng (ví dụ `YF12ABCDEFGHIJ`) và đúng số tiền thì bấm **Đã nhận tiền**. Vé của khách được
xác nhận ngay, trang của khách tự chuyển sang vé.

**Cách 2 – tự động qua SePay (cần web chạy trên mạng có địa chỉ công khai).**
1. Đăng ký tài khoản tại sepay.vn, liên kết tài khoản ngân hàng nhận tiền.
2. Trong SePay tạo "Webhook": địa chỉ `https://<tên-miền-của-bạn>/payment/webhook/vietqr`,
   kiểu xác thực "API Key", chép khóa vào `.env`: `VIETQR_WEBHOOK_KEY=...`
3. Mỗi khi có tiền vào, SePay báo về web và vé tự được xác nhận. Cách 1 vẫn dùng được song song.

Máy Laragon (địa chỉ 127.0.0.1) thì SePay không gọi tới được, nên khi thử trên máy hãy dùng cách 1.

## 3. Hoàn tiền

Khách trả bằng chuyển khoản **không tự hủy và hoàn tiền trên web được** (rạp không biết số tài khoản của khách).
Khách đến quầy hoặc liên hệ rạp; nhân viên hủy vé trong khu nhân viên rồi chuyển trả tiền cho khách.

## 4. Khách chuyển tiền muộn hoặc đổi cách trả

Mục **Chuyển khoản** có thêm bảng "Đã quá hạn hoặc khách đổi cách trả". Nếu khách báo đã chuyển tiền
cho mã cũ, bấm **Đã nhận tiền** ở bảng đó: hệ thống ghi nhận tiền và nhắc rạp chuyển trả nếu ghế đã bị nhả.
