<?php

namespace App\Services\Staff;

use App\Models\StaffShift;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Mọi khoản tiền mặt thu hoặc chi tại quầy phải nằm trong một ca đang mở của đúng người,
 * đúng rạp, để phiếu giao ca khớp với tiền trong ngăn kéo.
 */
class ShiftGuard
{
    public static function openShift(User $user, int $cinemaId): ?StaffShift
    {
        return StaffShift::query()
            ->where('user_id', $user->id)
            ->where('cinema_id', $cinemaId)
            ->whereNull('closed_at')
            ->latest('opened_at')
            ->first();
    }

    /** @throws ValidationException */
    public static function assertOpen(User $user, int $cinemaId, string $key = 'shift'): StaffShift
    {
        $shift = self::openShift($user, $cinemaId);
        if (! $shift) {
            $hasOtherShift = StaffShift::query()->where('user_id', $user->id)->whereNull('closed_at')->exists();
            throw ValidationException::withMessages([
                $key => $hasOtherShift
                    ? 'Ca bạn đang mở thuộc rạp khác. Hãy đóng ca đó và mở ca tại rạp này trước khi thu hoặc trả tiền mặt.'
                    : 'Bạn chưa mở ca. Vào mục "Giao ca" để mở ca trước khi thu hoặc trả tiền mặt.',
            ]);
        }

        return $shift;
    }
}
