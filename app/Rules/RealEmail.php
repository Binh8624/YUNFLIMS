<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Email có tên miền thật (ví dụ ten@gmail.com): sau @ phải có dấu chấm và đuôi tên miền
 * từ 2 chữ cái trở lên. Không nhận kiểu abc@localhost vì thư xác minh sẽ không bao giờ tới.
 */
class RealEmail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $domain = strtolower((string) substr(strrchr((string) $value, '@') ?: '', 1));

        if (! preg_match('/^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/', $domain)) {
            $fail('Email cần có tên miền thật, ví dụ ten@gmail.com.');
        }
    }
}
