<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cinema;
use App\Models\StaffShift;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $users = User::withCount('bookings')
            ->withSum([
                'bookings as paid_total' => fn ($query) => $query->where('payment_status', 'paid'),
            ], 'total_amount')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->string('search')->toString());
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('role'), fn ($query) => $query->where('role', $request->input('role')))
            ->when($request->filled('is_active'), fn ($query) => $query->where('is_active', $request->boolean('is_active')))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('admin.users.index', compact('users'));
    }

    public function show(User $user)
    {
        $user->loadCount('bookings')
            ->loadSum([
                'bookings as paid_total' => fn ($query) => $query->where('payment_status', 'paid'),
            ], 'total_amount');
        $bookings = $user->bookings()
            ->with(['showtime.movie', 'showtime.room.cinema'])
            ->latest()
            ->paginate(10);
        $cinemas = Cinema::query()->where('is_active', true)->orderBy('name')->get();
        $user->load('cinemas');
        // Thông tin thành viên (chỉ đọc): hạng, điểm, lịch sử điểm gần nhất.
        $membership = $user->role === User::ROLE_CUSTOMER ? app(\App\Services\LoyaltyService::class)->tierProgress($user) : null;
        $pointHistory = $membership
            ? \App\Models\LoyaltyPointTransaction::query()->where('user_id', $user->id)->with(['booking', 'promotion'])->latest('id')->limit(10)->get()
            : collect();

        return view('admin.users.show', compact('user', 'bookings', 'cinemas', 'membership', 'pointHistory'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', new \App\Rules\PersonName],
            'email' => ['required', 'email', 'max:255', new \App\Rules\RealEmail, 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'role' => ['required', Rule::in(User::STAFF_ROLES)],
            'cinema_id' => ['nullable', 'integer', 'exists:cinemas,id'],
        ]);

        $worksAtCinema = in_array($data['role'], User::BRANCH_ROLES, true);
        if ($worksAtCinema && empty($data['cinema_id'])) {
            throw ValidationException::withMessages([
                'cinema_id' => 'Vai trò làm việc tại chi nhánh bắt buộc chọn rạp.',
            ]);
        }

        DB::transaction(function () use ($data, $worksAtCinema) {
            $user = new User;
            $user->name = $data['name'];
            $user->email = strtolower(trim($data['email']));
            $user->password = $data['password'];
            $user->role = $data['role'];
            $user->is_active = true;
            $user->email_verified_at = now();
            $user->save();

            if ($worksAtCinema) {
                $user->cinemas()->sync([(int) $data['cinema_id']]);
            }
        });

        return back()->with('success', 'Đã tạo tài khoản nhân viên.');
    }

    public function updateRole(Request $request, User $user)
    {
        $data = $request->validate([
            'role' => ['required', 'in:'.implode(',', User::allowedRoleValues())],
        ]);

        $role = User::normalizeRole($data['role']);

        if ($request->user()->is($user) && $role !== User::ROLE_SUPER_ADMIN) {
            throw ValidationException::withMessages([
                'role' => 'Không thể tự hạ quyền Super Admin của tài khoản đang đăng nhập.',
            ]);
        }

        DB::transaction(function () use ($user, $role) {
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            $normalizedCurrentRole = User::normalizeRole($lockedUser->role);

            if (
                in_array($normalizedCurrentRole, User::STAFF_ROLES, true)
                && $lockedUser->is_active
                && $role !== User::ROLE_SUPER_ADMIN
                && User::whereIn('role', [...User::STAFF_ROLES, User::ROLE_ADMIN])
                    ->where('is_active', true)->lockForUpdate()->count() <= 1
            ) {
                throw ValidationException::withMessages([
                    'role' => 'Không thể hạ quyền quản trị cuối cùng đang hoạt động.',
                ]);
            }

            if ($normalizedCurrentRole !== $role) {
                $this->assertNoOpenShift($lockedUser, 'role', 'đổi vai trò');
            }

            $lockedUser->update(['role' => $role]);

            if (! in_array($role, User::BRANCH_ROLES, true)) {
                $lockedUser->cinemas()->sync([]);
            }
        });

        return back()->with('success', 'Đã cập nhật quyền người dùng.');
    }

    public function updateCinemas(Request $request, User $user)
    {
        $role = User::normalizeRole($user->role);
        if (! in_array($role, User::BRANCH_ROLES, true)) {
            throw ValidationException::withMessages([
                'cinemas' => 'Chỉ có thể phân công rạp cho quản lý chi nhánh, nhân viên bán vé hoặc nhân viên soát vé.',
            ]);
        }

        $data = $request->validate([
            'cinemas' => ['sometimes', 'array', 'max:100'],
            'cinemas.*' => ['required', 'integer', 'distinct', 'exists:cinemas,id'],
        ]);
        $cinemaIds = $data['cinemas'] ?? [];

        DB::transaction(function () use ($user, $role, $cinemaIds) {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (User::normalizeRole($lockedUser->role) !== $role) {
                throw ValidationException::withMessages([
                    'cinemas' => 'Vai trò người dùng đã thay đổi. Hãy tải lại trang và thử lại.',
                ]);
            }
            $openShiftCinemas = StaffShift::query()
                ->where('user_id', $lockedUser->id)
                ->whereNull('closed_at')
                ->pluck('cinema_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $removed = array_diff($openShiftCinemas, array_map('intval', $cinemaIds));
            if ($removed !== []) {
                throw ValidationException::withMessages([
                    'cinemas' => 'Nhân viên đang mở ca tại rạp bạn định bỏ phân công. Nhân viên cần đóng ca (giao lại tiền) trước.',
                ]);
            }
            $lockedUser->cinemas()->sync($cinemaIds);
        });

        return back()->with('success', 'Đã cập nhật phạm vi rạp được phân công.');
    }

    public function toggleActive(Request $request, User $user)
    {
        if ($request->user()->is($user)) {
            throw ValidationException::withMessages([
                'user' => 'Không thể khóa tài khoản quản trị đang đăng nhập.',
            ]);
        }

        DB::transaction(function () use ($user) {
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            $normalizedRole = User::normalizeRole($lockedUser->role);

            if (in_array($normalizedRole, User::STAFF_ROLES, true) && $lockedUser->is_active) {
                $activeAdmins = User::whereIn('role', [...User::STAFF_ROLES, User::ROLE_ADMIN])
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->count();

                if ($activeAdmins <= 1) {
                    throw ValidationException::withMessages([
                        'user' => 'Không thể khóa người quản trị cuối cùng đang hoạt động.',
                    ]);
                }
            }

            if ($lockedUser->is_active) {
                $this->assertNoOpenShift($lockedUser, 'user', 'khóa tài khoản');
            }

            // is_active không nằm trong $fillable (chống mass assignment) nên phải forceFill; update() sẽ bỏ qua âm thầm.
            $lockedUser->forceFill(['is_active' => ! $lockedUser->is_active])->save();
            $user->is_active = $lockedUser->is_active;
        });

        return back()->with('success', $user->is_active ? 'Đã mở khóa tài khoản.' : 'Đã khóa tài khoản.');
    }

    /** Không đổi vai trò, khóa hay bỏ phân công khi nhân viên còn ca đang mở: tiền trong ca sẽ không ai chốt được. */
    private function assertNoOpenShift(User $user, string $key, string $action): void
    {
        $open = StaffShift::query()->where('user_id', $user->id)->whereNull('closed_at')->latest('opened_at')->first();
        if ($open) {
            throw ValidationException::withMessages([
                $key => 'Nhân viên đang mở ca (từ '.$open->opened_at->format('H:i d/m').'). Hãy đóng ca trước khi '.$action
                    .': nhân viên tự đóng, hoặc quản lý rạp đếm két rồi bấm "Đóng ca hộ" tại '.route('staff.shifts.show', $open).'.',
            ]);
        }
    }
}
