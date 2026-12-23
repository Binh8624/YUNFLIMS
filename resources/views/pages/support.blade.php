
@extends('layouts.app')

@section('title', 'Hỗ trợ khách hàng - YUNFLIMS')

@section('content')
<div class="container py-5">
    <div class="mx-auto ys-page-xwide">
        <div class="text-center mb-5">
            <span class="hero-kicker">Trung tâm hỗ trợ</span>
            <h1 class="text-white fw-bold">Trung tâm hỗ trợ</h1>
            <p class="text-secondary">Giải đáp những câu hỏi thường gặp khi sử dụng YUNFLIMS.</p>
        </div>

        <div class="accordion" id="supportAccordion">
            @php
                $faqs = [
                    ['Làm thế nào để đặt vé?', 'Mở Lịch chiếu hoặc trang của phim, bấm vào giờ chiếu, chọn ghế rồi thanh toán.'],
                    ['Có cần tài khoản để đặt vé không?', 'Có. Bạn đăng ký miễn phí để vé được lưu vào mục Vé của tôi. Không muốn tạo tài khoản, bạn mua vé tại quầy.'],
                    ['Ghế được giữ trong bao lâu?', 'Ghế được giữ '.config('cinema.hold_minutes').' phút để bạn thanh toán, có đồng hồ đếm ngược trên màn hình. Hết giờ mà chưa trả tiền, ghế được mở lại cho người khác.'],
                    ['Vì sao ghế tôi muốn không chọn được?', 'Ghế đó đã bán, đang có người khác giữ, hoặc rạp tạm khóa để sửa. Màu ghế được giải thích ngay phía trên sơ đồ.'],
                    ['Xem lại vé đã mua ở đâu?', 'Đăng nhập rồi mở Vé của tôi. Mỗi vé có mã để đưa cho nhân viên quầy.'],
                    ['Đến rạp thì làm gì?', 'Đưa mã vé trên điện thoại cho nhân viên ở quầy để nhận vé giấy và bắp nước, sau đó vào phòng chiếu bằng vé giấy.'],
                    ['Mua vé học sinh, sinh viên cần gì?', 'Tải ảnh thẻ học sinh, sinh viên hoặc căn cước trước khi thanh toán, và mang thẻ gốc đến quầy khi nhận vé.'],
                    ['Có hủy vé và lấy lại tiền được không?', 'Tùy vé. Mở vé trong mục Vé của tôi, phần hủy vé ghi rõ vé đó tự hủy được đến lúc nào hay cần ra quầy.'],
                    ['Đã trả tiền nhưng chưa thấy vé?', 'Mở đơn trong mục Vé của tôi và bấm Kiểm tra lại thanh toán. Nếu bạn chuyển khoản, hãy chờ nhân viên xác nhận. Vẫn chưa được thì mang mã đặt vé đến quầy.'],
                    ['Phim giới hạn độ tuổi thế nào?', 'Nhãn P, K, T13, T16, T18 trên ảnh phim cho biết ai được xem. Bạn xem giải thích ở trang Phân loại độ tuổi cuối trang web.'],
                    ['Quên mật khẩu thì làm sao?', 'Ở trang đăng nhập, bấm quên mật khẩu, nhập email đã đăng ký rồi làm theo hướng dẫn trong thư.'],
                ];
            @endphp

            @foreach($faqs as $index => $faq)
                <div class="accordion-item border-0 mb-3 rounded overflow-hidden ys-info-card">
                    <h2 class="accordion-header">
                        <button class="accordion-button collapsed fw-semibold ys-info-card"
                                type="button"
                                data-bs-toggle="collapse"
                                data-bs-target="#faq{{ $index }}">
                            {{ $faq[0] }}
                        </button>
                    </h2>
                    <div id="faq{{ $index }}" class="accordion-collapse collapse" data-bs-parent="#supportAccordion">
                        <div class="accordion-body text-secondary ys-info-card is-soft">
                            {{ $faq[1] }}
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="card border-0 mt-5 text-center ys-info-card is-accent">
            <div class="card-body p-4">
                <h4 class="fw-bold">Bạn vẫn cần trợ giúp?</h4>
                <p class="text-secondary">Gọi hoặc đến quầy vé của rạp gần bạn.</p>
                <a href="{{ route('pages.contact') }}" class="btn btn-red px-4">Xem địa chỉ và số điện thoại</a>
            </div>
        </div>
    </div>
</div>
@endsection
