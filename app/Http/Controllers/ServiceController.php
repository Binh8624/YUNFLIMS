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
