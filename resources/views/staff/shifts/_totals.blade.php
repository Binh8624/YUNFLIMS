@php($vnd = fn ($v) => number_format((float) $v, 0, ',', '.').' đ')
<div class="row g-3">
    @foreach (array_filter([
        ['Đơn vé', number_format($totals['booking_count'], 0, ',', '.').' đơn · '.number_format($totals['ticket_count'], 0, ',', '.').' vé', 'bi-ticket-perforated'],
        ['Tiền vé', $vnd($totals['ticket_revenue']), 'bi-cash-stack'],
        ['Đồ ăn', number_format($totals['food_order_count'], 0, ',', '.').' đơn · '.$vnd($totals['food_revenue']), 'bi-cup-straw'],
        ['Giảm giá', ((float) $totals['discount_total'] > 0 ? '-' : '').$vnd($totals['discount_total']), 'bi-percent'],
        ['Tiền mặt thu', $vnd($totals['cash_sales']), 'bi-wallet2'],
        ['Vé đã soát', number_format($totals['scan_count'], 0, ',', '.'), 'bi-qr-code-scan'],
        ($totals['cash_refunds'] ?? 0) > 0 ? ['Tiền mặt trả lại khách', '-'.$vnd($totals['cash_refunds']), 'bi-cash-coin'] : null,
        ($totals['proof_extra'] ?? 0) > 0 ? ['Thu thêm do sai vé ưu đãi', $vnd($totals['proof_extra']), 'bi-person-vcard'] : null,
    ]) as [$label, $value, $icon])
        <div class="col-6 col-lg-4">
            <div class="cinema-panel p-3 h-100">
                <span class="small text-secondary"><i class="bi {{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}</span>
                <strong class="d-block fs-5">{{ $value }}</strong>
            </div>
        </div>
    @endforeach
</div>
