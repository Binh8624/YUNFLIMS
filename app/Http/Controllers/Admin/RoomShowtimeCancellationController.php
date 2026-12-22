<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Services\Booking\RoomShowtimeCancellation;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Hủy toàn bộ suất chiếu sắp tới của một phòng (phòng gặp sự cố). */
class RoomShowtimeCancellationController extends Controller
{
    public function create(Request $request, Room $room, RoomShowtimeCancellation $cancellation)
    {
        abort_unless($request->user()->canManageCinema((int) $room->cinema_id), 403);

        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'showtime' => ['nullable', 'integer'],
        ], [
            'to.after_or_equal' => 'Ngày kết thúc phải bằng hoặc sau ngày bắt đầu.',
        ]);
        $single = $this->singleShowtime($room, $filters['showtime'] ?? null);
        $incident = $single !== null && ! $single->starts_at->isFuture();
        // Đường dẫn trỏ tới một suất không hủy được nữa: chỉ báo, KHÔNG hiện form hủy cả phòng
        // (trước đây rơi về danh sách mọi suất sắp tới với nút "Hủy 32 suất chiếu").
        $invalidSingle = ! empty($filters['showtime']) && $single === null;
        [$from, $to] = $single
            ? $this->range(['from' => $single->starts_at->toDateString(), 'to' => $single->starts_at->toDateString()], allowPast: $incident)
            : $this->range($filters);

        $room->load('cinema');
        $preview = $invalidSingle
            ? null
            : $cancellation->preview($room, $from, $to, $single?->id, $incident);

        return view('admin.rooms.cancel-showtimes', [
            'room' => $room,
            'from' => $from,
            'to' => $to,
            'preview' => $preview,
            'single' => $single,
            'incident' => $incident,
            'invalidSingle' => $invalidSingle,
            'result' => session('cancellation_result'),
        ]);
    }

    public function store(Request $request, Room $room, RoomShowtimeCancellation $cancellation)
    {
        abort_unless($request->user()->canManageCinema((int) $room->cinema_id), 403);

        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'confirm_text' => ['required', 'string', 'max:20'],
            'expected_count' => ['required', 'integer', 'min:1'],
            'showtime' => ['nullable', 'integer'],
        ], [
            'reason.required' => 'Vui lòng ghi lý do hủy suất chiếu.',
            'reason.min' => 'Lý do hủy cần ít nhất 5 ký tự.',
            'confirm_text.required' => 'Vui lòng gõ chữ HỦY để xác nhận.',
            'to.after_or_equal' => 'Ngày kết thúc phải bằng hoặc sau ngày bắt đầu.',
            'expected_count.min' => 'Không có suất chiếu nào để hủy.',
        ]);

        $typed = mb_strtoupper(trim($data['confirm_text']));
        if (! in_array($typed, ['HỦY', 'HUỶ', 'HUY'], true)) {
            throw ValidationException::withMessages([
                'confirm_text' => 'Bạn chưa gõ đúng chữ HỦY. Suất chiếu chưa bị hủy.',
            ]);
        }

        $single = $this->singleShowtime($room, $data['showtime'] ?? null);
        if (! empty($data['showtime']) && ! $single) {
            throw ValidationException::withMessages([
                'expected_count' => 'Suất chiếu này đã bị hủy hoặc đã chiếu xong quá '.\App\Models\Showtime::INCIDENT_REFUND_DAYS.' ngày, không hủy được nữa.',
            ]);
        }
        $incident = $single !== null && ! $single->starts_at->isFuture();
        [$from, $to] = $this->range($data, allowPast: $incident);
        $current = $cancellation->query($room, $from, $to, $single?->id, $incident)->count();
        if ($current !== (int) $data['expected_count']) {
            throw ValidationException::withMessages([
                'expected_count' => 'Lịch chiếu của phòng vừa thay đổi (bây giờ có '.$current.' suất). Vui lòng xem lại danh sách rồi xác nhận lại.',
            ]);
        }

        $result = $cancellation->cancel($room, $from, $to, $request->user(), trim($data['reason']), $single?->id, $incident);

        return redirect()
            ->route('admin.rooms.cancel-showtimes', $single ? ['room' => $room, 'showtime' => $single->id] : $room)
            ->with('cancellation_result', $result);
    }

    /**
     * Suất được chọn để hủy lẻ: thuộc phòng này, còn mở bán, và
     * chưa bắt đầu (hủy thường) hoặc đang chiếu / vừa chiếu xong (hủy vì sự cố).
     */
    private function singleShowtime(Room $room, mixed $showtimeId): ?\App\Models\Showtime
    {
        if (empty($showtimeId)) {
            return null;
        }

        $showtime = \App\Models\Showtime::query()
            ->whereKey((int) $showtimeId)
            ->where('room_id', $room->id)
            ->where('status', 'scheduled')
            ->with('movie:id,title')
            ->first();

        return $showtime && ($showtime->starts_at->isFuture() || $showtime->canBeCancelledForIncident())
            ? $showtime
            : null;
    }

    /** @return array{0: Carbon, 1: Carbon|null} */
    private function range(array $input, bool $allowPast = false): array
    {
        $timezone = config('app.timezone');
        $today = now($timezone)->startOfDay();
        $from = ! empty($input['from']) ? Carbon::createFromFormat('Y-m-d', $input['from'], $timezone)->startOfDay() : $today;
        if ($from->lt($today) && ! $allowPast) {
            $from = $today;
        }
        $to = ! empty($input['to']) ? Carbon::createFromFormat('Y-m-d', $input['to'], $timezone)->endOfDay() : null;

        return [$from, $to];
    }
}
