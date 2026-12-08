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

class User extends Authenticatable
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
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'member_tier',
        'loyalty_points',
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
        ];
    }

    public static function resolveMemberTier(int $points): string
    {
        if ($points >= 2000) {
            return 'platinum';
        }

        if ($points >= 1000) {
            return 'gold';
        }

        if ($points >= 300) {
            return 'silver';
        }

        return 'new';
    }

    public static function memberTierOptions(): array
    {
        return [
            'new' => 'Thành viên mới',
            'silver' => 'Silver',
            'gold' => 'Gold',
            'platinum' => 'Platinum',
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
            self::ROLE_SUPER_ADMIN => 'Super Admin',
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

    public function isAdminStaff(): bool
    {
        return in_array(self::normalizeRole($this->role), [
            self::ROLE_SUPER_ADMIN,
            self::ROLE_BRANCH_MANAGER,
            self::ROLE_TICKET_SELLER,
            self::ROLE_TICKET_CHECKER,
            self::ROLE_CONTENT_STAFF,
        ], true);
    }

    public function hasPermission(string $permission): bool
    {
        $role = self::normalizeRole($this->role);

        $permissions = [
            self::ROLE_SUPER_ADMIN => [
                'access_admin',
                'manage_cinema',
                'manage_content',
                'manage_bookings',
                'manage_payments',
                'manage_reports',
                'manage_users',
                'check_tickets',
                'sell_tickets',
                'manage_concessions',
            ],
            self::ROLE_BRANCH_MANAGER => [
                'access_admin',
                'manage_bookings',
                'manage_payments',
                'manage_reports',
                'check_tickets',
                'sell_tickets',
                'manage_concessions',
            ],
            self::ROLE_TICKET_SELLER => [
                'access_admin',
                'check_tickets',
                'sell_tickets',
                'manage_concessions',
                'manage_reports',
            ],
            self::ROLE_TICKET_CHECKER => [
                'access_admin',
                'check_tickets',
                'manage_reports',
            ],
            self::ROLE_CONTENT_STAFF => [
                'access_admin',
                'manage_content',
            ],
        ];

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

    public function isSuperAdmin(): bool
    {
        return self::normalizeRole($this->role) === self::ROLE_SUPER_ADMIN;
    }

    /**
     * Người dùng có được phép quản lý (toàn bộ hoặc một) rạp hay không.
     * - Super Admin: quản lý mọi rạp.
     * - Vai trò nhân viên khác: chỉ rạp được phân công (cột cinema_id hoặc bảng cinema_user).
     */
    public function canManageCinema(?int $cinemaId = null): bool
    {
        if (! $this->isAdminStaff()) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($cinemaId === null) {
            return false;
        }

        return $this->canAccessCinema($cinemaId);
    }

    public function canAccessCinema(int $cinemaId): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($this->cinema_id !== null && (int) $this->cinema_id === $cinemaId) {
            return true;
        }

        return $this->cinemas()->whereKey($cinemaId)->exists();
    }

    public function assignedCinemas()
    {
        if ($this->isSuperAdmin()) {
            return Cinema::query()->where('is_active', true);
        }

        return Cinema::query()
            ->where('is_active', true)
            ->whereIn('id', $this->assignedCinemaIds());
    }

    public function assignedCinemaIds(): Collection
    {
        if ($this->isSuperAdmin()) {
            return Cinema::query()->pluck('id');
        }

        $ids = $this->cinemas()->pluck('cinemas.id');

        if ($this->cinema_id !== null) {
            $ids->push((int) $this->cinema_id);
        }

        return $ids->unique()->values();
    }

    public function favoriteMovies(): BelongsToMany
    {
        return $this->belongsToMany(Movie::class, 'movie_favorites')->withTimestamps();
    }

    public function isFavoriteMovie(Movie $movie): bool
    {
        return $this->favoriteMovies()->whereKey($movie->getKey())->exists();
    }
}
