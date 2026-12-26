<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\LoyaltyPointTransaction;
use App\Models\Promotion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cộng / thu hồi / đổi điểm thành viên, luôn ghi sổ cái loyalty_point_transactions để mỗi đơn
 * chỉ được cộng và thu hồi một lần (callback thanh toán lặp không cộng trùng).
 * awardForBooking / revokeForBooking phải được gọi bên trong transaction đã khóa đơn.
 */
class LoyaltyService
{
    /** Điểm theo số tiền thực trả, nhân hệ số hạng thành viên. */
    public function pointsFor(Booking $booking, ?User $user = null): int
    {
        // Làm tròn xuống và không có điểm tối thiểu: đơn 0đ không có điểm, chia nhỏ đơn không được thêm điểm.
        $base = (int) floor($booking->grandTotal() / max(1, (int) config('loyalty.vnd_per_point', 10000)));
        if ($base <= 0) {
            return 0;
        }
        $multiplier = (float) (config('loyalty.tiers.'.($user?->member_tier ?? 'new').'.multiplier') ?? 1.0);

        return (int) floor($base * $multiplier);
    }

    public function awardForBooking(Booking $booking): int
    {
        if (! $booking->user_id || $this->hasEntry($booking, LoyaltyPointTransaction::TYPE_EARN)) {
            return 0;
        }

        $user = User::whereKey($booking->user_id)->lockForUpdate()->first();
        if (! $user) {
            return 0;
        }

        $points = $this->pointsFor($booking, $user);
        $this->applyDelta($user, $points, affectsLifetime: true);

        LoyaltyPointTransaction::create([
            'user_id' => $user->id,
            'booking_id' => $booking->id,
            'type' => LoyaltyPointTransaction::TYPE_EARN,
            'points' => $points,
            'balance_after' => $user->loyalty_points,
            'note' => 'Tích điểm thanh toán đơn '.$booking->booking_code,
        ]);

        $booking->update(['points_earned' => $points]);

        return $points;
    }

    public function revokeForBooking(Booking $booking): int
    {
        if (! $booking->user_id || $this->hasEntry($booking, LoyaltyPointTransaction::TYPE_REVOKE)) {
            return 0;
        }

        $earned = LoyaltyPointTransaction::where('booking_id', $booking->id)
            ->where('type', LoyaltyPointTransaction::TYPE_EARN)
            ->value('points') ?? (int) $booking->points_earned;

        if ($earned <= 0) {
            return 0;
        }

        $user = User::whereKey($booking->user_id)->lockForUpdate()->first();
        if (! $user) {
            return 0;
        }

        $this->applyDelta($user, -$earned, affectsLifetime: true);

        LoyaltyPointTransaction::create([
            'user_id' => $user->id,
            'booking_id' => $booking->id,
            'type' => LoyaltyPointTransaction::TYPE_REVOKE,
            'points' => $earned,
            'balance_after' => $user->loyalty_points,
            'note' => 'Thu hồi điểm do hoàn tiền đơn '.$booking->booking_code,
        ]);

        return $earned;
    }

    /** Đổi điểm lấy voucher cá nhân. Trả về voucher vừa tạo. */
    public function redeem(User $user, string $rewardKey): Promotion
    {
        $reward = config('loyalty.rewards.'.$rewardKey);
        if (! is_array($reward)) {
            throw ValidationException::withMessages(['reward' => 'Quà đổi điểm không tồn tại.']);
        }

        return DB::transaction(function () use ($user, $reward) {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $cost = (int) $reward['points'];
            if ((int) $locked->loyalty_points < $cost) {
                throw ValidationException::withMessages(['reward' => 'Bạn cần '.$cost.' điểm để đổi quà này (hiện có '.(int) $locked->loyalty_points.' điểm).']);
            }

            $promotion = Promotion::create([
                'name' => $reward['name'],
                'code' => $this->uniqueVoucherCode(),
                'description' => 'Đổi từ '.$cost.' điểm thành viên',
                'discount_type' => $reward['discount_type'],
                'discount_value' => $reward['discount_value'],
                'max_discount_amount' => $reward['max_discount_amount'],
                'min_order_amount' => 0,
                'usage_limit' => 1,
                'usage_count' => 0,
                'per_user_limit' => 1,
                'starts_at' => now(),
                'ends_at' => now()->addDays((int) config('loyalty.voucher_valid_days', 30)),
                'applies_to' => $reward['applies_to'],
                'channel' => Promotion::CHANNEL_ONLINE,
                'owner_user_id' => $locked->id,
                'source' => 'loyalty',
                'is_active' => true,
            ]);

            $this->applyDelta($locked, -$cost, affectsLifetime: false);
            LoyaltyPointTransaction::create([
                'user_id' => $locked->id,
                'promotion_id' => $promotion->id,
                'type' => LoyaltyPointTransaction::TYPE_REDEEM,
                'points' => $cost,
                'balance_after' => $locked->loyalty_points,
                'note' => 'Đổi điểm lấy '.$reward['name'].' ('.$promotion->code.')',
            ]);

            return $promotion;
        }, 3);
    }

    /** Thông tin hạng hiện tại và khoảng cách tới hạng kế tiếp. */
    public function tierProgress(User $user): array
    {
        $tiers = config('loyalty.tiers');
        $lifetime = (int) $user->lifetime_points;
        $current = User::resolveMemberTier($lifetime);
        $next = null;
        foreach ($tiers as $key => $tier) {
            if ($tier['min'] > $lifetime) {
                $next = ['key' => $key] + $tier;
                break;
            }
        }
        $currentMin = $tiers[$current]['min'];
        $percent = $next ? (int) floor(($lifetime - $currentMin) * 100 / max(1, $next['min'] - $currentMin)) : 100;

        return [
            'current' => ['key' => $current] + $tiers[$current],
            'next' => $next,
            'lifetime' => $lifetime,
            'needed' => $next ? $next['min'] - $lifetime : 0,
            'percent' => min(100, max(0, $percent)),
        ];
    }

    /**
     * Tặng voucher sinh nhật nếu hôm nay thuộc tháng sinh nhật của khách. Mỗi năm một lần,
     * hết hạn cuối tháng. Gọi lại bao nhiêu lần cũng không tặng trùng. Trả về voucher vừa tặng (hoặc null).
     */
    public function grantBirthdayVoucher(User $user): ?Promotion
    {
        $config = config('loyalty.birthday');
        if (! is_array($config) || ! ($config['enabled'] ?? false)
            || $user->role !== User::ROLE_CUSTOMER || ! $user->birth_date || ! $user->birth_date_set_at
            || (int) $user->birth_date->month !== (int) now()->month
            || $user->birth_date_set_at->gt(now()->subDays((int) ($config['min_days_after_set'] ?? 30)))) {
            return null;
        }

        return DB::transaction(function () use ($user, $config) {
            User::whereKey($user->id)->lockForUpdate()->first();
            $alreadyGiven = Promotion::where('owner_user_id', $user->id)
                ->where('source', 'birthday')
                ->whereYear('starts_at', now()->year)
                ->exists();
            if ($alreadyGiven) {
                return null;
            }

            return Promotion::create([
                'name' => $config['name'],
                'code' => $this->uniqueVoucherCode(),
                'description' => 'Quà sinh nhật năm '.now()->year,
                'discount_type' => $config['discount_type'],
                'discount_value' => $config['discount_value'],
                'max_discount_amount' => $config['max_discount_amount'] ?? null,
                'min_order_amount' => 0,
                'usage_limit' => 1,
                'usage_count' => 0,
                'per_user_limit' => 1,
                'starts_at' => now(),
                'ends_at' => now()->endOfMonth(),
                'applies_to' => $config['applies_to'],
                'channel' => Promotion::CHANNEL_ONLINE,
                'owner_user_id' => $user->id,
                'source' => 'birthday',
                'is_active' => true,
            ]);
        }, 3);
    }

    private function uniqueVoucherCode(): string
    {
        do {
            $code = 'YFP-'.Str::upper(Str::random(8));
        } while (Promotion::where('code', $code)->exists());

        return $code;
    }

    private function hasEntry(Booking $booking, string $type): bool
    {
        return LoyaltyPointTransaction::where('booking_id', $booking->id)
            ->where('type', $type)
            ->exists();
    }

    private function applyDelta(User $user, int $delta, bool $affectsLifetime): void
    {
        $user->loyalty_points = max(0, (int) ($user->loyalty_points ?? 0) + $delta);
        if ($affectsLifetime) {
            $user->lifetime_points = max(0, (int) ($user->lifetime_points ?? 0) + $delta);
        }
        $user->member_tier = User::resolveMemberTier((int) $user->lifetime_points);
        $user->save();
    }
}
