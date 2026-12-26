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
                'title' => 'Theo dõi tin tức và ưu đãi của rạp ngay trên web',
                'summary' => 'Sự kiện, thông báo và mã giảm giá của YUNFLIMS nay nằm chung ở mục Tin tức & ưu đãi.',
                'content' => "Từ nay mọi tin của rạp được đăng ở mục Tin tức & ưu đãi trên thanh menu.\n\n# Bạn sẽ thấy gì ở đây\n- Sự kiện sắp diễn ra tại rạp\n- Thông báo về giờ mở cửa, lịch chiếu và cách nhận vé\n- Các mã giảm giá đang dùng được, bấm Chép mã rồi dán vào ô mã giảm giá khi thanh toán\n\nTin mới nhất cũng hiện ngay ở trang chủ.",
            ],
            [
                'type' => NewsPost::TYPE_NOTICE,
                'title' => 'Cách nhận vé khi đặt trên web',
                'summary' => 'Đặt vé xong, bạn mở mục Vé của tôi và đưa mã vé cho nhân viên ở quầy.',
                'content' => "Sau khi thanh toán, vé được lưu trong mục Vé của tôi kèm mã để nhân viên quét.\n\n# Khi đến rạp\n- Mở Vé của tôi và chọn vé của suất sắp xem\n- Đưa mã vé cho nhân viên ở quầy\n- Nhận vé giấy và bắp nước đã đặt\n\n# Lưu ý\nGhế được giữ {$minutes} phút trong lúc bạn thanh toán. Hết thời gian mà chưa trả tiền, ghế sẽ mở lại cho người khác.",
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
