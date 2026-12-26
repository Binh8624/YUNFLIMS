<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\User;
use App\Services\Payment\BankTransferGateway;
use App\Services\Payment\ManualRefunds;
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
                    // Khách hay đọc mã đặt vé (có hoặc không có dấu gạch) thay cho nội dung chuyển khoản.
                    ->orWhereHas('booking', fn (Builder $booking) => $booking->whereRaw("UPPER(REPLACE(booking_code, '-', '')) like ?", ['%' . $compact . '%']))
                    ->orWhereHas('concessionOrder', fn (Builder $order) => $order->whereRaw("UPPER(REPLACE(order_code, '-', '')) like ?", ['%' . $compact . '%'])));
            });

        $waiting = $base()->where('status', Payment::STATUS_PENDING)->latest('id')->limit(100)->get();
        // Đơn đã hết hạn/đổi cách trả trong 2 ngày gần đây: khách có thể đã chuyển tiền muộn.
        $expired = $base()
            ->whereIn('status', [Payment::STATUS_FAILED, Payment::STATUS_TIMEOUT])
            ->where('created_at', '>=', now()->subDays(2))
            ->latest('id')
            ->limit(50)
            ->get();

        // Tiền đã vào tài khoản nhưng không khớp số cần trả: hệ thống không tự xác nhận nên phải có người xem.
        $wrongAmount = PaymentEvent::query()->wrongTransfer()
            ->whereIn('payment_id', $base()->select('id'))
            ->with(['payment.booking.user', 'payment.concessionOrder.user'])
            ->latest('id')
            ->limit(50)
            ->get()
            ->filter(fn (PaymentEvent $event) => $event->receivedAmount() > 0);

        return view('staff.transfers.index', compact('waiting', 'expired', 'wrongAmount', 'search'));
    }

    /** Khách chuyển sai số tiền: trả lại khoản đã nhận, hoặc ghi nhận đã xử lý xong (khách chuyển bù đủ). */
    public function resolveWrongAmount(Request $request, PaymentEvent $event, ManualRefunds $refunds)
    {
        $user = $request->user();
        abort_unless($event->payment_id && $this->scoped(Payment::whereKey($event->payment_id), $user)->exists(), 403, 'Đơn này không thuộc rạp hoặc công việc được phân công.');
        $data = $request->validate(
            ['action' => ['required', 'in:return,done']],
            ['action.*' => 'Hãy chọn trả lại tiền hoặc đã xử lý xong.']
        );

        $data['action'] === 'return'
            ? $refunds->returnWrongTransfer($event, $user)
            : $refunds->dismissWrongTransfer($event);
        AdminActivityLog::create([
            'actor_id' => $user->id,
            'action' => 'payment.wrong_amount_'.$data['action'],
            'subject_type' => 'PaymentEvent',
            'subject_id' => (string) $event->id,
            'http_method' => 'POST',
            'response_status' => 200,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
        ]);

        return redirect()->route('staff.transfers.index')->with('success', $data['action'] === 'return'
            ? 'Đã đưa khoản tiền vào mục "Trả tiền cho khách". Chuyển trả xong thì bấm "Đã trả" ở mục đó.'
            : 'Đã ghi nhận khoản tiền này đã xử lý xong.');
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
        // Nêu cả mã đặt vé / mã đơn đồ ăn để nhân viên đối chiếu với điều khách đọc.
        $orderCode = $payment->booking?->booking_code ?? $payment->concessionOrder?->order_code;
        $codes = BankTransferGateway::transferContent($payment).($orderCode ? ' (đơn '.$orderCode.')' : '');

        return match ($event->currentOutcome ?? $event->outcome) {
            PaymentEvent::OUTCOME_PROCESSED => $redirect->with('success', 'Đã xác nhận nhận tiền cho mã ' . $codes . '. Đơn của khách đã được xác nhận.'),
            PaymentEvent::OUTCOME_LATE_SUCCESS => $redirect->with('warning', 'Đã ghi nhận tiền cho mã ' . $codes . ', nhưng đơn này không còn nhận tiền (đã hủy, đã hết hạn hoặc khách đã trả bằng cách khác). Khoản tiền đã được đưa vào mục "Trả tiền cho khách" để rạp trả lại.'),
            default => $redirect->with('warning', 'Giao dịch ' . $codes . ' đã được xử lý trước đó, không cần xác nhận lại.'),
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
