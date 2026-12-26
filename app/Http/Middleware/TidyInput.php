<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Http\Middleware\TransformsRequest;

/**
 * Dọn dữ liệu gửi lên trước khi các trang xử lý:
 * - ô chỉ nhận một giá trị mà bị gửi cả một danh sách (sửa đường dẫn bằng tay thành "?search[]=a") thì coi như để trống,
 *   nên trang báo "vui lòng nhập" thay vì hiện trang lỗi;
 * - bỏ ký tự rỗng (NUL) vì kho dữ liệu và bộ đọc ngày tháng không nhận.
 *
 * Thêm một ô nhận danh sách (name="ten[]") thì phải khai báo ở LISTS; TidyInputTest nhắc nếu quên.
 */
class TidyInput extends TransformsRequest
{
    /** Các ô được phép gửi danh sách => số tầng lồng nhau tối đa. */
    public const LISTS = [
        'cinemas' => 1,
        'format_ids' => 1,
        'items' => 1,
        'proof' => 1,
        'proofs' => 1,
        'room_ids' => 1,
        'seat_ids' => 1,
        'seats' => 1,
        'surcharges' => 2,
        'ticket_counts' => 1,
        'ticket_types' => 1,
        'times' => 1,
        'types' => 3,
    ];

    public function handle($request, Closure $next)
    {
        // Dữ liệu cổng thanh toán gửi về phải giữ nguyên từng chữ để kiểm tra chữ ký.
        return $request->is('payment/webhook/*', 'payment/return/*') ? $next($request) : parent::handle($request, $next);
    }

    protected function cleanArray(array $data, $keyPrefix = '')
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $path = explode('.', $keyPrefix.$key);
                if (count($path) > (self::LISTS[$path[0]] ?? 0)) {
                    $data[$key] = null;
                }
            }
        }

        return parent::cleanArray($data, $keyPrefix);
    }

    protected function transform($key, $value)
    {
        return is_string($value) ? str_replace("\0", '', $value) : $value;
    }
}
