<?php

namespace App\Mail;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Services\Payment\BankTransferGateway;
use App\Services\Payment\RefundService;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Báo khách suất chiếu bị hủy và đơn đã được hoàn tiền. Gửi qua App\Jobs\SendConfirmationEmail. */
class ShowtimeCancelledMail extends Mailable
{
    public function __construct(public Booking $booking) {}

    public function envelope(): Envelope
    {
        $this->booking->loadMissing('showtime.movie');

        return new Envelope(
            subject: 'Suất chiếu bị hủy: '.$this->booking->showtime->movie->title.' lúc '.$this->booking->showtime->starts_at->format('H:i d/m'),
        );
    }

    public function content(): Content
    {
        $this->booking->loadMissing(['user', 'showtime.movie', 'showtime.room.cinema', 'bookingSeats.seat', 'concessionOrders']);

        $gateway = Payment::where('booking_id', $this->booking->id)
            ->whereIn('status', [Payment::STATUS_REFUNDED, Payment::STATUS_SUCCEEDED])
            ->latest('id')
            ->value('gateway');

        $refundNote = match (true) {
            $this->booking->payment_method === RefundService::COUNTER_CASH && ! $gateway
                => 'Bạn đã trả tiền mặt tại quầy. Vui lòng mang mã đơn này đến quầy vé để nhận lại tiền.',
            $gateway === BankTransferGateway::NAME
                => 'Bạn đã trả bằng chuyển khoản. Rạp sẽ chuyển trả tiền cho bạn; nếu sau 3 ngày chưa nhận được, vui lòng liên hệ quầy vé và cho biết số tài khoản nhận tiền.',
            default => 'Tiền sẽ được trả về đúng tài khoản hoặc ví bạn đã dùng để thanh toán, thường trong vài ngày làm việc tùy ngân hàng.',
        };

        $seats = $this->booking->bookingSeats->map(fn ($bookingSeat) => $bookingSeat->seat->seat_code
            ?: chr(64 + (int) $bookingSeat->seat->row_number).$bookingSeat->seat->seat_number)->implode(', ');

        return new Content(
            view: 'emails.showtime-cancelled',
            with: [
                'reason' => preg_replace('/^Suất chiếu bị hủy:\s*/u', '', (string) $this->booking->cancel_reason),
                'refundAmount' => $this->refundAmount(),
                'refundNote' => $refundNote,
                'seats' => $seats,
                'moviesUrl' => route('home'),
            ],
        );
    }

    /** Số tiền đã hoàn: lấy từ giao dịch hoàn tiền; vé tiền mặt tại quầy thì tính lại (gồm đồ ăn đã trả). */
    private function refundAmount(): float
    {
        // Gồm cả khoản rạp đang chuẩn bị trả tay (tiền mặt, tự chuyển khoản) chưa bấm "Đã trả".
        $refunded = PaymentRefund::where('booking_id', $this->booking->id)
            ->whereIn('status', [PaymentRefund::STATUS_SUCCEEDED, PaymentRefund::STATUS_REQUESTED])
            ->sum('amount');
        if ((float) $refunded > 0) {
            return round((float) $refunded, 2);
        }

        $food = $this->booking->concessionOrders->whereNotNull('paid_at')->sum(fn ($order) => (float) $order->total_amount);

        return round(max(0, (float) $this->booking->total_amount + $food - (float) ($this->booking->discount_amount ?? 0)), 2);
    }
}
