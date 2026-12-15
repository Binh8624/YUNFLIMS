<?php

namespace App\Mail;

use App\Models\Booking;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use App\Services\Ticket\CalendarInvite;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Email xác nhận đặt vé. Được gửi bởi App\Jobs\SendConfirmationEmail (đã chạy trong hàng đợi),
 * nên bản thân Mailable không cần ShouldQueue.
 */
class BookingConfirmedMail extends Mailable
{
    public function __construct(public Booking $booking) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Xác nhận đặt vé - '.$this->booking->booking_code,
        );
    }

    public function content(): Content
    {
        $this->booking->loadMissing([
            'user',
            'bookingSeats.seat',
            'showtime.movie',
            'showtime.format',
            'showtime.room.cinema',
            'concessionOrders.items',
        ]);
        $concessionOrders = $this->booking->concessionOrders
            ->where('status', 'paid')
            ->values();
        $concessionTotal = $concessionOrders->sum(fn ($order) => (float) $order->total_amount);
        $ticketQrCodes = $this->booking->bookingSeats->map(fn ($bookingSeat) => [
            'seat' => $bookingSeat->seat->seat_code
                ?: chr(64 + (int) $bookingSeat->seat->row_number).$bookingSeat->seat->seat_number,
            'code' => $bookingSeat->ticket_code,
            'ticketType' => ($bookingSeat->ticket_type ?? 'adult') === 'adult' ? null : \App\Services\TicketTypePricing::label($bookingSeat->ticket_type),
            'price' => $bookingSeat->price,
            'image' => self::qrPng(route('tickets.verify', $bookingSeat->ticket_code)),
        ]);
        $concessionQrCodes = $concessionOrders->map(fn ($order) => [
            'code' => $order->order_code,
            'image' => self::qrPng(route('concession-orders.verify', $order->order_code)),
        ]);

        return new Content(
            view: 'emails.booking-confirmed',
            with: [
                'verificationUrl' => route('bookings.show', $this->booking),
                'ticketQrCodes' => $ticketQrCodes,
                'concessionOrders' => $concessionOrders,
                'concessionQrCodes' => $concessionQrCodes,
                'concessionTotal' => $concessionTotal,
                'paymentLabel' => self::paymentLabel($this->booking->payment_method),
                'googleCalendarUrl' => app(CalendarInvite::class)->googleUrl($this->booking),
            ],
        );
    }

    /** Kèm tệp lịch để khách bấm một lần là thêm suất chiếu vào lịch điện thoại. */
    public function attachments(): array
    {
        $invite = app(CalendarInvite::class);

        return [
            Attachment::fromData(fn () => $invite->ics($this->booking), $invite->filename($this->booking))
                ->withMime('text/calendar'),
        ];
    }

    public static function qrPng(string $data): string
    {
        return Builder::create()
            ->writer(new PngWriter)
            ->data($data)
            ->size(200)
            ->margin(8)
            ->build()
            ->getString();
    }

    public static function paymentLabel(?string $method): string
    {
        foreach (config('payment.gateways', []) as $gateway) {
            if (isset($gateway['methods'][$method])) {
                return ($gateway['label'] ?? '').' - '.$gateway['methods'][$method];
            }
        }

        return match ($method) {
            'cash' => 'Tiền mặt tại quầy',
            'card' => 'Thẻ tại quầy',
            'transfer' => 'Chuyển khoản tại quầy',
            'mock', 'mock_test' => 'Thanh toán thử nghiệm',
            null, '' => 'Không xác định',
            default => \App\Support\Labels::paymentMethod($method),
        };
    }
}
