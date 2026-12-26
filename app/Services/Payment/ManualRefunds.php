<?php

namespace App\Services\Payment;

use App\Models\AdminActivityLog;
use App\Models\Booking;
use App\Models\ConcessionOrder;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PaymentRefund;
use App\Models\StaffShift;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sổ "tiền cần trả lại cho khách" mà rạp phải tự trả tay:
 * - khách chuyển khoản cho đơn đã hủy / đã hết hạn / đã trả bằng cách khác (tiền về muộn, trả 2 lần);
 * - hoàn vé hoặc đồ ăn đã trả bằng chuyển khoản (rạp tự chuyển trả) hoặc tiền mặt (quầy trả tiền mặt).
 * Mỗi khoản nằm trong danh sách của quầy cho tới khi nhân viên bấm "Đã trả cho khách".
 * Trả tiền mặt bắt buộc đang mở ca tại rạp đó để khoản chi vào đúng phiếu giao ca.
 */
class ManualRefunds
{
    /** Ghi nhận tiền khách đã trả nhưng đơn không còn hiệu lực. Gọi lại nhiều lần không ghi trùng. */
    public function recordUnexpectedPayment(Payment $payment, string $reason): PaymentRefund
    {
        $existing = PaymentRefund::where('payment_id', $payment->id)
            ->whereIn('status', [PaymentRefund::STATUS_REQUESTED, PaymentRefund::STATUS_PROCESSING, PaymentRefund::STATUS_SUCCEEDED])
            ->first();
        if ($existing) {
            return $existing;
        }

        return PaymentRefund::create([
            'payment_id' => $payment->id,
            'booking_id' => $payment->booking_id,
            'concession_order_id' => $payment->concession_order_id,
            'cinema_id' => $this->cinemaIdForPayment($payment),
            'amount' => $payment->amount,
            'status' => PaymentRefund::STATUS_REQUESTED,
            'method' => $payment->gateway === BankTransferGateway::NAME
                ? PaymentRefund::METHOD_BANK_TRANSFER
                : PaymentRefund::METHOD_GATEWAY,
            'idempotency_key' => (string) Str::uuid(),
            'reason' => $reason,
            'requested_at' => now(),
        ]);
    }

    /**
     * Khách chuyển khoản sai số tiền: đưa đúng số đã nhận vào danh sách cần trả lại.
     * Không gắn với giao dịch của đơn vì đơn vẫn có thể được trả đúng số tiền sau đó.
     */
    public function returnWrongTransfer(PaymentEvent $event, User $staff): PaymentRefund
    {
        return DB::transaction(function () use ($event, $staff) {
            $locked = $this->lockWrongTransfer($event);
            $payment = $locked->payment;
            $refund = $this->requestPayout([
                'booking_id' => $payment->booking_id,
                'concession_order_id' => $payment->concession_order_id,
                'cinema_id' => $this->cinemaIdForPayment($payment),
            ], $locked->receivedAmount(), PaymentRefund::METHOD_BANK_TRANSFER, null, $staff,
                'Khách chuyển sai số tiền: cần '.number_format((float) $payment->amount, 0, ',', '.').' đ, đã chuyển '
                .number_format($locked->receivedAmount(), 0, ',', '.').' đ với nội dung '.BankTransferGateway::transferContent($payment).'.');
            $locked->update(['outcome' => PaymentEvent::OUTCOME_AMOUNT_RESOLVED]);

            return $refund;
        }, 3);
    }

    /** Khách đã chuyển bù đủ hoặc đã thỏa thuận xong: bỏ khỏi danh sách, không trả tiền. */
    public function dismissWrongTransfer(PaymentEvent $event): void
    {
        DB::transaction(fn () => $this->lockWrongTransfer($event)
            ->update(['outcome' => PaymentEvent::OUTCOME_AMOUNT_RESOLVED]), 3);
    }

    private function lockWrongTransfer(PaymentEvent $event): PaymentEvent
    {
        $locked = PaymentEvent::query()->wrongTransfer()->whereKey($event->id)->lockForUpdate()->first();
        if (! $locked) {
            throw ValidationException::withMessages(['transfer' => 'Khoản tiền này đã được xử lý trước đó.']);
        }

        return $locked;
    }

    /** Tạo khoản cần trả tay khi hủy một đơn đã thu tiền (chuyển khoản hoặc tiền mặt). */
    public function requestPayout(array $owner, float $amount, string $method, ?Payment $payment, User $requester, ?string $reason): PaymentRefund
    {
        // Đơn 0 đ: không có tiền phải trả, ghi nhận xong luôn.
        $nothingToPay = round($amount, 2) <= 0;

        return PaymentRefund::create($owner + [
            'payment_id' => $payment?->id,
            'amount' => max(0, round($amount, 2)),
            'status' => $nothingToPay ? PaymentRefund::STATUS_SUCCEEDED : PaymentRefund::STATUS_REQUESTED,
            'processed_at' => $nothingToPay ? now() : null,
            'processed_by' => $nothingToPay ? $requester->id : null,
            'gateway_refund_id' => $nothingToPay ? 'KHONGTIEN-'.now()->format('YmdHis') : null,
            'method' => $method,
            'idempotency_key' => (string) Str::uuid(),
            'reason' => $reason,
            'requested_by' => $requester->id,
            'requested_at' => now(),
        ]);
    }

    /** Nhân viên xác nhận đã trả tiền cho khách. */
    public function markPaidOut(PaymentRefund $refund, User $staff, ?string $note = null): PaymentRefund
    {
        return DB::transaction(function () use ($refund, $staff, $note) {
            $locked = PaymentRefund::whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isWaitingManualPayout()) {
                throw ValidationException::withMessages(['refund' => 'Khoản này đã được trả trước đó.']);
            }

            if ($locked->method === PaymentRefund::METHOD_CASH) {
                $shiftOpen = StaffShift::query()
                    ->where('user_id', $staff->id)
                    ->where('cinema_id', $locked->cinema_id)
                    ->whereNull('closed_at')
                    ->exists();
                if (! $shiftOpen) {
                    throw ValidationException::withMessages([
                        'refund' => 'Trả tiền mặt cho khách cần mở ca tại rạp này trước, để khoản chi được ghi vào phiếu giao ca.',
                    ]);
                }
            }

            $locked->update([
                'status' => PaymentRefund::STATUS_SUCCEEDED,
                'processed_at' => now(),
                'processed_by' => $staff->id,
                'gateway_refund_id' => $locked->gateway_refund_id ?: 'TRATAY-'.$staff->id.'-'.now()->format('YmdHis'),
                'gateway_response' => array_filter(['note' => $note, 'paid_out_by' => $staff->id]),
            ]);
            if ($locked->payment_id) {
                Payment::whereKey($locked->payment_id)->update([
                    'status' => Payment::STATUS_REFUNDED,
                    'refunded_at' => now(),
                ]);
            }

            AdminActivityLog::create([
                'actor_id' => $staff->id,
                'action' => 'refund.paid_out',
                'subject_type' => 'PaymentRefund',
                'subject_id' => (string) $locked->id,
                'http_method' => 'POST',
                'response_status' => 200,
            ]);

            return $locked;
        }, 3);
    }

    public function cinemaIdForPayment(Payment $payment): ?int
    {
        if ($payment->booking_id) {
            return $this->cinemaIdForBooking(Booking::find($payment->booking_id));
        }

        return $payment->concession_order_id
            ? (int) ConcessionOrder::whereKey($payment->concession_order_id)->value('cinema_id') ?: null
            : null;
    }

    public function cinemaIdForBooking(?Booking $booking): ?int
    {
        $booking?->loadMissing('showtime.room');

        return $booking?->showtime?->room?->cinema_id ? (int) $booking->showtime->room->cinema_id : null;
    }
}
