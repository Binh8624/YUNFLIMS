@extends('layouts.manage')

@section('title', 'Phiếu bàn giao ca - YUNFLIMS')

@section('content')
@php($vnd = fn ($v) => number_format((float) $v, 0, ',', '.').' đ')
@php($totals = $live ?? [
    'booking_count' => $shift->booking_count, 'ticket_count' => $shift->ticket_count,
    'ticket_revenue' => $shift->ticket_revenue, 'food_order_count' => $shift->food_order_count,
    'food_revenue' => $shift->food_revenue, 'discount_total' => $shift->discount_total,
    'cash_sales' => $shift->cash_sales, 'scan_count' => $shift->scan_count,
    'cash_refunds' => $shift->cash_refunds,
])
<div class="container py-4 ys-page-wide">
    <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
        <div>
            <span class="hero-kicker">PHIẾU BÀN GIAO CA</span>
            <h1 class="h3 mt-2 mb-1">{{ $shift->cinema->name }}</h1>
            <p class="text-secondary mb-0">{{ $shift->user->name }} · {{ $shift->opened_at->format('d/m/Y H:i') }} → {{ $shift->closed_at?->format('d/m/Y H:i') ?? 'đang mở' }}</p>
        </div>
        <div class="d-flex gap-2 no-print">
            <a href="{{ route('staff.shifts.index') }}" class="btn btn-outline-light">Quay lại</a>
            <button type="button" class="btn btn-danger" onclick="window.print()"><i class="bi bi-printer"></i> In phiếu</button>
        </div>
    </div>

    @include('staff.shifts._totals', ['totals' => $totals])

    <table class="table table-dark mt-4">
        <tr><th>Tiền đầu ca</th><td class="text-end">{{ $vnd($shift->opening_cash) }}</td></tr>
        <tr><th>Tiền mặt thu trong ca</th><td class="text-end">{{ $vnd($totals['cash_sales']) }}</td></tr>
        @if ((float) ($totals['cash_refunds'] ?? 0) > 0)
            <tr><th>Tiền mặt trả lại khách trong ca</th><td class="text-end">-{{ $vnd($totals['cash_refunds']) }}</td></tr>
        @endif
        <tr><th>Tiền mặt dự kiến</th><td class="text-end fw-bold">{{ $vnd($live['expected_cash'] ?? $shift->expected_cash) }}</td></tr>
        @unless ($shift->isOpen())
            <tr><th>Tiền mặt đếm thực tế</th><td class="text-end fw-bold">{{ $vnd($shift->counted_cash) }}</td></tr>
            <tr><th>Chênh lệch</th><td class="text-end fw-bold {{ (float) $shift->cash_difference < 0 ? 'text-danger' : '' }}">{{ $vnd($shift->cash_difference) }}</td></tr>
            <tr><th>Bàn giao cho</th><td class="text-end">{{ $shift->receiver?->name ?? 'Nộp quản lý' }}</td></tr>
            @if ($shift->note)<tr><th>Ghi chú</th><td class="text-end">{{ $shift->note }}</td></tr>@endif
        @endunless
    </table>

    <div class="row mt-5 text-center print-signatures">
        <div class="col">Người giao ca<br><br><br>{{ $shift->user->name }}</div>
        <div class="col">Người nhận ca<br><br><br>{{ $shift->receiver?->name }}</div>
    </div>
</div>
@endsection
