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
        'cash_counter' => 'Tiền mặt tại quầy',
        'booking' => 'Thanh toán cùng đơn vé',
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

    private static function pick(array $map, ?string $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return $map[$value] ?? $value;
    }
}
