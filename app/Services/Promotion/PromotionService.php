<?php

namespace App\Services\Promotion;

use App\Models\Booking;
use App\Models\ConcessionOrder;
use App\Models\ConcessionOrderItem;
use App\Models\Payment;
use App\Models\Promotion;
use App\Models\PromotionUsage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Áp dụng voucher cho đơn vé (kèm đồ ăn).
 *
 * Lượt dùng được GIỮ CHỖ ngay khi áp mã: một dòng promotion_usages (unique theo đơn) và
 * usage_count tăng dưới khóa dòng promotions, nên không thể dùng vượt giới hạn kể cả khi
 * nhiều khách áp cùng lúc. Đơn bị hủy / hết hạn thì trả lại lượt (releaseForBookings).
 */
class PromotionService
{
    public const ORDER_TYPE_BOOKING = 'booking';

    private const TIER_ORDER = ['new' => 0, 'silver' => 1, 'gold' => 2, 'platinum' => 3];

    /** Áp mã cho đơn đang chờ thanh toán. Trả về số tiền được giảm. */
    public function apply(Booking $booking, string $code, ?User $user, string $channel): float
    {
        $code = Promotion::normalizeCode($code);
        if ($code === '') {
            throw ValidationException::withMessages(['promotion_code' => 'Vui lòng nhập mã giảm giá.']);
        }

        return DB::transaction(function () use ($booking, $code, $user, $channel) {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $this->assertEditable($locked);

            $promotion = Promotion::where('code', $code)->lockForUpdate()->first();
            if (! $promotion) {
                throw ValidationException::withMessages(['promotion_code' => 'Mã giảm giá không tồn tại.']);
            }

            if ($locked->promotion_id && $locked->promotion_id !== $promotion->id) {
                $this->releaseLocked($locked);
            } elseif ($locked->promotion_id === $promotion->id) {
                return (float) $locked->discount_amount;
            }

            $discount = $this->evaluate($promotion, $locked, $user, $channel, countCurrentUsage: false);

            PromotionUsage::create([
                'promotion_id' => $promotion->id,
                'user_id' => $user?->id,
                'order_type' => self::ORDER_TYPE_BOOKING,
                'order_id' => $locked->id,
                'discount_amount' => $discount,
                'used_at' => now(),
            ]);
            $promotion->increment('usage_count');
            $locked->update(['promotion_id' => $promotion->id, 'discount_amount' => $discount]);

            return $discount;
        }, 3);
    }

    /**
     * Áp mã cho đơn vừa tạo trong cùng transaction (POS bán tại quầy, đơn tạo xong là đã thu tiền).
     * Mã sai thì ném ValidationException để cả giao dịch bán bị hủy.
     */
    public function applyToNewOrder(Booking $booking, string $code, ?User $user, string $channel): float
    {
        $promotion = Promotion::where('code', Promotion::normalizeCode($code))->lockForUpdate()->first();
        if (! $promotion) {
            throw ValidationException::withMessages(['promotion_code' => 'Mã giảm giá không tồn tại.']);
        }

        $discount = $this->evaluate($promotion, $booking, $user, $channel);
        PromotionUsage::create([
            'promotion_id' => $promotion->id,
            'user_id' => $user?->id,
            'order_type' => self::ORDER_TYPE_BOOKING,
            'order_id' => $booking->id,
            'discount_amount' => $discount,
            'used_at' => now(),
        ]);
        $promotion->increment('usage_count');
        $booking->update(['promotion_id' => $promotion->id, 'discount_amount' => $discount]);

        return $discount;
    }

    /** Bỏ mã khỏi đơn đang chờ thanh toán và trả lại lượt dùng. */
    public function remove(Booking $booking): void
    {
        DB::transaction(function () use ($booking) {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $this->assertEditable($locked);
            $this->releaseLocked($locked);
        }, 3);
    }

    /**
     * Tính lại sau khi đơn thay đổi (thêm/bớt đồ ăn). Nếu mã không còn hợp lệ thì gỡ mã và
     * trả về lý do để báo khách; hợp lệ thì cập nhật số tiền giảm.
     */
    public function recalculate(Booking $booking, ?User $user, string $channel): ?string
    {
        return DB::transaction(function () use ($booking, $user, $channel) {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if (! $locked->promotion_id || $locked->status !== 'pending') {
                return null;
            }

            $promotion = Promotion::whereKey($locked->promotion_id)->lockForUpdate()->first();
            try {
                $discount = $this->evaluate($promotion, $locked, $user, $channel, countCurrentUsage: true);
            } catch (ValidationException $exception) {
                $this->releaseLocked($locked);

                return 'Mã '.$promotion?->code.' đã được gỡ: '.collect($exception->errors())->flatten()->first();
            }

            $locked->update(['discount_amount' => $discount]);
            PromotionUsage::where('order_type', self::ORDER_TYPE_BOOKING)->where('order_id', $locked->id)
                ->update(['discount_amount' => $discount]);

            return null;
        }, 3);
    }

    /**
     * Trả lượt dùng của các đơn bị hủy / hết hạn chưa thanh toán. Gọi bên trong transaction của
     * BookingReleaser (đơn đã bị khóa).
     *
     * @param  array<int, int>  $bookingIds
     */
    public function releaseForBookings(array $bookingIds): void
    {
        $this->returnUsage($bookingIds);
        Booking::whereIn('id', $bookingIds)->update(['promotion_id' => null, 'discount_amount' => 0]);
    }

    /**
     * Đơn đã thanh toán được hoàn tiền: trả lại lượt dùng voucher cho khách (khách đã nhận lại
     * toàn bộ tiền), nhưng giữ nguyên promotion_id / discount_amount trên đơn làm lịch sử.
     *
     * @param  array<int, int>  $bookingIds
     */
    public function returnUsageForRefundedBookings(array $bookingIds): void
    {
        $this->returnUsage($bookingIds);
    }

    /** @param  array<int, int>  $bookingIds */
    private function returnUsage(array $bookingIds): void
    {
        if ($bookingIds === []) {
            return;
        }

        $usages = PromotionUsage::where('order_type', self::ORDER_TYPE_BOOKING)
            ->whereIn('order_id', $bookingIds)
            ->get();

        foreach ($usages->groupBy('promotion_id') as $promotionId => $rows) {
            Promotion::whereKey($promotionId)->lockForUpdate()->first();
            Promotion::whereKey($promotionId)->where('usage_count', '>', 0)
                ->update(['usage_count' => DB::raw('GREATEST(usage_count - '.count($rows).', 0)')]);
        }

        PromotionUsage::whereIn('id', $usages->pluck('id'))->delete();
    }

    /**
     * Kiểm tra điều kiện và tính số tiền giảm (làm tròn đồng).
     *
     * @throws ValidationException
     */
    public function evaluate(Promotion $promotion, Booking $booking, ?User $user, string $channel, bool $countCurrentUsage = false): float
    {
        $fail = fn (string $message) => throw ValidationException::withMessages(['promotion_code' => $message]);

        if (! $promotion->is_active) {
            $fail('Mã giảm giá đã ngừng áp dụng.');
        }
        if ($promotion->starts_at && $promotion->starts_at->isFuture()) {
            $fail('Mã giảm giá chưa đến thời gian áp dụng ('.$promotion->starts_at->format('d/m/Y H:i').').');
        }
        if ($promotion->ends_at && $promotion->ends_at->isPast()) {
            $fail('Mã giảm giá đã hết hạn.');
        }
        if ($promotion->channel !== Promotion::CHANNEL_ALL && $promotion->channel !== $channel) {
            $fail($promotion->channel === Promotion::CHANNEL_POS ? 'Mã chỉ dùng tại quầy.' : 'Mã chỉ dùng khi đặt vé trên website.');
        }
        if ($promotion->owner_user_id && $promotion->owner_user_id !== $user?->id) {
            $fail('Mã giảm giá này thuộc về tài khoản khác.');
        }
        if ($promotion->min_member_tier) {
            $need = self::TIER_ORDER[$promotion->min_member_tier] ?? 0;
            $have = self::TIER_ORDER[$user?->member_tier ?? 'new'] ?? 0;
            if (! $user || $have < $need) {
                $fail('Mã dành cho thành viên hạng '.(User::memberTierOptions()[$promotion->min_member_tier] ?? $promotion->min_member_tier).' trở lên.');
            }
        }

        $used = $countCurrentUsage ? 1 : 0;
        if ($promotion->usage_limit !== null && $promotion->usage_count - $used >= $promotion->usage_limit) {
            $fail('Mã giảm giá đã hết lượt sử dụng.');
        }
        if ($promotion->per_user_limit !== null) {
            if (! $user) {
                $fail('Mã giảm giá yêu cầu đăng nhập tài khoản.');
            }
            $userUses = PromotionUsage::where('promotion_id', $promotion->id)->where('user_id', $user->id)
                ->where(fn ($q) => $q->where('order_type', '!=', self::ORDER_TYPE_BOOKING)->orWhere('order_id', '!=', $booking->id))
                ->count();
            if ($userUses >= $promotion->per_user_limit) {
                $fail('Bạn đã dùng hết lượt của mã giảm giá này.');
            }
        }

        $booking->loadMissing('showtime');
        if ($promotion->movie_id && $booking->showtime?->movie_id !== $promotion->movie_id) {
            $fail('Mã giảm giá không áp dụng cho phim này.');
        }

        $ticket = (float) $booking->total_amount;
        $concessionOrderIds = ConcessionOrder::where('booking_id', $booking->id)->where('status', '!=', 'cancelled')->pluck('id');
        $food = (float) ConcessionOrderItem::whereIn('concession_order_id', $concessionOrderIds)->sum('line_total');
        $productFood = $promotion->concession_product_id
            ? (float) ConcessionOrderItem::whereIn('concession_order_id', $concessionOrderIds)
                ->where('product_id', $promotion->concession_product_id)->sum('line_total')
            : $food;

        $orderTotal = $ticket + $food;
        if ($orderTotal < (float) $promotion->min_order_amount) {
            $fail('Đơn hàng cần tối thiểu '.number_format((float) $promotion->min_order_amount, 0, ',', '.').' đ để dùng mã này.');
        }

        $base = match ($promotion->applies_to) {
            'ticket' => $ticket,
            'concession' => $productFood,
            default => $promotion->concession_product_id ? $productFood : $orderTotal,
        };
        if ($base <= 0) {
            $fail($promotion->applies_to === 'concession' || $promotion->concession_product_id
                ? 'Mã chỉ áp dụng khi đơn có '.($promotion->product?->name ?? 'đồ ăn').'.'
                : 'Đơn hàng chưa có giá trị để giảm.');
        }

        $discount = $promotion->discount_type === Promotion::TYPE_PERCENTAGE
            ? $base * min(100, (float) $promotion->discount_value) / 100
            : (float) $promotion->discount_value;
        if ($promotion->max_discount_amount !== null) {
            $discount = min($discount, (float) $promotion->max_discount_amount);
        }

        return (float) round(min($discount, $base), 0);
    }

    private function assertEditable(Booking $locked): void
    {
        if ($locked->status !== 'pending' || $locked->payment_status === 'paid') {
            throw ValidationException::withMessages(['promotion_code' => 'Đơn không còn ở trạng thái chờ thanh toán.']);
        }
        if (Payment::where('booking_id', $locked->id)->where('status', Payment::STATUS_PENDING)->exists()) {
            throw ValidationException::withMessages(['promotion_code' => 'Đơn đang chờ tiền về theo cách thanh toán bạn đã chọn nên chưa đổi được mã giảm giá. Nếu chưa chuyển khoản, hãy mở lại trang mã QR và bấm "Bỏ mã QR này", rồi nhập mã.']);
        }
    }

    private function releaseLocked(Booking $locked): void
    {
        $this->releaseForBookings([$locked->id]);
        $locked->forceFill(['promotion_id' => null, 'discount_amount' => 0]);
    }
}
