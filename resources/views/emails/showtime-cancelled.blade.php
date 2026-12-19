<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>Suất chiếu bị hủy - YUNFLIMS</title>
</head>
<body style="margin:0;background:#f3f4f6;color:#202124;font-family:Arial,Helvetica,sans-serif;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f3f4f6;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellspacing="0" cellpadding="0" style="width:100%;max-width:600px;background:#fff;border-radius:12px;overflow:hidden;">
                    <tr>
                        <td style="background:#111;padding:24px 28px;color:#fff;">
                            <div style="font-size:24px;font-weight:700;letter-spacing:1px;">YUNFLIMS<span style="color:#e50914;">.</span></div>
                            <div style="margin-top:8px;color:#d1d5db;font-size:14px;">Thông báo hủy suất chiếu</div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;">
                            <p style="margin:0 0 12px;font-size:16px;">Xin chào {{ $booking->user->name }},</p>
                            <p style="margin:0 0 22px;color:#4b5563;line-height:1.6;">
                                Rất tiếc, suất chiếu bạn đã đặt <strong>đã bị hủy</strong>@if ($reason) vì lý do: <strong>{{ $reason }}</strong>@endif.
                                Rạp đã hoàn tiền cho đơn của bạn. Chúng tôi thành thật xin lỗi vì sự bất tiện này.
                            </p>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;font-size:14px;">
                                <tr>
                                    <td style="padding:10px 0;color:#6b7280;">Mã đơn</td>
                                    <td align="right" style="padding:10px 0;font-weight:700;">{{ $booking->booking_code }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 0;color:#6b7280;">Phim</td>
                                    <td align="right" style="padding:10px 0;font-weight:700;">{{ $booking->showtime->movie->title }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 0;color:#6b7280;">Rạp</td>
                                    <td align="right" style="padding:10px 0;">{{ $booking->showtime->room->cinema->name }} - {{ $booking->showtime->room->name }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 0;color:#6b7280;">Giờ chiếu đã hủy</td>
                                    <td align="right" style="padding:10px 0;">{{ $booking->showtime->starts_at->format('H:i \n\g\à\y d/m/Y') }}</td>
                                </tr>
                                @if ($seats)
                                    <tr>
                                        <td style="padding:10px 0;color:#6b7280;">Ghế</td>
                                        <td align="right" style="padding:10px 0;">{{ $seats }}</td>
                                    </tr>
                                @endif
                                <tr>
                                    <td style="padding:12px 0;color:#111827;font-weight:700;border-top:1px solid #e5e7eb;">Số tiền hoàn lại</td>
                                    <td align="right" style="padding:12px 0;color:#e50914;font-size:18px;font-weight:700;border-top:1px solid #e5e7eb;">{{ number_format($refundAmount, 0, ',', '.') }}đ</td>
                                </tr>
                            </table>

                            <div style="margin-top:18px;background:#f9fafb;border-radius:8px;padding:14px 16px;color:#374151;font-size:14px;line-height:1.6;">
                                {{ $refundNote }}
                            </div>

                            <p style="margin:18px 0 0;text-align:center;">
                                <a href="{{ $moviesUrl }}" style="display:inline-block;background:#e50914;border-radius:6px;padding:12px 20px;color:#fff;text-decoration:none;font-weight:700;">Chọn suất chiếu khác</a>
                            </p>
                            <p style="margin:20px 0 0;color:#6b7280;font-size:12px;line-height:1.6;">Vé cũ không còn dùng được. Nếu cần hỗ trợ, vui lòng liên hệ quầy vé của rạp. Email được gửi tự động, vui lòng không trả lời.</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
