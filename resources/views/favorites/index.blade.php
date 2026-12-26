@extends('layouts.app')

@section('title', 'Phim yêu thích - YUNFLIMS')

@section('content')
<div class="container py-5">
    <x-page-heading kicker="TÀI KHOẢN CỦA BẠN" title="Phim yêu thích">
        <a href="{{ route('profile') }}" class="btn btn-outline-light">Quay lại hồ sơ</a>
    </x-page-heading>

    @if ($favorites->isEmpty())
        <div class="cinema-panel p-5 text-center">
            <i class="bi bi-heart display-4 text-danger d-block mb-3"></i>
            <h3 class="mb-2">Chưa có phim yêu thích</h3>
            <p class="text-secondary mb-0">Lưu lại những bộ phim bạn muốn theo dõi để dễ đặt vé sau này.</p>
        </div>
    @else
        <div class="row g-4">
            @foreach ($favorites as $movie)
                <div class="col-md-6 col-lg-4">
                    @include('partials.movie-card', ['movie' => $movie])
                </div>
            @endforeach
        </div>

        <div class="mt-4 d-flex justify-content-center">
            {{ $favorites->links() }}
        </div>
    @endif
</div>
@endsection
