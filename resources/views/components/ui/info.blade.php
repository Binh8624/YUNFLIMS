@props(['label', 'icon' => null])
{{-- Một cặp "tên mục / giá trị" dùng chung cho trang đặt vé, thanh toán, vé. --}}
<div {{ $attributes->merge(['class' => 'ys-info']) }}>
    <span class="ys-info-label">
        @if ($icon)<i class="bi {{ $icon }}" aria-hidden="true"></i>@endif
        {{ $label }}
    </span>
    <span class="ys-info-value">{{ $slot }}</span>
</div>
