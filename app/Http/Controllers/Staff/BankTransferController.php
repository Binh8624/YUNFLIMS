<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\User;
use App\Models\PaymentRefund;
use App\Services\Payment\BankTransferGateway;
use App\Services\Payment\RefundService;
use App\Services\Payment\PaymentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Nhân viên đối chiếu ứng dụng ngân hàng của rạp với danh sách khách đang chuyển khoản,
 * rồi bấm "Đã nhận tiền" để xác nhận vé / đơn đồ ăn.
 */
class BankTransferController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $search = trim((string) $request->query('search', ''));

        $base = fn () => $this->scoped(Payment::query()->where('gateway', BankTransferGateway::NAME), $user)
            ->with(['booking.user', 'booking.showtime.movie', 'booking.showtime.room.cinema', 'concessionOrder.user', 'concessionOrder.cinema'])
            ->when($search !== '', function (Builder $query) use ($search) {
                $compact = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $search));
                $query->where(fn (Builder $nested) => $nested
                    ->whereRaw("UPPER(REPLACE(order_ref, '-', '')) like ?", ['%' . $compact . '%'])
                    ->orWhereHas('booking', fn (Builder $booking) => $booking->where('booking_code', 'like', "%{$search}%"))
                    ->orWhereHas('concessionOrder', fn (Builder $order) => $order->where('order_code', 'like', "%{$search}%")));
            });

        $waiting = $base()->where('status', Payment::STATUS_PENDING)->latest('id')->limit(100)->get();
        // Đơn đã hết hạn/đổi cách trả trong 2 ngày gần đây: khách có thể đã chuyển tiền muộn.
        $expired = $base()
            ->whereIn('status', [Payment::STATUS_FAILED, Payment::STATUS_TIMEOUT])
            ->where('created_at', '>=', now()->subDays(2))
            ->latest('id')
            ->limit(50)
            ->get();

        // Vé chuyển khoản đã hủy (hoặc tiền về muộn): rạp còn nợ khách, chờ nhân viên chuyển trả.
        $awaitingRefunds = PaymentRefund::query()
            ->where('status', PaymentRefund::STATUS_AWAITING_TRANSFER)
            ->whereIn('payment_id', $base()->select('payments.id'))
            ->with(['payment.booking.user', 'payment.booking.showtime.movie', 'payment.concessionOrder.user'])
            ->oldest('id')
            ->limit(200)
            ->get();

        return view('staff.transfers.index', compact('waiting', 'expired', 'search', 'awaitingRefunds'));
    }

    public function refunded(Request $request, PaymentRefund $refund, RefundService $refunds)
    {
        $user = $request->user();
        abort_unless($this->scoped(Payment::whereKey($refund->payment_id)->where('gateway', BankTransferGateway::NAME), $user)->exists(), 403, 'Khoản này không thuộc rạp hoặc công việc được phân công.');
        $data = $request->validate([
            'note' => ['required', 'string', 'max:500'],
        ], [
            'note.required' => 'Ghi lại tài khoản đã chuyển trả hoặc mã giao dịch ngân hàng để tra soát sau này.',
        ]);

        $refunds->markTransferred($refund, $user, trim($data['note']));

        return redirect()->route('staff.transfers.index')
            ->with('success', 'Đã ghi nhận chuyển trả ' . number_format((float) $refund->amount, 0, ',', '.') . ' đ cho khách.');
    }

    public function confirm(Request $request, Payment $payment, PaymentService $payments)
    {
        $user = $request->user();
        abort_unless($payment->gateway === BankTransferGateway::NAME, 404);
        abort_unless($this->scoped(Payment::whereKey($payment->id), $user)->exists(), 403, 'Đơn này không thuộc rạp hoặc công việc được phân công.');

        $event = $payments->confirmBankTransfer($payment, $user);

        AdminActivityLog::create([
            'actor_id' => $user->id,
            'action' => 'payment.bank_transfer_confirm',
            'subject_type' => 'Payment',
            'subject_id' => (string) $payment->id,
            'http_method' => 'POST',
            'response_status' => 200,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
        ]);

        $redirect = redirect()->route('staff.transfers.index');

        return match ($event->currentOutcome ?? $event->outcome) {
            PaymentEvent::OUTCOME_PROCESSED => $redirect->with('success', 'Đã xác nhận nhận tiền cho mã ' . BankTransferGateway::transferContent($payment) . '. Đơn của khách đã được xác nhận.'),
            PaymentEvent::OUTCOME_LATE_SUCCESS => $redirect->with('warning', 'Đã ghi nhận tiền cho mã ' . BankTransferGateway::transferContent($payment) . ', nhưng đơn đã hết hạn giữ ghế nên không còn vé. Vui lòng chuyển trả tiền cho khách.'),
            default => $redirect->with('warning', 'Giao dịch ' . BankTransferGateway::transferContent($payment) . ' đã được xử lý trước đó, không cần xác nhận lại.'),
        };
    }

    /** Vé: cần quyền bán vé và đúng rạp. Đồ ăn mua riêng: cần quyền bán đồ ăn và đúng rạp. */
    private function scoped(Builder $query, User $user): Builder
    {
        $allCinemas = $user->managesAllCinemas();
        $cinemaIds = $allCinemas ? [] : $user->assignedCinemaIds()->all();

        return $query->where(function (Builder $scope) use ($user, $allCinemas, $cinemaIds) {
            if ($user->hasPermission('sell_tickets')) {
                $scope->orWhereHas('booking.showtime.room', fn (Builder $room) => $allCinemas ? $room : $room->whereIn('cinema_id', $cinemaIds));
            }
            if ($user->hasPermission('manage_concessions')) {
                $scope->orWhereHas('concessionOrder', fn (Builder $order) => $allCinemas ? $order : $order->whereIn('cinema_id', $cinemaIds));
            }
            if (! $user->hasPermission('sell_tickets') && ! $user->hasPermission('manage_concessions')) {
                $scope->whereRaw('1 = 0');
            }
        });
    }
}
