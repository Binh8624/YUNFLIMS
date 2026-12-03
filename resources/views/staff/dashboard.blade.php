@extends('layouts.app')

@section('title', 'Quầy bán vé - YUNFLIMS')

@section('content')
<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h2 fw-bold mb-1">Quầy bán vé</h1>
            <p class="text-secondary mb-0">Chọn suất chiếu để bán vé và combo tại quầy.</p>
        </div>
        <span class="badge text-bg-secondary">{{ auth()->user()->cinema?->name ?? 'Toàn hệ thống' }}</span>
    </div>

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-4">
            <div class="card bg-dark border-secondary h-100">
                <div class="card-body">
                    <div class="small text-secondary">Đơn tiền mặt hôm nay của bạn</div>
                    <div class="fs-3 fw-bold">{{ $todayStats['orders'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-4">
            <div class="card bg-dark border-secondary h-100">
                <div class="card-body">
                    <div class="small text-secondary">Vé đã bán hôm nay của bạn</div>
                    <div class="fs-3 fw-bold">{{ $todayStats['tickets'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-4">
            <div class="card bg-dark border-secondary h-100">
                <div class="card-body">
                    <div class="small text-secondary">Doanh thu vé và combo hôm nay của bạn</div>
                    <div class="fs-3 fw-bold text-danger">{{ number_format($todayStats['revenue'], 0, ',', '.') }} đ</div>
                </div>
            </div>
        </div>
    </div>

    <form method="GET" action="{{ route('staff.dashboard') }}" class="card bg-dark border-secondary mb-4">
        <div class="card-body row g-3 align-items-end">
            <div class="col-12 col-md-4">
                <label for="date" class="form-label">Ngày chiếu</label>
                <input id="date" type="date" name="date" class="form-control" value="{{ $date }}" min="{{ now()->toDateString() }}">
            </div>
            @if ($cinemas->isNotEmpty())
                <div class="col-12 col-md-4">
                    <label for="cinema_id" class="form-label">Rạp</label>
                    <select id="cinema_id" name="cinema_id" class="form-select">
                        <option value="">Tất cả rạp</option>
                        @foreach ($cinemas as $cinema)
                            <option value="{{ $cinema->id }}" @selected((string) $cinemaId === (string) $cinema->id)>
                                {{ $cinema->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="col-12 col-md-4">
                <button class="btn btn-red w-100" type="submit">Tìm suất chiếu</button>
            </div>
        </div>
    </form>

    <h2 class="h4 fw-bold mb-3">Suất đang mở bán</h2>
    <div class="row g-3">
        @forelse ($showtimes as $showtime)
            <div class="col-12 col-md-6 col-xl-4">
                <article class="card bg-dark border-secondary h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between gap-3">
                            <h3 class="h5 fw-bold">{{ $showtime->movie->title }}</h3>
                            <span class="badge text-bg-danger">{{ $showtime->format?->name ?? '2D' }}</span>
                        </div>
                        <p class="text-secondary mb-3">
                            {{ $showtime->room->cinema->name }} · {{ $showtime->room->name }}<br>
                            {{ $showtime->starts_at->format('H:i') }}–{{ $showtime->ends_at->format('H:i') }}
                        </p>
                        <a class="btn btn-red w-100" href="{{ route('staff.pos.showtimes.show', $showtime) }}">
                            Chọn ghế và combo
                        </a>
                    </div>
                </article>
            </div>
        @empty
            <div class="col-12">
                <div class="alert alert-secondary">Không có suất chiếu phù hợp trong ngày đã chọn.</div>
            </div>
        @endforelse
    </div>

    <section class="mt-5">
        <h2 class="h4 fw-bold mb-3">Đơn gần đây của bạn</h2>
        <div class="table-responsive">
            <table class="table table-dark table-hover align-middle">
                <thead>
                    <tr>
                        <th>Mã đơn</th>
                        <th>Phim / suất</th>
                        <th>Ghế</th>
                        <th>Tổng vé</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($todaySales as $sale)
                        <tr>
                            <td>{{ $sale->booking_code }}</td>
                            <td>{{ $sale->showtime->movie->title }} · {{ $sale->showtime->starts_at->format('H:i') }}</td>
                            <td>{{ $sale->booking_seats_count }}</td>
                            <td>{{ number_format((float) $sale->total_amount, 0, ',', '.') }} đ</td>
                            <td class="text-end">
                                <a class="btn btn-sm btn-outline-light" href="{{ route('staff.pos.receipt', $sale) }}">In lại</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary">Chưa có đơn bán hôm nay.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
