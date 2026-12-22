<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\PaymentRefund;
use App\Models\User;
use App\Services\Payment\ManualRefunds;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Danh sách "Trả tiền cho khách": các khoản rạp phải tự trả tay (tiền mặt hoặc tự chuyển khoản),
 * gồm vé/đồ ăn bị hủy sau khi khách đã trả và tiền khách chuyển dư, chuyển muộn.
 */
class RefundPayoutController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $base = fn () => $this->scoped(PaymentRefund::query(), $user)
            ->with(['booking.user', 'booking.showtime.movie', 'concessionOrder.user', 'cinema', 'payment', 'requester', 'processor']);

        $waiting = $base()->waitingManualPayout()->oldest('requested_at')->limit(200)->get();
        $done = $base()
            ->where('status', PaymentRefund::STATUS_SUCCEEDED)
            ->where('method', '!=', PaymentRefund::METHOD_GATEWAY)
            ->where('processed_at', '>=', now()->subDays(7))
            ->latest('processed_at')
            ->limit(50)
            ->get();

        return view('staff.refunds.index', compact('waiting', 'done'));
    }

    public function paid(Request $request, PaymentRefund $refund, ManualRefunds $refunds)
    {
        abort_unless($this->scoped(PaymentRefund::whereKey($refund->id), $request->user())->exists(), 403);
        // Tự chuyển khoản trả khách: bắt ghi số tài khoản hoặc mã giao dịch để tra soát sau này.
        $data = $request->validate([
            'note' => [$refund->method === PaymentRefund::METHOD_CASH ? 'nullable' : 'required', 'string', 'max:500'],
        ], [
            'note.required' => 'Ghi lại tài khoản đã chuyển trả hoặc mã giao dịch ngân hàng để tra soát sau này.',
        ]);

        $refunds->markPaidOut($refund, $request->user(), $data['note'] ?? null);

        return redirect()->route('staff.refunds.index')->with('success', 'Đã ghi nhận trả '
            .number_format((float) $refund->amount, 0, ',', '.').' đ cho khách.');
    }

    private function scoped(Builder $query, User $user): Builder
    {
        if ($user->managesAllCinemas()) {
            return $query;
        }

        return $query->whereIn('cinema_id', $user->assignedCinemaIds()->all());
    }
}
