{{-- Mã giảm giá trình bày như tấm vé: bên trái là mức giảm, bên phải là điều kiện và nút chép mã. Tham số: $promotions. --}}
@php($tierLabels = collect(config('loyalty.tiers', []))->map(fn ($tier) => $tier['label'] ?? '')->all())
<div class="offer-grid" data-promotions>
    @foreach ($promotions as $promotion)
        <article class="offer-ticket">
            <div class="offer-ticket-head">
                <p class="offer-ticket-value">{{ $promotion->describeDiscount() }}</p>
                <h3>{{ $promotion->name }}</h3>
                @if ($promotion->description)<p class="offer-ticket-text">{{ $promotion->description }}</p>@endif
            </div>
            <ul class="offer-ticket-terms">
                <li>{{ \App\Models\Promotion::appliesToOptions()[$promotion->applies_to] ?? 'Cả vé và đồ ăn' }}{{ $promotion->movie ? ', phim '.$promotion->movie->title : '' }}{{ $promotion->product ? ', món '.$promotion->product->name : '' }}</li>
                <li>{{ \App\Models\Promotion::channelOptions()[$promotion->channel] ?? 'Website và quầy' }}</li>
                @if ((float) $promotion->min_order_amount > 0)<li>Đơn từ {{ number_format((float) $promotion->min_order_amount, 0, ',', '.') }} đ</li>@endif
                @if ($promotion->min_member_tier && isset($tierLabels[$promotion->min_member_tier]))<li>Thành viên hạng {{ $tierLabels[$promotion->min_member_tier] }} trở lên</li>@endif
                @if ($promotion->ends_at)<li>Dùng đến {{ $promotion->ends_at->format('H:i d/m/Y') }}</li>@endif
                @if ($promotion->remainingUses() !== null)<li>Còn {{ $promotion->remainingUses() }} lượt</li>@endif
            </ul>
            <div class="offer-ticket-code">
                <span><small>Mã giảm giá</small><strong>{{ $promotion->code }}</strong></span>
                <button type="button" class="btn btn-outline-light" data-copy-text="{{ $promotion->code }}" aria-label="Chép mã {{ $promotion->code }}">
                    <i class="bi bi-copy me-2" aria-hidden="true"></i><span data-copy-label aria-live="polite">Chép mã</span>
                </button>
            </div>
        </article>
    @endforeach
</div>
