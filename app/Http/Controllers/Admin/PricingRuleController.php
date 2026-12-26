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
            ->whereNull('preset')
            ->orderByDesc('priority')
            ->orderBy('name')
            ->paginate(15);

        $formats = Format::orderBy('name')->get();

        $holidays = PricingHoliday::orderBy('holiday_date')->get();
        $basePrices = PricingBasePrice::query()->get()->keyBy('seat_type');
        $ticketTypePrices = \App\Models\TicketTypePrice::query()->get()->keyBy('ticket_type');

        $surcharges = PricingRule::whereIn('preset', [PricingRule::PRESET_WEEKEND, PricingRule::PRESET_HOLIDAY, PricingRule::PRESET_SPECIAL])
            ->get()
            ->keyBy('preset');
        $upcomingHolidays = $this->upcomingHolidays($holidays);

        return view('admin.pricing.index', compact(
            'rules',
            'surcharges',
            'upcomingHolidays',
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
            'standard' => ['required', 'integer', 'min:'.\App\Support\PriceLimits::BASE_MIN, 'max:'.\App\Support\PriceLimits::BASE_MAX],
            'vip' => ['required', 'integer', 'min:'.\App\Support\PriceLimits::BASE_MIN, 'max:'.\App\Support\PriceLimits::BASE_MAX, 'gte:standard'],
            'couple' => ['required', 'integer', 'min:'.\App\Support\PriceLimits::BASE_MIN, 'max:'.\App\Support\PriceLimits::BASE_MAX, 'gte:standard'],
        ], [
            '*.min' => 'Giá ghế phải từ '.\App\Support\PriceLimits::vnd(\App\Support\PriceLimits::BASE_MIN).' trở lên.',
            '*.max' => 'Giá ghế không được vượt quá '.\App\Support\PriceLimits::vnd(\App\Support\PriceLimits::BASE_MAX).'.',
            '*.integer' => 'Giá ghế phải là số tiền nguyên, không có số lẻ.',
            'vip.gte' => 'Giá ghế VIP không được rẻ hơn ghế thường.',
            'couple.gte' => 'Giá ghế đôi không được rẻ hơn ghế thường.',
        ], [
            'standard' => 'giá ghế thường',
            'vip' => 'giá ghế VIP',
            'couple' => 'giá ghế đôi',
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

    /**
     * Phụ thu cuối tuần (Thứ Bảy, Chủ Nhật) và phụ thu ngày lễ. Lưu thành hai quy tắc giá dựng sẵn;
     * máy tự nhận ra ngày nào là cuối tuần / ngày lễ khi tính giá vé. Ngày lễ rơi vào cuối tuần chỉ
     * tính phụ thu ngày lễ (hai quy tắc không cộng dồn).
     */
    public function updateSurcharges(Request $request)
    {
        Gate::authorize('manage-pricing');

        $data = $request->validate([
            'surcharges.weekend.is_active' => ['nullable', 'boolean'],
            'surcharges.weekend.adjustment_type' => ['required', 'in:increase_fixed,increase_percent'],
            'surcharges.weekend.amount' => ['required', 'numeric', 'min:0', 'max:'.\App\Support\PriceLimits::SURCHARGE_FIXED_MAX],
            'surcharges.holiday.is_active' => ['nullable', 'boolean'],
            'surcharges.holiday.adjustment_type' => ['required', 'in:increase_fixed,increase_percent'],
            'surcharges.holiday.amount' => ['required', 'numeric', 'min:0', 'max:'.\App\Support\PriceLimits::SURCHARGE_FIXED_MAX],
            'surcharges.special.is_active' => ['nullable', 'boolean'],
            'surcharges.special.adjustment_type' => ['required_with:surcharges.special.amount', 'in:increase_fixed,increase_percent'],
            'surcharges.special.amount' => ['required_with:surcharges.special.adjustment_type', 'numeric', 'min:0', 'max:'.\App\Support\PriceLimits::SURCHARGE_FIXED_MAX],
        ], [
            'surcharges.*.amount.required' => 'Vui lòng nhập mức phụ thu.',
            'surcharges.*.amount.max' => 'Mức phụ thu tối đa '.\App\Support\PriceLimits::vnd(\App\Support\PriceLimits::SURCHARGE_FIXED_MAX).' (hoặc 100% nếu tính theo phần trăm).',
        ], [
            'surcharges.weekend.amount' => 'phụ thu cuối tuần',
            'surcharges.holiday.amount' => 'phụ thu ngày lễ',
            'surcharges.special.amount' => 'phụ thu suất chiếu đặc biệt',
        ])['surcharges'];

        foreach (['weekend' => 'cuối tuần', 'holiday' => 'ngày lễ', 'special' => 'suất chiếu đặc biệt'] as $preset => $label) {
            if (isset($data[$preset]['adjustment_type']) && $data[$preset]['adjustment_type'] === 'increase_percent' && (float) $data[$preset]['amount'] > 100) {
                throw ValidationException::withMessages([
                    "surcharges.$preset.amount" => "Phụ thu $label theo phần trăm phải từ 0 đến 100.",
                ]);
            }
        }

        DB::transaction(function () use ($data) {
            foreach ([
                PricingRule::PRESET_WEEKEND => ['name' => 'Phụ thu cuối tuần (Thứ Bảy, Chủ Nhật)', 'day_type' => 'weekend'],
                PricingRule::PRESET_HOLIDAY => ['name' => 'Phụ thu ngày lễ', 'day_type' => 'holiday'],
                // Suất đặc biệt: chỉ tính mức này (ưu tiên cao hơn), không cộng thêm phụ thu cuối tuần hay ngày lễ.
                PricingRule::PRESET_SPECIAL => ['name' => 'Phụ thu suất chiếu đặc biệt', 'day_type' => 'any', 'is_special' => true, 'priority' => 1],
            ] as $preset => $meta) {
                if (! isset($data[$preset]['amount'])) {
                    continue;
                }
                PricingRule::query()->updateOrCreate(['preset' => $preset], [
                    'seat_type' => null,
                    'format_id' => null,
                    'time_start' => null,
                    'time_end' => null,
                    'is_special' => null,
                    'valid_from' => null,
                    'valid_until' => null,
                    'priority' => 0,
                    ...$meta,
                    'amount_type' => 'surcharge',
                    'adjustment_type' => $data[$preset]['adjustment_type'],
                    'amount' => $data[$preset]['amount'],
                    'is_active' => (bool) ($data[$preset]['is_active'] ?? false),
                ]);
            }
        });

        return back()->with('success', 'Đã lưu phụ thu cuối tuần, ngày lễ và suất chiếu đặc biệt. Áp dụng cho vé bán từ bây giờ.');
    }

    /**
     * Ngày lễ trong 60 ngày tới (lịch lễ tự đồng bộ + ngày rạp tự thêm), để admin biết hôm nào sẽ tăng giá.
     *
     * @return \Illuminate\Support\Collection<int, array{date: \Carbon\CarbonImmutable, name: string}>
     */
    private function upcomingHolidays($manualHolidays): \Illuminate\Support\Collection
    {
        $calendar = app(\App\Services\PricingHolidayCalendar::class);
        $today = \Carbon\CarbonImmutable::now(config('app.timezone'))->startOfDay();
        $until = $today->addDays(60);
        $names = $manualHolidays->mapWithKeys(fn ($holiday) => [$holiday->holiday_date->toDateString() => $holiday->name]);

        return collect(array_unique([...$calendar->datesForYear($today->year), ...$calendar->datesForYear($until->year)]))
            ->map(fn (string $date) => \Carbon\CarbonImmutable::parse($date, config('app.timezone')))
            ->filter(fn ($date) => $date->betweenIncluded($today, $until))
            ->sort()
            ->values()
            ->map(fn ($date) => ['date' => $date, 'name' => $names[$date->toDateString()] ?? 'Ngày lễ']);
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
            $amount = (float) $data[$type]['amount'];
            $label = \App\Services\TicketTypePricing::label($type);
            $error = match ($data[$type]['adjustment_type']) {
                'decrease_percent' => $amount > \App\Support\PriceLimits::DECREASE_PERCENT_MAX
                    ? 'Vé '.$label.': giảm tối đa '.\App\Support\PriceLimits::DECREASE_PERCENT_MAX.'%.' : null,
                'fixed_price' => $amount < \App\Support\PriceLimits::SEAT_MIN || $amount > \App\Support\PriceLimits::BASE_MAX
                    ? 'Vé '.$label.': giá phải từ '.\App\Support\PriceLimits::vnd(\App\Support\PriceLimits::SEAT_MIN).' đến '.\App\Support\PriceLimits::vnd(\App\Support\PriceLimits::BASE_MAX).'.' : null,
                'decrease_fixed' => $amount > \App\Support\PriceLimits::ADJUST_FIXED_MAX
                    ? 'Vé '.$label.': giảm tối đa '.\App\Support\PriceLimits::vnd(\App\Support\PriceLimits::ADJUST_FIXED_MAX).'.' : null,
                default => null,
            };
            if ($error) {
                return back()->withInput()->withErrors(['types' => $error]);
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
                new \App\Rules\CalendarDate,
                'after_or_equal:'.now()->subYear()->toDateString(),
                'before_or_equal:'.now()->addYears(5)->toDateString(),
                'unique:pricing_holidays,holiday_date',
            ],
        ], [
            'holiday_date.unique' => 'Ngày này đã được thêm.',
            'holiday_date.after_or_equal' => 'Ngày lễ chỉ nhận trong khoảng từ 1 năm trước đến 5 năm tới.',
            'holiday_date.before_or_equal' => 'Ngày lễ chỉ nhận trong khoảng từ 1 năm trước đến 5 năm tới.',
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
            'amount' => ['required', 'numeric', 'min:0', 'max:'.\App\Support\PriceLimits::BASE_MAX],
            'valid_from' => ['nullable', 'date', new \App\Rules\CalendarDate, 'after_or_equal:'.now()->subYear()->toDateString(), 'before_or_equal:'.now()->addYears(5)->toDateString()],
            'valid_until' => ['nullable', 'date', new \App\Rules\CalendarDate, 'after_or_equal:valid_from', 'after_or_equal:today', 'before_or_equal:'.now()->addYears(5)->toDateString()],
            'priority' => ['required', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['required', 'boolean'],
        ], [
            'valid_from.after_or_equal' => 'Ngày bắt đầu hiệu lực không được sớm hơn một năm trước.',
            'valid_from.before_or_equal' => 'Ngày bắt đầu hiệu lực không được xa hơn 5 năm tới.',
            'valid_until.after_or_equal' => 'Ngày hết hiệu lực phải từ hôm nay trở đi và không trước ngày bắt đầu.',
            'valid_until.before_or_equal' => 'Ngày hết hiệu lực không được xa hơn 5 năm tới.',
            'amount.max' => 'Mức điều chỉnh quá lớn.',
        ]);

        $amount = (float) $data['amount'];
        $amountError = match ($data['adjustment_type']) {
            'increase_percent' => $amount > \App\Support\PriceLimits::INCREASE_PERCENT_MAX ? 'Tăng theo phần trăm tối đa '.\App\Support\PriceLimits::INCREASE_PERCENT_MAX.'%.' : null,
            'decrease_percent' => $amount > \App\Support\PriceLimits::DECREASE_PERCENT_MAX ? 'Giảm theo phần trăm tối đa '.\App\Support\PriceLimits::DECREASE_PERCENT_MAX.'% (không có vé 0 đ).' : null,
            'increase_fixed', 'decrease_fixed' => $amount > \App\Support\PriceLimits::ADJUST_FIXED_MAX ? 'Mức cộng hoặc trừ tối đa '.\App\Support\PriceLimits::vnd(\App\Support\PriceLimits::ADJUST_FIXED_MAX).'.' : null,
            'fixed_price' => $amount < \App\Support\PriceLimits::SEAT_MIN || $amount > \App\Support\PriceLimits::BASE_MAX
                ? 'Giá đồng giá phải từ '.\App\Support\PriceLimits::vnd(\App\Support\PriceLimits::SEAT_MIN).' đến '.\App\Support\PriceLimits::vnd(\App\Support\PriceLimits::BASE_MAX).'.' : null,
            default => null,
        };
        if ($amountError) {
            throw ValidationException::withMessages(['amount' => $amountError]);
        }
        if (($data['time_start'] ?? null) !== null && $data['time_start'] === ($data['time_end'] ?? null)) {
            throw ValidationException::withMessages(['time_end' => 'Giờ kết thúc phải khác giờ bắt đầu.']);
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