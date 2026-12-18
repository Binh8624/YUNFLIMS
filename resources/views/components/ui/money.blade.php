@props(['amount' => 0])
{{-- Số tiền theo kiểu Việt Nam: 80.000 đ --}}
<span {{ $attributes }}>{{ number_format((float) $amount, 0, ',', '.') }} đ</span>
