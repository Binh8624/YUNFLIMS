<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\Showtime;
use App\Services\Payment\RefundService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:pending,confirmed,cancelled'],
            'payment_status' => ['nullable', 'in:pending,paid,failed,timeout,cancelled'],
        ]);

        $search = trim($filters['search'] ?? '');
        $bookings = Booking::with(['user', 'showtime.movie', 'showtime.room.cinema'])
            ->withCount('bookingSeats')
            ->when(! $request->user()->canManageCinema(null), fn ($query) => $query->whereHas(
                'showtime.room',
                fn ($room) => $room->where('cinema_id', $request->user()->cinema_id)
            ))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['payment_status'] ?? null, fn ($query, $status) => $query->where('payment_status', $status))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('booking_code', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($user) => $user
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "{$search}%"));
                });
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.bookings.index', compact('bookings', 'filters'));
    }

    public function show(Booking $booking)
    {
        abort_unless(request()->user()->canManageCinema((int) $booking->showtime->room->cinema_id), 403);
        $booking->load([
            'user',
            'showtime.movie',
            'showtime.room.cinema',
            'bookingSeats.seat',
        ]);

        return view('admin.bookings.show', compact('booking'));
    }

    public function cancel(Request $request, Booking $booking, RefundService $refunds)
    {
        abort_unless(request()->user()->canManageCinema((int) $booking->showtime->room->cinema_id), 403);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $showParameters = ['booking' => $booking] + $request->only([
            'search',
            'status',
            'payment_status',
            'page',
        ]);

        if ($booking->status === 'confirmed' && $booking->payment_status === 'paid') {
            if (empty($validated['reason'])) {
                throw ValidationException::withMessages([
                    'reason' => 'Bắt buộc nhập lý do hủy khi hoàn tiền đơn đã thanh toán.',
                ]);
            }

            $refund = $refunds->request($booking, $request->user(), $validated['reason']);

            if ($refund->status === PaymentRefund::STATUS_SUCCEEDED) {
                return redirect()->route('admin.bookings.show', $showParameters)
                    ->with('success', 'Đã hủy đơn và hoàn tiền thành công qua cổng thanh toán.');
            }

            return redirect()->route('admin.bookings.show', $showParameters)
                ->withErrors(['booking' => 'Hoàn tiền thất bại. Đơn giữ nguyên trạng thái đã thanh toán.']);
        }

        DB::transaction(function () use ($booking, $validated, $request) {
            $lockedBooking = Booking::whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            $hasPendingPayment = Payment::query()
                ->where('booking_id', $booking->id)
                ->where('status', Payment::STATUS_PENDING)
                ->exists();

            if ($hasPendingPayment) {
                throw ValidationException::withMessages([
                    'booking' => 'Giao dịch thanh toán đang được đối soát. Vui lòng đợi callback hoặc scheduler trước khi hủy đơn.',
                ]);
            }

            if ($lockedBooking->status !== 'pending' || $lockedBooking->payment_status === 'paid') {
                throw ValidationException::withMessages([
                    'booking' => 'Chỉ có thể hủy trực tiếp đơn đang chờ thanh toán.',
                ]);
            }

            Showtime::whereKey($lockedBooking->showtime_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedBooking->update([
                'status' => 'cancelled',
                'payment_status' => 'cancelled',
                'ticket_status' => 'cancelled',
                'cancelled_at' => now(),
                'cancelled_by' => $request->user()->id,
                'cancel_reason' => $validated['reason'] ?? 'Admin hủy đơn chờ thanh toán',
            ]);
            BookingSeat::where('booking_id', $lockedBooking->id)
                ->whereNull('released_at')
                ->update(['released_at' => now()]);
        });

        return redirect()
            ->route('admin.bookings.show', $showParameters)
            ->with('success', 'Đơn đặt vé đã được hủy.');
    }
}
