<?php

namespace Tests\Feature;

use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\EmailLog;
use App\Models\TicketTypePrice;
use App\Models\User;
use App\Services\Mail\ConfirmationMailer;
use App\Services\Staff\ShiftSummary;
use App\Services\Ticket\DiscountProofs;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

/**
 * Vé ưu đãi cần ảnh giấy tờ, quầy kiểm tra khi in vé giấy, và email vé tự gửi không cần chương trình chạy nền.
 */
class DiscountProofAndTicketIssueTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(DiscountProofs::DISK);
        foreach (['student' => 55000, 'child' => 50000] as $type => $amount) {
            TicketTypePrice::query()->updateOrCreate(['ticket_type' => $type], [
                'is_active' => true, 'adjustment_type' => 'fixed_price', 'amount' => $amount, 'day_type' => 'any', 'seat_types' => ['standard', 'vip'],
            ]);
        }
    }

    private function weekdayBooking(): Booking
    {
        $booking = $this->makeBooking();
        $day = Carbon::now()->addDays(2)->startOfDay();
        while ($day->isWeekend()) {
            $day->addDay();
        }
        $booking->showtime->update(['starts_at' => $day->copy()->setTime(19, 0), 'ends_at' => $day->copy()->setTime(20, 30)]);

        return $booking->fresh();
    }

    private function seatIds(Booking $booking): array
    {
        return $booking->bookingSeats()->orderBy('seat_id')->pluck('seat_id')->all();
    }

    private function staff(Booking $booking, string $role = User::ROLE_TICKET_SELLER): User
    {
        $staff = User::factory()->create(['role' => $role]);
        $staff->forceFill(['is_active' => true])->save();
        $staff->cinemas()->sync([$booking->showtime->room->cinema_id]);

        return $staff;
    }

    public function test_student_ticket_needs_a_photo_before_payment_but_child_ticket_does_not(): void
    {
        $booking = $this->weekdayBooking();
        [$first, $second] = $this->seatIds($booking);

        $this->actingAs($booking->user)->post(route('bookings.ticket-types', $booking), [
            'ticket_types' => [$first => 'student', $second => 'child'],
        ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($message) => str_contains($message, 'Còn thiếu ảnh giấy tờ cho ghế A1'));
        $this->assertSame(['A1'], $booking->fresh()->seatsMissingProof());

        $this->actingAs($booking->user)->get(route('bookings.payment', $booking))
            ->assertOk()
            ->assertSee('Vé trẻ em dưới 13 tuổi:')
            ->assertSee('kiểm tra tại quầy khi in vé')
            ->assertSee('chưa có ảnh giấy tờ');
        $this->actingAs($booking->user)->post(route('bookings.payment.process', $booking), ['gateway' => 'vietqr'])
            ->assertRedirect(route('bookings.payment', $booking))
            ->assertSessionHasErrors('payment');

        // Tải ảnh mà chưa đồng ý cho rạp xem ảnh: bị từ chối.
        $this->actingAs($booking->user)->post(route('bookings.ticket-types', $booking), [
            'ticket_types' => [$first => 'student', $second => 'child'],
            'proofs' => [$first => UploadedFile::fake()->image('the-sv.jpg', 2400, 1500)],
        ])->assertSessionHasErrors('proof_consent');

        $this->actingAs($booking->user)->post(route('bookings.ticket-types', $booking), [
            'ticket_types' => [$first => 'student', $second => 'child'],
            'proofs' => [$first => UploadedFile::fake()->image('the-sv.jpg', 2400, 1500)],
            'proof_consent' => '1',
            'save_to_account' => '1',
        ])->assertSessionHasNoErrors();

        $seat = $booking->bookingSeats()->where('seat_id', $first)->firstOrFail();
        $this->assertNotNull($seat->proof_path);
        Storage::disk(DiscountProofs::DISK)->assertExists($seat->proof_path);
        $this->assertLessThanOrEqual(1600, getimagesizefromstring(Storage::disk(DiscountProofs::DISK)->get($seat->proof_path))[0]);
        $this->assertSame([], $booking->fresh()->seatsMissingProof());
        $this->assertNull($booking->bookingSeats()->where('seat_id', $second)->value('proof_path'));
        $this->assertNotNull($booking->user->fresh()->discount_proof_path);

        // Chỉ chủ đơn xem được ảnh.
        $this->actingAs($booking->user)->get(route('bookings.proof', [$booking, $seat]))->assertOk();
        $other = $this->makeBooking();
        $this->actingAs($other->user)->get(route('bookings.proof', [$booking, $seat]))->assertNotFound();

        // Đổi lại vé người lớn thì ảnh bị xóa.
        $path = $seat->proof_path;
        $this->actingAs($booking->user)->post(route('bookings.ticket-types', $booking), [
            'ticket_types' => [$first => 'adult', $second => 'adult'],
        ])->assertSessionHasNoErrors();
        Storage::disk(DiscountProofs::DISK)->assertMissing($path);
        $this->assertNull($seat->fresh()->proof_path);

        // Lần sau dùng lại ảnh đã lưu trong tài khoản.
        $this->actingAs($booking->user)->post(route('bookings.ticket-types', $booking), [
            'ticket_types' => [$first => 'student', $second => 'adult'],
            'use_saved_proof' => $first,
            'proof_consent' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertNotNull($seat->fresh()->proof_path);
        $this->assertNotSame($booking->user->fresh()->discount_proof_path, $seat->fresh()->proof_path);
    }

    public function test_customer_saves_and_deletes_card_photo_in_account(): void
    {
        $user = $this->makeBooking()->user;

        $this->actingAs($user)->get(route('profile'))->assertOk()->assertSee('Ảnh thẻ học sinh, sinh viên');
        $this->actingAs($user)->post(route('profile.discount-proof.store'), ['proof' => UploadedFile::fake()->image('cccd.png', 800, 600)])
            ->assertSessionHasErrors('proof_consent');
        $this->actingAs($user)->post(route('profile.discount-proof.store'), ['proof' => UploadedFile::fake()->image('cccd.png', 800, 600), 'proof_consent' => '1'])
            ->assertSessionHasNoErrors();
        $path = $user->fresh()->discount_proof_path;
        Storage::disk(DiscountProofs::DISK)->assertExists($path);
        $this->actingAs($user)->get(route('profile.discount-proof'))->assertOk();

        $this->actingAs($user)->delete(route('profile.discount-proof.destroy'))->assertRedirect(route('profile'));
        Storage::disk(DiscountProofs::DISK)->assertMissing($path);
        $this->assertNull($user->fresh()->discount_proof_path);
    }

    public function test_counter_checks_proof_collects_difference_and_prints_one_ticket_per_seat(): void
    {
        $booking = $this->weekdayBooking();
        [$first, $second] = $this->seatIds($booking);
        $this->actingAs($booking->user)->post(route('bookings.ticket-types', $booking), [
            'ticket_types' => [$first => 'student', $second => 'child'],
            'proofs' => [$first => UploadedFile::fake()->image('the-sv.jpg', 800, 600)],
            'proof_consent' => '1',
        ])->assertSessionHasNoErrors();
        $booking->update(['status' => 'confirmed', 'payment_status' => 'paid', 'paid_at' => now()]);
        $student = $booking->bookingSeats()->where('seat_id', $first)->firstOrFail();
        $child = $booking->bookingSeats()->where('seat_id', $second)->firstOrFail();
        $seller = $this->staff($booking);

        $this->actingAs($seller)->get(route('staff.bookings.issue', $booking))
            ->assertOk()
            ->assertSee(route('staff.bookings.proof', [$booking, $student]), false)
            ->assertSee('Vé trẻ em: nhìn trẻ có dưới 13 tuổi')
            ->assertSee('thu thêm 25.000 đ');
        $this->actingAs($seller)->get(route('staff.bookings.proof', [$booking, $student]))->assertOk();

        // Nhân viên rạp khác không xem được.
        $outsider = $this->staff($this->makeBooking());
        $this->actingAs($outsider)->get(route('staff.bookings.proof', [$booking, $student]))->assertForbidden();

        // Phải chọn kết quả cho mọi vé ưu đãi trước khi in.
        $this->actingAs($seller)->post(route('staff.bookings.issue.store', $booking), ['proof' => [$student->id => 'rejected']])
            ->assertSessionHasErrors();
        $this->assertNull($booking->fresh()->tickets_printed_at);

        // Giấy tờ sai: chưa đánh dấu đã thu tiền chênh lệch thì không in được.
        $this->actingAs($seller)->post(route('staff.bookings.issue.store', $booking), ['proof' => [$student->id => 'rejected', $child->id => 'accepted']])
            ->assertSessionHasErrors('extra_collected');
        // Thu tiền mặt cần ca đang mở.
        $this->actingAs($seller)->post(route('staff.bookings.issue.store', $booking), ['proof' => [$student->id => 'rejected', $child->id => 'accepted'], 'extra_collected' => 1])
            ->assertSessionHasErrors('extra_collected');
        $this->assertNull($booking->fresh()->tickets_printed_at);
        $this->openShift($seller, (int) $booking->showtime->room->cinema_id);

        $this->actingAs($seller)->post(route('staff.bookings.issue.store', $booking), ['proof' => [$student->id => 'rejected', $child->id => 'accepted'], 'extra_collected' => 1])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'thu thêm 25.000 đ'));

        $student->refresh();
        $this->assertSame('adult', $student->ticket_type);
        $this->assertSame('rejected', $student->proof_status);
        $this->assertSame(25000.0, (float) $student->proof_extra_amount);
        $this->assertSame('accepted', $child->fresh()->proof_status);
        $this->assertSame('child', $child->fresh()->ticket_type);
        $this->assertNotNull($booking->fresh()->tickets_printed_at);

        $this->actingAs($seller)->get(route('staff.bookings.tickets', $booking))
            ->assertOk()
            ->assertSee($student->ticket_code)
            ->assertSee($child->ticket_code)
            ->assertSee('80.000 đ');

        $totals = app(ShiftSummary::class)->compute($seller->id, (int) $booking->showtime->room->cinema_id, now()->subHour(), now()->addMinute());
        $this->assertSame(25000.0, $totals['proof_extra']);
        $this->assertSame(25000.0, $totals['cash_sales']);
    }

    public function test_old_proof_photos_are_deleted_seven_days_after_the_show(): void
    {
        $booking = $this->weekdayBooking();
        $seat = $booking->bookingSeats()->firstOrFail();
        Storage::disk(DiscountProofs::DISK)->put('discount-proofs/bookings/'.$booking->id.'/x.jpg', 'x');
        $seat->update(['ticket_type' => 'student', 'proof_path' => 'discount-proofs/bookings/'.$booking->id.'/x.jpg']);

        $this->assertSame(0, app(DiscountProofs::class)->prune());
        $booking->showtime->update(['starts_at' => now()->subDays(9), 'ends_at' => now()->subDays(8)]);
        $this->artisan('discount-proofs:prune')->assertSuccessful();

        Storage::disk(DiscountProofs::DISK)->assertMissing('discount-proofs/bookings/'.$booking->id.'/x.jpg');
        $this->assertNull($seat->fresh()->proof_path);
    }

    public function test_email_is_sent_without_a_queue_worker_and_failed_sends_are_retried(): void
    {
        config(['queue.default' => 'database', 'mail.send_now' => true]);
        $booking = $this->makeBooking();
        $booking->update(['status' => 'confirmed', 'payment_status' => 'paid', 'paid_at' => now()]);

        // Không có chương trình chạy nền: email vẫn được gửi ngay.
        Mail::fake();
        $log = app(ConfirmationMailer::class)->queueBookingConfirmation($booking->fresh());
        Mail::assertSent(BookingConfirmedMail::class);
        $this->assertSame(EmailLog::STATUS_SENT, $log->fresh()->status);
        $log->forceFill(['created_at' => now()->subMinutes(3)])->save();

        // Gửi lỗi (hộp thư chưa cài): để "đang chờ", lần thử lại sau gửi được.
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('Không kết nối được máy chủ thư'));
        $resend = app(ConfirmationMailer::class)->queueBookingConfirmation($booking->fresh(), EmailLog::TRIGGER_RESEND, $booking->user);
        $this->assertSame(EmailLog::STATUS_QUEUED, $resend->fresh()->status);
        $this->assertSame(1, $resend->fresh()->attempts);

        app()->forgetInstance('mail.manager');
        Mail::clearResolvedInstance('mail.manager');
        Mail::fake();
        EmailLog::whereKey($resend->id)->update(['created_at' => now()->subMinutes(5), 'updated_at' => now()->subMinutes(5)]);
        // Vừa gửi lỗi thì tạm ngừng gửi (không bắt các trang khác chờ hộp thư hỏng)...
        $this->assertSame(0, app(ConfirmationMailer::class)->retryUnsent());
        // ...hết thời gian tạm ngừng thì gửi lại được.
        \Illuminate\Support\Facades\Cache::forget(ConfirmationMailer::PAUSE_CACHE_KEY);
        $this->assertSame(1, app(ConfirmationMailer::class)->retryUnsent());
        $this->assertSame(EmailLog::STATUS_SENT, $resend->fresh()->status);
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('jobs')->count());
    }
}
