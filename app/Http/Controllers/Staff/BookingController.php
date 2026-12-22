<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\Booking;
use App\Services\Booking\BookingCancellationService;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:pending,confirmed,cancelled'],
            'payment_status' => ['nullable', 'in:pending,paid,timeout,cancelled,refunded'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $cinemaIds = $request->user()->assignedCinemaIds();
        $bookings = Booking::query()
            ->whereHas('showtime.room', fn ($room) => $room->whereIn('cinema_id', $cinemaIds))
            ->with(['user', 'seller', 'showtime.movie', 'showtime.room.cinema', 'concessionOrders'])
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(isset($filters['payment_status']), fn ($query) => $query->where(
                'payment_status',
                $filters['payment_status']
            ))
            ->when(isset($filters['from']), fn ($query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->when(! empty($filters['search']), function ($query) use ($filters) {
                $search = trim($filters['search']);
                $query->where(function ($nested) use ($search) {
                    $nested->where('booking_code', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_phone', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($user) => $user
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('staff.bookings.index', compact('bookings', 'filters'));
    }

    public function show(Booking $booking, Request $request)
    {
        $this->assertBookingScope($booking, $request->user());
        $booking->load([
            'user',
            'seller',
            'checker',
            'showtime.movie',
            'showtime.room.cinema',
            'bookingSeats.seat',
            'bookingSeats.checker',
            'concessionOrders.items',
            'canceller',
        ]);

        return view('staff.bookings.show', compact('booking'));
    }

    public function cancel(Booking $booking, Request $request, BookingCancellationService $cancellation)
    {
        $this->assertBookingScope($booking, $request->user());
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'reason.required' => 'Vui lòng nhập lý do hủy đơn.',
            'reason.min' => 'Lý do hủy quá ngắn.',
        ]);

        // Nhân viên chỉ hủy đơn chưa thanh toán; hoàn tiền do quản lý rạp hoặc admin làm ở mục Đơn đặt vé.
        if ($booking->isPaid()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'booking' => $request->user()->can('manage-bookings')
                    ? 'Đơn đã thanh toán: hãy hủy và hoàn tiền ở trang Đơn đặt vé (nút "Hủy vé và hoàn tiền").'
                    : 'Đơn đã thanh toán chỉ quản lý rạp hoặc admin mới hủy và hoàn tiền được. Hãy nhờ quản lý mở đơn '.$booking->booking_code.' ở mục Đơn đặt vé.',
            ]);
        }
        $cancellation->cancel($booking, $request->user(), trim($validated['reason']), allowRefund: false);

        $this->log($request, 'staff.bookings.cancel', $booking);

        return redirect()->route('staff.bookings.show', [$booking, ...$request->query()])
            ->with('success', 'Đã hủy đơn vé chưa thanh toán và trả lại các ghế đang giữ.');
    }

    /** In lại vé: chỉ cho đơn đã thanh toán, mỗi lần in đều được ghi nhật ký. */
    public function receipt(Booking $booking, Request $request)
    {
        $this->assertBookingScope($booking, $request->user());
        abort_unless($booking->isPaid(), 404);
        $booking->load(['seller', 'promotion', 'showtime.movie', 'showtime.room.cinema', 'bookingSeats.seat', 'concessionOrders.items']);

        return view('staff.bookings.receipt', compact('booking'));
    }

    public function ticketPdf(Booking $booking, Request $request, \App\Services\Ticket\TicketPdfService $pdf)
    {
        $this->assertBookingScope($booking, $request->user());
        abort_unless($booking->isPaid(), 404);

        return $pdf->download($booking);
    }

    public function reprint(Booking $booking, Request $request)
    {
        $this->assertBookingScope($booking, $request->user());
        if (! $booking->isPaid()) {
            return back()->withErrors(['booking' => 'Chỉ in lại vé cho đơn đã thanh toán.']);
        }

        // In lại vé giấy đi qua trang quầy vé (ghi nhận và in mỗi ghế một vé).
        return redirect()->route('staff.bookings.issue', $booking);
    }

    private function log(Request $request, string $action, Booking $booking): void
    {
        AdminActivityLog::create([
            'actor_id' => $request->user()->id,
            'action' => $action,
            'subject_type' => 'Booking',
            'subject_id' => (string) $booking->id,
            'http_method' => 'POST',
            'response_status' => 200,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
        ]);
    }

    private function assertBookingScope(Booking $booking, $user): void
    {
        $booking->loadMissing('showtime.room');
        abort_unless(
            $booking->showtime?->room?->cinema_id
                && $user->canAccessCinema((int) $booking->showtime->room->cinema_id),
            403,
            'Đơn vé không thuộc rạp được phân công.'
        );
    }
}
