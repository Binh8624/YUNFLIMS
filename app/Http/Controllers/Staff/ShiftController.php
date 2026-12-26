<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\StaffShift;
use App\Models\User;
use App\Services\Staff\ShiftSummary;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mở ca, đóng ca và bàn giao tiền mặt tại quầy.
 * Nhân viên chỉ thấy ca của mình; quản lý (manage_reports) thấy ca trong các rạp được phân công.
 */
class ShiftController extends Controller
{
    public function index(Request $request, ShiftSummary $summary)
    {
        $user = $request->user();
        $cinemas = $user->assignedCinemas()->orderBy('name')->get();
        $current = $this->openShiftOf($user);
        $live = $current ? $summary->forShift($current) : null;

        $history = StaffShift::query()
            ->with(['user', 'cinema', 'receiver'])
            ->when(
                $user->hasPermission('manage_reports'),
                fn ($query) => $query->whereIn('cinema_id', $user->assignedCinemaIds()),
                fn ($query) => $query->where('user_id', $user->id)
            )
            ->latest('opened_at')
            ->paginate(15);

        $colleagues = $current
            ? User::query()
                ->whereKeyNot($user->id)
                ->where('is_active', true)
                ->whereHas('cinemas', fn ($cinema) => $cinema->whereKey($current->cinema_id))
                ->orderBy('name')
                ->get(['id', 'name', 'role'])
                // Chỉ người giữ két tiền (bán vé, quản lý) mới nhận bàn giao tiền mặt.
                ->filter(fn (User $colleague) => $colleague->hasPermission('sell_tickets'))
                ->values()
            : collect();

        // Ca mở quá lâu (thu ngân quên đóng ca, bỏ về): quản lý thấy ngay để đóng hộ.
        $staleShifts = $user->hasPermission('manage_reports')
            ? StaffShift::query()
                ->with(['user', 'cinema'])
                ->whereNull('closed_at')
                ->when($current, fn ($query) => $query->whereKeyNot($current->id))
                ->whereIn('cinema_id', $user->assignedCinemaIds())
                ->where('opened_at', '<', now()->subHours(StaffShift::STALE_AFTER_HOURS))
                ->orderBy('opened_at')
                ->get()
            : collect();

        return view('staff.shifts.index', compact('cinemas', 'current', 'live', 'history', 'colleagues', 'staleShifts'));
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'cinema_id' => ['required', 'integer', 'exists:cinemas,id'],
            'opening_cash' => ['required', 'integer', 'min:0', 'max:100000000'],
        ], [
            'opening_cash.integer' => 'Tiền đầu ca là số tiền nguyên (đồng), chỉ gồm chữ số.',
            'opening_cash.max' => 'Tiền đầu ca tối đa 100.000.000 đ. Hãy kiểm tra lại số đã nhập.',
        ]);
        abort_unless($user->canAccessCinema((int) $data['cinema_id']), 403, 'Bạn không được phân công tại rạp này.');

        $shift = DB::transaction(function () use ($user, $data) {
            // Khóa dòng user để hai request mở ca song song không tạo hai ca.
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            if ($this->openShiftOf($user)) {
                throw ValidationException::withMessages(['shift' => 'Bạn đang có một ca chưa đóng.']);
            }

            return StaffShift::create([
                'user_id' => $user->id,
                'cinema_id' => (int) $data['cinema_id'],
                'opened_at' => now(),
                'opening_cash' => $data['opening_cash'],
            ]);
        }, 3);
        $this->log($request, 'staff.shift.open', $shift);

        return redirect()->route('staff.shifts.index')->with('success', 'Đã mở ca lúc '.$shift->opened_at->format('H:i').'.');
    }

    public function close(StaffShift $shift, Request $request, ShiftSummary $summary)
    {
        $user = $request->user();
        $closingForSomeoneElse = $shift->user_id !== $user->id;
        // Thu ngân bỏ về mà quên đóng ca: quản lý rạp (hoặc admin) đóng hộ, bắt buộc ghi lý do.
        abort_unless(
            ! $closingForSomeoneElse || $this->canSuperviseShift($user, $shift),
            403,
            'Chỉ người mở ca hoặc quản lý của rạp mới được đóng ca.'
        );
        if ($closingForSomeoneElse && trim((string) $request->input('note')) === '') {
            throw ValidationException::withMessages([
                'note' => 'Đóng ca hộ người khác thì phải ghi lý do (ví dụ: thu ngân đã về, quản lý đếm két lúc 02:30).',
            ]);
        }
        $data = $request->validate([
            'counted_cash' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'handed_to' => ['nullable', 'integer', Rule::exists('cinema_user', 'user_id')->where('cinema_id', $shift->cinema_id)],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [
            'counted_cash.integer' => 'Tiền đếm được là số tiền nguyên (đồng), chỉ gồm chữ số.',
        ]);
        if (isset($data['handed_to']) && ! User::query()->whereKey($data['handed_to'])->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['handed_to' => 'Người nhận bàn giao đang bị khóa tài khoản. Hãy chọn người khác.']);
        }
        if (isset($data['handed_to']) && ! User::query()->find($data['handed_to'])?->hasPermission('sell_tickets')) {
            throw ValidationException::withMessages(['handed_to' => 'Chỉ bàn giao tiền cho nhân viên bán vé hoặc quản lý rạp.']);
        }
        if (isset($data['handed_to']) && (int) $data['handed_to'] === (int) $shift->user_id) {
            throw ValidationException::withMessages(['handed_to' => 'Không thể bàn giao cho chính mình.']);
        }

        if ($closingForSomeoneElse) {
            $data['note'] = 'Đóng hộ bởi '.$user->name.': '.trim((string) $data['note']);
        }

        DB::transaction(function () use ($shift, $data, $summary) {
            $locked = StaffShift::query()->whereKey($shift->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen()) {
                throw ValidationException::withMessages(['shift' => 'Ca này đã được đóng.']);
            }
            $locked->closed_at = now();
            $totals = $summary->forShift($locked);
            $difference = round((float) $data['counted_cash'] - $totals['expected_cash'], 2);
            if (abs($difference) >= 1 && trim((string) ($data['note'] ?? '')) === '') {
                throw ValidationException::withMessages([
                    'note' => 'Tiền đếm được lệch '.number_format($difference, 0, ',', '.').' đ so với số phải có. Hãy ghi chú lý do lệch tiền trước khi đóng ca.',
                ]);
            }
            $locked->fill([
                'cash_sales' => $totals['cash_sales'],
                'cash_refunds' => $totals['cash_refunds'],
                'ticket_revenue' => $totals['ticket_revenue'],
                'food_revenue' => $totals['food_revenue'],
                'discount_total' => $totals['discount_total'],
                'ticket_count' => $totals['ticket_count'],
                'booking_count' => $totals['booking_count'],
                'food_order_count' => $totals['food_order_count'],
                'scan_count' => $totals['scan_count'],
                'expected_cash' => $totals['expected_cash'],
                'counted_cash' => $data['counted_cash'],
                'cash_difference' => round((float) $data['counted_cash'] - $totals['expected_cash'], 2),
                'handed_to' => $data['handed_to'] ?? null,
                'note' => $data['note'] ?? null,
            ])->save();
        }, 3);
        $this->log($request, 'staff.shift.close', $shift);

        return redirect()->route('staff.shifts.show', $shift)->with('success', 'Đã đóng ca. In phiếu bàn giao bên dưới.');
    }

    public function show(StaffShift $shift, Request $request, ShiftSummary $summary)
    {
        $user = $request->user();
        $allowed = $shift->user_id === $user->id || $this->canSuperviseShift($user, $shift);
        abort_unless($allowed, 403);
        $shift->load(['user', 'cinema', 'receiver']);
        $live = $shift->isOpen() ? $summary->forShift($shift) : null;
        $canForceClose = $shift->isOpen() && $shift->user_id !== $user->id && $this->canSuperviseShift($user, $shift);
        $colleagues = $canForceClose
            ? User::query()
                ->whereKeyNot($shift->user_id)
                ->where('is_active', true)
                ->whereHas('cinemas', fn ($cinema) => $cinema->whereKey($shift->cinema_id))
                ->orderBy('name')
                ->get(['id', 'name', 'role'])
                ->filter(fn (User $colleague) => $colleague->hasPermission('sell_tickets'))
                ->values()
            : collect();

        return view('staff.shifts.show', compact('shift', 'live', 'canForceClose', 'colleagues'));
    }

    private function canSuperviseShift(User $user, StaffShift $shift): bool
    {
        return $user->hasPermission('manage_reports') && $user->canAccessCinema((int) $shift->cinema_id);
    }

    private function openShiftOf(User $user): ?StaffShift
    {
        return StaffShift::query()->where('user_id', $user->id)->whereNull('closed_at')->latest('opened_at')->first();
    }

    private function log(Request $request, string $action, StaffShift $shift): void
    {
        AdminActivityLog::create([
            'actor_id' => $request->user()->id,
            'action' => $action,
            'subject_type' => 'StaffShift',
            'subject_id' => (string) $shift->id,
            'http_method' => 'POST',
            'response_status' => 200,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
        ]);
    }
}
