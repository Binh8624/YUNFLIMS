<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cinema;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CinemaController extends Controller
{
    public function index(Request $request)
    {
        $cinemas = Cinema::withCount('rooms')
            ->when(! $request->user()->canManageCinema(null), fn ($query) => $query->whereKey($request->user()->cinema_id))
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->string('search')->toString());
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('city', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('admin.cinemas.index', compact('cinemas'));
    }

    public function edit(Cinema $cinema)
    {
        abort_unless(request()->user()->canManageCinema((int) $cinema->id), 403);
        return view('admin.cinemas.form', compact('cinema'));
    }

    public function update(Request $request, Cinema $cinema)
    {
        abort_unless($request->user()->canManageCinema((int) $cinema->id), 403);
        $data = $this->validateCinema($request, $cinema);
        if ($cinema->is_active && ! (bool) $data['is_active']) {
            if (empty(trim((string) ($data['inactive_reason'] ?? '')))) {
                throw ValidationException::withMessages([
                    'inactive_reason' => 'Bắt buộc nhập lý do khi ngưng hoạt động rạp.',
                ]);
            }
        }
        if ((bool) $data['is_active']) {
            $data['inactive_reason'] = null;
        }
        $cinema->update($data);

        return redirect()->route('admin.cinemas.index')->with('success', 'Đã cập nhật rạp chiếu.');
    }

    private function validateCinema(Request $request, ?Cinema $cinema = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'address' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
            'is_active' => ['required', 'boolean'],
            'inactive_reason' => ['nullable', 'string', 'max:1000'],
        ]);
    }
}
