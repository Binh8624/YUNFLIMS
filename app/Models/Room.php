<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Room extends Model
{
    /** Sức chứa tối đa một phòng (chặn phòng hàng chục nghìn ghế làm trang sơ đồ ghế quá nặng). */
    public const MAX_SEATS = 500;

    protected $fillable = [
        'cinema_id',
        'room_code',
        'name',
        'format_id',
        'total_seats',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'total_seats' => 'integer',
        ];
    }

    public function cinema(): BelongsTo
    {
        return $this->belongsTo(Cinema::class);
    }

    public function seats(): HasMany
    {
        return $this->hasMany(Seat::class);
    }

    public function formats(): BelongsToMany
    {
        return $this->belongsToMany(Format::class, 'room_format');
    }

    public function format(): BelongsTo
    {
        return $this->belongsTo(Format::class);
    }

    /**
     * Dùng bên trong whereHas từ bảng showtimes: chỉ giữ bản ghi hỗ trợ định dạng của suất chiếu.
     */
    public function scopeSupportsShowtimeFormat(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where(fn ($query) => $query
            ->whereColumn('rooms.format_id', 'showtimes.format_id')
            ->orWhereExists(fn ($pivot) => $pivot
                ->selectRaw('1')
                ->from('room_format')
                ->whereColumn('room_format.room_id', 'rooms.id')
                ->whereColumn('room_format.format_id', 'showtimes.format_id')));
    }

    /**
     * Mọi định dạng phòng hỗ trợ: danh sách nhiều định dạng (bảng pivot) cộng với
     * định dạng chính format_id (dữ liệu cũ có thể chỉ có cột này).
     *
     * @return array<int, int>
     */
    public function supportedFormatIds(): array
    {
        $ids = $this->relationLoaded('formats')
            ? $this->formats->pluck('id')
            : $this->formats()->pluck('formats.id');

        return $ids->push($this->format_id)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Suất hôm nay của phòng CHƯA CHIẾU XONG (chưa hủy, giờ kết thúc còn ở phía trước, bắt đầu trong hôm nay).
     * Còn suất như vậy thì không được thêm/xóa/đổi vị trí ghế, tạm ngưng phòng hay đổi sức chứa,
     * để sơ đồ khách đang đặt không bị thay đổi giữa chừng. Suất đã chiếu xong hoặc đã hủy không tính.
     */
    public function unfinishedShowtimesToday(): HasMany
    {
        $now = now(config('app.timezone'));

        return $this->showtimes()
            ->where('status', 'scheduled')
            ->where('ends_at', '>', $now)
            ->where('starts_at', '<=', $now->copy()->endOfDay())
            ->orderBy('starts_at');
    }

    public function hasShowtimeToday(): bool
    {
        return $this->unfinishedShowtimesToday()->exists();
    }

    public function showtimes(): HasMany
    {
        return $this->hasMany(Showtime::class);
    }
}