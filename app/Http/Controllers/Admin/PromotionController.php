<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ConcessionProduct;
use App\Models\Movie;
use App\Models\Promotion;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Quản lý mã giảm giá / voucher (dùng bảng promotions có sẵn). */
class PromotionController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'in:active,inactive,expired,personal'],
        ]);

        $promotions = Promotion::query()
            ->with(['movie:id,title', 'product:id,name', 'owner:id,name'])
            ->when($filters['search'] ?? null, function ($query, string $search) {
                $like = '%'.addcslashes($search, '\\%_').'%';
                $query->where(fn ($q) => $q->where('code', 'like', $like)->orWhere('name', 'like', $like));
            })
            ->when(($filters['state'] ?? null) === 'active', fn ($q) => $q->where('is_active', true)->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now())))
            ->when(($filters['state'] ?? null) === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when(($filters['state'] ?? null) === 'expired', fn ($q) => $q->where('ends_at', '<=', now()))
            ->when(($filters['state'] ?? null) === 'personal', fn ($q) => $q->whereNotNull('owner_user_id'))
            ->when(($filters['state'] ?? null) !== 'personal', fn ($q) => $q->whereNull('owner_user_id'))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.promotions.index', compact('promotions', 'filters'));
    }

    public function create()
    {
        return $this->form(new Promotion([
            'discount_type' => Promotion::TYPE_PERCENTAGE,
            'applies_to' => 'all',
            'channel' => Promotion::CHANNEL_ALL,
            'is_active' => true,
            'min_order_amount' => 0,
        ]));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['created_by'] = $request->user()->id;
        $data['usage_count'] = 0;
        $data['source'] = 'admin';
        Promotion::create($data);

        return redirect()->route('admin.promotions.index')->with('success', 'Đã tạo mã giảm giá '.$data['code'].'.');
    }

    public function edit(Promotion $promotion)
    {
        return $this->form($promotion);
    }

    public function update(Request $request, Promotion $promotion)
    {
        $data = $this->validated($request, $promotion);
        if ($promotion->usage_count > 0) {
            // Mã đã có người dùng: không cho đổi mã/kiểu giảm để lịch sử đơn khớp với điều kiện cũ.
            unset($data['code'], $data['discount_type']);
        }
        if (isset($data['usage_limit']) && $data['usage_limit'] < $promotion->usage_count) {
            return back()->withInput()->withErrors(['usage_limit' => 'Giới hạn lượt dùng không được nhỏ hơn số lượt đã dùng ('.$promotion->usage_count.').']);
        }
        $promotion->update($data);

        return redirect()->route('admin.promotions.index')->with('success', 'Đã cập nhật mã '.$promotion->code.'.');
    }

    private function form(Promotion $promotion)
    {
        return view('admin.promotions.form', [
            'promotion' => $promotion,
            'movies' => Movie::where('status', '!=', 'inactive')->orderBy('title')->get(['id', 'title']),
            'products' => ConcessionProduct::orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function validated(Request $request, ?Promotion $promotion = null): array
    {
        $request->merge(['code' => Promotion::normalizeCode($request->input('code'))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'min:4', 'max:30', 'regex:/^[A-Z0-9-]+$/', Rule::unique('promotions', 'code')->ignore($promotion?->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'discount_type' => ['required', Rule::in(array_keys(Promotion::typeOptions()))],
            'discount_value' => ['required', 'numeric', 'min:1', 'max:100000000'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'usage_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'per_user_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'applies_to' => ['required', Rule::in(array_keys(Promotion::appliesToOptions()))],
            'channel' => ['required', Rule::in(array_keys(Promotion::channelOptions()))],
            'movie_id' => ['nullable', 'integer', 'exists:movies,id'],
            'concession_product_id' => ['nullable', 'integer', 'exists:concession_products,id'],
            'min_member_tier' => ['nullable', Rule::in(array_keys(User::memberTierOptions()))],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'code.regex' => 'Mã chỉ gồm chữ in hoa, số và dấu gạch ngang.',
            'ends_at.after' => 'Thời gian kết thúc phải sau thời gian bắt đầu.',
        ]);

        if ($data['discount_type'] === Promotion::TYPE_PERCENTAGE && $data['discount_value'] > 100) {
            throw \Illuminate\Validation\ValidationException::withMessages(['discount_value' => 'Giảm theo % không được vượt quá 100%.']);
        }

        $data['is_active'] = $request->boolean('is_active');
        $data['min_order_amount'] = $data['min_order_amount'] ?? 0;
        $data['min_member_tier'] = ($data['min_member_tier'] ?? null) === 'new' ? null : ($data['min_member_tier'] ?? null);

        return $data;
    }
}
