<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Services\Ticket\CombinedTicketQr;
use App\Services\Ticket\DiscountProofs;
use App\Services\TicketPriceCalculator;
use App\Services\TicketTypePricing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Quầy vé: khách đưa mã QR chung của đơn, nhân viên kiểm tra giấy tờ vé ưu đãi rồi in vé giấy
 * (mỗi ghế một vé có mã riêng, bắp nước một vé riêng). Cửa phòng chiếu chỉ nhận vé giấy đã in.
 */
class TicketIssueController extends Controller
{
    /** Nhân viên quét hoặc gõ mã đơn: nhận cả nội dung QR chung lẫn mã đơn trần. */
    public function lookup(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:3000']], [
            'code.required' => 'Hãy quét mã QR hoặc nhập mã đơn của khách.',
        ]);
        $code = CombinedTicketQr::bookingCodeFrom($data['code']) ?? strtoupper(trim($data['code']));
        $booking = Booking::query()->where('booking_code', $code)->first();

        if (! $booking) {
            return back()->withInput()->withErrors(['code' => 'Không tìm thấy đơn có mã này.']);
        }

        return redirect()->route('staff.bookings.issue', $booking);
    }

    public function show(Booking $booking, Request $request)
    {
        $this->assertBookingScope($booking, $request->user());
        $booking->load([
            'user',
            'showtime.movie',
            'showtime.room.cinema',
            'bookingSeats.seat',
            'bookingSeats.proofChecker',
            'concessionOrders.items',
            'ticketPrinter',
        ]);

        return view('staff.bookings.issue', [
            'booking' => $booking,
            'blocker' => $this->blocker($booking),
            'adultPrices' => $this->adultPrices($booking),
        ]);
    }

    public function store(Booking $booking, Request $request)
    {
        $this->assertBookingScope($booking, $request->user());
        $user = $request->user();

        [$reprint, $extraTotal] = DB::transaction(function () use ($booking, $request, $user) {
            $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $locked->load(['showtime.movie', 'showtime.room', 'bookingSeats.seat']);
            if ($message = $this->blocker($locked)) {
                throw ValidationException::withMessages(['booking' => $message]);
            }

            $unchecked = $locked->bookingSeats->filter(fn (BookingSeat $seat) => $this->needsCheck($seat));
            $data = $request->validate(
                $unchecked->mapWithKeys(fn (BookingSeat $seat) => [
                    'proof.'.$seat->id => ['required', Rule::in(['accepted', 'rejected'])],
                ])->all(),
                ['proof.*.required' => 'Hãy chọn kết quả kiểm tra giấy tờ cho tất cả vé ưu đãi.', 'proof.*.in' => 'Kết quả kiểm tra giấy tờ chỉ được chọn "Đúng" hoặc "Không đúng".'],
            );

            $adultPrices = $this->adultPrices($locked);
            $extras = $unchecked->mapWithKeys(fn (BookingSeat $seat) => [
                $seat->id => $data['proof'][$seat->id] === 'rejected'
                    ? max(0, round((float) ($adultPrices[$seat->id] ?? $seat->price) - (float) $seat->price, 2))
                    : 0.0,
            ]);
            // Giấy tờ sai: phải thu đủ tiền chênh lệch rồi mới in vé, để khoản này vào phiếu giao ca và báo cáo.
            if ($extras->sum() > 0 && ! $request->boolean('extra_collected')) {
                throw ValidationException::withMessages([
                    'extra_collected' => 'Cần thu thêm '.number_format((float) $extras->sum(), 0, ',', '.')
                        .' đ tiền chênh lệch vé ưu đãi và đánh dấu "Đã thu" trước khi in vé. Nếu khách không trả, không in vé; quản lý có thể hủy đơn.',
                ]);
            }
            if ($extras->sum() > 0) {
                \App\Services\Staff\ShiftGuard::assertOpen($user, (int) $locked->showtime->room->cinema_id, 'extra_collected');
            }

            $extraTotal = 0.0;
            foreach ($unchecked as $seat) {
                $result = $data['proof'][$seat->id];
                $extra = (float) $extras[$seat->id];
                $seat->update([
                    // Giấy tờ sai: vé đổi thành vé người lớn, khách trả thêm tiền chênh lệch tại quầy.
                    'ticket_type' => $result === 'rejected' ? TicketTypePricing::ADULT : $seat->ticket_type,
                    'proof_status' => $result,
                    'proof_checked_by' => $user->id,
                    'proof_checked_at' => now(),
                    'proof_extra_amount' => $extra,
                    'proof_extra_collected_at' => $extra > 0 ? now() : null,
                ]);
                $extraTotal += $extra;
            }

            $reprint = $locked->tickets_printed_at !== null;
            if (! $reprint) {
                $locked->update(['tickets_printed_at' => now(), 'tickets_printed_by' => $user->id]);
            }

            return [$reprint, $extraTotal];
        }, 3);

        AdminActivityLog::create([
            'actor_id' => $user->id,
            'action' => $reprint ? 'staff.tickets.reprint' : 'staff.tickets.issue',
            'subject_type' => 'Booking',
            'subject_id' => (string) $booking->id,
            'http_method' => 'POST',
            'response_status' => 200,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
        ]);

        return redirect()->route('staff.bookings.issue', $booking)
            ->with('print_tickets', true)
            ->with('success', ($reprint ? 'Đã ghi nhận in lại vé.' : 'Đã ghi nhận khách nhận vé giấy.')
                .($extraTotal > 0 ? ' Đã ghi nhận thu thêm '.number_format($extraTotal, 0, ',', '.').' đ tiền chênh lệch vé ưu đãi vào ca của bạn.' : ''));
    }

    /** Trang in nhiệt 80mm: mỗi ghế một vé có mã QR riêng, bắp nước một vé riêng. */
    public function tickets(Booking $booking, Request $request)
    {
        $this->assertBookingScope($booking, $request->user());
        if (! $booking->tickets_printed_at) {
            return redirect()->route('staff.bookings.issue', $booking)
                ->withErrors(['booking' => 'Đơn chưa được ghi nhận nhận vé. Kiểm tra giấy tờ rồi bấm "In vé giấy".']);
        }
        $booking->load(['showtime.movie', 'showtime.format', 'showtime.room.cinema', 'bookingSeats.seat', 'concessionOrders.items']);

        return view('staff.bookings.tickets', compact('booking'));
    }

    /** Ảnh giấy tờ khách tải lên cho một ghế (chỉ nhân viên rạp của đơn xem được). */
    public function proof(Booking $booking, BookingSeat $bookingSeat, Request $request, DiscountProofs $proofs)
    {
        $this->assertBookingScope($booking, $request->user());
        abort_unless($bookingSeat->booking_id === $booking->id && $bookingSeat->proof_path, 404);

        return $proofs->response($bookingSeat->proof_path);
    }

    private function needsCheck(BookingSeat $seat): bool
    {
        return ($seat->ticket_type ?? TicketTypePricing::ADULT) !== TicketTypePricing::ADULT
            && $seat->proof_status === null
            && $seat->released_at === null;
    }

    private function blocker(Booking $booking): ?string
    {
        return match (true) {
            $booking->status === 'cancelled' => 'Đơn này đã bị hủy, không in vé được.',
            ! $booking->isPaid() => 'Đơn chưa thanh toán, không in vé được.',
            $booking->showtime->ends_at->lte(now()) => 'Suất chiếu đã kết thúc, không in vé được.',
            default => null,
        };
    }

    /** @return array<int, float> booking_seat_id => giá vé người lớn của ghế đó */
    private function adultPrices(Booking $booking): array
    {
        $seats = $booking->bookingSeats->map(fn (BookingSeat $bookingSeat) => $bookingSeat->seat)->filter()->values();
        $prices = app(TicketPriceCalculator::class)->pricesForSeats($booking->showtime, $seats);

        return $booking->bookingSeats
            ->mapWithKeys(fn (BookingSeat $bookingSeat) => [$bookingSeat->id => (float) ($prices[$bookingSeat->seat_id] ?? $bookingSeat->price)])
            ->all();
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
