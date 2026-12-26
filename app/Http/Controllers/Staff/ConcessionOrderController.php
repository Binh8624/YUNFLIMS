<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\Cinema;
use App\Models\ConcessionOrder;
use App\Services\ConcessionOrderPricing;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ConcessionOrderController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:pending,paid,cancelled'],
            'fulfillment_status' => ['nullable', 'in:pending,preparing,ready,completed,cancelled'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $cinemaIds = $request->user()->assignedCinemaIds();
        $orders = $this->visibleOrders($cinemaIds)
            ->with(['items', 'user', 'creator', 'cinema', 'booking.showtime.room.cinema'])
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(isset($filters['fulfillment_status']), fn ($query) => $query->where(
                'fulfillment_status',
                $filters['fulfillment_status']
            ))
            ->when(isset($filters['from']), fn ($query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->when(! empty($filters['search']), function ($query) use ($filters) {
                $search = trim($filters['search']);
                $query->where(function ($nested) use ($search) {
                    $nested->where('order_code', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_phone', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($user) => $user
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%"))
                        ->orWhereHas('booking', fn ($booking) => $booking
                            ->where('customer_name', 'like', "%{$search}%")
                            ->orWhere('customer_phone', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();
        $cinemas = $request->user()->assignedCinemas()->orderBy('name')->get();
        $products = \App\Models\ConcessionProduct::query()
            ->where('is_active', true)
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        return view('staff.concessions.index', compact('orders', 'filters', 'cinemas', 'products') + [
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function show(ConcessionOrder $order, Request $request)
    {
        $this->assertOrderScope($order, $request->user());
        $order->load([
            'items',
            'user',
            'booking.showtime.movie',
            'booking.showtime.room.cinema',
            'creator',
            'paidBy',
            'preparedBy',
            'readyBy',
            'fulfilledBy',
            'cancelledBy',
            'cinema',
        ]);

        return view('staff.concessions.show', compact('order'));
    }

    public function store(Request $request, ConcessionOrderPricing $pricing)
    {
        $data = $request->validate([
            'cinema_id' => ['required', 'integer', 'exists:cinemas,id'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*' => ['required', 'integer', 'min:0', 'max:20'],
            'customer_name' => ['nullable', 'string', 'max:255', 'required_without:customer_phone'],
            'customer_phone' => ['nullable', 'string', 'max:30', new \App\Rules\VietnamesePhone, 'required_without:customer_name'],
            'pos_request_key' => ['required', 'uuid'],
        ]);
        $cinema = Cinema::query()
            ->whereKey($data['cinema_id'])
            ->where('is_active', true)
            ->firstOrFail();
        abort_unless($request->user()->canAccessCinema((int) $cinema->id), 403);
        $quantities = $this->quantities($data['items']);
        if ($quantities->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'Vui lòng chọn ít nhất một sản phẩm.',
            ]);
        }

        $this->assertShiftOpen($request->user(), (int) $cinema->id);

        // Bấm bán hai lần: mở lại đơn đã tạo. Không khóa dòng chưa có (hai quầy bán cùng lúc sẽ chờ lẫn nhau);
        // bấm trùng đúng cùng lúc đã có khóa duy nhất trong kho dữ liệu chặn.
        $existing = ConcessionOrder::query()->where('pos_request_key', $data['pos_request_key'])->first();
        if ($existing) {
            if ((int) $existing->created_by !== (int) $request->user()->id) {
                throw ValidationException::withMessages([
                    'order' => 'Mã yêu cầu này đã được một nhân viên khác sử dụng.',
                ]);
            }

            return $this->soldResponse($existing);
        }

        try {
            $order = DB::transaction(function () use ($request, $data, $cinema, $quantities, $pricing) {
                $items = $pricing->pricedItems($quantities);
                $order = ConcessionOrder::create([
                    'order_code' => ConcessionOrder::generateOrderCode(),
                    'user_id' => null,
                    'created_by' => $request->user()->id,
                    'cinema_id' => $cinema->id,
                    'customer_name' => $data['customer_name'] ?? null,
                    'customer_phone' => trim((string) ($data['customer_phone'] ?? '')),
                    'pos_request_key' => $data['pos_request_key'],
                    'total_amount' => $pricing->totalAmount($items),
                    'status' => 'paid',
                    'fulfillment_status' => 'pending',
                    'payment_method' => 'cash_counter',
                    'paid_at' => now(),
                    'paid_by' => $request->user()->id,
                ]);
                $pricing->persistItems($order, $items);
                $this->log($request, 'staff.concessions.counter_sale', $order, 201);

                return $order;
            }, 3);
        } catch (QueryException $exception) {
            if (! in_array($exception->getCode(), ['23000', '23505'], true)) {
                throw $exception;
            }

            $order = ConcessionOrder::query()
                ->where('pos_request_key', $data['pos_request_key'])
                ->where('created_by', $request->user()->id)
                ->first();
            if (! $order) {
                throw $exception;
            }
        }

        return $this->soldResponse($order);
    }

    private function soldResponse(ConcessionOrder $order)
    {
        return redirect()->route('staff.concessions.show', $order)
            ->with('success', 'Đã tạo đơn đồ ăn tại quầy và ghi nhận thu tiền mặt.');
    }

    public function collectPayment(ConcessionOrder $order, Request $request)
    {
        $this->transition($order, $request, function (ConcessionOrder $lockedOrder) use ($request) {
            if ($lockedOrder->status !== 'pending' || $lockedOrder->booking_id !== null) {
                throw ValidationException::withMessages([
                    'order' => 'Chỉ thu tiền tại quầy cho đơn đồ ăn riêng đang chờ thanh toán.',
                ]);
            }

            $this->assertShiftOpen($request->user(), (int) $lockedOrder->cinema_id);
            $lockedOrder->update([
                'status' => 'paid',
                'payment_method' => 'cash_counter',
                'paid_at' => now(),
                'paid_by' => $request->user()->id,
            ]);
            // Khách đã trả tiền mặt: đóng giao dịch chuyển khoản đang chờ (nếu có) để không bị thu lần hai.
            app(\App\Services\Booking\BookingReleaser::class)
                ->closePendingPayments(\App\Models\Payment::where('concession_order_id', $lockedOrder->id));
        }, 'staff.concessions.collect_payment');

        return back()->with('success', 'Đã ghi nhận thu tiền mặt cho đơn đồ ăn.');
    }

    public function prepare(ConcessionOrder $order, Request $request)
    {
        $this->transition($order, $request, function (ConcessionOrder $lockedOrder) use ($request) {
            if ($lockedOrder->status !== 'paid' || $lockedOrder->fulfillment_status !== 'pending') {
                throw ValidationException::withMessages([
                    'order' => 'Chỉ có thể bắt đầu chuẩn bị đơn đã thanh toán và đang chờ xử lý.',
                ]);
            }

            $lockedOrder->update([
                'fulfillment_status' => 'preparing',
                'prepared_at' => now(),
                'prepared_by' => $request->user()->id,
            ]);
        }, 'staff.concessions.prepare');

        return back()->with('success', 'Đã chuyển đơn sang trạng thái đang chuẩn bị.');
    }

    public function markReady(ConcessionOrder $order, Request $request)
    {
        $this->transition($order, $request, function (ConcessionOrder $lockedOrder) use ($request) {
            if ($lockedOrder->status !== 'paid' || $lockedOrder->fulfillment_status !== 'preparing') {
                throw ValidationException::withMessages([
                    'order' => 'Đơn phải được thanh toán và đang chuẩn bị trước khi chuyển sang sẵn sàng nhận.',
                ]);
            }

            $lockedOrder->update([
                'fulfillment_status' => 'ready',
                'ready_at' => now(),
                'ready_by' => $request->user()->id,
            ]);
        }, 'staff.concessions.ready');

        return back()->with('success', 'Đơn đã sẵn sàng để khách nhận.');
    }

    public function cancel(ConcessionOrder $order, Request $request)
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->transition($order, $request, function (ConcessionOrder $lockedOrder) use ($request, $data) {
            if ($lockedOrder->status !== 'pending') {
                throw ValidationException::withMessages([
                    'order' => 'Không thể hủy đơn đã thu tiền. Cần quy trình hoàn tiền được phê duyệt.',
                ]);
            }

            $lockedOrder->update([
                'status' => 'cancelled',
                'fulfillment_status' => 'cancelled',
                'cancelled_by' => $request->user()->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $data['reason'],
            ]);
            app(\App\Services\Booking\BookingReleaser::class)
                ->closePendingPayments(\App\Models\Payment::where('concession_order_id', $lockedOrder->id));
        }, 'staff.concessions.cancel');

        return back()->with('success', 'Đã hủy đơn chưa thanh toán và lưu lý do.');
    }

    /**
     * Hoàn đơn đồ ăn đã thu tiền (bán nhầm, khách đổi ý) khi khách chưa nhận món.
     * Chỉ quản lý được làm. Tiền vào mục "Trả tiền cho khách"; trả tiền mặt thì ghi vào ca người trả.
     */
    public function refund(ConcessionOrder $order, Request $request, \App\Services\Payment\ManualRefunds $refunds)
    {
        abort_unless($request->user()->hasPermission('manage_reports'), 403, 'Chỉ quản lý được hoàn đơn đồ ăn đã thu tiền.');
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'reason.required' => 'Vui lòng nhập lý do hoàn đơn.',
        ]);

        $this->transition($order, $request, function (ConcessionOrder $lockedOrder) use ($request, $data, $refunds) {
            if ($lockedOrder->status !== 'paid') {
                throw ValidationException::withMessages(['order' => 'Chỉ hoàn được đơn đồ ăn đã thu tiền.']);
            }
            if ($lockedOrder->booking_id !== null) {
                throw ValidationException::withMessages(['order' => 'Đồ ăn mua kèm vé được hoàn cùng đơn vé. Vui lòng hủy đơn vé ở trang Đơn đặt vé.']);
            }
            if ($lockedOrder->fulfillment_status === 'completed') {
                throw ValidationException::withMessages(['order' => 'Khách đã nhận món, không hoàn được.']);
            }

            $payment = \App\Models\Payment::where('concession_order_id', $lockedOrder->id)
                ->where('status', \App\Models\Payment::STATUS_SUCCEEDED)
                ->latest('id')
                ->first();
            $method = match (true) {
                $lockedOrder->payment_method === 'cash_counter' || ! $payment => \App\Models\PaymentRefund::METHOD_CASH,
                $payment->gateway === \App\Services\Payment\BankTransferGateway::NAME => \App\Models\PaymentRefund::METHOD_BANK_TRANSFER,
                default => \App\Models\PaymentRefund::METHOD_GATEWAY,
            };
            $refunds->requestPayout([
                'concession_order_id' => $lockedOrder->id,
                'cinema_id' => $lockedOrder->cinema_id,
            ], (float) $lockedOrder->total_amount, $method, $method === \App\Models\PaymentRefund::METHOD_CASH ? null : $payment, $request->user(), $data['reason']);

            $lockedOrder->update([
                'status' => 'cancelled',
                'fulfillment_status' => 'cancelled',
                'cancelled_by' => $request->user()->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $data['reason'],
            ]);
        }, 'staff.concessions.refund');

        return back()->with('success', 'Đã hủy đơn đồ ăn. Khoản tiền đã vào mục "Trả tiền cho khách": trả tiền cho khách rồi bấm "Đã trả".');
    }

    private function transition(ConcessionOrder $order, Request $request, callable $change, string $action): void
    {
        DB::transaction(function () use ($order, $request, $change, $action) {
            $lockedOrder = ConcessionOrder::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();
            $this->assertOrderScope($lockedOrder, $request->user());
            $lockedOrder->load('booking.showtime.room');
            $change($lockedOrder);
            $this->log($request, $action, $lockedOrder, 200);
        }, 3);
    }

    private function assertShiftOpen($user, int $cinemaId): void
    {
        \App\Services\Staff\ShiftGuard::assertOpen($user, $cinemaId, 'order');
    }

    private function assertOrderScope(ConcessionOrder $order, $user): void
    {
        $order->loadMissing('booking.showtime.room');
        $cinemaId = $order->cinema_id
            ?: $order->booking?->showtime?->room?->cinema_id;
        abort_unless($cinemaId && $user->canAccessCinema((int) $cinemaId), 403);
    }

    private function visibleOrders($cinemaIds)
    {
        return ConcessionOrder::query()
            ->where(function ($query) use ($cinemaIds) {
                $query->whereIn('cinema_id', $cinemaIds)
                    ->orWhereHas('booking.showtime.room', fn ($room) => $room->whereIn('cinema_id', $cinemaIds));
            });
    }

    private function quantities(array $input)
    {
        return collect($input)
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
    }

    private function log(Request $request, string $action, ConcessionOrder $order, int $status): void
    {
        AdminActivityLog::create([
            'actor_id' => $request->user()->id,
            'action' => $action,
            'subject_type' => 'ConcessionOrder',
            'subject_id' => (string) $order->id,
            'http_method' => $request->method(),
            'response_status' => $status,
        ]);
    }
}
