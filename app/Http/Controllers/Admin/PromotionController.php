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
        if ($promotion->owner_user_id) {
            // Voucher cá nhân của khách (quà sinh nhật, đổi điểm): không sửa mức giảm, chỉ bật/tắt.
            $promotion->update(['is_active' => $request->boolean('is_active')]);

            return redirect()->route('admin.promotions.index')->with('success', 'Voucher cá nhân của khách chỉ bật hoặc tắt được. Đã lưu trạng thái của mã '.$promotion->code.'.');
        }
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
            'discount_value' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'usage_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'per_user_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'starts_at' => ['nullable', 'date', new \App\Rules\CalendarDate],
            'ends_at' => ['nullable', 'date', new \App\Rules\CalendarDate, 'after:starts_at'],
            'applies_to' => ['required', Rule::in(array_keys(Promotion::appliesToOptions()))],
            'channel' => ['required', Rule::in(array_keys(Promotion::channelOptions()))],
            'movie_id' => ['nullable', 'integer', 'exists:movies,id'],
            'concession_product_id' => ['nullable', 'integer', 'exists:concession_products,id'],
            'min_member_tier' => ['nullable', Rule::in(array_keys(User::memberTierOptions()))],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'code.regex' => 'Mã chỉ gồm chữ in hoa, số và dấu gạch ngang.',
            'ends_at.after' => 'Thời gian kết thúc phải sau thời gian bắt đầu.',
            'discount_value.max' => 'Mức giảm tối đa 1.000.000 đ (hoặc 100%).',
            'max_discount_amount.max' => 'Mức giảm tối đa không quá 1.000.000 đ.',
            'min_order_amount.max' => 'Giá trị đơn tối thiểu không quá 10.000.000 đ.',
        ]);

        $fail = fn (string $field, string $message) => throw \Illuminate\Validation\ValidationException::withMessages([$field => $message]);
        $percent = $data['discount_type'] === Promotion::TYPE_PERCENTAGE;
        $value = (float) $data['discount_value'];
        if ($percent && $value > 100) {
            $fail('discount_value', 'Giảm theo % không được vượt quá 100%.');
        }
        if (! $percent && $value > 1000000) {
            $fail('discount_value', 'Giảm cố định tối đa 1.000.000 đ.');
        }
        // Mã giảm lớn mà không giới hạn lượt thì ai biết mã cũng dùng mãi được.
        if (($percent ? $value >= 50 : $value >= 50000) && empty($data['usage_limit'])) {
            $fail('usage_limit', 'Mã giảm lớn (từ 50% hoặc từ 50.000 đ) bắt buộc phải nhập giới hạn tổng lượt dùng.');
        }
        if (! empty($data['usage_limit']) && ! empty($data['per_user_limit']) && $data['per_user_limit'] > $data['usage_limit']) {
            $fail('per_user_limit', 'Số lượt mỗi khách không được lớn hơn tổng lượt dùng.');
        }
        if (! $percent) {
            $data['max_discount_amount'] = null; // Giảm cố định không cần mức tối đa.
        }
        if ($percent && isset($data['max_discount_amount']) && $data['max_discount_amount'] !== null && (float) $data['max_discount_amount'] < 1000) {
            $fail('max_discount_amount', 'Mức giảm tối đa phải từ 1.000 đ trở lên, hoặc để trống nếu không giới hạn.');
        }
        if ((float) ($data['min_order_amount'] ?? 0) > 10000000) {
            $fail('min_order_amount', 'Đơn tối thiểu không được vượt quá 10.000.000 đ.');
        }
        if ($data['applies_to'] === 'ticket' && ! empty($data['concession_product_id'])) {
            $fail('concession_product_id', 'Mã chỉ giảm tiền vé thì không gắn với món bắp nước. Bỏ chọn món hoặc đổi phạm vi áp dụng.');
        }
        if ($data['applies_to'] === 'concession' && ! empty($data['movie_id'])) {
            $fail('movie_id', 'Mã chỉ giảm đồ ăn thì không gắn với phim. Bỏ chọn phim hoặc đổi phạm vi áp dụng.');
        }
        if (! empty($data['movie_id']) && Movie::whereKey($data['movie_id'])->value('status') === 'inactive') {
            $fail('movie_id', 'Phim này đang ẩn, không tạo mã giảm giá cho phim này được.');
        }
        $endsAt = ! empty($data['ends_at']) ? \Illuminate\Support\Carbon::parse($data['ends_at']) : null;
        if ($endsAt && $endsAt->isPast() && ($promotion === null || ! $promotion->ends_at || ! $promotion->ends_at->equalTo($endsAt))) {
            $fail('ends_at', 'Thời gian kết thúc đã qua. Mã sẽ hết hạn ngay khi tạo.');
        }

        $data['is_active'] = $request->boolean('is_active');
        $data['min_order_amount'] = $data['min_order_amount'] ?? 0;
        $data['min_member_tier'] = ($data['min_member_tier'] ?? null) === 'new' ? null : ($data['min_member_tier'] ?? null);

        return $data;
    }
}
