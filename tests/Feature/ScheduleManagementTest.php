<?php

namespace Tests\Feature;

use App\Models\Cinema;
use App\Models\Format;
use App\Models\Movie;
use App\Models\Room;
use App\Models\Showtime;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class ScheduleManagementTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_can_filter_showtimes_by_movie_date_cinema_and_room(): void
    {
        $admin = $this->admin();
        $format = Format::where('slug', '2d')->firstOrFail();
        $cinema = $this->cinema();
        $room = $this->room($cinema, $format);
        $movie = $this->movie($format);
        $showtime = $this->showtime($movie, $room, Carbon::tomorrow()->setTime(18, 30));

        $otherRoom = $this->room($this->cinema(), $format);
        $otherMovie = $this->movie($format);
        $this->showtime($otherMovie, $otherRoom, Carbon::tomorrow()->setTime(20, 0));

        $this->actingAs($admin)
            ->get(route('admin.showtimes.index', [
                'movie_id' => $movie->id,
                'date' => $showtime->starts_at->toDateString(),
                'cinema_id' => $cinema->id,
                'room_id' => $room->id,
            ]))
            ->assertOk()
            ->assertViewHas('showtimes', fn ($showtimes) => $showtimes->total() === 1
                && $showtimes->getCollection()->first()->is($showtime));
    }

    public function test_auto_allocation_assigns_one_compatible_free_room_per_requested_slot(): void
    {
        $admin = $this->admin();
        Room::where('is_active', true)->update(['is_active' => false]);

        $twoD = Format::where('slug', '2d')->firstOrFail();
        $threeD = Format::where('slug', '3d')->firstOrFail();
        $cinema = $this->cinema();
        $occupiedRoom = $this->room($cinema, $twoD);
        $firstFreeRoom = $this->room($cinema, $twoD);
        $secondFreeRoom = $this->room($cinema, $twoD);
        $this->room($cinema, $threeD);
        $movie = $this->movie($twoD);
        $startDate = Carbon::tomorrow()->toDateString();
        $this->showtime($movie, $occupiedRoom, Carbon::parse($startDate.' 09:00'));

        $data = [
            'movie_id' => $movie->id,
            'format_id' => $twoD->id,
            'auto_allocate' => 1,
            'starts_on' => $startDate,
            'ends_on' => $startDate,
            'times' => ['09:00', '10:00'],
            'price' => 80000,
            'vip_price' => 100000,
            'couple_price' => 160000,
        ];

        $this->actingAs($admin)
            ->followingRedirects()
            ->post(route('admin.showtimes.auto.preview'), $data)
            ->assertOk()
            ->assertViewHas('preview', fn (array $plan) => $plan['count'] === 2
                && $plan['skipped'] === []
                && $plan['accepted'][0]['room_id'] === $firstFreeRoom->id
                && $plan['accepted'][1]['room_id'] === $secondFreeRoom->id)
            ->assertSee('Tự động chọn một phòng tương thích');

        $this->actingAs($admin)
            ->post(route('admin.showtimes.auto.store'), $data)
            ->assertRedirect(route('admin.showtimes.index'))
            ->assertSessionHas('success');

        $created = Showtime::where('movie_id', $movie->id)
            ->whereDate('starts_at', $startDate)
            ->where('id', '!=', Showtime::where('room_id', $occupiedRoom->id)->value('id'))
            ->orderBy('starts_at')
            ->get();

        $this->assertCount(2, $created);
        $this->assertSame(
            [$firstFreeRoom->id, $secondFreeRoom->id],
            $created->pluck('room_id')->all()
        );
    }

    public function test_showtime_list_hides_old_showtimes_by_default_and_puts_upcoming_first(): void
    {
        $admin = $this->admin();
        $format = Format::where('slug', '2d')->firstOrFail();
        $room = $this->room($this->cinema(), $format);
        $movie = $this->movie($format);
        $old = $this->showtime($movie, $room, Carbon::now()->subMonth()->setTime(9, 0));
        $finished = $this->showtime($movie, $room, Carbon::now()->subDays(2)->setTime(9, 0));
        $soon = $this->showtime($movie, $room, Carbon::now()->addDay()->setTime(9, 0));
        $later = $this->showtime($movie, $room, Carbon::now()->addDays(3)->setTime(9, 0));

        $this->actingAs($admin)
            ->get(route('admin.showtimes.index', ['room_id' => $room->id]))
            ->assertOk()
            ->assertSee('Đã chiếu xong')
            ->assertViewHas('showtimes', fn ($showtimes) => $showtimes->getCollection()->pluck('id')->all() === [$soon->id, $later->id, $finished->id]);

        $this->actingAs($admin)
            ->get(route('admin.showtimes.index', ['room_id' => $room->id, 'period' => 'all']))
            ->assertViewHas('showtimes', fn ($showtimes) => $showtimes->getCollection()->contains('id', $old->id));

        $this->actingAs($admin)
            ->delete(route('admin.showtimes.destroy', $finished))
            ->assertSessionHasErrors('showtime');
        $this->assertSame('scheduled', $finished->fresh()->status);
    }

    public function test_slot_list_warns_when_weekend_surcharge_is_off_and_hides_technical_source(): void
    {
        $admin = $this->admin();
        $format = Format::where('slug', '2d')->firstOrFail();
        $room = $this->room($this->cinema(), $format);
        $movie = $this->movie($format);
        $room->formats()->attach($format);
        $movie->formats()->attach($format);
        $saturday = Carbon::now()->next(Carbon::SATURDAY)->toDateString();
        \App\Models\PricingRule::where('preset', 'weekend')->delete();

        $this->actingAs($admin)
            ->getJson(route('admin.showtimes.available-slots', [
                'movie_id' => $movie->id, 'room_id' => $room->id, 'format_id' => $format->id, 'date' => $saturday,
            ]))
            ->assertOk()
            ->assertJsonPath('day.type', 'weekend')
            ->assertJsonPath('day.surcharge_off', true)
            ->assertJsonMissingPath('day.source');
    }

    public function test_auto_schedule_ignores_typed_prices_and_uses_the_price_table(): void
    {
        $admin = $this->admin();
        Room::where('is_active', true)->update(['is_active' => false]);
        $format = Format::where('slug', '2d')->firstOrFail();
        $room = $this->room($this->cinema(), $format);
        $movie = $this->movie($format);
        $startDate = Carbon::tomorrow()->toDateString();
        $base = app(\App\Services\TicketPriceCalculator::class)->basePrices();
        $data = [
            'movie_id' => $movie->id,
            'format_id' => $format->id,
            'starts_on' => $startDate,
            'ends_on' => $startDate,
            'times' => ['09:00'],
            'room_ids' => [$room->id],
            'price' => 1000000000,
            'vip_price' => 1000000000,
            'couple_price' => 1000000000,
        ];

        $this->actingAs($admin)
            ->followingRedirects()
            ->post(route('admin.showtimes.auto.preview'), $data)
            ->assertOk()
            ->assertDontSee('name="price"', false)
            ->assertViewHas('preview', fn (array $plan) => $plan['accepted'][0]['prices']['standard'] > 0
                && $plan['accepted'][0]['prices']['standard'] < 1000000000
                && in_array($plan['accepted'][0]['day_label'], ['Ngày thường', 'Cuối tuần', 'Ngày lễ'], true));

        $this->actingAs($admin)->post(route('admin.showtimes.auto.store'), $data)->assertSessionHasNoErrors();

        $showtime = Showtime::where('room_id', $room->id)->firstOrFail();
        $this->assertEquals($base['price'], (float) $showtime->price);
        $this->assertEquals($base['vip_price'], (float) $showtime->vip_price);
        $this->assertEquals($base['couple_price'], (float) $showtime->couple_price);
    }

    public function test_auto_allocation_can_be_limited_to_ticked_rooms(): void
    {
        $admin = $this->admin();
        Room::where('is_active', true)->update(['is_active' => false]);
        $format = Format::where('slug', '2d')->firstOrFail();
        $cinema = $this->cinema();
        $roomOne = $this->room($cinema, $format);
        $roomTwo = $this->room($cinema, $format);
        $roomThree = $this->room($cinema, $format);
        $movie = $this->movie($format);
        $startDate = Carbon::tomorrow()->toDateString();
        // P1 đã bận lúc 09:00 nên suất phải sang P3 (P2 không được tích).
        $this->showtime($movie, $roomOne, Carbon::parse($startDate.' 09:00'));

        $this->actingAs($admin)
            ->post(route('admin.showtimes.auto.store'), [
                'movie_id' => $movie->id,
                'format_id' => $format->id,
                'auto_allocate' => 1,
                'room_ids' => [$roomOne->id, $roomThree->id],
                'starts_on' => $startDate,
                'ends_on' => $startDate,
                'times' => ['09:00', '14:00'],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(0, Showtime::where('room_id', $roomTwo->id)->count());
        $this->assertSame(1, Showtime::where('room_id', $roomThree->id)->count());
        $this->assertSame(2, Showtime::where('room_id', $roomOne->id)->count());
    }

    public function test_manual_bulk_schedule_still_creates_each_time_in_every_selected_room(): void
    {
        $admin = $this->admin();
        Room::where('is_active', true)->update(['is_active' => false]);

        $format = Format::where('slug', '2d')->firstOrFail();
        $cinema = $this->cinema();
        $firstRoom = $this->room($cinema, $format);
        $secondRoom = $this->room($cinema, $format);
        $movie = $this->movie($format);
        $startDate = Carbon::tomorrow()->toDateString();
        $data = [
            'movie_id' => $movie->id,
            'format_id' => $format->id,
            'room_ids' => [$firstRoom->id, $secondRoom->id],
            'starts_on' => $startDate,
            'ends_on' => $startDate,
            'times' => ['18:00'],
            'price' => 80000,
            'vip_price' => 100000,
            'couple_price' => 160000,
        ];

        $this->actingAs($admin)
            ->post(route('admin.showtimes.auto.store'), $data)
            ->assertRedirect(route('admin.showtimes.index'));

        $this->assertSame(
            [$firstRoom->id, $secondRoom->id],
            Showtime::where('movie_id', $movie->id)
                ->whereDate('starts_at', $startDate)
                ->orderBy('room_id')
                ->pluck('room_id')
                ->all()
        );
    }

    public function test_daily_schedule_uses_movie_duration_rest_interval_and_configured_closing_time(): void
    {
        $admin = $this->admin();
        $format = Format::where('slug', '2d')->firstOrFail();
        $cinema = $this->cinema();
        $room90 = $this->room($cinema, $format);
        $room120 = $this->room($cinema, $format);
        $movie90 = $this->movie($format);
        $movie120 = $this->movie($format);
        $movie120->update(['duration' => 120]);
        $date = Carbon::tomorrow()->toDateString();

        $this->actingAs($admin)
            ->post(route('admin.showtimes.auto.store'), $this->dailyScheduleData($movie90, $format, $room90, $date, '08:00', 30))
            ->assertRedirect(route('admin.showtimes.auto'))
            ->assertSessionHas('schedule_result', fn (array $result) => $result['count'] === 7
                && count($result['skipped']) === 1);

        $this->actingAs($admin)
            ->post(route('admin.showtimes.auto.store'), $this->dailyScheduleData($movie120, $format, $room120, $date, '08:00', 30))
            ->assertRedirect(route('admin.showtimes.auto'))
            ->assertSessionHas('schedule_result', fn (array $result) => $result['count'] === 6
                && count($result['skipped']) === 0);

        $starts90 = Showtime::where('room_id', $room90->id)->orderBy('starts_at')->pluck('starts_at')->map(
            fn ($start) => Carbon::parse($start)->format('H:i')
        )->all();
        $starts120 = Showtime::where('room_id', $room120->id)->orderBy('starts_at')->pluck('starts_at')->map(
            fn ($start) => Carbon::parse($start)->format('H:i')
        )->all();
        $latestEnd120 = Carbon::parse(Showtime::where('room_id', $room120->id)->max('ends_at'))->format('H:i');

        $this->assertSame(['08:00', '10:00', '12:00', '14:00', '16:00', '18:00', '20:00'], $starts90);
        $this->assertSame(['08:00', '10:30', '13:00', '15:30', '18:00', '20:30'], $starts120);
        $this->assertLessThanOrEqual(config('cinema.closing_time'), $latestEnd120);
    }

    public function test_daily_schedule_skips_existing_conflicts_and_reports_a_too_late_start(): void
    {
        $admin = $this->admin();
        $format = Format::where('slug', '2d')->firstOrFail();
        $room = $this->room($this->cinema(), $format);
        $movie = $this->movie($format);
        $date = Carbon::tomorrow()->toDateString();
        $this->showtime($movie, $room, Carbon::parse($date.' 10:30'));

        $conflictData = $this->dailyScheduleData($movie, $format, $room, $date, '08:00', 30);
        $this->actingAs($admin)
            ->followingRedirects()
            ->post(route('admin.showtimes.auto.preview'), $conflictData)
            ->assertOk()
            ->assertViewHas('preview', fn (array $plan) => $plan['count'] === 5
                && collect($plan['skipped'])->contains(fn (array $slot) => str_contains($slot['skip_reason'], 'Trùng lịch')));

        $lateData = $this->dailyScheduleData($movie, $format, $room, $date, '22:00', 30);
        $this->actingAs($admin)
            ->followingRedirects()
            ->post(route('admin.showtimes.auto.preview'), $lateData)
            ->assertOk()
            ->assertViewHas('preview', fn (array $plan) => $plan['count'] === 0
                && str_contains($plan['skipped'][0]['skip_reason'], 'vượt quá giờ đóng cửa'));
    }

    public function test_daily_schedule_uses_a_custom_rest_interval(): void
    {
        $admin = $this->admin();
        $format = Format::where('slug', '2d')->firstOrFail();
        $room = $this->room($this->cinema(), $format);
        $movie = $this->movie($format);
        $date = Carbon::tomorrow()->toDateString();

        $this->actingAs($admin)
            ->post(route('admin.showtimes.auto.store'), $this->dailyScheduleData($movie, $format, $room, $date, '08:00', 45))
            ->assertRedirect(route('admin.showtimes.auto'))
            ->assertSessionHas('schedule_result', fn (array $result) => $result['count'] === 7);

        $starts = Showtime::where('room_id', $room->id)
            ->orderBy('starts_at')
            ->pluck('starts_at')
            ->map(fn ($start) => Carbon::parse($start)->format('H:i'))
            ->all();

        $this->assertSame(['08:00', '10:15', '12:30', '14:45', '17:00', '19:15', '21:30'], $starts);
    }

    private function dailyScheduleData(
        Movie $movie,
        Format $format,
        Room $room,
        string $date,
        string $startTime,
        int $breakMinutes
    ): array {
        return [
            'movie_id' => $movie->id,
            'format_id' => $format->id,
            'daily_fill' => 1,
            'room_ids' => [$room->id],
            'starts_on' => $date,
            'daily_start_time' => $startTime,
            'break_minutes' => $breakMinutes,
            'price' => 80000,
            'vip_price' => 100000,
            'couple_price' => 160000,
        ];
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $admin->forceFill(['is_active' => true])->save();

        return $admin;
    }

    private function cinema(): Cinema
    {
        return Cinema::create([
            'name' => 'Schedule test cinema '.Str::random(8),
            'address' => 'Test address',
            'city' => 'Hà Nội',
            'is_active' => true,
        ]);
    }

    private function room(Cinema $cinema, Format $format): Room
    {
        return Room::create([
            'cinema_id' => $cinema->id,
            'room_code' => 'T'.Str::upper(Str::random(10)),
            'name' => 'Schedule test room '.Str::random(5),
            'format_id' => $format->id,
            'total_seats' => 60,
            'is_active' => true,
        ]);
    }

    private function movie(Format $format): Movie
    {
        return Movie::create([
            'title' => 'Schedule test movie '.Str::random(8),
            'genre' => 'Drama',
            'duration' => 90,
            'status' => 'now_showing',
            'age_rating' => 'P',
            'format_id' => $format->id,
        ]);
    }

    private function showtime(Movie $movie, Room $room, Carbon $startsAt): Showtime
    {
        return Showtime::create([
            'movie_id' => $movie->id,
            'room_id' => $room->id,
            'format_id' => $movie->format_id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addMinutes($movie->duration),
            'price' => 80000,
            'status' => 'scheduled',
        ]);
    }
}
