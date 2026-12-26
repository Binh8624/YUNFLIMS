@props(['kicker' => null, 'title', 'lead' => null])
{{-- Đầu trang dùng chung cho mọi trang khách: cùng lề trái, cùng cỡ chữ. Nút bên phải (nếu có) đặt trong nội dung thẻ. --}}
<header {{ $attributes->class('page-heading') }}>
    <div class="page-heading-copy">
        @if ($kicker)<span class="hero-kicker">{{ $kicker }}</span>@endif
        <h1>{{ $title }}</h1>
        @if ($lead)<p>{{ $lead }}</p>@endif
    </div>
    @if (trim($slot) !== '')
        <div class="page-heading-actions">{{ $slot }}</div>
    @endif
</header>
