<?php

namespace Database\Seeders;

use App\Models\NewsPost;
use Illuminate\Database\Seeder;

/** Vài bài mở đầu cho trang tin tức. Chỉ thêm khi chưa có bài nào, nên chạy lại không bị trùng. */
class NewsPostSeeder extends Seeder
{
    public function run(): void
    {
        if (NewsPost::query()->exists()) {
            return;
        }

        $minutes = config('cinema.hold_minutes');
        $posts = [
            [
                'type' => NewsPost::TYPE_NEWS,
                'title' => 'YUNFLIMS khoác áo Giáng sinh',
                'summary' => 'Trang web có giao diện mới cho mùa lễ, cùng mục tin tức để bạn theo dõi thông báo của rạp.',
                'content' => "Mùa Giáng sinh này, trang web YUNFLIMS có giao diện mới với nền xanh thông, dây đèn và làng tuyết.\n\nTừ nay các tin tức, sự kiện và thông báo của rạp được đăng ở mục Tin tức & ưu đãi. Các mã giảm giá đang dùng được cũng nằm ở đó.",
            ],
            [
                'type' => NewsPost::TYPE_NOTICE,
                'title' => 'Cách nhận vé khi đặt trên web',
                'summary' => 'Đặt vé xong, bạn mở mục Vé của tôi và đưa mã vé cho nhân viên ở quầy.',
                'content' => "Sau khi thanh toán, vé được lưu trong mục Vé của tôi kèm mã để nhân viên quét.\n\nĐến rạp, bạn đưa mã này ở quầy để nhận vé giấy và bắp nước đã đặt.\n\nLưu ý: ghế được giữ {$minutes} phút trong lúc bạn thanh toán. Hết thời gian mà chưa trả tiền, ghế sẽ mở lại cho người khác.",
            ],
            [
                'type' => NewsPost::TYPE_NOTICE,
                'title' => 'Tích điểm đổi mã giảm giá',
                'summary' => 'Thành viên được cộng điểm khi mua vé và bắp nước, đủ điểm thì đổi lấy mã giảm giá.',
                'content' => "Bạn đăng nhập trước khi đặt vé để được cộng điểm vào tài khoản.\n\nSố điểm, hạng thành viên và các mã đổi được đều hiện ở mục Thành viên & điểm.",
            ],
        ];

        foreach ($posts as $index => $post) {
            NewsPost::create($post + ['is_visible' => true, 'published_at' => now()->subMinutes($index)]);
        }
    }
}
