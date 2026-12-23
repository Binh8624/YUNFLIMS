{{-- Trang lỗi độc lập: không dùng layout, Vite hay DB, để vẫn hiển thị khi chính hệ thống đang lỗi. --}}
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{ $code }} - {{ $title }} | YUNFLIMS</title>
<style>
    body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #0e161b; color: #f2f4f2; font-family: Arial, sans-serif; }
    .box { max-width: 560px; margin: 24px; padding: 40px 32px; text-align: center; background: #1a262c; border: 1px solid #2f4048; border-radius: 2px; }
    .code { font-size: 72px; font-weight: 900; color: {{ $color ?? '#df9499' }}; line-height: 1; }
    h1 { font-size: 24px; margin: 16px 0 8px; }
    p { color: #b0bcc0; line-height: 1.5; }
    a { display: inline-block; margin-top: 16px; padding: 10px 20px; background: #8a1f2b; color: #fff; text-decoration: none; border-radius: 2px; font-weight: bold; }
</style>
</head>
<body>
<div class="box">
    <div class="code">{{ $code }}</div>
    <h1>{{ $title }}</h1>
    <p>{{ $message }}</p>
    @isset($technical)
        <details style="text-align:left;margin:0 0 1rem;font-size:.85rem;opacity:.8"><summary>Chi tiết cho kỹ thuật viên</summary><p style="white-space:pre-wrap">{{ $technical }}</p></details>
    @endisset
    <a href="{{ url('/') }}">Quay lại trang chủ</a>
</div>
</body>
</html>
