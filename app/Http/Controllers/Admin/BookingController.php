<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\Booking\BookingCancellationService;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    public function index(Request $request)
    {
        // Tự hủy các đơn giữ ghế đã quá hạn ngay khi mở danh sách, để vẫn đúng khi máy chưa chạy
        // "php artisan schedule:work" (lệnh payments:reconcile chạy mỗi phút làm việc này định kỳ).
        Booking::releaseExpiredHolds();

        $cinemaIds = $request->user()->assignedCinemaIds();
        // Mặc định ẩn đơn thất bại / quá hạn đã tự hủy (chưa thu tiền). Không xóa khỏi database để giữ lịch sử.
        $showAutoCancelled = $request->boolean('show_cancelled') || $request->input('status') === 'cancelled';
        $bookings = Booking::query()
            ->whereHas('showtime.room', fn ($room) => $room->whereIn('cinema_id', $cinemaIds))
            ->with(['user', 'seller', 'showtime.movie', 'showtime.room.cinema'])
            ->withCount('bookingSeats')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('payment_status'), fn ($query) => $query->where('payment_status', $request->input('payment_status')))
            ->when(! $showAutoCancelled, fn ($query) => $query->where(fn ($query) => $query
                ->where('status', '!=', 'cancelled')
                ->orWhereNotIn('payment_status', ['pending', 'failed', 'timeout', 'cancelled'])))
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->string('search')->toString());
                $query->where(function ($query) use ($search) {
                    $query->where('booking_code', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_phone', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($user) => $user
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $hiddenCount = $showAutoCancelled ? 0 : Booking::query()
            ->whereHas('showtime.room', fn ($room) => $room->whereIn('cinema_id', $cinemaIds))
            ->where('status', 'cancelled')
            ->whereIn('payment_status', ['pending', 'failed', 'timeout', 'cancelled'])
            ->count();

        return view('admin.bookings.index', compact('bookings', 'showAutoCancelled', 'hiddenCount'));
    }

    public function show(Booking $booking)
    {
        $this->assertBookingScope($booking, request()->user());
        $booking->load([
            'user',
            'seller',
            'showtime.movie',
            'showtime.room.cinema',
            'bookingSeats.seat',
            'canceller',
            'payments' => fn ($query) => $query->latest('id'),
            'emailLogs' => fn ($query) => $query->latest('id')->with('requester'),
            'concessionOrders.items',
            'showtime.format',
        ]);
        $qr = app(\App\Services\Ticket\CombinedTicketQr::class);
        $combinedQrSvg = $qr->svg($booking);
        $combinedQrText = $qr->payload($booking);

        return view('admin.bookings.show', compact('booking', 'combinedQrSvg', 'combinedQrText'));
    }

    public function cancel(Request $request, Booking $booking, BookingCancellationService $cancellation)
    {
        $this->assertBookingScope($booking, $request->user());

        $data = $request->validate([
            'reason' => [$booking->isPaid() ? 'required' : 'nullable', 'string', 'max:500'],
            'incident' => ['nullable', 'boolean'],
        ], [
            'reason.required' => 'Vui lòng nhập lý do hủy để hoàn tiền cho đơn đã thanh toán.',
        ]);

        $outcome = $cancellation->cancel(
            $booking,
            $request->user(),
            $data['reason'] ?? 'Hủy bởi quản trị viên.',
            incident: (bool) ($data['incident'] ?? false),
        );

        return redirect()->route('admin.bookings.show', $booking)->with(
            'success',
            match ($outcome) {
                BookingCancellationService::OUTCOME_REFUNDED => 'Đã hủy vé và hoàn tiền cho khách qua cổng thanh toán.',
                BookingCancellationService::OUTCOME_REFUND_PENDING => 'Đã hủy vé. Rạp cần tự trả tiền cho khách: nhân viên quầy vào mục "Trả tiền cho khách", trả tiền rồi bấm "Đã trả".',
                default => 'Đơn đặt vé đã được hủy.',
            }
        );
    }

    /** Nhân viên gửi lại email vé giúp khách (khách gọi lên báo chưa nhận được). */
    public function resendEmail(Request $request, Booking $booking, \App\Services\Mail\ConfirmationMailer $mailer)
    {
        $this->assertBookingScope($booking, $request->user());

        if (! $booking->isPaid()) {
            return back()->withErrors(['email' => 'Chỉ gửi lại email được cho đơn đã thanh toán.']);
        }

        $log = $mailer->queueBookingConfirmation($booking, \App\Models\EmailLog::TRIGGER_RESEND, $request->user());
        if (! $log) {
            return back()->withErrors(['email' => 'Khách này không có địa chỉ email để gửi.']);
        }

        return back()->with('success', 'Đang gửi lại email vé tới '.$log->recipient.'.');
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
