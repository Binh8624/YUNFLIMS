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
        if (! $this->age_rating_verified) {
            return 'Chưa xác nhận';
        }

        return $this->ageRatingBadgeLabel();
    }

    public function ageRatingBadgeLabel(): string
    {
        $rating = strtoupper(trim((string) $this->age_rating));

        return match ($rating) {
            'T13', '13', '13+' => '13+',
            'T16', '16', '16+' => '16+',
            'T18', '18', '18+' => '18+',
            'P', 'K', 'C' => $rating,
            default => $rating !== '' ? $rating : 'P',
        };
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