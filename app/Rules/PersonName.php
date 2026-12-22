<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Họ tên người: chữ cái (có dấu tiếng Việt), chữ số, khoảng trắng và các dấu . ' -
 * Phải có ít nhất 2 chữ cái. Không nhận biểu tượng cảm xúc hay ký hiệu như < > { }.
 */
class PersonName implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = trim((string) $value);

        if (! preg_match("/^[\\p{L}\\p{M}0-9 .'\\-]+$/u", $value) || preg_match_all('/\\p{L}/u', $value) < 2) {
            $fail('Họ tên chỉ gồm chữ cái, chữ số, khoảng trắng và dấu chấm, gạch ngang; cần ít nhất 2 chữ cái.');
        }
    }
}
