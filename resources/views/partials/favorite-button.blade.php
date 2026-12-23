@auth
    <form
        method="POST"
        action="{{ route('movies.favorite', $movie) }}"
        class="movie-favorite position-absolute top-0 end-0 p-2"
    >
        @csrf

        <button
            type="submit"
            class="btn btn-sm rounded-circle {{ auth()->user()->isFavoriteMovie($movie) ? 'btn-light text-danger' : 'btn-dark border border-light text-light' }}"
            aria-label="{{ auth()->user()->isFavoriteMovie($movie) ? 'Bỏ thích phim' : 'Thêm phim yêu thích' }}"
        >
            <i class="bi {{ auth()->user()->isFavoriteMovie($movie) ? 'bi-heart-fill' : 'bi-heart' }}"></i>
        </button>
    </form>
@endauth
