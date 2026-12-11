<?php

namespace App\Services\Ticket;

use App\Models\Booking;
use App\Support\Labels;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\Writer\SvgWriter;

/**
 * Mã QR chung của một đơn: chứa thông tin rạp, phim, suất, ghế + giá, combo, tổng tiền (đọc được bằng
 * mọi app quét QR) và dòng cuối "YFQR:<mã đơn>" để máy soát vé của rạp tách ra vé phim và vé đồ ăn.
 * QR không thay thế xác thực: khi quét, hệ thống vẫn đọc trạng thái thật trong database theo mã đơn.
 */
class CombinedTicketQr
{
    public const PREFIX = 'YFQR:';

    public function payload(Booking $booking): string
    {
        $booking->loadMissing([
            'showtime.movie',
            'showtime.format',
            'showtime.room.cinema',
            'bookingSeats.seat',
            'concessionOrders.items',
        ]);
        $showtime = $booking->showtime;
        $vnd = fn ($value) => number_format((float) $value, 0, ',', '.').'đ';

        $lines = ['YUNFLIMS - VÉ TỔNG HỢP'];
        $lines[] = 'Rạp: '.$showtime->room->cinema->name.' - '.$showtime->room->name;
        if (filled($showtime->room->cinema->address)) {
            $lines[] = 'Địa chỉ: '.$showtime->room->cinema->address;
        }
        $movie = $showtime->movie;
        $lines[] = 'Phim: '.$movie->title
            .' ('.collect([$showtime->format?->name, $movie->duration ? $movie->duration.' phút' : null, $movie->age_rating_verified ? $movie->age_rating : null])->filter()->join(', ').')';
        $lines[] = 'Suất: '.$showtime->starts_at->format('d/m/Y H:i').($showtime->is_special ? ' (suất đặc biệt)' : '');
        $lines[] = '[VÉ XEM PHIM] '.$booking->bookingSeats
            ->map(fn ($bookingSeat) => $bookingSeat->seat->seat_code.' '.Labels::seatType($bookingSeat->seat->seat_type).' '.$vnd($bookingSeat->price))
            ->join('; ');

        $food = $booking->concessionOrders
            ->where('status', '!=', 'cancelled')
            ->flatMap(fn ($order) => $order->items)
            ->map(fn ($item) => $item->quantity.' x '.$item->product_name.' '.$vnd($item->line_total));
        $lines[] = '[VÉ ĐỒ ĂN] '.($food->isEmpty() ? 'Không có' : $food->join('; '));

        if ((float) $booking->discount_amount > 0) {
            $lines[] = 'Giảm giá: -'.$vnd($booking->discount_amount);
        }
        $lines[] = 'Tổng tiền: '.$vnd($booking->grandTotal()).' ('.Labels::paymentStatus($booking->payment_status).')';
        $lines[] = self::PREFIX.$booking->booking_code;

        return implode("\n", $lines);
    }

    public function svg(Booking $booking): string
    {
        return Builder::create()
            ->writer(new SvgWriter)
            ->data($this->payload($booking))
            ->encoding(new Encoding('UTF-8'))
            ->size(300)
            ->margin(10)
            ->build()
            ->getString();
    }

    /** Lấy mã đơn từ nội dung QR tổng hợp; null nếu không phải QR tổng hợp. */
    public static function bookingCodeFrom(string $content): ?string
    {
        if (preg_match('/'.preg_quote(self::PREFIX, '/').'\s*([A-Z0-9-]{8,40})\s*$/im', $content, $matches) !== 1) {
            return null;
        }

        return strtoupper($matches[1]);
    }
}
