<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Số điện thoại hợp lệ: chỉ gồm chữ số, khoảng trắng và các ký tự + ( ) . -
 * và có từ 8 đến 15 chữ số, không phải một chữ số lặp lại (0000000000).
 */
class VietnamesePhone implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $value = (string) $value;
        $digits = preg_replace('/\D/', '', $value);

        if (! preg_match('/^[0-9+().\-\s]+$/', $value) || strlen($digits) < 8 || strlen($digits) > 15) {
            $fail('Số điện thoại không hợp lệ (cần 8 đến 15 chữ số).');
        } elseif (preg_match('/^(\d)\1+$/', $digits)) {
            $fail('Số điện thoại này không có thật. Vui lòng nhập đúng số của khách.');
        }
    }
}
