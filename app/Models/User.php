<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements \Illuminate\Contracts\Auth\MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_CUSTOMER = 'customer';
    public const ROLE_SUPER_ADMIN = 'super_admin';
    public const ROLE_BRANCH_MANAGER = 'branch_manager';
    public const ROLE_TICKET_SELLER = 'ticket_seller';
    public const ROLE_TICKET_CHECKER = 'ticket_checker';
    public const ROLE_CONTENT_STAFF = 'content_staff';
    public const ROLE_ADMIN = 'admin';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    /** Các vai trò làm việc theo rạp được phân công (bảng cinema_user). */
    public const BRANCH_ROLES = [
        self::ROLE_BRANCH_MANAGER,
        self::ROLE_TICKET_SELLER,
        self::ROLE_TICKET_CHECKER,
    ];

    /** Mọi vai trò nhân viên (được vào khu quản trị / nhân viên). */
    public const STAFF_ROLES = [
        self::ROLE_SUPER_ADMIN,
        self::ROLE_BRANCH_MANAGER,
        self::ROLE_TICKET_SELLER,
        self::ROLE_TICKET_CHECKER,
        self::ROLE_CONTENT_STAFF,
    ];

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'role',
        'member_tier',
        'loyalty_points',
        'lifetime_points',
        'discount_proof_path',
        'discount_proof_uploaded_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'loyalty_points' => 'integer',
            'lifetime_points' => 'integer',
            'birth_date' => 'date',
            'birth_date_set_at' => 'datetime',
            'discount_proof_uploaded_at' => 'datetime',
        ];
    }

    public static function resolveMemberTier(int $lifetimePoints): string
    {
        $tier = 'new';
        foreach (config('loyalty.tiers', []) as $key => $definition) {
            if ($lifetimePoints >= (int) $definition['min']) {
                $tier = $key;
            }
        }

        return $tier;
    }

    public static function memberTierOptions(): array
    {
        return [
            'new' => 'Thành viên mới',
            'silver' => 'Bạc',
            'gold' => 'Vàng',
            'platinum' => 'Bạch kim',
        ];
    }

    public function memberTierLabel(): string
    {
        return self::memberTierOptions()[$this->member_tier ?? 'new'] ?? 'Thành viên mới';
    }

    public static function normalizeRole(?string $role): ?string
    {
        return match ($role) {
            self::ROLE_ADMIN => self::ROLE_SUPER_ADMIN,
            default => $role,
        };
    }

    public static function roleOptions(): array
    {
        return [
            self::ROLE_SUPER_ADMIN => 'Quản trị viên cấp cao',
            self::ROLE_BRANCH_MANAGER => 'Quản lý chi nhánh',
            self::ROLE_TICKET_SELLER => 'Nhân viên bán vé',
            self::ROLE_TICKET_CHECKER => 'Nhân viên soát vé',
            self::ROLE_CONTENT_STAFF => 'Nhân viên nội dung',
            self::ROLE_CUSTOMER => 'Khách hàng',
        ];
    }

    public static function allowedRoleValues(): array
    {
        return array_merge(array_keys(self::roleOptions()), [self::ROLE_ADMIN]);
    }

    public static function roleLabel(?string $role): string
    {
        $normalized = self::normalizeRole($role);

        return self::roleOptions()[$normalized] ?? 'Khách hàng';
    }

    public function getRoleLabelAttribute(): string
    {
        return self::roleLabel($this->role);
    }

    /**
     * Tên gọi ngắn trên thanh menu: tên riêng (chữ cuối) của họ tên tiếng Việt,
     * ví dụ "Nguyễn Văn Bình" → "Bình".
     */
    public function shortName(): string
    {
        $words = preg_split('/\s+/u', trim((string) $this->name)) ?: [];

        return (string) (end($words) ?: 'Bạn');
    }

    public function isAdminStaff(): bool
    {
        return in_array(self::normalizeRole($this->role), self::STAFF_ROLES, true);
    }

    /**
     * Trang đầu tiên của khu quản lý cho tài khoản này (dùng khi đăng nhập và nút "Trang quản lý").
     * Người có quyền quản lý vào bảng điều khiển; nhân viên quầy vào trang "Hôm nay tại rạp".
     */
    public function managementHomeRoute(): string
    {
        return match (true) {
            $this->hasPermission('manage_reports') => 'admin.dashboard',
            $this->hasPermission('sell_tickets'), $this->hasPermission('check_tickets') => 'staff.dashboard',
            $this->hasPermission('manage_content') => 'admin.movies.index',
            default => 'home',
        };
    }

    public function worksAtAssignedCinemas(): bool
    {
        return in_array(self::normalizeRole($this->role), self::BRANCH_ROLES, true);
    }

    public function hasPermission(string $permission): bool
    {
        $role = self::normalizeRole($this->role);

        // Quyền quản trị (manage_*) chỉ dành cho super admin / quản lý chi nhánh.
        // Nhân viên bán vé / soát vé chỉ có quyền nghiệp vụ tại quầy và báo cáo ca của chính mình.
        $permissions = [
            self::ROLE_SUPER_ADMIN => [
                'access_admin',
                'manage_cinema',
                'manage_content',
                'manage_pricing',
                'manage_bookings',
                'manage_payments',
                'manage_reports',
                'manage_users',
                'check_tickets',
                'sell_tickets',
                'manage_concessions',
                'staff_reports',
                'view_schedule',
            ],
            self::ROLE_BRANCH_MANAGER => [
                'access_admin',
                // Chỉ trong các rạp được phân công (cinema_user): controller luôn kiểm tra canManageCinema().
                'manage_cinema',
                'manage_bookings',
                'manage_payments',
                'manage_reports',
                'check_tickets',
                'sell_tickets',
                'manage_concessions',
                'staff_reports',
                'view_schedule',
            ],
            self::ROLE_TICKET_SELLER => [
                'access_admin',
                'check_tickets',
                'sell_tickets',
                'manage_concessions',
                'staff_reports',
                'view_schedule',
            ],
            self::ROLE_TICKET_CHECKER => [
                'access_admin',
                'check_tickets',
                'staff_reports',
                'view_schedule',
            ],
            self::ROLE_CONTENT_STAFF => [
                'access_admin',
                'manage_content',
            ],
        ];

        // Giá vé và mã giảm giá dùng chung cho mọi rạp, nên mặc định chỉ super admin được sửa
        // (22/12/2026). Muốn trả lại quyền này cho quản lý chi nhánh: đặt
        // BRANCH_MANAGER_CAN_EDIT_PRICES=true trong .env.
        if ($role === self::ROLE_BRANCH_MANAGER && $permission === 'manage_pricing') {
            return (bool) config('cinema.branch_manager_can_edit_prices');
        }

        return in_array($permission, $permissions[$role] ?? [], true);
    }

    /**
     * Các đơn đặt vé của người dùng.
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function cinemas(): BelongsToMany
    {
        return $this->belongsToMany(Cinema::class)->withTimestamps();
    }

    /** Super Admin quản lý mọi rạp; các vai trò khác chỉ quản lý rạp được phân công. */
    public function managesAllCinemas(): bool
    {
        return self::normalizeRole($this->role) === self::ROLE_SUPER_ADMIN;
    }

    public function canAccessCinema(int $cinemaId): bool
    {
        if ($this->managesAllCinemas()) {
            return true;
        }

        return $this->cinemas()->whereKey($cinemaId)->exists();
    }

    public function canManageCinema(int $cinemaId): bool
    {
        return $this->canAccessCinema($cinemaId);
    }

    public function assignedCinemas()
    {
        return $this->managesAllCinemas()
            ? Cinema::query()->where('is_active', true)
            : $this->cinemas()->where('is_active', true);
    }

    public function assignedCinemaIds(): Collection
    {
        return $this->managesAllCinemas()
            ? Cinema::query()->pluck('id')
            : $this->cinemas()->pluck('cinemas.id');
    }

    public function favoriteMovies(): BelongsToMany
    {
        return $this->belongsToMany(Movie::class, 'movie_favorites')->withTimestamps();
    }

    public function isFavoriteMovie(Movie $movie): bool
    {
        // Mỗi thẻ phim đều hỏi câu này, nên lấy danh sách một lần cho cả trang.
        $request = request();
        $key = 'yunflims.favorites.'.$this->getKey();

        if (! $request->attributes->has($key)) {
            $request->attributes->set($key, $this->favoriteMovies()->pluck('movies.id')->flip());
        }

        return $request->attributes->get($key)->has($movie->getKey());
    }
}
