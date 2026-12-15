<?php

namespace App\Http\Controllers;

use App\Models\LoyaltyPointTransaction;
use App\Models\Promotion;
use App\Services\LoyaltyService;
use Illuminate\Http\Request;

/** Trang thành viên: hạng, điểm, lịch sử điểm, đổi điểm và voucher của tôi. */
class MembershipController extends Controller
{
    public function index(Request $request, LoyaltyService $loyalty)
    {
        $user = $request->user();
        // Tặng nếu đang là tháng sinh nhật; sau đó vẫn nhắc mã quà năm nay khi chưa dùng và còn hạn.
        $loyalty->grantBirthdayVoucher($user);
        $birthdayVoucher = Promotion::where('owner_user_id', $user->id)
            ->where('source', 'birthday')
            ->where('is_active', true)
            ->whereColumn('usage_count', '<', 'usage_limit')
            ->where('ends_at', '>', now())
            ->latest('id')
            ->first();

        return view('membership.index', [
            'user' => $user,
            'birthdayVoucher' => $birthdayVoucher,
            'progress' => $loyalty->tierProgress($user),
            'tiers' => config('loyalty.tiers'),
            'rewards' => config('loyalty.rewards'),
            'transactions' => LoyaltyPointTransaction::where('user_id', $user->id)
                ->with(['booking:id,booking_code', 'promotion:id,code'])
                ->latest('id')
                ->paginate(10)
                ->withQueryString(),
            'vouchers' => Promotion::where('owner_user_id', $user->id)->latest('id')->limit(20)->get(),
            'memberOffers' => Promotion::query()
                ->whereNull('owner_user_id')
                ->whereNotNull('min_member_tier')
                ->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                ->latest('id')
                ->limit(6)
                ->get(),
        ]);
    }

    public function redeem(Request $request, LoyaltyService $loyalty)
    {
        $data = $request->validate(['reward' => ['required', 'string', 'max:50']]);
        $voucher = $loyalty->redeem($request->user(), $data['reward']);

        return redirect()->route('membership.index')
            ->with('success', 'Đổi điểm thành công. Mã voucher của bạn: '.$voucher->code.' (hạn đến '.$voucher->ends_at->format('d/m/Y').').');
    }
}
