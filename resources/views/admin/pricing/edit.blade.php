@extends('layouts.manage')

@section('title', 'Sửa quy tắc giá - YUNFLIMS')

@section('content')
<div class="container py-4" style="max-width: 1000px">
    <h1 class="h2 fw-bold mb-3">Sửa quy tắc giá</h1>

    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('admin.pricing.update', $pricingRule) }}" class="card bg-dark border-secondary">
        @csrf
        @method('PUT')
        <div class="card-body row g-3">
            @include('admin.pricing._rule-fields', ['rule' => $pricingRule])
            <div class="col-12 d-flex gap-2">
                <button type="submit" class="btn btn-red">Lưu quy tắc</button>
                <a href="{{ route('admin.pricing.index') }}" class="btn btn-outline-light">Quay lại</a>
            </div>
        </div>
    </form>
</div>
@endsection
