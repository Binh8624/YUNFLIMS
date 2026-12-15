<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>Xác nhận đặt vé YUNFLIMS</title>
</head>
<body style="margin:0;background:#f3f4f6;color:#202124;font-family:Arial,Helvetica,sans-serif;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f3f4f6;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellspacing="0" cellpadding="0" style="width:100%;max-width:600px;background:#fff;border-radius:12px;overflow:hidden;">
                    <tr>
                        <td style="background:#111;padding:24px 28px;color:#fff;">
                            <div style="font-size:24px;font-weight:700;letter-spacing:1px;">YUNFLIMS<span style="color:#e50914;">.</span></div>
                            <div style="margin-top:8px;color:#d1d5db;font-size:14px;">{{ ($isReminder ?? false) ? 'Nhắc lịch xem phim' : 'Xác nhận đặt vé thành công' }}</div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;">
                            <p style="margin:0 0 12px;font-size:16px;">Xin chào {{ $booking->user->name }},</p>
                            @if ($isReminder ?? false)
                                <p style="margin:0 0 22px;color:#4b5563;line-height:1.6;">Suất chiếu của bạn bắt đầu lúc <strong>{{ $booking->showtime->starts_at->format('H:i \n\g\à\y d/m/Y') }}</strong>. Vui lòng đến rạp sớm 15 phút và xuất trình mã QR bên dưới tại cửa soát vé.</p>
                            @else
                                <p style="margin:0 0 22px;color:#4b5563;line-height:1.6;">Thanh toán của bạn đã được xác nhận. Vui lòng lưu email này và xuất trình mã QR khi đến rạp.</p>
                            @endif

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
                                    <td align="right" style="padding:10px 0;">{{ $booking->showtime->room->cinema->name }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 0;color:#6b7280;">Địa chỉ rạp</td>
                                    <td align="right" style="padding:10px 0;">{{ $booking->showtime->room->cinema->address }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 0;color:#6b7280;">Phòng</td>
                                    <td align="right" style="padding:10px 0;">{{ $booking->showtime->room->name }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 0;color:#6b7280;">Suất chiếu</td>
                                    <td align="right" style="padding:10px 0;">{{ $booking->showtime->starts_at->format('d/m/Y H:i') }} - {{ $booking->showtime->ends_at?->format('H:i') }}</td>
                                </tr>
                                @if ($booking->showtime->format)
                                    <tr>
                                        <td style="padding:10px 0;color:#6b7280;">Định dạng</td>
                                        <td align="right" style="padding:10px 0;">{{ $booking->showtime->format->name }}</td>
                                    </tr>
                                @endif
                                <tr>
                                    <td style="padding:10px 0;color:#6b7280;">Ghế</td>
                                    <td align="right" style="padding:10px 0;">
                                        {{ $ticketQrCodes->pluck('seat')->implode(', ') }}
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 0;color:#6b7280;">Thanh toán</td>
                                    <td align="right" style="padding:10px 0;">{{ $paymentLabel }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 0;color:#6b7280;">Mã giao dịch</td>
                                    <td align="right" style="padding:10px 0;">{{ $booking->payment_reference ?: '—' }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 0;color:#6b7280;">Thời gian thanh toán</td>
                                    <td align="right" style="padding:10px 0;">{{ $booking->paid_at?->format('d/m/Y H:i') }}</td>
                                </tr>
                                @if ($concessionOrders->isNotEmpty())
                                    <tr>
                                        <td colspan="2" style="padding:16px 0 4px;border-top:1px solid #e5e7eb;font-weight:700;">Đồ ăn và thức uống</td>
                                    </tr>
                                    @foreach ($concessionOrders as $order)
                                        @foreach ($order->items as $item)
                                            <tr>
                                                <td style="padding:6px 0;color:#4b5563;">{{ $item->product_name }} × {{ $item->quantity }}</td>
                                                <td align="right" style="padding:6px 0;">{{ number_format((float) $item->line_total, 0, ',', '.') }} đ</td>
                                            </tr>
                                        @endforeach
                                    @endforeach
                                @endif
                                <tr>
                                    <td style="padding:14px 0;border-top:1px solid #e5e7eb;color:#111;">Tiền vé</td>
                                    <td align="right" style="padding:14px 0;border-top:1px solid #e5e7eb;">
                                        {{ number_format((float) $booking->total_amount, 0, ',', '.') }} đ
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding:8px 0;color:#111;">Tiền đồ ăn</td>
                                    <td align="right" style="padding:8px 0;">{{ number_format($concessionTotal, 0, ',', '.') }} đ</td>
                                </tr>
                                <tr>
                                    <td style="padding:12px 0;border-top:1px solid #e5e7eb;color:#111;font-weight:700;">Tổng cộng</td>
                                    <td align="right" style="padding:12px 0;border-top:1px solid #e5e7eb;color:#e50914;font-size:18px;font-weight:700;">
                                        {{ number_format((float) $booking->total_amount + $concessionTotal, 0, ',', '.') }} đ
                                    </td>
                                </tr>
                            </table>

                            @if ($ticketQrCodes->isNotEmpty())
                                <div style="margin:24px 0;text-align:center;">
                                    <p style="margin:0 0 14px;color:#374151;font-weight:700;">Mã QR riêng cho từng ghế</p>
                                    @foreach ($ticketQrCodes as $index => $ticket)
                                        <div style="display:inline-block;vertical-align:top;margin:8px;padding:12px;border:1px solid #e5e7eb;border-radius:8px;">
                                            <img src="{{ $message->embedData($ticket['image'], 'ticket-'.($index + 1).'.png', 'image/png') }}" width="160" height="160" alt="Mã QR vé ghế {{ $ticket['seat'] }}" style="display:block;width:160px;height:160px;margin:0 auto;">
                                            <div style="margin-top:8px;font-size:13px;font-weight:700;">Ghế {{ $ticket['seat'] }}</div>
                                            @if (! empty($ticket['ticketType']))<div style="margin-top:2px;color:#b45309;font-size:12px;">Vé {{ $ticket['ticketType'] }} · mang giấy tờ để kiểm tra</div>@endif
                                            <div style="margin-top:4px;color:#6b7280;font-size:11px;">{{ $ticket['code'] }}</div>
                                        </div>
                                    @endforeach
                                    <p style="margin:10px 0 0;color:#6b7280;font-size:13px;">Mỗi mã QR chỉ sử dụng một lần cho đúng ghế ghi trên vé.</p>
                                </div>
                            @endif

                            @if ($concessionQrCodes->isNotEmpty())
                                <div style="margin:24px 0;text-align:center;">
                                    <p style="margin:0 0 14px;color:#374151;font-weight:700;">Mã QR nhận đồ ăn (dùng riêng, không dùng để vào phòng chiếu)</p>
                                    @foreach ($concessionQrCodes as $index => $food)
                                        <div style="display:inline-block;vertical-align:top;margin:8px;padding:12px;border:1px solid #e5e7eb;border-radius:8px;">
                                            <img src="{{ $message->embedData($food['image'], 'food-'.($index + 1).'.png', 'image/png') }}" width="160" height="160" alt="Mã QR đơn đồ ăn {{ $food['code'] }}" style="display:block;width:160px;height:160px;margin:0 auto;">
                                            <div style="margin-top:8px;color:#6b7280;font-size:11px;">{{ $food['code'] }}</div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif

                            <div style="margin:18px 0 0;padding:14px 16px;background:#f9fafb;border-radius:8px;color:#374151;font-size:13px;line-height:1.6;">
                                <strong>Hướng dẫn sử dụng</strong><br>
                                1. Đến rạp trước giờ chiếu ít nhất 15 phút.<br>
                                2. Đưa mã QR từng ghế cho nhân viên soát vé tại cửa phòng chiếu. Mỗi mã chỉ dùng được một lần.<br>
                                3. Đưa mã QR đồ ăn tại quầy bắp nước để nhận hàng.<br>
                                4. Không chia sẻ mã QR cho người khác.
                            </div>

                            <p style="margin:18px 0 0;text-align:center;">
                                <a href="{{ $verificationUrl }}" style="display:inline-block;background:#e50914;border-radius:6px;padding:12px 20px;color:#fff;text-decoration:none;font-weight:700;">Xem đơn đặt vé</a>
                                @if (! empty($googleCalendarUrl))
                                    <a href="{{ $googleCalendarUrl }}" style="display:inline-block;margin-left:8px;border:1px solid #d1d5db;border-radius:6px;padding:11px 18px;color:#111827;text-decoration:none;font-weight:700;">Thêm vào Google Lịch</a>
                                @endif
                            </p>
                            <p style="margin:10px 0 0;text-align:center;color:#6b7280;font-size:12px;">Dùng iPhone hoặc Outlook? Mở tệp lịch đính kèm trong email này để lưu suất chiếu vào lịch.</p>
                            <p style="margin:20px 0 0;color:#6b7280;font-size:12px;line-height:1.6;">Nếu bạn không yêu cầu đặt vé này, vui lòng liên hệ bộ phận hỗ trợ của rạp. Email được gửi tự động, vui lòng không trả lời.</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
