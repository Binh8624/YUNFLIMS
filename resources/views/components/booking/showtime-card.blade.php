@props(['showtime', 'compact' => false])
@php
    $movie = $showtime->movie;
    $startsAt = $showtime->starts_at->copy()->locale('vi');
    $formatName = $showtime->format?->name ?? $showtime->room->format?->name ?? '2D';
@endphp
{{-- Thẻ tóm tắt suất chiếu: ảnh phim, tên phim, rạp, phòng, giờ chiếu. --}}
<div {{ $attributes->merge(['class' => 'ys-showtime-card'.($compact ? ' is-compact' : '')]) }}>
    <img class="ys-showtime-poster"
         src="{{ $movie->poster ?: 'https://placehold.co/300x450/1b1b22/e50914?text=YUNFLIMS' }}"
         alt="" width="72" height="108" loading="lazy" decoding="async">
    <div class="ys-showtime-body">
        <div class="ys-showtime-title">
            {{ $movie->title }}
            @if ($movie->age_rating_verified)
                <span class="movie-age age-{{ $movie->age_rating }}" title="{{ $movie->ageRatingFullLabel() }}">{{ $movie->ageRatingLabel() }}</span>
            @endif
        </div>
        <ul class="ys-showtime-meta">
            <li><i class="bi bi-geo-alt" aria-hidden="true"></i>{{ $showtime->room->cinema->name ?? 'YUNFLIMS' }}</li>
            <li><i class="bi bi-door-open" aria-hidden="true"></i>{{ $showtime->room->name }} · {{ $formatName }}</li>
            @if ($showtime->is_special)
                <li><span class="badge bg-warning text-dark" data-special-showtime>Suất đặc biệt</span></li>
            @endif
            <li class="ys-showtime-time"><i class="bi bi-clock" aria-hidden="true"></i><strong>{{ $startsAt->format('H:i') }}</strong>&nbsp;{{ $startsAt->isoFormat('dddd, DD/MM/YYYY') }}</li>
        </ul>
        {{ $slot }}
    </div>
</div>
