<?php

namespace App\Support;

/**
 * Mức giá hợp lý cho bảng giá, quy tắc giá, vé ưu đãi và phụ thu.
 * Chặn gõ nhầm (vé 0 đ, 1 đ hoặc 100 triệu) và giữ giá vé luôn nằm trong mức cơ sở dữ liệu chứa được.
 */
class PriceLimits
{
    /** Giá một ghế sau mọi điều chỉnh không thấp hơn / không cao hơn mức này. */
    public const SEAT_MIN = 10000;

    public const SEAT_MAX = 2000000;

    /** Giá cơ bản từng hạng ghế. */
    public const BASE_MIN = 10000;

    public const BASE_MAX = 1000000;

    /** Cộng hoặc trừ cố định trong quy tắc giá. */
    public const ADJUST_FIXED_MAX = 500000;

    /** Tăng tối đa theo phần trăm. */
    public const INCREASE_PERCENT_MAX = 100;

    /** Giảm tối đa theo phần trăm (không bao giờ thành vé 0 đ). */
    public const DECREASE_PERCENT_MAX = 90;

    /** Phụ thu cuối tuần / ngày lễ. */
    public const SURCHARGE_FIXED_MAX = 200000;

    public static function clampSeat(float $price): float
    {
        return round(min(self::SEAT_MAX, max(self::SEAT_MIN, $price)), 2);
    }

    public static function vnd(int $amount): string
    {
        return number_format($amount, 0, ',', '.').' đ';
    }
}
