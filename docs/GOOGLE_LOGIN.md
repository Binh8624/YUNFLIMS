# Bật đăng nhập bằng Google

Nút "Đăng nhập bằng Google" / "Đăng ký bằng Google" chỉ hiện khi `.env` có đủ `GOOGLE_CLIENT_ID` và `GOOGLE_CLIENT_SECRET`.

## 1. Tạo khóa trên Google Cloud (miễn phí, khoảng 5 phút)
1. Vào https://console.cloud.google.com/ → tạo Project mới (ví dụ `YUNFLIMS`).
2. **APIs & Services → OAuth consent screen**: chọn *External*, điền tên ứng dụng `YUNFLIMS`, email hỗ trợ, bấm lưu. Ở mục *Test users* thêm các Gmail sẽ dùng để thử (khi app còn ở chế độ Testing chỉ những email này đăng nhập được).
3. **APIs & Services → Credentials → Create credentials → OAuth client ID**:
   - Application type: *Web application*
   - Authorized redirect URIs: `http://127.0.0.1:8000/auth/google/callback` (phải trùng đúng `APP_URL` + `/auth/google/callback`; nếu chạy `http://localhost/...` thì thêm cả dòng đó).
4. Copy **Client ID** và **Client secret**.

## 2. Điền vào `.env`
```
GOOGLE_CLIENT_ID=xxxxxxxx.apps.googleusercontent.com
GOOGLE_CLIENT_SECRET=GOCSPX-xxxxxxxx
```
Rồi chạy `php artisan config:clear`.

## 3. Quy tắc
- Email Google đã có tài khoản khách → đăng nhập vào đúng tài khoản đó (liên kết lần đầu).
- Email mới → tự tạo tài khoản khách. Muốn có mật khẩu thì dùng "Quên mật khẩu".
- Tài khoản nhân viên/quản trị **không** đăng nhập bằng Google, phải dùng mật khẩu.
- Tài khoản bị khóa hoặc email Google chưa xác minh bị từ chối.
