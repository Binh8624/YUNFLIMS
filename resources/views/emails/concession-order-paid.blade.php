<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Xác nhận đơn đồ ăn YUNFLIMS</title>
</head>
<body style="margin:0;background:#f3f4f6;color:#202124;font-family:Arial,Helvetica,sans-serif;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f3f4f6;padding:24px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="600" cellspacing="0" cellpadding="0" style="width:100%;max-width:600px;background:#fff;border-radius:12px;overflow:hidden;">
                <tr>
                    <td style="background:#111;padding:24px 28px;color:#fff;">
                        <div style="font-size:24px;font-weight:700;letter-spacing:1px;">YUNFLIMS<span style="color:#e50914;">.</span></div>
                        <div style="margin-top:8px;color:#d1d5db;font-size:14px;">Xác nhận đơn đồ ăn đã thanh toán</div>
                    </td>
                </tr>
                <tr>
                    <td style="padding:28px;">
                        <p style="margin:0 0 12px;font-size:16px;">Xin chào {{ $order->user?->name ?? $order->customer_name }},</p>
                        <p style="margin:0 0 22px;color:#4b5563;line-height:1.6;">Đơn đồ ăn của bạn đã được thanh toán. Vui lòng xuất trình mã QR bên dưới tại quầy bắp nước để nhận hàng.</p>

                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;font-size:14px;">
                            <tr><td style="padding:8px 0;color:#6b7280;">Mã đơn</td><td align="right" style="padding:8px 0;font-weight:700;">{{ $order->order_code }}</td></tr>
                            @if ($order->cinema)
                                <tr><td style="padding:8px 0;color:#6b7280;">Rạp nhận hàng</td><td align="right" style="padding:8px 0;">{{ $order->cinema->name }}<br><span style="color:#6b7280;font-size:12px;">{{ $order->cinema->address }}</span></td></tr>
                            @endif
                            @foreach ($order->items as $item)
                                <tr><td style="padding:6px 0;color:#4b5563;">{{ $item->product_name }} × {{ $item->quantity }}</td><td align="right" style="padding:6px 0;">{{ number_format((float) $item->line_total, 0, ',', '.') }} đ</td></tr>
                            @endforeach
                            <tr><td style="padding:12px 0;border-top:1px solid #e5e7eb;font-weight:700;">Tổng cộng</td><td align="right" style="padding:12px 0;border-top:1px solid #e5e7eb;color:#e50914;font-size:18px;font-weight:700;">{{ number_format((float) $order->total_amount, 0, ',', '.') }} đ</td></tr>
                            <tr><td style="padding:8px 0;color:#6b7280;">Thanh toán</td><td align="right" style="padding:8px 0;">{{ $paymentLabel }}</td></tr>
                            <tr><td style="padding:8px 0;color:#6b7280;">Mã giao dịch</td><td align="right" style="padding:8px 0;">{{ $transactionCode ?: '—' }}</td></tr>
                            <tr><td style="padding:8px 0;color:#6b7280;">Thời gian thanh toán</td><td align="right" style="padding:8px 0;">{{ $order->paid_at?->format('d/m/Y H:i') }}</td></tr>
                        </table>

                        <div style="margin:24px 0;text-align:center;">
                            <img src="{{ $message->embedData($qrImage, 'food.png', 'image/png') }}" width="180" height="180" alt="Mã QR đơn đồ ăn" style="display:block;width:180px;height:180px;margin:0 auto;">
                            <div style="margin-top:8px;color:#6b7280;font-size:12px;">Mã QR chỉ dùng để nhận đồ ăn, không dùng để vào phòng chiếu.</div>
                        </div>
                        <p style="margin:18px 0 0;text-align:center;">
                            <a href="{{ $orderUrl }}" style="display:inline-block;background:#e50914;border-radius:6px;padding:12px 20px;color:#fff;text-decoration:none;font-weight:700;">Xem đơn đồ ăn</a>
                        </p>
                        <p style="margin:20px 0 0;color:#6b7280;font-size:12px;line-height:1.6;">Email được gửi tự động, vui lòng không trả lời.</p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
