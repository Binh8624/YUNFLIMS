<?php

namespace App\Services\Ticket;

use App\Models\Booking;
use Illuminate\Support\Carbon;

/**
 * Lịch hẹn xem phim cho khách: tệp .ics (iPhone, Outlook, lịch điện thoại) và đường dẫn Google Lịch.
 * Có sẵn lời nhắc 60 phút trước giờ chiếu.
 */
class CalendarInvite
{
    public function title(Booking $booking): string
    {
        return 'Xem phim: '.$booking->showtime->movie->title;
    }

    public function location(Booking $booking): string
    {
        $cinema = $booking->showtime->room->cinema;

        return trim($cinema->name.' - '.$booking->showtime->room->name.($cinema->address ? ', '.$cinema->address : ''));
    }

    public function description(Booking $booking): string
    {
        $seats = $booking->bookingSeats
            ->map(fn ($bookingSeat) => $bookingSeat->seat->seat_code ?: chr(64 + (int) $bookingSeat->seat->row_number).$bookingSeat->seat->seat_number)
            ->implode(', ');

        return 'Mã đơn: '.$booking->booking_code."\n"
            .'Ghế: '.$seats."\n"
            .'Đến quầy vé trước giờ chiếu, đưa mã QR trong email hoặc trên trang đơn vé để nhân viên in vé giấy. Cửa vào phòng chỉ soát vé giấy.'."\n"
            .route('bookings.show', $booking);
    }

    public function ends(Booking $booking): Carbon
    {
        $showtime = $booking->showtime;

        return $showtime->ends_at
            ? $showtime->ends_at->copy()
            : $showtime->starts_at->copy()->addMinutes(max(60, (int) ($showtime->movie->duration ?? 120)));
    }

    public function ics(Booking $booking): string
    {
        $booking->loadMissing(['showtime.movie', 'showtime.room.cinema', 'bookingSeats.seat']);
        $utc = fn (Carbon $time) => $time->copy()->utc()->format('Ymd\THis\Z');

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//YUNFLIMS//Ve xem phim//VI',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:'.$booking->booking_code.'@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'yunflims'),
            'DTSTAMP:'.$utc(now()),
            'DTSTART:'.$utc($booking->showtime->starts_at),
            'DTEND:'.$utc($this->ends($booking)),
            'SUMMARY:'.$this->escape($this->title($booking)),
            'LOCATION:'.$this->escape($this->location($booking)),
            'DESCRIPTION:'.$this->escape($this->description($booking)),
            'URL:'.route('bookings.show', $booking),
            'BEGIN:VALARM',
            'ACTION:DISPLAY',
            'DESCRIPTION:'.$this->escape('Còn 1 giờ nữa đến giờ chiếu '.$booking->showtime->movie->title),
            'TRIGGER:-PT60M',
            'END:VALARM',
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return implode("\r\n", array_map(fn ($line) => $this->fold($line), $lines))."\r\n";
    }

    public function googleUrl(Booking $booking): string
    {
        $booking->loadMissing(['showtime.movie', 'showtime.room.cinema', 'bookingSeats.seat']);
        $utc = fn (Carbon $time) => $time->copy()->utc()->format('Ymd\THis\Z');

        return 'https://calendar.google.com/calendar/render?'.http_build_query([
            'action' => 'TEMPLATE',
            'text' => $this->title($booking),
            'dates' => $utc($booking->showtime->starts_at).'/'.$utc($this->ends($booking)),
            'location' => $this->location($booking),
            'details' => $this->description($booking),
        ]);
    }

    public function filename(Booking $booking): string
    {
        return 'lich-xem-phim-'.$booking->booking_code.'.ics';
    }

    private function escape(string $value): string
    {
        return str_replace(["\\", ';', ',', "\r\n", "\n"], ["\\\\", '\;', '\,', '\n', '\n'], $value);
    }

    /** Dòng .ics tối đa 75 byte; cắt theo ký tự UTF-8 để không làm vỡ chữ có dấu. */
    private function fold(string $line): string
    {
        $out = '';
        $current = '';
        foreach (mb_str_split($line) as $char) {
            if (strlen($current.$char) > 74) {
                $out .= $current."\r\n ";
                $current = '';
            }
            $current .= $char;
        }

        return $out.$current;
    }
}
