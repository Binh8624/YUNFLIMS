@extends('layouts.manage')

@section('title', 'Lịch chiếu - YUNFLIMS')

@section('content')
<div class="container py-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <span class="hero-kicker">LỊCH CHIẾU TẠI RẠP</span>
            <h1 class="h3 mt-2 mb-0">Lịch chiếu {{ $date->format('d/m/Y') }}</h1>
        </div>
    </div>

    @if ($errors->any())<div class="alert alert-danger" role="alert">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

    <form method="GET" class="row g-2 align-items-end mb-4">
        <div class="col-sm-3">
            <label for="date" class="form-label small text-secondary">Ngày</label>
            <input type="date" id="date" name="date" class="form-control" value="{{ $date->toDateString() }}">
        </div>
        <div class="col-sm-4">
            <label for="movie_id" class="form-label small text-secondary">Phim</label>
            <select id="movie_id" name="movie_id" class="form-select">
                <option value="">Tất cả phim</option>
                @foreach ($movies as $movie)
                    <option value="{{ $movie->id }}" @selected(($filters['movie_id'] ?? null) == $movie->id)>{{ $movie->title }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-sm-3">
            <label for="room_id" class="form-label small text-secondary">Phòng</label>
            <select id="room_id" name="room_id" class="form-select">
                <option value="">Tất cả phòng</option>
                @foreach ($rooms as $room)
                    <option value="{{ $room->id }}" @selected(($filters['room_id'] ?? null) == $room->id)>{{ $room->cinema?->name }} · {{ $room->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-sm-2 d-grid">
            <button class="btn btn-red" type="submit">Lọc</button>
        </div>
    </form>

    @if ($showtimes->isEmpty())
        <div class="alert alert-secondary">Không có suất chiếu nào phù hợp.</div>
    @else
        <div class="table-responsive">
            <table class="table table-dark table-hover align-middle">
                <thead>
                    <tr><th>Giờ</th><th>Phim</th><th>Định dạng</th><th>Rạp / Phòng</th><th>Trạng thái</th><th class="text-end">Đã bán / Đang giữ / Tổng</th><th></th></tr>
                </thead>
                <tbody>
                    @foreach ($showtimes as $showtime)
                        @php($capacity = (int) ($capacities[$showtime->room_id] ?? 0))
                        <tr>
                            <td>{{ $showtime->starts_at->format('H:i') }} - {{ $showtime->ends_at?->format('H:i') }}</td>
                            <td>{{ $showtime->movie?->title }}</td>
                            <td>{{ $showtime->format?->name ?? '—' }}</td>
                            <td>{{ $showtime->room?->cinema?->name }} · {{ $showtime->room?->name }}</td>
                            <td>
                                @if ($showtime->status !== 'scheduled')
                                    <span class="badge bg-danger">Đã hủy</span>
                                @elseif ($showtime->ends_at && $showtime->ends_at->isPast())
                                    <span class="badge bg-secondary">Đã chiếu</span>
                                @elseif ($showtime->starts_at->isPast())
                                    <span class="badge bg-info text-dark">Đang chiếu</span>
                                @else
                                    <span class="badge bg-success">Sắp chiếu</span>
                                @endif
                            </td>
                            <td class="text-end">{{ $showtime->sold_seats_count }} / {{ $showtime->held_seats_count }} / {{ $capacity }}</td>
                            <td class="text-end">
                                <a href="{{ route('staff.schedule.seats', $showtime) }}" class="btn btn-sm btn-outline-light">Sơ đồ ghế</a>
                                @can('sell-tickets')
                                    @if ($showtime->status === 'scheduled' && $showtime->starts_at->isFuture())
                                        <a href="{{ route('staff.pos.index', ['cinema_id' => $showtime->room?->cinema_id, 'showtime_id' => $showtime->id]) }}" class="btn btn-sm btn-red">Bán vé</a>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
