@extends('layouts.app')

@section('title', 'Đặt lại mật khẩu - YUNFLIMS')

@section('content')
<div class="container account-shell">
    <div class="account-card">
        <div class="text-center mb-4">
            <span class="hero-kicker">RẠP CHIẾU PHIM YUNFLIMS</span>
            <h1 class="mt-2 mb-2">Đặt mật khẩu mới</h1>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <form action="{{ route('password.update') }}" method="POST">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div class="mb-3">
                <label for="reset-email" class="form-label">Email</label>
                <input id="reset-email" type="email" name="email" class="form-control"
                       value="{{ old('email', $email) }}" required autocomplete="username">
            </div>
            <div class="mb-3">
                <label for="reset-password" class="form-label">Mật khẩu mới</label>
                <input id="reset-password" type="password" name="password" class="form-control"
                       required minlength="8" autocomplete="new-password">
            </div>
            <div class="mb-4">
                <label for="reset-password-confirmation" class="form-label">Nhập lại mật khẩu mới</label>
                <input id="reset-password-confirmation" type="password" name="password_confirmation"
                       class="form-control" required minlength="8" autocomplete="new-password">
            </div>
            <button class="btn btn-red w-100 py-2" type="submit">Đặt lại mật khẩu</button>
        </form>
    </div>
</div>
@endsection
