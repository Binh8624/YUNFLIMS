<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Format;
use App\Models\PricingBasePrice;
use App\Models\PricingHoliday;
use App\Models\PricingRule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class PricingRuleController extends Controller
{
    public function index()
    {
        Gate::authorize('manage-pricing');

        $rules = PricingRule::with('format')
            ->orderByDesc('priority')
            ->orderBy('name')
            ->paginate(15);

        $formats = Format::orderBy('name')->get();

        $holidays = PricingHoliday::orderBy('holiday_date')->get();
        $basePrices = PricingBasePrice::query()->get()->keyBy('seat_type');
        $ticketTypePrices = \App\Models\TicketTypePrice::query()->get()->keyBy('ticket_type');

        return view('admin.pricing.index', compact(
            'rules',
            'formats',
            'holidays',
            'basePrices',
            'ticketTypePrices'
        ));
    }

    public function store(Request $request)
    {
        Gate::authorize('manage-pricing');
        PricingRule::create($this->validateRule($request));

        return back()->with('success', 'Đã tạo quy tắc giá.');
    }

    public function edit(PricingRule $pricingRule)
    {
        Gate::authorize('manage-pricing');

        return view('admin.pricing.edit', [
            'pricingRule' => $pricingRule,
            'formats' => Format::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, PricingRule $pricingRule)
    {
        Gate::authorize('manage-pricing');
        $pricingRule->update($this->validateRule($request));

        return back()->with('success', 'Đã cập nhật quy tắc giá.');
    }

    public function destroy(PricingRule $pricingRule)
    {
        Gate::authorize('manage-pricing');
        $pricingRule->delete();

        return back()->with('success', 'Đã xóa quy tắc giá.');
    }

    public function updateBasePrices(Request $request)
    {
        Gate::authorize('manage-pricing');

        $data = $request->validate([
            'standard' => ['required', 'numeric', 'min:1', 'max:99999999.99'],
            'vip' => ['required', 'numeric', 'min:1', 'max:99999999.99'],
            'couple' => ['required', 'numeric', 'min:1', 'max:99999999.99'],
        ]);

        DB::transaction(function () use ($data) {
            foreach ($data as $seatType => $amount) {
                PricingBasePrice::query()->updateOrCreate(
                    ['seat_type' => $seatType],
                    ['amount' => $amount]
                );
            }
        });

        return back()->with('success', 'Đã cập nhật giá cơ bản cho từng hạng ghế.');
    }

    /** Giá vé theo đối tượng: HSSV/U22 và trẻ em. */
    public function updateTicketTypes(Request $request)
    {
        Gate::authorize('manage-pricing');

        $types = [\App\Services\TicketTypePricing::STUDENT, \App\Services\TicketTypePricing::CHILD];
        $rules = [];
        foreach ($types as $type) {
            $rules["types.$type.is_active"] = ['nullable', 'boolean'];
            $rules["types.$type.adjustment_type"] = ['required', 'in:fixed_price,decrease_fixed,decrease_percent'];
            $rules["types.$type.amount"] = ['required', 'numeric', 'min:0', 'max:99999999'];
            $rules["types.$type.day_type"] = ['required', 'in:any,weekday'];
            $rules["types.$type.seat_types"] = ['required', 'array', 'min:1'];
            $rules["types.$type.seat_types.*"] = ['in:standard,vip,couple'];
        }
        $data = $request->validate($rules, [
            'types.*.seat_types.required' => 'Chọn ít nhất một loại ghế được bán vé ưu đãi.',
            'types.*.amount.required' => 'Vui lòng nhập mức giá hoặc mức giảm.',
        ])['types'];

        foreach ($types as $type) {
            if ($data[$type]['adjustment_type'] === 'decrease_percent' && (float) $data[$type]['amount'] > 100) {
                return back()->withInput()->withErrors(['types' => 'Mức giảm phần trăm phải từ 0 đến 100.']);
            }
        }

        DB::transaction(function () use ($types, $data) {
            foreach ($types as $type) {
                \App\Models\TicketTypePrice::query()->updateOrCreate(['ticket_type' => $type], [
                    'is_active' => (bool) ($data[$type]['is_active'] ?? false),
                    'adjustment_type' => $data[$type]['adjustment_type'],
                    'amount' => $data[$type]['amount'],
                    'day_type' => $data[$type]['day_type'],
                    'seat_types' => array_values(array_unique($data[$type]['seat_types'])),
                ]);
            }
        });

        return back()->with('success', 'Đã lưu giá vé theo đối tượng. Áp dụng cho các đơn đặt từ bây giờ.');
    }

    public function storeHoliday(Request $request)
    {
        Gate::authorize('manage-pricing');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'holiday_date' => [
                'required',
                'date',
                'unique:pricing_holidays,holiday_date',
            ],
        ], [
            'holiday_date.unique' => 'Ngày này đã được thêm.',
        ]);

        PricingHoliday::create($data);

        return back()->with('success', 'Đã thêm ngày lễ.');
    }

    public function destroyHoliday(PricingHoliday $pricingHoliday)
    {
        Gate::authorize('manage-pricing');
        $pricingHoliday->delete();

        return back()->with('success', 'Đã xóa ngày lễ.');
    }

    private function validateRule(Request $request): array
    {
        Gate::authorize('manage-pricing');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'seat_type' => ['nullable', 'in:standard,vip,couple'],
            'format_id' => ['nullable', 'integer', 'exists:formats,id'],
            'day_type' => ['required', 'in:any,weekday,weekend,holiday'],
            'is_special' => ['nullable', 'boolean'],
            'time_start' => [
                'nullable',
                'date_format:H:i',
                'required_with:time_end',
            ],
            'time_end' => [
                'nullable',
                'date_format:H:i',
                'required_with:time_start',
            ],
            'adjustment_type' => [
                'required',
                Rule::in([
                    'increase_fixed',
                    'decrease_fixed',
                    'increase_percent',
                    'decrease_percent',
                    'fixed_price',
                ]),
            ],
            'amount' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'priority' => ['required', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['required', 'boolean'],
        ]);

        if (
            str_ends_with($data['adjustment_type'], '_percent')
            && (float) $data['amount'] > 100
        ) {
            throw ValidationException::withMessages([
                'amount' => 'Tỷ lệ phần trăm phải nằm trong khoảng từ 0 đến 100.',
            ]);
        }

        $data['is_special'] = $request->input('is_special') === null
            ? null
            : $request->boolean('is_special');
        $data['amount_type'] = $data['adjustment_type'] === 'fixed_price'
            ? 'fixed'
            : 'surcharge';

        return $data;
    }
}