<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cinema;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', 'in:'.implode(',', array_keys(User::roleOptions()))],
            'cinema_id' => ['nullable', 'integer', 'exists:cinemas,id'],
        ]);

        $role = User::normalizeRole($data['role']);
        $cinemaId = $data['cinema_id'] ?? null;

        if (
            in_array($role, [
                User::ROLE_BRANCH_MANAGER,
                User::ROLE_TICKET_SELLER,
                User::ROLE_TICKET_CHECKER,
            ], true)
            && ! $cinemaId
        ) {
            throw ValidationException::withMessages([
                'cinema_id' => 'Vui lòng chọn rạp cho tài khoản nhân viên chi nhánh.',
            ]);
        }

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => $role,
            'member_tier' => 'new',
            'loyalty_points' => 0,
        ]);

        $user->forceFill([
            'is_active' => true,
            'cinema_id' => $cinemaId,
        ])->save();

        if ($cinemaId) {
            $user->cinemas()->sync([$cinemaId]);
        }

        return back()->with('success', 'Đã tạo tài khoản nhân viên.');
    }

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

        return view('admin.users.show', compact('user', 'bookings', 'cinemas'));
    }

    public function updateRole(Request $request, User $user)
    {
        $data = $request->validate([
            'role' => ['required', 'in:'.implode(',', User::allowedRoleValues())],
            'cinema_id' => ['nullable', 'integer', 'exists:cinemas,id'],
        ]);

        $role = User::normalizeRole($data['role']);
        $cinemaId = $data['cinema_id'] ?? null;

        if ($request->user()->is($user) && $role !== User::ROLE_SUPER_ADMIN) {
            throw ValidationException::withMessages([
                'role' => 'Không thể tự hạ quyền Super Admin của tài khoản đang đăng nhập.',
            ]);
        }

        DB::transaction(function () use ($user, $role, $cinemaId) {
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            $normalizedCurrentRole = User::normalizeRole($lockedUser->role);

            if (
                in_array($normalizedCurrentRole, [User::ROLE_SUPER_ADMIN, User::ROLE_BRANCH_MANAGER, User::ROLE_TICKET_SELLER, User::ROLE_TICKET_CHECKER, User::ROLE_CONTENT_STAFF], true)
                && $lockedUser->is_active
                && $role !== User::ROLE_SUPER_ADMIN
                && User::whereIn('role', [
                    User::ROLE_SUPER_ADMIN,
                    User::ROLE_BRANCH_MANAGER,
                    User::ROLE_TICKET_SELLER,
                    User::ROLE_TICKET_CHECKER,
                    User::ROLE_CONTENT_STAFF,
                    User::ROLE_ADMIN,
                ])->where('is_active', true)->lockForUpdate()->count() <= 1
            ) {
                throw ValidationException::withMessages([
                    'role' => 'Không thể hạ quyền quản trị cuối cùng đang hoạt động.',
                ]);
            }

            $lockedUser->update(['role' => $role]);

            if (! in_array($role, [
                User::ROLE_BRANCH_MANAGER,
                User::ROLE_TICKET_SELLER,
                User::ROLE_TICKET_CHECKER,
            ], true)) {
                $lockedUser->cinemas()->sync([]);
                $lockedUser->forceFill(['cinema_id' => null])->save();
            } elseif ($cinemaId) {
                $lockedUser->cinemas()->syncWithoutDetaching([$cinemaId]);
                $lockedUser->forceFill(['cinema_id' => $cinemaId])->save();
            }
        });

        return back()->with('success', 'Đã cập nhật quyền người dùng.');
    }

    public function updateCinemas(Request $request, User $user)
    {
        $role = User::normalizeRole($user->role);
        if (! in_array($role, [
            User::ROLE_BRANCH_MANAGER,
            User::ROLE_TICKET_SELLER,
            User::ROLE_TICKET_CHECKER,
        ], true)) {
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
            $lockedUser->cinemas()->sync($cinemaIds);
            // Đồng bộ luôn cột cinema_id (rạp chính) để các truy vấn lọc theo
            // $user->cinema_id vẫn hoạt động với nhân viên mới được phân công.
            $lockedUser->forceFill(['cinema_id' => $cinemaIds[0] ?? null])->save();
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

            if (in_array($normalizedRole, [User::ROLE_SUPER_ADMIN, User::ROLE_BRANCH_MANAGER, User::ROLE_TICKET_SELLER, User::ROLE_TICKET_CHECKER, User::ROLE_CONTENT_STAFF], true) && $lockedUser->is_active) {
                $activeAdmins = User::whereIn('role', [
                    User::ROLE_SUPER_ADMIN,
                    User::ROLE_BRANCH_MANAGER,
                    User::ROLE_TICKET_SELLER,
                    User::ROLE_TICKET_CHECKER,
                    User::ROLE_CONTENT_STAFF,
                    User::ROLE_ADMIN,
                ])
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->count();

                if ($activeAdmins <= 1) {
                    throw ValidationException::withMessages([
                        'user' => 'Không thể khóa người quản trị cuối cùng đang hoạt động.',
                    ]);
                }
            }

            $lockedUser->update(['is_active' => ! $lockedUser->is_active]);
            $user->is_active = $lockedUser->is_active;
        });

        return back()->with('success', $user->is_active ? 'Đã mở khóa tài khoản.' : 'Đã khóa tài khoản.');
    }
}
