<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

class MockPaymentController extends Controller
{
    public function show(string $bookingCode): View
    {
        $this->ensureSimulationEnvironment();
        $booking = Booking::with([
            'showtime.movie',
            'showtime.room.cinema',
            'bookingSeats.seat',
        ])->where('booking_code', $bookingCode)->firstOrFail();

        if (
            $booking->status === 'pending'
            && (! $booking->hold_expires_at || $booking->hold_expires_at->isPast())
        ) {
            $booking->update([
                'status' => 'cancelled',
                'payment_status' => 'cancelled',
                'ticket_status' => 'cancelled',
            ]);
            $booking->refresh();
        }

        $confirmUrl = $booking->status === 'pending' && $booking->hold_expires_at
            ? URL::temporarySignedRoute(
                'payments.mock.confirm',
                $booking->hold_expires_at,
                ['bookingCode' => $booking->booking_code]
            )
            : null;

        return view('bookings.mock-payment', compact('booking', 'confirmUrl'));
    }

    public function confirm(string $bookingCode): RedirectResponse
    {
        $this->ensureSimulationEnvironment();
        $booking = DB::transaction(function () use ($bookingCode) {
            $lockedBooking = Booking::where('booking_code', $bookingCode)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedBooking->status === 'confirmed' && $lockedBooking->payment_status === 'paid') {
                return $lockedBooking;
            }

            if (
                $lockedBooking->status !== 'pending'
                || ! $lockedBooking->hold_expires_at
                || $lockedBooking->hold_expires_at->isPast()
            ) {
                if ($lockedBooking->status === 'pending') {
                    $lockedBooking->update([
                        'status' => 'cancelled',
                        'payment_status' => 'cancelled',
                        'ticket_status' => 'cancelled',
                    ]);
                }

                abort(410, 'Đơn đặt vé đã hết hạn hoặc không còn chờ thanh toán.');
            }

            $lockedBooking->load([
                'showtime.movie',
                'showtime.room.cinema',
                'bookingSeats.seat',
            ]);
            $lockedBooking->update([
                'status' => 'confirmed',
                'payment_status' => 'paid',
                'payment_method' => 'mock_qr',
                'payment_reference' => 'MOCK-'.$lockedBooking->booking_code,
                'paid_at' => now(),
                'hold_expires_at' => null,
                'ticket_status' => 'available',
                'qr_code' => Booking::generateQrSvg($lockedBooking->booking_code),
            ]);

            $user = $lockedBooking->user;
            $user->loyalty_points = ($user->loyalty_points ?? 0)
                + max(10, (int) round((float) $lockedBooking->total_amount / 10000));
            $user->member_tier = \App\Models\User::resolveMemberTier($user->loyalty_points);
            $user->save();

            return $lockedBooking;
        });

        return redirect()->route('tickets.verify', ['bookingCode' => $booking->booking_code])
            ->with('success', 'Thanh toán mô phỏng thành công. Vé đã được xác nhận.');
    }

    private function ensureSimulationEnvironment(): void
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
    }
}
