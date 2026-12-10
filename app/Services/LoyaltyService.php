<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\LoyaltyPointTransaction;
use App\Models\User;

/**
 * Cộng / thu hồi điểm thành viên theo đơn đặt vé, luôn ghi sổ cái
 * loyalty_point_transactions để mỗi đơn chỉ được cộng và thu hồi một lần.
 * Phải được gọi bên trong một transaction.
 */
class LoyaltyService
{
    /** Mỗi 10.000đ được 1 điểm, tối thiểu 10 điểm cho một đơn đã thanh toán. */
    public function pointsFor(Booking $booking): int
    {
        return max(10, (int) round((float) $booking->total_amount / 10000));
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

        $points = $this->pointsFor($booking);
        $this->applyDelta($user, $points);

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

        $this->applyDelta($user, -$earned);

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

    private function hasEntry(Booking $booking, string $type): bool
    {
        return LoyaltyPointTransaction::where('booking_id', $booking->id)
            ->where('type', $type)
            ->exists();
    }

    private function applyDelta(User $user, int $delta): void
    {
        $user->loyalty_points = max(0, (int) ($user->loyalty_points ?? 0) + $delta);
        $user->member_tier = User::resolveMemberTier($user->loyalty_points);
        $user->save();
    }
}
