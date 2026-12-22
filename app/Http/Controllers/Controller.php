<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

abstract class Controller
{
    /**
     * Bộ lọc trên đường dẫn của trang công khai (lịch chiếu, danh sách phim...).
     * Giá trị sai (ví dụ ngày "abc" trong đường dẫn được chia sẻ) chỉ bị bỏ qua để trang
     * hiện mặc định, thay vì đá người dùng về trang trước đó.
     *
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    protected function lenientFilters(Request $request, array $rules): array
    {
        $filters = [];
        foreach ($rules as $key => $rule) {
            $value = $request->query($key);
            if ($value === null || $value === '') {
                continue;
            }
            if (Validator::make([$key => $value], [$key => $rule])->passes()) {
                $filters[$key] = $value;
            }
        }

        return $filters;
    }
}
