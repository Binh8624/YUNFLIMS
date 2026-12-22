<?php

namespace App\Http\Controllers;

use App\Models\Cinema;
use App\Models\Format;

class ServiceController extends Controller
{
    public function index()
    {
        $formats = Format::where('is_active', true)
            ->withCount('rooms')
            ->orderBy('name')
            ->get();
        $cinemas = Cinema::where('is_active', true)
            ->withCount('rooms')
            ->orderBy('name')
            ->get();

        return view('services.index', compact('formats', 'cinemas'));
    }

    /** Trang "Ưu đãi": các mã giảm giá chung đang chạy (không gồm voucher cá nhân đổi điểm / quà sinh nhật). */
    public function vouchers()
    {
        $promotions = \App\Models\Promotion::query()
            ->with(['movie:id,title', 'product:id,name'])
            ->where('is_active', true)
            ->whereNull('owner_user_id')
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->where(fn ($query) => $query->whereNull('usage_limit')->orWhereColumn('usage_count', '<', 'usage_limit'))
            ->orderByRaw('ends_at IS NULL, ends_at')
            ->get();
        $tiers = collect(config('loyalty.tiers', []))->map(fn ($tier) => $tier['label'] ?? '')->all();

        return view('services.vouchers', compact('promotions', 'tiers'));
    }

    public function contact()
    {
        return view('pages.contact', [
            'cinemas' => Cinema::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function giftCards()
    {
        return view('services.gift-cards');
    }
}
