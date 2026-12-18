@props([
    'values' => [],
    'labels' => [],
    'unit' => '',
    'caption' => '7 ngày gần nhất',
])
@php
    $values = array_values(array_map('floatval', $values));
    $count = count($values);
    $max = $count ? max($values) : 0;
    $barWidth = 8;
    $gap = 4;
    $height = 30;
    $width = max(1, $count * ($barWidth + $gap) - $gap);
    $format = fn ($value) => number_format($value, 0, ',', '.').($unit !== '' ? ' '.$unit : '');
    $summary = collect($values)->map(fn ($value, $i) => ($labels[$i] ?? '').': '.$format($value))->implode(', ');
@endphp
@if ($count > 0)
    <figure {{ $attributes->class(['ys-sparkline', 'is-flat' => $max <= 0]) }}>
        <svg viewBox="0 0 {{ $width }} {{ $height }}" width="{{ $width }}" height="{{ $height }}" role="img" aria-label="{{ $caption }}: {{ $summary }}">
            @foreach ($values as $i => $value)
                @php($barHeight = $max > 0 ? max(2, round($value / $max * $height, 1)) : 2)
                <rect x="{{ $i * ($barWidth + $gap) }}" y="{{ $height - $barHeight }}" width="{{ $barWidth }}" height="{{ $barHeight }}" rx="2"
                      class="{{ $i === $count - 1 ? 'is-today' : '' }}{{ $value <= 0 ? ' is-empty' : '' }}">
                    <title>{{ $labels[$i] ?? '' }}: {{ $format($value) }}</title>
                </rect>
            @endforeach
        </svg>
        <figcaption>{{ $caption }}</figcaption>
    </figure>
@endif
