<?php

namespace App\Mail;

use App\Models\Booking;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingConfirmedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Booking $booking) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Xác nhận đặt vé - '.$this->booking->booking_code,
        );
    }

    public function content(): Content
    {
        $verificationUrl = route('tickets.verify', $this->booking->booking_code);
        $this->booking->loadMissing(['bookingSeats.seat', 'showtime.movie', 'showtime.room.cinema']);
        $concessionOrders = $this->booking->concessionOrders
            ->where('status', 'paid')
            ->values();
        $concessionTotal = $concessionOrders->sum(fn ($order) => (float) $order->total_amount);
        $ticketQrCodes = $this->booking->bookingSeats->map(function ($bookingSeat) {
            $verificationUrl = route('tickets.verify', $bookingSeat->ticket_code);

            return [
                'seat' => $bookingSeat->seat->seat_code
                    ?: $bookingSeat->seat->row_number.$bookingSeat->seat->seat_number,
                'code' => $bookingSeat->ticket_code,
                'price' => $bookingSeat->price,
                'image' => Builder::create()
                    ->writer(new PngWriter)
                    ->data($verificationUrl)
                    ->size(200)
                    ->margin(8)
                    ->build()
                    ->getString(),
            ];
        });

        return new Content(
            view: 'emails.booking-confirmed',
            with: [
                'verificationUrl' => $verificationUrl,
                'ticketQrCodes' => $ticketQrCodes,
                'concessionOrders' => $concessionOrders,
                'concessionTotal' => $concessionTotal,
            ],
        );
    }
}
