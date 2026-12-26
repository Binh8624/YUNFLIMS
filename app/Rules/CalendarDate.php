<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Ngày gõ tay phải có năm đủ 4 chữ số và nằm trong khoảng kho dữ liệu lưu được.
 * Gõ dư một số ("20261-01-05") thì máy tự hiểu thành một năm khác mà không báo; năm sau 2037 làm hỏng lúc lưu.
 */
class CalendarDate implements ValidationRule
{
    public function __construct(private int $minYear = 2000, private int $maxYear = 2037) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }
        if (! is_string($value) || ! preg_match('/^(\d{4})-\d{2}-\d{2}(?!\d)/', $value, $match)) {
            $fail('Ngày chưa đúng. Hãy chọn lại ngày, năm gồm đủ 4 chữ số.');

            return;
        }
        if ((int) $match[1] < $this->minYear || (int) $match[1] > $this->maxYear) {
            $fail('Năm phải từ '.$this->minYear.' đến '.$this->maxYear.'.');
        }
    }
}
