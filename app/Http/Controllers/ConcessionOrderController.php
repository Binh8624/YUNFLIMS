<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Cinema;
use App\Models\ConcessionOrder;
use App\Models\ConcessionProduct;
use App\Models\Payment;
use App\Services\ConcessionOrderPricing;
use App\Services\Payment\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ConcessionOrderController extends Controller
{
    public function index(Request $request)
    {
        $filters = $this->lenientFilters($request, [
            'category' => ['nullable', 'in:food,drink,combo'],
        ]);
        $products = ConcessionProduct::query()
            ->where('is_active', true)
            ->when(
                ! empty($filters['category']),
                fn ($query) => $query->where('category', $filters['category'])
            )
            ->orderBy('category')
            ->orderBy('name')
            ->paginate(24)
            ->withQueryString();
        $cinemas = Cinema::query()->where('is_active', true)->orderBy('name')->get();

        return view('concessions.index', compact('products', 'filters', 'cinemas'));
    }

    public function store(Request $request, ConcessionOrderPricing $pricing)
    {
        $validated = $request->validate([
            'cinema_id' => ['required', 'integer', 'exists:cinemas,id'],
        ]);
        $cinema = Cinema::query()->whereKey($validated['cinema_id'])->where('is_active', true)->first();
        if (! $cinema) {
            throw ValidationException::withMessages([
                'cinema_id' => 'Rạp nhận hàng hiện không hoạt động.',
            ]);
        }
        $quantities = $this->validatedQuantities($request);
        if ($quantities->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'Vui lòng chọn ít nhất một sản phẩm.',
            ]);
        }

        [$order, $reused] = DB::transaction(function () use ($quantities, $request, $cinema, $pricing) {
            // Khóa theo khách để hai lần bấm cùng lúc (mạng chậm, hai thẻ trình duyệt) không tạo hai đơn
            // và không vượt giới hạn đơn chưa trả.
            \App\Models\User::query()->whereKey($request->user()->id)->lockForUpdate()->first();
            $pending = ConcessionOrder::query()
                ->with('items')
                ->where('user_id', $request->user()->id)
                ->whereNull('booking_id')
                ->where('status', 'pending')
                ->get();

            // Vừa tạo đúng đơn này trong 30 giây qua: mở lại đơn đó thay vì tạo đơn trùng.
            $wanted = $quantities->map(fn ($quantity) => (int) $quantity)->sortKeys()->all();
            $duplicate = $pending->first(fn (ConcessionOrder $order) => $order->cinema_id === $cinema->id
                && $order->created_at?->gte(now()->subSeconds(30))
                && $order->items->mapWithKeys(fn ($item) => [$item->product_id => (int) $item->quantity])->sortKeys()->all() == $wanted);
            if ($duplicate) {
                return [$duplicate, true];
            }

            // Không cho tạo hàng loạt đơn chưa trả để chiếm hàng hoặc làm rối quầy.
            if ($pending->count() >= ConcessionOrder::MAX_PENDING_PER_USER) {
                throw ValidationException::withMessages([
                    'items' => 'Bạn đang có '.$pending->count().' đơn đồ ăn chưa thanh toán. Hãy thanh toán hoặc bấm "Hủy đơn" ở mục Đơn đồ ăn của tôi trước khi tạo đơn mới.',
                ]);
            }

            $items = $pricing->pricedItems($quantities);
            $order = ConcessionOrder::create([
                'order_code' => ConcessionOrder::generateOrderCode(),
                'user_id' => $request->user()->id,
                'cinema_id' => $cinema->id,
                'customer_name' => $request->user()->name,
                'total_amount' => $pricing->totalAmount($items),
                'status' => 'pending',
                'fulfillment_status' => 'pending',
            ]);
            $pricing->persistItems($order, $items);

            return [$order, false];
        });

        if ($reused) {
            return redirect()->route('concession-orders.show', $order)
                ->with('success', 'Đơn này vừa được tạo rồi, đây là đơn của bạn.');
        }

        return redirect()->route('concession-orders.show', $order)
            ->with('success', 'Đã tạo đơn đồ ăn. Bạn có thể thanh toán online ngay hoặc thanh toán tại quầy khi nhận hàng.');
    }

    public function attachToBooking(Request $request, Booking $booking, ConcessionOrderPricing $pricing)
    {
        abort_unless($booking->user_id === $request->user()->id, 403);
        $quantities = $this->validatedQuantities($request);

        $order = DB::transaction(function () use ($booking, $quantities, $request, $pricing) {
            $lockedBooking = Booking::query()
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedBooking->user_id !== $request->user()->id
                || $lockedBooking->status !== 'pending'
                || $lockedBooking->payment_status !== 'pending'
                || ! $lockedBooking->hold_expires_at
                || $lockedBooking->hold_expires_at->lte(now())
            ) {
                throw ValidationException::withMessages([
                    'items' => 'Đơn vé không còn chờ thanh toán hoặc thời gian giữ ghế đã hết.',
                ]);
            }

            // Số tiền đã gửi sang cổng thanh toán không được thay đổi giữa chừng.
            if ($lockedBooking->payments()->where('status', Payment::STATUS_PENDING)->exists()) {
                throw ValidationException::withMessages([
                    'items' => 'Đơn đang chờ tiền về theo cách thanh toán bạn đã chọn nên chưa đổi được đồ ăn. Nếu chưa chuyển khoản, hãy mở lại trang mã QR và bấm "Bỏ mã QR này".',
                ]);
            }

            $order = ConcessionOrder::query()
                ->where('booking_id', $lockedBooking->id)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->latest('id')
                ->first();

            if ($quantities->isEmpty()) {
                if ($order) {
                    $order->update([
                        'status' => 'cancelled',
                        'fulfillment_status' => 'cancelled',
                        'cancelled_at' => now(),
                        'cancellation_reason' => 'Khách hàng đã bỏ đồ ăn khỏi đơn vé.',
                    ]);
                }

                return null;
            }

            $cinemaId = $lockedBooking->showtime()->with('room')->firstOrFail()->room->cinema_id;
            $items = $pricing->pricedItems($quantities);
            if (! $order) {
                $order = ConcessionOrder::create([
                    'order_code' => ConcessionOrder::generateOrderCode(),
                    'user_id' => $request->user()->id,
                    'booking_id' => $lockedBooking->id,
                    'cinema_id' => $cinemaId,
                    'total_amount' => $pricing->totalAmount($items),
                    'status' => 'pending',
                    'fulfillment_status' => 'pending',
                ]);
            } else {
                $order->update([
                    'cinema_id' => $cinemaId,
                    'total_amount' => $pricing->totalAmount($items),
                ]);
            }

            $pricing->persistItems($order, $items);

            return $order;
        });

        // Đồ ăn thay đổi thì tính lại voucher (mã giảm theo % hoặc theo sản phẩm).
        $promotionNotice = app(\App\Services\Promotion\PromotionService::class)
            ->recalculate($booking, $request->user(), \App\Models\Promotion::CHANNEL_ONLINE);

        return redirect()->route('bookings.payment', $booking)
            ->with('success', $order
                ? 'Đã cập nhật đồ ăn trong đơn.'
                : 'Đã bỏ đồ ăn khỏi đơn vé.')
            ->with('warning', $promotionNotice);
    }

    public function myOrders(Request $request)
    {
        $orders = ConcessionOrder::query()
            ->where('user_id', $request->user()->id)
            ->with(['items', 'cinema', 'booking'])
            ->latest('id')
            ->paginate(15);

        return view('concessions.orders.index', compact('orders'));
    }

    public function show(ConcessionOrder $concessionOrder, PaymentService $payments)
    {
        abort_unless($concessionOrder->user_id === auth()->id(), 403);
        $concessionOrder->load(['items', 'cinema', 'booking', 'payments' => fn ($query) => $query->latest('id')]);
        $paymentGateways = $concessionOrder->status === 'pending' && $concessionOrder->booking_id === null
            ? $payments->gatewaysFor(auth()->user())
            : [];

        return view('concessions.orders.show', [
            'order' => $concessionOrder,
            'paymentGateways' => $paymentGateways,
        ]);
    }

    /** Thanh toán online cho đơn đồ ăn mua riêng. Kết quả chỉ ghi nhận qua callback có chữ ký. */
    public function pay(Request $request, ConcessionOrder $concessionOrder, PaymentService $payments)
    {
        abort_unless($concessionOrder->user_id === auth()->id(), 403);
        $validated = $request->validate([
            'gateway' => ['required', 'string', Rule::in(array_column($payments->gatewaysFor($request->user()), 'name'))],
            'method' => ['nullable', 'string', 'max:40'],
        ], [
            'gateway.required' => 'Vui lòng chọn cổng thanh toán.',
            'gateway.in' => 'Cổng thanh toán không khả dụng.',
        ]);
        $methods = config("payment.gateways.{$validated['gateway']}.methods", []);
        $method = $validated['method'] ?? array_key_first($methods);
        if ($method !== null && ! array_key_exists($method, $methods)) {
            throw ValidationException::withMessages(['method' => 'Phương thức thanh toán không hợp lệ.']);
        }

        $payment = $payments->initiateForConcessionOrder($concessionOrder, $validated['gateway'], $method);

        try {
            return redirect()->away($payments->checkoutUrl($payment));
        } catch (\RuntimeException $exception) {
            report($exception);
            $label = config("payment.gateways.{$validated['gateway']}.label", 'Cổng thanh toán');

            return redirect()->route('concession-orders.show', $concessionOrder)->withErrors([
                'payment' => $label.' đang bận nên chưa mở được trang thanh toán. Vui lòng bấm lại sau vài giây hoặc thanh toán tại quầy.',
            ]);
        }
    }

    /**
     * Khách tự hủy đơn đồ ăn mua riêng khi chưa trả tiền (đặt nhầm, đổi ý).
     * Nếu khách đã mở trang chuyển khoản thì giao dịch đó bị đóng; tiền chuyển tới muộn
     * sẽ được ghi vào mục "Trả tiền cho khách" như mọi khoản chuyển tới muộn khác.
     */
    public function cancel(Request $request, ConcessionOrder $concessionOrder)
    {
        abort_unless($concessionOrder->user_id === $request->user()->id, 403);

        DB::transaction(function () use ($concessionOrder) {
            $order = ConcessionOrder::query()->whereKey($concessionOrder->id)->lockForUpdate()->firstOrFail();
            if ($order->booking_id !== null) {
                throw ValidationException::withMessages([
                    'order' => 'Đồ ăn mua kèm vé được thay đổi ở trang thanh toán của đơn vé.',
                ]);
            }
            if ($order->status !== 'pending') {
                throw ValidationException::withMessages([
                    'order' => $order->status === 'cancelled'
                        ? 'Đơn này đã được hủy trước đó.'
                        : 'Đơn đã thanh toán nên không tự hủy được. Vui lòng liên hệ quầy bắp nước để được hỗ trợ.',
                ]);
            }

            $order->update([
                'status' => 'cancelled',
                'fulfillment_status' => 'cancelled',
                'cancelled_by' => $order->user_id,
                'cancelled_at' => now(),
                'cancellation_reason' => 'Khách tự hủy đơn khi chưa thanh toán.',
            ]);
            app(\App\Services\Booking\BookingReleaser::class)
                ->closePendingPayments(Payment::where('concession_order_id', $order->id));
        });

        return redirect()->route('concession-orders.show', $concessionOrder)
            ->with('success', 'Đã hủy đơn đồ ăn.');
    }

    public function verify(string $orderCode)
    {
        $order = ConcessionOrder::query()
            ->with('items')
            ->where('order_code', $orderCode)
            ->firstOrFail();

        return view('concessions.verify', compact('order'));
    }

    private function validatedQuantities(Request $request): Collection
    {
        $data = $request->validate([
            'items' => ['nullable', 'array', 'max:30'],
            'items.*' => ['required', 'integer', 'min:0', 'max:20'],
        ], [
            'items.*.integer' => 'Số lượng sản phẩm không hợp lệ.',
            'items.*.max' => 'Mỗi sản phẩm chỉ được đặt tối đa 20 phần.',
            'items.array' => 'Danh sách món chọn không hợp lệ.',
            'items.max' => 'Mỗi đơn chỉ chọn tối đa 30 loại món.',
        ]);
        $quantities = collect($data['items'] ?? [])
            ->mapWithKeys(function ($quantity, $productId) {
                if (! ctype_digit((string) $productId) || (int) $productId < 1) {
                    throw ValidationException::withMessages([
                        'items' => 'Mã sản phẩm không hợp lệ.',
                    ]);
                }

                return [(int) $productId => (int) $quantity];
            })
            ->filter(fn (int $quantity) => $quantity > 0)
            ->sortKeys();

        return $quantities;
    }

}
