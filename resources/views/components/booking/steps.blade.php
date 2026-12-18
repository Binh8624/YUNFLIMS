@props(['current' => 1])
@php
    $steps = [
        1 => 'Chọn suất',
        2 => 'Chọn ghế',
        3 => 'Bắp nước & thanh toán',
        4 => 'Nhận vé',
    ];
@endphp
{{-- Thanh bước đặt vé: khách luôn biết mình đang ở đâu và còn mấy bước. --}}
<nav {{ $attributes->merge(['class' => 'ys-steps']) }} aria-label="Các bước đặt vé">
    <ol>
        @foreach ($steps as $number => $label)
            @php($state = $number < $current ? 'done' : ($number === $current ? 'current' : 'todo'))
            <li class="ys-step is-{{ $state }}" @if ($state === 'current') aria-current="step" @endif>
                <span class="ys-step-dot" aria-hidden="true">
                    @if ($state === 'done')<i class="bi bi-check-lg"></i>@else{{ $number }}@endif
                </span>
                <span class="ys-step-label">{{ $label }}</span>
                @if ($state === 'done')<span class="visually-hidden">(đã xong)</span>@endif
            </li>
        @endforeach
    </ol>
</nav>
