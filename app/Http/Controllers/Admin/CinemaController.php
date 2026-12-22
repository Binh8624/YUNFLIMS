<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\BookingSeat;
use App\Models\Cinema;
use App\Models\Showtime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CinemaController extends Controller
{
    public function index(Request $request)
    {
        $cinemas = Cinema::withCount('rooms')
            ->when(! $request->user()->managesAllCinemas(), fn ($query) => $query->whereKey($request->user()->assignedCinemaIds()))
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->string('search')->toString());

                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('city', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('admin.cinemas.index', compact('cinemas'));
    }

    public function edit(Cinema $cinema)
    {
        abort_unless(request()->user()->canManageCinema((int) $cinema->id), 403);

        $upcomingShowtimeCount = Showtime::query()
            ->whereHas('room', fn ($query) => $query->where('cinema_id', $cinema->id))
            ->where('status', 'scheduled')
            ->where('starts_at', '>=', now())
            ->count();
        $soldTicketCount = BookingSeat::query()
            ->whereHas('showtime.room', fn ($query) => $query->where('cinema_id', $cinema->id))
            ->whereHas('booking', fn ($query) => $query
                ->where('status', 'confirmed')
                ->where('payment_status', 'paid'))
            ->count();

        return view('admin.cinemas.form', compact(
            'cinema',
            'upcomingShowtimeCount',
            'soldTicketCount'
        ));
    }

    public function update(Request $request, Cinema $cinema)
    {
        abort_unless($request->user()->canManageCinema((int) $cinema->id), 403);
        $data = $this->validateCinema($request);

        DB::transaction(function () use ($request, $cinema, $data) {
            $lockedCinema = Cinema::whereKey($cinema->id)->lockForUpdate()->firstOrFail();
            $isDeactivation = $lockedCinema->is_active && ! $data['is_active'];
            $reason = null;
            $before = [
                'name' => $lockedCinema->name,
                'is_active' => $lockedCinema->is_active,
            ];
            $scheduledShowtimes = 0;
            $soldTickets = 0;

            if ($isDeactivation) {
                $deactivation = $request->validate([
                    'deactivation_reason' => ['required', 'string', 'min:5', 'max:500', 'not_regex:/^\s*$/u'],
                    'confirm_deactivation' => ['required', 'accepted'],
                ], [
                    'deactivation_reason.required' => 'Vui lòng nhập lý do ngừng hoạt động của rạp.',
                    'confirm_deactivation.accepted' => 'Vui lòng xác nhận đã hiểu ảnh hưởng tới lịch chiếu và vé đã bán.',
                ]);
                $reason = trim($deactivation['deactivation_reason']);

                $scheduledShowtimes = Showtime::query()
                    ->whereHas('room', fn ($query) => $query->where('cinema_id', $lockedCinema->id))
                    ->where('status', 'scheduled')
                    ->where('starts_at', '>=', now())
                    ->count();
                $soldTickets = BookingSeat::query()
                    ->whereHas('showtime.room', fn ($query) => $query->where('cinema_id', $lockedCinema->id))
                    ->whereHas('booking', fn ($query) => $query
                        ->where('status', 'confirmed')
                        ->where('payment_status', 'paid'))
                    ->count();

                // Giống tắt phòng: không ngừng rạp khi còn vé đã bán cho suất sắp chiếu.
                $futureSold = BookingSeat::query()
                    ->whereHas('showtime', fn ($query) => $query
                        ->where('status', 'scheduled')
                        ->where('starts_at', '>', now())
                        ->whereHas('room', fn ($room) => $room->where('cinema_id', $lockedCinema->id)))
                    ->whereHas('booking', fn ($query) => $query
                        ->where('status', 'confirmed')
                        ->where('payment_status', 'paid'))
                    ->count();
                if ($futureSold > 0) {
                    throw ValidationException::withMessages([
                        'is_active' => 'Rạp còn '.$futureSold.' vé đã bán cho các suất sắp chiếu. Hãy hủy các suất đó (hệ thống hoàn tiền cho khách) ở mục "Hủy suất theo phòng" trước khi ngừng hoạt động rạp.',
                    ]);
                }
            }

            $lockedCinema->update($data);

            if ($isDeactivation) {
                AdminActivityLog::create([
                    'actor_id' => $request->user()->id,
                    'action' => 'admin.cinemas.deactivate',
                    'subject_type' => 'Cinema',
                    'subject_id' => (string) $lockedCinema->id,
                    'http_method' => $request->method(),
                    'response_status' => 302,
                    'ip_address' => $request->ip(),
                    'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                    'before' => $before,
                    'after' => [
                        'name' => $lockedCinema->name,
                        'is_active' => false,
                        'reason' => $reason,
                        'scheduled_showtimes' => $scheduledShowtimes,
                        'sold_tickets' => $soldTickets,
                        'tickets_remain_valid' => true,
                    ],
                ]);
            }
        });

        return redirect()
            ->route('admin.cinemas.index')
            ->with('success', 'Đã cập nhật rạp chiếu.');
    }

    private function validateCinema(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150', \Illuminate\Validation\Rule::unique('cinemas', 'name')->ignore($request->route()?->parameter('cinema'))],
            'address' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100', 'regex:/^[\pL\s.\-]+$/u'],
            'phone' => ['nullable', 'string', 'max:30', new \App\Rules\VietnamesePhone()],
            'is_active' => ['required', 'boolean'],
        ], [
            'name.unique' => 'Đã có rạp cùng tên.',
            'city.regex' => 'Tên thành phố chỉ gồm chữ cái.',
        ]);
    }
}
