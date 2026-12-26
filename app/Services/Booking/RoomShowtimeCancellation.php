<?php

namespace App\Services\Booking;

use App\Models\AdminActivityLog;
use App\Models\Booking;
use App\Models\PaymentRefund;
use App\Models\Room;
use App\Models\Showtime;
use App\Models\User;
use App\Services\Mail\ConfirmationMailer;
use App\Services\Payment\RefundService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Hủy hàng loạt suất chiếu sắp tới của MỘT phòng (phòng gặp sự cố, rạp nghỉ...).
 *
 * - Chỉ đụng tới suất "scheduled" chưa bắt đầu, trong khoảng ngày đã chọn.
 * - Suất bị chuyển sang "cancelled" (không xóa) để ngừng bán ngay.
 * - Đơn chờ thanh toán: hủy và trả ghế. Đơn đã thanh toán: hoàn tiền qua RefundService
 *   rồi gửi email báo khách. Đơn hoàn không được được trả về để quầy xử lý tay.
 * - Không bao giờ xóa đơn vé.
 */
class RoomShowtimeCancellation
{
    public function __construct(
        private BookingReleaser $releaser,
        private RefundService $refunds,
        private ConfirmationMailer $mailer,
    ) {}

    /** Các suất sẽ bị hủy: suất đang mở bán, chưa bắt đầu, trong khoảng ngày. */
    public function query(Room $room, Carbon $from, ?Carbon $to, ?int $showtimeId = null, bool $incident = false): Builder
    {
        $timezone = config('app.timezone');

        // Sự cố giữa suất (hỏng máy chiếu lúc đang chiếu): chỉ đúng suất đó, đã bắt đầu, chưa quá hạn hoàn.
        if ($incident) {
            return Showtime::query()
                ->where('room_id', $room->id)
                ->where('status', 'scheduled')
                ->where('starts_at', '<=', now())
                ->where('ends_at', '>=', now()->subDays(Showtime::INCIDENT_REFUND_DAYS))
                ->whereKey((int) $showtimeId);
        }

        return Showtime::query()
            ->where('room_id', $room->id)
            ->where('status', 'scheduled')
            ->where('starts_at', '>', now())
            ->where('starts_at', '>=', $from->copy()->timezone($timezone)->startOfDay())
            ->when($to, fn ($query) => $query->where('starts_at', '<=', $to->copy()->timezone($timezone)->endOfDay()))
            // Hủy lẻ một suất: chỉ lấy đúng suất đó (vẫn phải còn mở bán, chưa bắt đầu).
            ->when($showtimeId, fn ($query) => $query->whereKey($showtimeId))
            ->orderBy('starts_at');
    }

    /**
     * Số liệu cho màn hình xem trước.
     *
     * @return array{showtimes: Collection, showtime_count: int, empty_showtime_count: int, paid_booking_count: int, ticket_count: int, refund_total: float, pending_booking_count: int}
     */
    public function preview(Room $room, Carbon $from, ?Carbon $to, ?int $showtimeId = null, bool $incident = false): array
    {
        $showtimes = $this->query($room, $from, $to, $showtimeId, $incident)
            ->with([
                'movie:id,title',
                'bookings' => fn ($query) => $query->whereIn('status', ['pending', 'confirmed'])
                    ->with(['concessionOrders', 'bookingSeats' => fn ($seats) => $seats->whereNull('released_at')]),
            ])
            ->get();

        $rows = $showtimes->map(function (Showtime $showtime) {
            $paid = $showtime->bookings->filter(fn (Booking $booking) => $booking->isPaid());
            $pending = $showtime->bookings->filter(fn (Booking $booking) => $booking->status === 'pending' && $booking->payment_status !== 'paid');

            return [
                'showtime' => $showtime,
                'paid_bookings' => $paid->count(),
                'tickets' => $paid->sum(fn (Booking $booking) => $booking->bookingSeats->count()),
                'refund' => round($paid->sum(fn (Booking $booking) => $booking->grandTotal()), 2),
                'pending_bookings' => $pending->count(),
            ];
        });

        return [
            'showtimes' => $rows,
            'showtime_count' => $rows->count(),
            'empty_showtime_count' => $rows->where('paid_bookings', 0)->where('pending_bookings', 0)->count(),
            'paid_booking_count' => (int) $rows->sum('paid_bookings'),
            'ticket_count' => (int) $rows->sum('tickets'),
            'refund_total' => round((float) $rows->sum('refund'), 2),
            'pending_booking_count' => (int) $rows->sum('pending_bookings'),
        ];
    }

    /**
     * Hủy các suất và xử lý đơn.
     *
     * @return array{showtime_count: int, released_count: int, refunded_count: int, refunded_total: float, emails_queued: int, failures: array<int, array{booking_code: string, showtime: string, message: string}>}
     */
    public function cancel(Room $room, Carbon $from, ?Carbon $to, User $actor, string $reason, ?int $showtimeId = null, bool $incident = false): array
    {
        $reasonText = ($incident ? 'Suất chiếu gặp sự cố, rạp hoàn tiền: ' : 'Suất chiếu bị hủy: ').$reason;
        $showtimeIds = $this->query($room, $from, $to, $showtimeId, $incident)->pluck('id');

        $result = [
            'showtime_count' => 0,
            'released_count' => 0,
            'refunded_count' => 0,
            'manual_count' => 0,
            'refunded_total' => 0.0,
            'emails_queued' => 0,
            'failures' => [],
        ];
        $paidBookingIds = [];

        // Bước 1: ngừng bán từng suất ngay (khóa suất, hủy đơn chờ thanh toán).
        foreach ($showtimeIds as $showtimeId) {
            $before = [$result, $paidBookingIds];
            DB::transaction(function () use ($showtimeId, $actor, $reasonText, $incident, $before, &$result, &$paidBookingIds) {
                // Phải làm lại từ đầu (hai người thao tác cùng lúc): bỏ số đếm của lần làm dở.
                [$result, $paidBookingIds] = $before;
                $showtime = Showtime::whereKey($showtimeId)->lockForUpdate()->first();
                $allowed = $incident
                    ? $showtime?->canBeCancelledForIncident()
                    : ($showtime && $showtime->status === 'scheduled' && $showtime->starts_at->isFuture());
                if (! $allowed) {
                    return;
                }

                $showtime->bookings()
                    ->where('status', 'pending')
                    ->where('payment_status', '!=', 'paid')
                    ->lockForUpdate()
                    ->get()
                    ->each(function (Booking $booking) use ($actor, $reasonText, &$result) {
                        $this->releaser->releaseLocked($booking, [
                            'payment_status' => 'cancelled',
                            'cancelled_at' => now(),
                            'cancelled_by' => $actor->id,
                            'cancel_reason' => $reasonText,
                        ], $reasonText, $actor->id);
                        $result['released_count']++;
                    });

                $showtime->update(['status' => 'cancelled']);
                $result['showtime_count']++;

                array_push($paidBookingIds, ...$showtime->bookings()
                    ->where('status', 'confirmed')
                    ->where('payment_status', 'paid')
                    ->pluck('id')
                    ->all());
            }, 3);
        }

        // Bước 2: hoàn tiền từng đơn đã thanh toán; đơn lỗi không làm dừng các đơn khác.
        foreach (Booking::with(['showtime.movie', 'concessionOrders'])->whereKey($paidBookingIds)->get() as $booking) {
            $amount = $booking->grandTotal();
            try {
                $refund = $this->refunds->request($booking, $actor, $reasonText, $incident);
                if ($refund->isWaitingManualPayout()) {
                    $result['manual_count']++;
                } elseif ($refund->status !== PaymentRefund::STATUS_SUCCEEDED) {
                    throw ValidationException::withMessages([
                        'booking' => 'Cổng thanh toán chưa hoàn tiền thành công.',
                    ]);
                }
            } catch (ValidationException $exception) {
                $result['failures'][] = $this->failure($booking, collect($exception->errors())->flatten()->first() ?: 'Không hoàn tiền được.');

                continue;
            } catch (Throwable $exception) {
                report($exception);
                $result['failures'][] = $this->failure($booking, 'Có lỗi khi hoàn tiền. Vui lòng xử lý tại trang đơn vé.');

                continue;
            }

            $result['refunded_count']++;
            $result['refunded_total'] += $amount;

            try {
                if ($this->mailer->queueShowtimeCancelled($booking->fresh())) {
                    $result['emails_queued']++;
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $result['refunded_total'] = round($result['refunded_total'], 2);

        AdminActivityLog::create([
            'actor_id' => $actor->id,
            'action' => $incident ? 'showtime.cancelled_for_incident' : 'room.showtimes_cancelled',
            'subject_type' => 'Room',
            'subject_id' => (string) $room->id,
            'http_method' => 'POST',
            'response_status' => 200,
            'after' => [
                'reason' => $reason,
                'from' => $from->toDateString(),
                'to' => $to?->toDateString(),
                'showtime_ids' => $showtimeIds->all(),
                'showtime_count' => $result['showtime_count'],
                'refunded_count' => $result['refunded_count'],
                'failed_booking_codes' => array_column($result['failures'], 'booking_code'),
            ],
        ]);

        return $result;
    }

    private function failure(Booking $booking, string $message): array
    {
        return [
            'booking_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'showtime' => $booking->showtime->starts_at->format('H:i d/m/Y').' - '.$booking->showtime->movie->title,
            'message' => $message,
        ];
    }
}
