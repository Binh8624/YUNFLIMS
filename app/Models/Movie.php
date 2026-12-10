<?php

namespace App\Models;

use App\Support\MovieGenres;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Movie extends Model
{
    protected static function booted(): void
    {
        static::saved(fn () => \App\Support\CatalogCache::flush());
        static::deleted(fn () => \App\Support\CatalogCache::flush());
    }

    protected $attributes = [
        'age_rating_verified' => false,
        'is_featured' => false,
        'is_dubbed' => false,
    ];

    protected $fillable = [
        'title',
        'slug',
        'genre',
        'duration',
        'label',
        'poster',
        'gallery',
        'description',
        'status',
        'trailer_url',
        'age_rating',
        'age_rating_verified',
        'is_featured',
        'format_id',
        'release_date',
        'country',
        'director',
        'cast_members',
        'original_language',
        'subtitle_languages',
        'is_dubbed',
    ];

    protected function casts(): array
    {
        return [
            'age_rating_verified' => 'boolean',
            'is_featured' => 'boolean',
            'is_dubbed' => 'boolean',
            'release_date' => 'date',
            'gallery' => 'array',
        ];
    }

    public function getGenreLabelsAttribute(): array
    {
        return MovieGenres::split($this->genre);
    }

    public function ageRatingLabel(): string
    {
        return $this->age_rating_verified
            ? (string) $this->age_rating
            : 'Chưa xác nhận';
    }

    public function showtimes(): HasMany
    {
        return $this->hasMany(Showtime::class);
    }

    public function formats(): BelongsToMany
    {
        return $this->belongsToMany(Format::class, 'movie_format');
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
            ->whereColumn('movies.format_id', 'showtimes.format_id')
            ->orWhereExists(fn ($pivot) => $pivot
                ->selectRaw('1')
                ->from('movie_format')
                ->whereColumn('movie_format.movie_id', 'movies.id')
                ->whereColumn('movie_format.format_id', 'showtimes.format_id')));
    }

    /**
     * Mọi định dạng phim hỗ trợ: danh sách nhiều định dạng (bảng pivot) cộng với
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

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function bookings(): HasManyThrough
    {
        return $this->hasManyThrough(
            Booking::class,
            Showtime::class,
            'movie_id',
            'showtime_id',
            'id',
            'id'
        );
    }

    public function favoritedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'movie_favorites')
            ->withTimestamps();
    }

    public function isFavoritedBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $this->favoritedBy()
            ->whereKey($user->getKey())
            ->exists();
    }
}