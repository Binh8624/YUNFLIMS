<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Cinema;
use App\Models\Format;
use App\Models\Movie;
use App\Models\PricingHoliday;
use App\Models\PricingRule;
use App\Models\Room;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\User;
use App\Services\PricingHolidayCalendar;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class TicketPricingRulesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_holiday_calendar_combines_public_api_dates_and_manual_vietnamese_holidays(): void
    {
        Cache::forget('pricing-holidays:api:2026');
        Http::fake([
            'date.nager.at/api/v3/PublicHolidays/2026/VN' => Http::response([
                [
                    'date' => '2026-04-30',
                    'countryCode' => 'VN',
                    'localName' => 'Ngày Giải phóng miền Nam',
                ],
            ]),
        ]);
        PricingHoliday::create([
            'holiday_date' => '2026-02-17',
            'name' => 'Tết Nguyên Đán',
        ]);

        $calendar = app(PricingHolidayCalendar::class);
        $this->assertTrue($calendar->refreshYear(2026));

        $this->assertTrue($calendar->isHoliday('2026-04-30'));
        $this->assertTrue($calendar->isHoliday('2026-02-17'));
        $this->assertFalse($calendar->isHoliday('2026-02-18'));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/2026/VN'));
    }

    public function test_holiday_calendar_falls_back_to_manual_dates_when_api_fails(): void
    {
        Cache::forget('pricing-holidays:api:2026');
        Http::fake([
            'date.nager.at/api/v3/PublicHolidays/2026/VN' => Http::response([], 503),
        ]);
        PricingHoliday::create([
            'holiday_date' => '2026-02-17',
            'name' => 'Tết Nguyên Đán',
        ]);

        $calendar = app(PricingHolidayCalendar::class);

        $this->assertFalse($calendar->refreshYear(2026));
        $this->assertTrue($calendar->isHoliday('2026-02-17'));
        $this->assertFalse($calendar->isHoliday('2026-04-30'));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/2026/VN'));
    }

    public function test_booking_keeps_the_effective_special_price_snapshot_and_ignores_expired_rules(): void
    {
        $format = Format::where('slug', '2d')->firstOrFail();
        $cinema = Cinema::create([
            'name' => 'Pricing test cinema '.Str::random(8),
            'address' => 'Test address',
            'city' => 'Hà Nội',
            'is_active' => true,
        ]);
        $room = Room::create([
            'cinema_id' => $cinema->id,
            'room_code' => 'T'.Str::upper(Str::random(10)),
            'name' => 'Pricing test room',
            'format_id' => $format->id,
            'total_seats' => 4,
            'is_active' => true,
        ]);
        $room->formats()->sync([$format->id]);

        $movie = Movie::create([
            'title' => 'Pricing test movie '.Str::random(8),
            'genre' => 'Drama',
            'duration' => 90,
            'status' => 'now_showing',
            'age_rating' => 'P',
            'format_id' => $format->id,
        ]);
        $movie->formats()->sync([$format->id]);

        $startsAt = Carbon::tomorrow()->setTime(18, 0);
        $showtime = Showtime::create([
            'movie_id' => $movie->id,
            'room_id' => $room->id,
            'format_id' => $format->id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addMinutes($movie->duration),
            'price' => 80000,
            'vip_price' => 100000,
            'couple_price' => 160000,
            'is_special' => true,
            'status' => 'scheduled',
        ]);

        PricingRule::create([
            'name' => 'Special increase percentage',
            'seat_type' => 'standard',
            'format_id' => $format->id,
            'day_type' => 'any',
            'amount_type' => 'surcharge',
            'adjustment_type' => 'increase_percent',
            'amount' => 10,
            'priority' => 10,
            'is_special' => true,
            'is_active' => true,
            'valid_from' => Carbon::today()->toDateString(),
            'valid_until' => Carbon::tomorrow()->addDay()->toDateString(),
        ]);
        PricingRule::create([
            'name' => 'Expired fixed price',
            'seat_type' => 'standard',
            'day_type' => 'any',
            'amount_type' => 'fixed',
            'adjustment_type' => 'fixed_price',
            'amount' => 1,
            'priority' => 65535,
            'is_active' => true,
            'valid_until' => Carbon::yesterday()->toDateString(),
        ]);

        $seats = collect(range(1, 4))->map(fn (int $number) => Seat::create([
            'room_id' => $room->id,
            'seat_code' => 'A'.$number,
            'row_number' => 1,
            'seat_number' => $number,
            'seat_type' => 'standard',
            'is_active' => true,
        ]));
        $customer = User::factory()->create();
        $customer->forceFill(['is_active' => true])->save();

        $response = $this->actingAs($customer)
            ->post(route('bookings.store', $showtime), ['seats' => [$seats->first()->id]]);

        $booking = Booking::where('user_id', $customer->id)
            ->where('showtime_id', $showtime->id)
            ->firstOrFail();
        $response->assertRedirect(route('bookings.concessions', $booking));
        $bookingSeat = BookingSeat::where('booking_id', $booking->id)->firstOrFail();
        $this->assertSame('88000.00', $bookingSeat->price);
        $this->assertSame('88000.00', $booking->total_amount);
    }
}
