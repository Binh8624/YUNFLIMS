<?php

namespace App\Mail;

use App\Models\ConcessionOrder;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Email xác nhận đơn đồ ăn mua riêng (không kèm vé) đã thanh toán online. */
class ConcessionOrderPaidMail extends Mailable
{
    public function __construct(public ConcessionOrder $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Xác nhận đơn đồ ăn - '.$this->order->order_code);
    }

    public function content(): Content
    {
        $this->order->loadMissing(['user', 'items', 'cinema', 'payments']);
        $payment = $this->order->payments->firstWhere('status', 'succeeded');

        return new Content(
            view: 'emails.concession-order-paid',
            with: [
                'qrImage' => BookingConfirmedMail::qrPng(route('concession-orders.verify', $this->order->order_code)),
                'paymentLabel' => BookingConfirmedMail::paymentLabel($this->order->payment_method),
                'transactionCode' => $payment?->transaction_code,
                'orderUrl' => route('concession-orders.show', $this->order),
            ],
        );
    }
}
