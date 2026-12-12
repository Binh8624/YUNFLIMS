<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Services\MomoPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

class MomoPaymentController extends Controller
{
    public function showPayment(
        Request $request,
        Booking $booking,
        MomoPaymentService $momo
    ): RedirectResponse|\Illuminate\View\View
    {
        abort_unless($booking->user_id === $request->user()->id, 403);
        if (
            $booking->status === 'pending'
            && $booking->hold_expires_at
            && $booking->hold_expires_at->isPast()
        ) {
            $booking->update([
                'status' => 'cancelled',
                'payment_status' => 'cancelled',
                'ticket_status' => 'cancelled',
            ]);

            return redirect()->route('bookings.show', $booking)
                ->withErrors(['payment' => 'Thời gian giữ ghế đã hết. Vui lòng đặt vé lại.']);
        }

        $booking->load(['showtime.movie', 'showtime.room.cinema', 'bookingSeats.seat']);
        $momoConfigured = $momo->isConfigured();
        $mockPaymentEnabled = ! $momoConfigured && app()->environment(['local', 'testing']);
        $mockPaymentUrl = null;
        $mockPaymentConfirmUrl = null;
        $mockPaymentQr = null;

        if ($mockPaymentEnabled && $booking->status === 'pending' && $booking->hold_expires_at) {
            $mockPaymentUrl = URL::temporarySignedRoute(
                'payments.mock.show',
                $booking->hold_expires_at,
                ['bookingCode' => $booking->booking_code]
            );
            $mockPaymentConfirmUrl = URL::temporarySignedRoute(
                'payments.mock.confirm',
                $booking->hold_expires_at,
                ['bookingCode' => $booking->booking_code]
            );
            $mockPaymentQr = Booking::generateQrSvgForData($mockPaymentUrl);
        }

        return view('bookings.payment', compact(
            'booking',
            'momoConfigured',
            'mockPaymentEnabled',
            'mockPaymentUrl',
            'mockPaymentConfirmUrl',
            'mockPaymentQr'
        ));
    }

    public function create(Request $request, Booking $booking, MomoPaymentService $momo): RedirectResponse
    {
        abort_unless($booking->user_id === $request->user()->id, 403);

        if (! $momo->isConfigured()) {
            throw ValidationException::withMessages([
                'payment' => 'MoMo chưa được cấu hình. Vui lòng liên hệ quản trị viên.',
            ]);
        }

        $booking = DB::transaction(function () use ($booking) {
            $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($lockedBooking->status === 'confirmed' && $lockedBooking->payment_status === 'paid') {
                return $lockedBooking;
            }

            if (
                $lockedBooking->status !== 'pending'
                || ! $lockedBooking->hold_expires_at
                || $lockedBooking->hold_expires_at->isPast()
            ) {
                throw ValidationException::withMessages([
                    'payment' => 'Đơn đã hết hạn hoặc không còn chờ thanh toán. Vui lòng đặt vé lại.',
                ]);
            }

            if (! $lockedBooking->momo_request_id) {
                $lockedBooking->momo_request_id = (string) Str::uuid();
            }
            $lockedBooking->payment_method = 'momo';
            $lockedBooking->payment_status = 'pending';
            $lockedBooking->save();

            return $lockedBooking;
        });

        if ($booking->payment_status === 'paid') {
            return redirect()->route('bookings.show', $booking);
        }

        $amount = (float) $booking->total_amount;
        if ($amount !== (float) round($amount)) {
            throw ValidationException::withMessages([
                'payment' => 'Tổng tiền phải là số nguyên đồng Việt Nam để thanh toán qua MoMo.',
            ]);
        }

        $payUrl = $momo->createPayment([
            'request_id' => $booking->momo_request_id,
            'order_id' => $booking->booking_code,
            'amount' => (int) $amount,
            'order_info' => 'Thanh toan ve xem phim '.$booking->booking_code,
            'redirect_url' => route('bookings.momo.return', ['bookingCode' => $booking->booking_code]),
            'ipn_url' => route('bookings.momo.ipn'),
        ]);

        return redirect()->away($payUrl);
    }

    public function return(Request $request, string $bookingCode): RedirectResponse
    {
        $booking = Booking::where('booking_code', $bookingCode)->firstOrFail();
        abort_unless($booking->user_id === $request->user()->id, 403);

        if ($booking->status === 'confirmed' && $booking->payment_status === 'paid') {
            return redirect()->route('bookings.show', $booking)
                ->with('success', 'MoMo đã xác nhận thanh toán. Vé của bạn đã sẵn sàng.');
        }

        return redirect()->route('bookings.show', $booking)
            ->with('info', 'MoMo đang xử lý giao dịch. Trạng thái vé sẽ cập nhật sau khi hệ thống nhận xác nhận chính thức.');
    }

    public function ipn(Request $request, MomoPaymentService $momo): JsonResponse
    {
        $payload = $request->all();
        $payload['extraData'] = (string) ($payload['extraData'] ?? '');
        foreach ([
            'accessKey', 'amount', 'message', 'orderId', 'orderInfo',
            'orderType', 'partnerCode', 'payType', 'requestId', 'responseTime',
            'resultCode', 'transId', 'signature',
        ] as $requiredField) {
            if (! isset($payload[$requiredField]) || ! is_scalar($payload[$requiredField])) {
                return response()->json(['message' => 'invalid notification', 'resultCode' => 1], 400);
            }
        }

        if (! $momo->verifiesIpn($payload)) {
            Log::warning('Bỏ qua IPN MoMo do chữ ký không hợp lệ.');

            return response()->json(['message' => 'invalid signature', 'resultCode' => 1], 400);
        }

        $booking = Booking::where('booking_code', $payload['orderId'] ?? '')->first();
        if (! $booking
            || filter_var((string) $payload['amount'], FILTER_VALIDATE_INT) === false
            || (int) $payload['amount'] !== (int) round((float) $booking->total_amount)
            || (string) $payload['partnerCode'] !== (string) config('services.momo.partner_code')
            || (string) $payload['accessKey'] !== (string) config('services.momo.access_key')
        ) {
            Log::warning('IPN MoMo không khớp đơn đặt vé.', [
                'order_id' => $payload['orderId'] ?? null,
            ]);

            return response()->json(['message' => 'order mismatch', 'resultCode' => 1], 400);
        }

        DB::transaction(function () use ($booking, $payload) {
            $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if (
                ! hash_equals((string) $lockedBooking->momo_request_id, (string) ($payload['requestId'] ?? ''))
                || $lockedBooking->payment_method !== 'momo'
            ) {
                Log::warning('IPN MoMo không khớp yêu cầu thanh toán.', [
                    'booking_id' => $lockedBooking->id,
                    'request_id' => $payload['requestId'] ?? null,
                ]);

                return;
            }

            if ((int) $payload['resultCode'] !== 0) {
                if ($lockedBooking->status === 'pending') {
                    $lockedBooking->update([
                        'status' => 'cancelled',
                        'payment_status' => 'failed',
                        'ticket_status' => 'cancelled',
                    ]);
                }

                return;
            }

            if ($lockedBooking->status === 'confirmed' && $lockedBooking->payment_status === 'paid') {
                return;
            }
            if ($lockedBooking->payment_status === 'paid_unfulfilled') {
                return;
            }

            if (
                $lockedBooking->status !== 'pending'
                || ! $lockedBooking->hold_expires_at
                || $lockedBooking->hold_expires_at->isPast()
            ) {
                $lockedBooking->update([
                    'payment_reference' => (string) $payload['transId'],
                    'payment_status' => 'paid_unfulfilled',
                    'paid_at' => now(),
                ]);
                Log::critical('MoMo đã thu tiền nhưng đơn vé không còn giữ chỗ hợp lệ; cần đối soát/hoàn tiền.', [
                    'booking_id' => $lockedBooking->id,
                    'transaction_id' => $payload['transId'],
                ]);

                return;
            }

            $lockedBooking->load([
                'showtime.movie',
                'showtime.room.cinema',
                'bookingSeats.seat',
            ]);
            $lockedBooking->update([
                'status' => 'confirmed',
                'payment_status' => 'paid',
                'payment_reference' => (string) $payload['transId'],
                'paid_at' => now(),
                'ticket_status' => 'available',
                'qr_code' => Booking::generateQrSvg($lockedBooking->booking_code),
            ]);

            $user = $lockedBooking->user;
            $user->loyalty_points = ($user->loyalty_points ?? 0)
                + max(10, (int) round((float) $lockedBooking->total_amount / 10000));
            $user->member_tier = \App\Models\User::resolveMemberTier($user->loyalty_points);
            $user->save();
        });

        return response()->json(['message' => 'success', 'resultCode' => 0]);
    }
}
