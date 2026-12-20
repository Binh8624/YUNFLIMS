<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Services\TicketTypePricing;
use App\Models\ConcessionOrder;
use App\Models\Showtime;
use App\Services\Ticket\CombinedTicketQr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ScanController extends Controller
{
    public function index(Request $request)
    {
        $cinemaIds = $request->user()->assignedCinemaIds();
        $showtimes = Showtime::query()
            ->whereIn('status', ['scheduled', 'cancelled'])
            // Chỉ suất hôm nay còn chưa kết thúc quá 30 phút: cửa soát vé không cần cả lịch nhiều ngày.
            ->where('ends_at', '>=', now()->subMinutes(30))
            ->where('starts_at', '<=', now()->endOfDay())
            ->whereHas('room', fn ($room) => $room->whereIn('cinema_id', $cinemaIds))
            ->with(['movie', 'room.cinema'])
            ->orderBy('starts_at')
            ->get();
        // Chọn sẵn suất đang chiếu hoặc sắp chiếu gần nhất.
        $defaultShowtimeId = $showtimes->where('status', 'scheduled')->first(fn ($showtime) => $showtime->ends_at->isFuture())?->id;

        return view('staff.scanner', compact('showtimes', 'defaultShowtimeId'));
    }

    public function scan(Request $request)
    {
        // QR tổng hợp (vé phim + đồ ăn trong một mã) được nhận diện trước, với mọi loại đang chọn.
        $combinedCode = CombinedTicketQr::bookingCodeFrom((string) $request->input('code', ''));
        if ($combinedCode !== null) {
            $request->validate(['code' => ['required', 'string', 'max:3000']]);
            $result = $this->lookupCombined($combinedCode, $request->user());

            return $request->expectsJson()
                ? response()->json($result, $result['valid'] ? 200 : 422)
                : back()->with($result['valid'] ? 'success' : 'error', $result['message'])->with('scan_result', $result);
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'max:500'],
            'scan_type' => ['required', 'in:ticket,concession'],
            'showtime_id' => ['required_if:scan_type,ticket', 'nullable', 'integer', 'exists:showtimes,id'],
        ]);
        $token = $this->extractToken($data['code']);
        $user = $request->user();

        $result = $token === null
            ? ['valid' => false, 'status' => 'invalid', 'type' => 'unknown', 'message' => 'Mã QR không hợp lệ hoặc không phải vé YUNFLIMS.']
            : ($data['scan_type'] === 'concession'
            ? $this->scanConcession($token, $user, $request)
            : $this->scanTicket($token, (int) $data['showtime_id'], $user, $request));

        if ($request->expectsJson()) {
            return response()->json($result, $result['valid'] ? 200 : 422);
        }

        return back()->with(
            $result['valid'] ? 'success' : 'error',
            $result['message'].(empty($result['proof']) ? '' : ' '.$result['proof'])
        )->with('scan_result', $result);
    }

    /**
     * Đọc QR tổng hợp và tách thành 2 vé: vé xem phim (ghế) và vé đồ ăn (từng đơn bắp nước).
     * Chỉ đọc, không ghi nhận gì: nhân viên bấm "Soát vé phim" / "Giao đồ ăn" để ghi nhận như mã riêng.
     */
    private function lookupCombined(string $bookingCode, $user): array
    {
        $booking = Booking::query()
            ->where('booking_code', $bookingCode)
            ->with(['showtime.movie', 'showtime.room.cinema', 'bookingSeats.seat', 'concessionOrders.items'])
            ->first();

        if (! $booking) {
            return ['valid' => false, 'status' => 'invalid', 'type' => 'combined', 'message' => 'Không tìm thấy đơn của mã QR tổng hợp.'];
        }
        abort_unless($user->canAccessCinema((int) $booking->showtime->room->cinema_id), 403, 'Vé không thuộc rạp được phân công.');

        $seats = $booking->bookingSeats;
        $ticketStatus = match (true) {
            $booking->status === 'cancelled' => 'cancelled',
            ! $booking->isPaid() => 'unpaid',
            $booking->showtime->ends_at->lte(now()) => 'expired',
            $booking->showtime->checkinNotOpenMessage() !== null => 'too_early',
            $seats->isNotEmpty() && $seats->every(fn ($seat) => $seat->ticket_status === 'used') => 'used',
            default => 'valid',
        };
        $food = $booking->concessionOrders
            ->map(fn (ConcessionOrder $order) => [
                'code' => $order->order_code,
                'status' => match (true) {
                    $order->status === 'cancelled' || $order->fulfillment_status === 'cancelled' => 'cancelled',
                    $order->status !== 'paid' => 'unpaid',
                    $order->fulfillment_status === 'completed' => 'used',
                    $order->fulfillment_status !== 'ready' => 'not_ready',
                    default => 'valid',
                },
                'fulfillment' => \App\Support\Labels::fulfillmentStatus($order->fulfillment_status),
                'items' => $order->items->map(fn ($item) => ['product_name' => $item->product_name, 'quantity' => $item->quantity])->values(),
            ])->values();

        return [
            'valid' => true,
            'status' => 'combined',
            'type' => 'combined',
            'message' => 'Mã QR tổng hợp của đơn '.$booking->booking_code.': gồm vé xem phim'.($food->isEmpty() ? '' : ' và vé đồ ăn').'.',
            'code' => $booking->booking_code,
            'ticket' => [
                'code' => $booking->booking_code,
                'status' => $ticketStatus,
                'showtime_id' => $booking->showtime_id,
                'movie' => $booking->showtime->movie->title,
                'showtime' => $booking->showtime->starts_at->format('d/m/Y H:i'),
                'room' => $booking->showtime->room->cinema->name.' - '.$booking->showtime->room->name,
                'seats' => $seats->map(fn (BookingSeat $seat) => $seat->seat->seat_code.' ('.\App\Support\Labels::ticketStatus($seat->ticket_status).')')->values(),
            ],
            'food' => $food,
        ];
    }

    private function scanConcession(string $token, $user, Request $request): array
    {
        return DB::transaction(function () use ($token, $user, $request) {
            $order = ConcessionOrder::query()
                ->where('order_code', $token)
                ->lockForUpdate()
                ->first();

            if (! $order) {
                $isTicket = BookingSeat::query()->where('ticket_code', $token)->exists()
                    || Booking::query()->where('booking_code', $token)->exists();

                return [
                    'valid' => false,
                    'status' => $isTicket ? 'wrong_type' : 'invalid',
                    'type' => $isTicket ? 'ticket' : 'unknown',
                    'message' => $isTicket
                        ? 'Mã QR này là vé xem phim, không phải đơn đồ ăn.'
                        : 'Không tìm thấy đơn đồ ăn hợp lệ.',
                ];
            }

            $this->assertOrderAccess($order, $user);

            if ($order->status === 'cancelled' || $order->fulfillment_status === 'cancelled') {
                return ['valid' => false, 'status' => 'cancelled', 'type' => 'concession', 'message' => 'Đơn đồ ăn này đã bị hủy.'];
            }
            if ($order->status !== 'paid') {
                return ['valid' => false, 'status' => 'unpaid', 'type' => 'concession', 'message' => 'Đơn đồ ăn chưa được thanh toán.'];
            }
            if ($order->fulfillment_status === 'completed') {
                return [
                    'valid' => false,
                    'status' => 'used',
                    'type' => 'concession',
                    'message' => 'Đơn đồ ăn này đã được nhận lúc '.$order->fulfilled_at?->format('H:i d/m/Y').'.',
                ];
            }
            if ($order->fulfillment_status !== 'ready') {
                return [
                    'valid' => false,
                    'status' => 'not_ready',
                    'type' => 'concession',
                    'message' => 'Đơn chưa sẵn sàng nhận. Vui lòng kiểm tra trạng thái chuẩn bị.',
                ];
            }

            $order->update([
                'fulfillment_status' => 'completed',
                'fulfilled_at' => now(),
                'fulfilled_by' => $user->id,
            ]);
            $this->log($user->id, 'staff.scan.concession', 'ConcessionOrder', $order->id, $request);

            return [
                'valid' => true,
                'status' => 'valid',
                'type' => 'concession',
                'message' => 'Đã xác nhận giao đơn đồ ăn.',
                'code' => $order->order_code,
                'items' => $order->items()->get(['product_name', 'quantity']),
            ];
        });
    }

    private function scanTicket(string $token, int $expectedShowtimeId, $user, Request $request): array
    {
        return DB::transaction(function () use ($token, $expectedShowtimeId, $user, $request) {
            $seatTicket = BookingSeat::query()
                ->where('ticket_code', $token)
                ->first();

            if ($seatTicket) {
                $booking = Booking::query()
                    ->whereKey($seatTicket->booking_id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $seatTicket = BookingSeat::query()
                    ->whereKey($seatTicket->id)
                    ->lockForUpdate()
                    ->with('seat')
                    ->firstOrFail();

                $details = $this->validateTicketBooking($booking, $expectedShowtimeId, $user);
                if ($details['error'] ?? false) {
                    return $details;
                }
                if ($seatTicket->ticket_status === 'cancelled') {
                    return ['valid' => false, 'status' => 'cancelled', 'type' => 'ticket', 'message' => 'Vé này thuộc đơn đã hủy.'];
                }
                if ($seatTicket->ticket_status === 'used') {
                    $seatTicket->loadMissing('checker');

                    return [
                        'valid' => false,
                        'status' => 'used',
                        'type' => 'ticket',
                        'message' => 'Vé này đã được quét lúc '.$seatTicket->ticket_used_at?->format('H:i d/m/Y')
                            .($seatTicket->checker ? ' bởi '.$seatTicket->checker->name : '').'.',
                    ];
                }

                $seatTicket->update([
                    'ticket_status' => 'used',
                    'ticket_used_at' => now(),
                    'checked_in_by' => $user->id,
                ]);
                $booking->update([
                    'ticket_status' => $booking->bookingSeats()
                        ->where('ticket_status', '<>', 'used')
                        ->exists() ? 'partial' : 'used',
                    'ticket_used_at' => now(),
                    'checked_in_by' => $user->id,
                    'checkin_count' => ($booking->checkin_count ?? 0) + 1,
                ]);
                $this->log($user->id, 'staff.scan.ticket', 'BookingSeat', $seatTicket->id, $request);

                return [
                    'valid' => true,
                    'status' => 'valid',
                    'type' => 'ticket',
                    'message' => 'Vé hợp lệ. Đã xác nhận khách vào rạp.',
                    'code' => $seatTicket->ticket_code,
                    'movie' => $details['movie'],
                    'showtime' => $details['showtime'],
                    'room' => $details['room'],
                    'seats' => [$this->seatLabel($seatTicket)],
                    'proof' => $this->notes(collect([$seatTicket])),
                ];
            }

            $booking = Booking::query()
                ->where('booking_code', $token)
                ->lockForUpdate()
                ->first();

            if (! $booking) {
                $isConcession = ConcessionOrder::query()->where('order_code', $token)->exists();

                return [
                    'valid' => false,
                    'status' => $isConcession ? 'wrong_type' : 'invalid',
                    'type' => $isConcession ? 'concession' : 'unknown',
                    'message' => $isConcession
                        ? 'Mã QR này là đơn đồ ăn, không phải vé xem phim.'
                        : 'Không tìm thấy vé xem phim hợp lệ.',
                ];
            }

            $details = $this->validateTicketBooking($booking, $expectedShowtimeId, $user);
            if ($details['error'] ?? false) {
                return $details;
            }
            $bookingSeats = BookingSeat::query()
                ->where('booking_id', $booking->id)
                ->lockForUpdate()
                ->with('seat')
                ->get();
            if ($bookingSeats->isEmpty()) {
                return ['valid' => false, 'status' => 'invalid', 'type' => 'ticket', 'message' => 'Đơn không có vé ghế hợp lệ.'];
            }
            $usedTicketCount = $bookingSeats->where('ticket_status', 'used')->count();
            if ($usedTicketCount === $bookingSeats->count()) {
                return ['valid' => false, 'status' => 'used', 'type' => 'ticket', 'message' => 'Tất cả vé trong đơn này đã được quét.'];
            }
            if ($usedTicketCount > 0) {
                return [
                    'valid' => false,
                    'status' => 'used',
                    'type' => 'ticket',
                    'message' => 'Một phần vé của đơn đã được quét. Vui lòng quét mã QR riêng của từng ghế còn lại.',
                ];
            }

            $usedAt = now();
            foreach ($bookingSeats as $bookingSeat) {
                $bookingSeat->update([
                    'ticket_status' => 'used',
                    'ticket_used_at' => $usedAt,
                    'checked_in_by' => $user->id,
                ]);
            }
            $booking->update([
                'ticket_status' => 'used',
                'ticket_used_at' => $usedAt,
                'checked_in_by' => $user->id,
                'checkin_count' => ($booking->checkin_count ?? 0) + $bookingSeats->count(),
            ]);
            $this->log($user->id, 'staff.scan.ticket', 'Booking', $booking->id, $request);

            return [
                'valid' => true,
                'status' => 'valid',
                'type' => 'ticket',
                'message' => 'Mã đơn cũ hợp lệ. Đã xác nhận tất cả vé chưa soát trong đơn.',
                'code' => $booking->booking_code,
                'movie' => $details['movie'],
                'showtime' => $details['showtime'],
                'room' => $details['room'],
                'seats' => $bookingSeats->map(fn (BookingSeat $bookingSeat) => $this->seatLabel($bookingSeat))->values(),
                'proof' => $this->notes($bookingSeats),
            ];
        });
    }

    /** Tên ghế, kèm loại vé nếu là vé ưu đãi (để nhân viên biết cần kiểm tra giấy tờ). */
    private function seatLabel(BookingSeat $bookingSeat): string
    {
        $code = $bookingSeat->seat->seat_code ?: $bookingSeat->seat->row_number.$bookingSeat->seat->seat_number;
        $type = $bookingSeat->ticket_type ?? TicketTypePricing::ADULT;

        return $type === TicketTypePricing::ADULT ? $code : $code.' – vé '.TicketTypePricing::label($type);
    }

    /** Lời nhắc cho nhân viên soát vé: vé ưu đãi cần giấy tờ, ghế đã bị khóa cần đổi chỗ. */
    private function notes($bookingSeats): ?string
    {
        $lockedSeats = collect($bookingSeats)
            ->filter(fn ($bookingSeat) => $bookingSeat->seat && ! $bookingSeat->seat->is_active)
            ->map(fn ($bookingSeat) => $bookingSeat->seat->seat_code)
            ->values();
        $lockedNote = $lockedSeats->isEmpty()
            ? null
            : 'Ghế '.$lockedSeats->implode(', ').' đã bị khóa (hỏng). Mời khách sang ghế trống cùng loại.';

        $notes = array_filter([$lockedNote, $this->proofNote($bookingSeats)]);

        return $notes === [] ? null : implode(' ', $notes);
    }

    private function proofNote($bookingSeats): ?string
    {
        $notes = collect($bookingSeats)
            ->pluck('ticket_type')
            ->filter(fn ($type) => isset(TicketTypePricing::PROOF[$type]))
            ->unique()
            ->map(fn ($type) => TicketTypePricing::PROOF[$type]);

        return $notes->isEmpty() ? null : 'Vé ưu đãi: '.$notes->implode(' ').' Nếu khách không chứng minh được, thu thêm tiền chênh lệch hoặc không cho vào.';
    }

    private function validateTicketBooking(Booking $booking, int $expectedShowtimeId, $user): array
    {
        $booking->load('showtime.movie', 'showtime.room.cinema');
        $cinemaId = (int) $booking->showtime->room->cinema_id;
        abort_unless($user->canAccessCinema($cinemaId), 403, 'Vé không thuộc rạp được phân công.');

        $expectedShowtime = Showtime::query()->with('room')->findOrFail($expectedShowtimeId);
        abort_unless(
            $user->canAccessCinema((int) $expectedShowtime->room->cinema_id),
            403,
            'Suất chiếu không thuộc rạp được phân công.'
        );
        if ((int) $booking->showtime_id !== $expectedShowtimeId) {
            return ['valid' => false, 'status' => 'wrong_showtime', 'type' => 'ticket', 'message' => 'Sai suất chiếu. Vé thuộc suất '.$booking->showtime->starts_at->format('H:i d/m/Y').' - '.$booking->showtime->room->name.'.', 'error' => true];
        }
        if ($booking->status === 'cancelled' || $booking->ticket_status === 'cancelled') {
            return ['valid' => false, 'status' => 'cancelled', 'type' => 'ticket', 'message' => 'Đơn đặt vé này đã bị hủy.', 'error' => true];
        }
        if ($booking->status !== 'confirmed' || $booking->payment_status !== 'paid') {
            return ['valid' => false, 'status' => 'unpaid', 'type' => 'ticket', 'message' => 'Vé chưa được thanh toán hoặc xác nhận.', 'error' => true];
        }
        if ($booking->showtime->ends_at->lte(now())) {
            return ['valid' => false, 'status' => 'expired', 'type' => 'ticket', 'message' => 'Vé đã hết hạn vì suất chiếu đã kết thúc.', 'error' => true];
        }
        if ($booking->showtime->status !== 'scheduled') {
            return ['valid' => false, 'status' => 'cancelled', 'type' => 'ticket', 'message' => 'Suất chiếu đã bị hủy hoặc ngừng hoạt động.', 'error' => true];
        }
        if ($message = $booking->showtime->checkinNotOpenMessage()) {
            return ['valid' => false, 'status' => 'too_early', 'type' => 'ticket', 'message' => $message, 'error' => true];
        }

        return [
            'movie' => $booking->showtime->movie->title,
            'showtime' => $booking->showtime->starts_at->format('d/m/Y H:i'),
            'room' => $booking->showtime->room->name,
        ];
    }

    private function extractToken(string $value): ?string
    {
        $value = trim($value);
        if (filter_var($value, FILTER_VALIDATE_URL)) {
            $path = trim((string) parse_url($value, PHP_URL_PATH), '/');
            if (preg_match('#^(?:tickets|concession-orders)/([A-Z0-9-]+)/verify$#i', $path, $matches) === 1) {
                return strtoupper($matches[1]);
            }

            return null;
        }

        if (preg_match('/^[A-Z0-9-]{8,40}$/i', $value) !== 1) {
            return null;
        }

        return strtoupper($value);
    }

    private function assertOrderAccess(ConcessionOrder $order, $user): void
    {
        $order->loadMissing('booking.showtime.room');
        $cinemaId = $order->cinema_id ?: $order->booking?->showtime?->room?->cinema_id;
        abort_unless($cinemaId && $user->canAccessCinema((int) $cinemaId), 403);
    }

    private function log(int $actorId, string $action, string $type, int $id, Request $request): void
    {
        AdminActivityLog::create([
            'actor_id' => $actorId,
            'action' => $action,
            'subject_type' => $type,
            'subject_id' => (string) $id,
            'http_method' => $request->method(),
            'response_status' => 200,
        ]);
    }
}
