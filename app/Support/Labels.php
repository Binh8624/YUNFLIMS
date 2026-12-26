<?php

namespace App\Support;

/**
 * Nhãn tiếng Việt cho các mã trạng thái lưu trong database (status, payment_status, phương thức...).
 * Database giữ mã tiếng Anh; giao diện luôn hiển thị qua lớp này để thống nhất một cách gọi.
 */
class Labels
{
    public const BOOKING_STATUS = [
        'pending' => 'Chờ thanh toán',
        'confirmed' => 'Đã xác nhận',
        'cancelled' => 'Đã hủy',
        'expired' => 'Quá hạn',
    ];

    public const PAYMENT_STATUS = [
        'pending' => 'Chờ thanh toán',
        'unpaid' => 'Chưa thanh toán',
        'paid' => 'Đã thanh toán',
        'failed' => 'Thanh toán thất bại',
        'timeout' => 'Quá hạn thanh toán',
        'cancelled' => 'Đã hủy',
        'refunded' => 'Đã hoàn tiền',
    ];

    public const PAYMENT_METHOD = [
        'mock' => 'Thanh toán mô phỏng',
        'vnpay' => 'VNPay',
        'momo' => 'MoMo',
        'momo_wallet' => 'Ví MoMo',
        'momo_atm' => 'Thẻ ATM qua MoMo',
        'vnpay_qr' => 'QR VNPay',
        'vnpay_card' => 'Thẻ qua VNPay',
        'vietqr' => 'Chuyển khoản ngân hàng (mã QR)',
        'mock_test' => 'Thanh toán thử nghiệm',
        'cash_counter' => 'Tiền mặt tại quầy',
        'free' => 'Đơn 0 đ (không cần thanh toán)',
        'cash' => 'Tiền mặt tại quầy',
        'card' => 'Thẻ tại quầy',
        'transfer' => 'Chuyển khoản tại quầy',
        'booking' => 'Thanh toán cùng đơn vé',
    ];

    public const MOVIE_STATUS = [
        'now_showing' => 'Đang chiếu',
        'coming_soon' => 'Sắp chiếu',
        'ended' => 'Ngừng chiếu',
        'inactive' => 'Ngừng hiển thị',
    ];

    public const HTTP_METHOD = [
        'GET' => 'Xem',
        'POST' => 'Tạo / gửi',
        'PUT' => 'Cập nhật',
        'PATCH' => 'Cập nhật',
        'DELETE' => 'Xóa',
    ];

    /** Tên đối tượng (lấy từ tên route / subject_type) cho nhật ký hoạt động. */
    private const SUBJECTS = [
        'auth' => 'tài khoản', 'cinemas' => 'rạp', 'cinema' => 'rạp', 'rooms' => 'phòng chiếu', 'room' => 'phòng chiếu',
        'seats' => 'ghế', 'seat' => 'ghế', 'rows' => 'hàng ghế', 'columns' => 'cột ghế', 'showtimes' => 'suất chiếu', 'showtime' => 'suất chiếu',
        'auto' => 'lịch chiếu tự động', 'movies' => 'phim', 'movie' => 'phim', 'formats' => 'định dạng', 'format' => 'định dạng',
        'pricing' => 'quy tắc giá', 'pricingrule' => 'quy tắc giá', 'holidays' => 'ngày lễ', 'base-prices' => 'giá vé cơ bản',
        'promotions' => 'mã giảm giá', 'promotion' => 'mã giảm giá', 'concession-products' => 'món bắp nước', 'concessionproduct' => 'món bắp nước',
        'news-posts' => 'bài tin tức', 'newspost' => 'bài tin tức', 'reviews' => 'đánh giá', 'review' => 'đánh giá', 'users' => 'tài khoản', 'user' => 'tài khoản', 'role' => 'vai trò', 'active' => 'trạng thái khóa',
        'bookings' => 'đơn vé', 'booking' => 'đơn vé', 'concessions' => 'đơn bắp nước', 'concessionorder' => 'đơn bắp nước',
        'pos' => 'vé tại quầy', 'scan' => 'vé', 'shifts' => 'ca làm', 'staffshift' => 'ca làm', 'reports' => 'báo cáo',
        'payments' => 'thanh toán', 'refunds' => 'hoàn tiền',
    ];

    /** Tên đầy đủ cho các thao tác mà cách ghép động từ + đối tượng đọc không rõ nghĩa. */
    private const ACTIONS = [
        'admin.news-posts.toggle' => 'Ẩn / hiện bài tin tức',
        'admin.rooms.cancel-showtimes.store' => 'Hủy suất chiếu theo phòng',
        'room.showtimes_cancelled' => 'Kết quả hủy suất chiếu theo phòng',
        'admin.rooms.seats.toggle' => 'Khóa / mở khóa ghế',
        'admin.pricing.surcharges' => 'Lưu phụ thu cuối tuần, ngày lễ',
        'admin.pricing.base-prices' => 'Lưu bảng giá vé cơ bản',
        'admin.pricing.ticket-types' => 'Lưu giá vé theo đối tượng',
        'payment.bank_transfer_confirm' => 'Xác nhận đã nhận tiền chuyển khoản',
        'payment.wrong_amount_return' => 'Trả lại tiền khách chuyển sai số',
        'payment.wrong_amount_done' => 'Ghi nhận đã xử lý tiền chuyển sai số',
        'refund.transferred' => 'Xác nhận đã chuyển trả tiền cho khách',
        'staff.shift.open' => 'Mở ca làm',
        'staff.shift.close' => 'Đóng ca làm',
    ];

    private const VERBS = [
        'store' => 'Thêm', 'update' => 'Sửa', 'destroy' => 'Xóa', 'cancel' => 'Hủy', 'login' => 'Đăng nhập', 'logout' => 'Đăng xuất',
        'deactivate' => 'Ngừng hoạt động', 'sale' => 'Bán', 'ticket' => 'Soát', 'concession' => 'Giao', 'reprint' => 'In lại',
        'open' => 'Mở', 'close' => 'Đóng', 'preview' => 'Xem trước', 'export' => 'Xuất', 'prepare' => 'Chuẩn bị', 'ready' => 'Báo sẵn sàng',
        'payment' => 'Thu tiền', 'counter_cash_refund' => 'Hoàn tiền mặt', 'cinemas' => 'Phân rạp cho', 'role' => 'Đổi vai trò', 'active' => 'Khóa / mở khóa',
    ];

    public const TRANSACTION_STATUS = [
        'pending' => 'Đang chờ',
        'processing' => 'Đang xử lý',
        'requested' => 'Đã yêu cầu',
        'succeeded' => 'Thành công',
        'failed' => 'Thất bại',
        'timeout' => 'Quá hạn',
        'refunded' => 'Đã hoàn tiền',
    ];

    public const SEAT_TYPE = [
        'standard' => 'Thường',
        'vip' => 'VIP',
        'couple' => 'Đôi',
    ];

    public const TICKET_STATUS = [
        'available' => 'Chưa sử dụng',
        'used' => 'Đã sử dụng',
        'partial' => 'Đã soát một phần',
        'cancelled' => 'Đã hủy',
    ];

    public const EMAIL_STATUS = [
        'queued' => 'Đang chờ gửi',
        'sending' => 'Đang gửi',
        'sent' => 'Đã gửi',
        'failed' => 'Gửi lỗi',
        'skipped' => 'Bỏ qua',
    ];

    public const FULFILLMENT_STATUS = [
        'pending' => 'Chờ chuẩn bị',
        'preparing' => 'Đang chuẩn bị',
        'ready' => 'Sẵn sàng nhận',
        'completed' => 'Đã giao',
        'cancelled' => 'Đã hủy',
    ];

    public static function bookingStatus(?string $value): string
    {
        return self::pick(self::BOOKING_STATUS, $value);
    }

    public static function paymentStatus(?string $value): string
    {
        return self::pick(self::PAYMENT_STATUS, $value);
    }

    public static function paymentMethod(?string $value): string
    {
        if ($value !== null && ! isset(self::PAYMENT_METHOD[$value])) {
            foreach (config('payment.gateways', []) as $gateway) {
                if (isset($gateway['methods'][$value])) {
                    return trim(($gateway['label'] ?? '').' - '.$gateway['methods'][$value], ' -');
                }
            }
        }

        return self::pick(self::PAYMENT_METHOD, $value);
    }

    public static function transactionStatus(?string $value): string
    {
        return self::pick(self::TRANSACTION_STATUS, $value);
    }

    public static function seatType(?string $value): string
    {
        return self::pick(self::SEAT_TYPE, $value);
    }

    public static function ticketStatus(?string $value): string
    {
        return self::pick(self::TICKET_STATUS, $value);
    }

    public static function emailStatus(?string $value): string
    {
        return self::pick(self::EMAIL_STATUS, $value);
    }

    public static function fulfillmentStatus(?string $value): string
    {
        return self::pick(self::FULFILLMENT_STATUS, $value);
    }

    public static function movieStatus(?string $value): string
    {
        return self::pick(self::MOVIE_STATUS, $value);
    }

    public static function httpMethod(?string $value): string
    {
        return self::pick(self::HTTP_METHOD, strtoupper((string) $value));
    }

    /** "admin.movies.update" → "Sửa phim"; mã lạ vẫn hiện gọn, không lộ tên kỹ thuật. */
    public static function activityAction(?string $action): string
    {
        if (isset(self::ACTIONS[(string) $action])) {
            return self::ACTIONS[(string) $action];
        }
        $parts = array_values(array_filter(explode('.', (string) $action), fn ($part) => ! in_array($part, ['admin', 'staff', 'booking'], true)));
        if ($parts === []) {
            return 'Thao tác khác';
        }
        $last = array_pop($parts);
        $verb = self::VERBS[$last] ?? null;
        $subject = $parts !== [] ? (self::SUBJECTS[end($parts)] ?? null) : null;
        if ($verb === null) {
            $subject = self::SUBJECTS[$last] ?? $subject;
            $verb = 'Thao tác';
        }

        return trim($verb.' '.($subject ?? ''));
    }

    public static function subjectType(?string $type): string
    {
        return $type ? ucfirst(self::SUBJECTS[strtolower($type)] ?? 'đối tượng') : '—';
    }

    private static function pick(array $map, ?string $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return $map[$value] ?? $value;
    }
}
