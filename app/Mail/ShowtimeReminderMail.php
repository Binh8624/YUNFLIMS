<?php

namespace App\Mail;

use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Email nhắc giờ chiếu: cùng nội dung vé + QR như email xác nhận, đổi tiêu đề và lời nhắn. */
class ShowtimeReminderMail extends BookingConfirmedMail
{
    public function envelope(): Envelope
    {
        $this->booking->loadMissing('showtime.movie');

        return new Envelope(
            subject: 'Nhắc lịch xem phim: '.$this->booking->showtime->movie->title.' lúc '.$this->booking->showtime->starts_at->format('H:i d/m'),
        );
    }

    public function content(): Content
    {
        $content = parent::content();
        $content->with['isReminder'] = true;

        return $content;
    }
}
