<?php

namespace App\Support;

/** Chữ khách gõ vào ô tìm kiếm: "%" và "_" là chữ thường, không phải ký hiệu "khớp mọi thứ" của kho dữ liệu. */
class SearchText
{
    public static function contains(string $text): string
    {
        return '%'.addcslashes(trim($text), '\\%_').'%';
    }
}
