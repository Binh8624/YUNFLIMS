<?php

namespace App\Services\Ticket;

use App\Models\Booking;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Builder\BuilderInterface;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;

/**
 * Mã QR chung của một đơn (khách chỉ có một mã này, giống ứng dụng của các rạp lớn).
 * Nội dung là một dòng ngắn: thông tin cơ bản (phim, suất, phòng, ghế, bắp nước) để ai quét bằng điện thoại
 * cũng đọc được, và cuối dòng là "YFQR:<mã đơn>" để máy của rạp nhận ra đơn.
 * Khách đưa mã này ra quầy; nhân viên quét rồi in vé giấy, mỗi ghế một vé có mã riêng, bắp nước một vé riêng.
 * Viết trên một dòng để máy quét cầm tay (gõ như bàn phím) không bị ngắt giữa chừng bởi dấu xuống dòng.
 */
class CombinedTicketQr
{
    public const PREFIX = 'YFQR:';

    public function payload(Booking $booking): string
    {
        $booking->loadMissing([
            'showtime.movie',
            'showtime.room.cinema',
            'bookingSeats.seat',
            'concessionOrders.items',
        ]);
        $showtime = $booking->showtime;

        $parts = [
            'YUNFLIMS',
            'Phim: '.$showtime->movie->title,
            'Suất: '.$showtime->starts_at->format('H:i d/m/Y'),
            $showtime->room->cinema->name.' - '.$showtime->room->name,
            'Ghế: '.$booking->bookingSeats->map(fn ($bookingSeat) => $bookingSeat->seat->seat_code)->join(', '),
        ];

        $food = $booking->concessionOrders
            ->where('status', '!=', 'cancelled')
            ->flatMap(fn ($order) => $order->items)
            ->map(fn ($item) => $item->quantity.' '.$item->product_name);
        if ($food->isNotEmpty()) {
            $parts[] = 'Bắp nước: '.$food->join(', ');
        }
        $parts[] = self::PREFIX.$booking->booking_code;

        return implode(' | ', $parts);
    }

    public function svg(Booking $booking, int $size = 260): string
    {
        return $this->builder($booking, $size)->writer(new SvgWriter)->build()->getString();
    }

    public function png(Booking $booking, int $size = 260): string
    {
        return $this->builder($booking, $size)->writer(new PngWriter)->build()->getString();
    }

    public function dataUri(Booking $booking, int $size = 260): string
    {
        return 'data:image/png;base64,'.base64_encode($this->png($booking, $size));
    }

    /** Lấy mã đơn từ nội dung QR chung (cả kiểu mới một dòng và kiểu cũ nhiều dòng); null nếu không phải. */
    public static function bookingCodeFrom(string $content): ?string
    {
        if (preg_match('/'.preg_quote(self::PREFIX, '/').'\s*([A-Z0-9-]{8,40})\s*$/im', $content, $matches) !== 1) {
            return null;
        }

        return strtoupper($matches[1]);
    }

    private function builder(Booking $booking, int $size): BuilderInterface
    {
        return Builder::create()
            ->data($this->payload($booking))
            ->encoding(new Encoding('UTF-8'))
            ->size($size)
            ->margin(10);
    }
}
