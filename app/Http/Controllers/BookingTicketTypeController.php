<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Promotion;
use App\Services\Booking\BookingReleaser;
use App\Services\Promotion\PromotionService;
use App\Services\Ticket\DiscountProofs;
use App\Services\TicketTypePricing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Khách chọn loại vé (người lớn, HSSV/U22, trẻ em) cho từng ghế trên trang thanh toán.
 * Vé HSSV/U22 phải có ảnh giấy tờ (thẻ học sinh, sinh viên, căn cước) trước khi thanh toán;
 * vé trẻ em không cần ảnh, nhân viên xem tận mắt khi khách nhận vé tại quầy.
 */
class BookingTicketTypeController extends Controller
{
    public function update(Request $request, Booking $booking, TicketTypePricing $pricing, BookingReleaser $releaser, PromotionService $promotions, DiscountProofs $proofs)
    {
        abort_unless($booking->user_id === $request->user()->id, 403);
        $user = $request->user();
        $data = $request->validate([
            'ticket_types' => ['required', 'array', 'max:10'],
            'ticket_types.*' => ['required', 'string', Rule::in(array_keys(TicketTypePricing::LABELS))],
            'proofs' => ['sometimes', 'array', 'max:10'],
            'proofs.*' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.DiscountProofs::MAX_KB, 'dimensions:min_width=300,min_height=300'],
            'use_saved_proof' => ['nullable', 'integer'],
            'save_to_account' => ['nullable', 'boolean'],
            'proof_consent' => ['nullable', 'boolean'],
        ], [
            'proofs.*.image' => 'Ảnh giấy tờ phải là tệp ảnh (JPG hoặc PNG).',
            'proofs.*.mimes' => 'Ảnh giấy tờ phải là tệp JPG, PNG hoặc WEBP.',
            'proofs.*.max' => 'Ảnh giấy tờ tối đa 5 MB.',
            'proofs.*.dimensions' => 'Ảnh giấy tờ quá nhỏ, không đọc được. Hãy chụp rõ, ảnh tối thiểu 300×300 điểm ảnh.',
        ]);
        $uploads = array_filter($request->file('proofs', []));
        $useSavedFor = isset($data['use_saved_proof']) && $user->discount_proof_path ? (int) $data['use_saved_proof'] : null;
        if (($uploads !== [] || $useSavedFor !== null) && ! $request->boolean('proof_consent')) {
            throw ValidationException::withMessages(['proof_consent' => 'Hãy đánh dấu đồng ý cho rạp xem ảnh giấy tờ để kiểm tra vé ưu đãi.']);
        }

        DB::transaction(function () use ($booking, $data, $pricing, $releaser) {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $releaser->expireLockedHold($locked);

            if ($locked->status !== 'pending' || $locked->payment_status !== 'pending') {
                throw ValidationException::withMessages(['ticket_types' => 'Đơn này không còn chờ thanh toán nên không đổi được loại vé.']);
            }
            if ($releaser->hasPendingGatewayPayment($locked)) {
                throw ValidationException::withMessages(['ticket_types' => 'Bạn đã bắt đầu thanh toán online cho đơn này. Hãy hoàn tất hoặc chờ giao dịch hết hạn rồi mới đổi loại vé.']);
            }

            // Loại vé gửi lên phải đúng các ghế trong đơn (tránh báo "đã cập nhật" khi thực ra không đổi gì).
            $bookingSeatIds = $locked->bookingSeats()->whereNull('released_at')->pluck('seat_id')->map(fn ($id) => (int) $id)->all();
            $sentSeatIds = array_map('intval', array_keys($data['ticket_types']));
            if (array_diff($sentSeatIds, $bookingSeatIds) !== []) {
                throw ValidationException::withMessages(['ticket_types' => 'Có ghế không thuộc đơn này. Vui lòng tải lại trang rồi chọn loại vé lại.']);
            }

            $pricing->applyToBooking($locked, $data['ticket_types']);
            TicketTypePricing::assertChildAccompanied(
                $locked->bookingSeats()->whereNull('released_at')->pluck('ticket_type')
            );
        }, 3);

        // Ảnh giấy tờ: chỉ giữ cho ghế HSSV/U22; ghế đổi sang loại khác thì xóa ảnh cũ.
        $savedToAccount = false;
        $booking->bookingSeats()->whereNull('released_at')->get()->each(function (BookingSeat $seat) use ($uploads, $useSavedFor, $proofs, $user, $request, &$savedToAccount) {
            if (! $seat->needsProofPhoto()) {
                if ($seat->proof_path) {
                    $proofs->delete($seat->proof_path);
                    $seat->update(['proof_path' => null]);
                }

                return;
            }
            $file = $uploads[$seat->seat_id] ?? null;
            if ($file) {
                $proofs->delete($seat->proof_path);
                $seat->update(['proof_path' => $proofs->storeForSeat($file, $seat)]);
                if ($request->boolean('save_to_account') && ! $savedToAccount) {
                    $proofs->delete($user->discount_proof_path);
                    $user->forceFill(['discount_proof_path' => $proofs->storeForUser($file, $user->id), 'discount_proof_uploaded_at' => now()])->save();
                    $savedToAccount = true;
                }
            } elseif ($useSavedFor === $seat->seat_id && $proofs->exists($user->discount_proof_path)) {
                $proofs->delete($seat->proof_path);
                $seat->update(['proof_path' => $proofs->copyToSeat($user->discount_proof_path, $seat)]);
            }
        });

        $notice = $promotions->recalculate($booking, $user, Promotion::CHANNEL_ONLINE);
        $missing = $booking->fresh()->seatsMissingProof();

        return redirect()->route('bookings.payment', $booking)
            ->with('success', 'Đã cập nhật loại vé và tính lại tiền.'.($notice ? ' '.$notice : '')
                .($missing === [] ? '' : ' Còn thiếu ảnh giấy tờ cho ghế '.implode(', ', $missing).'.'));
    }

    /** Khách xem lại ảnh giấy tờ đã tải lên cho ghế của mình. */
    public function proof(Request $request, Booking $booking, BookingSeat $bookingSeat, DiscountProofs $proofs)
    {
        abort_unless($booking->user_id === $request->user()->id && $bookingSeat->booking_id === $booking->id && $bookingSeat->proof_path, 404);

        return $proofs->response($bookingSeat->proof_path);
    }
}
