<?php

namespace App\Services\Ticket;

use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * Renders the printable e-ticket (one page per booking, one QR per seat)
 * for a paid booking. The QR codes point to the same verification URLs as
 * the confirmation email, so check-in stays single-use per ticket.
 */
class TicketPdfService
{
    public function download(Booking $booking): Response
    {
        return $this->make($booking)->download($this->filename($booking));
    }

    public function render(Booking $booking): string
    {
        return $this->make($booking)->output();
    }

    public function filename(Booking $booking): string
    {
        return 'YUNFLIMS-ve-'.$booking->booking_code.'.pdf';
    }

    private function make(Booking $booking)
    {
        $booking->loadMissing([
            'user',
            'promotion',
            'bookingSeats.seat',
            'showtime.movie',
            'showtime.format',
            'showtime.room.cinema',
            'concessionOrders.items',
        ]);

        $tickets = $booking->bookingSeats->map(fn ($bookingSeat) => [
            'seat' => $bookingSeat->seat->seat_code
                ?: chr(64 + (int) $bookingSeat->seat->row_number).$bookingSeat->seat->seat_number,
            'type' => $bookingSeat->seat->seat_type,
            'ticketType' => ($bookingSeat->ticket_type ?? 'adult') === 'adult' ? null : \App\Services\TicketTypePricing::label($bookingSeat->ticket_type),
            'code' => $bookingSeat->ticket_code,
            'price' => (float) $bookingSeat->price,
            'used' => $bookingSeat->ticket_used_at !== null,
            'qr' => 'data:image/png;base64,'.base64_encode(
                BookingConfirmedMail::qrPng(route('tickets.verify', $bookingSeat->ticket_code))
            ),
        ]);

        $concessionOrders = $booking->concessionOrders->where('status', 'paid')->values()
            ->map(fn ($order) => [
                'code' => $order->order_code,
                'total' => (float) $order->total_amount,
                'items' => $order->items,
                'qr' => 'data:image/png;base64,'.base64_encode(
                    BookingConfirmedMail::qrPng(route('concession-orders.verify', $order->order_code))
                ),
            ]);

        return Pdf::loadView('tickets.pdf', [
            'booking' => $booking,
            'tickets' => $tickets,
            'concessionOrders' => $concessionOrders,
            'paymentLabel' => BookingConfirmedMail::paymentLabel($booking->payment_method),
        ])->setPaper('a4')->setOption([
            'defaultFont' => 'DejaVu Sans',
            'isRemoteEnabled' => false,
        ]);
    }
}
