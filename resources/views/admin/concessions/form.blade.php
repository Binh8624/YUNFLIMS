@extends('layouts.manage')

@section('title', $product->exists ? 'Cập nhật sản phẩm - YUNFLIMS' : 'Thêm sản phẩm - YUNFLIMS')

@section('content')
<div class="container py-5 ys-page-medium">
    <div class="mb-4">
        <span class="hero-kicker">QUẢN LÝ BẮP NƯỚC</span>
        <h1 class="h2 mt-2">{{ $product->exists ? 'Cập nhật sản phẩm' : 'Thêm sản phẩm' }}</h1>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <form method="POST"
          action="{{ $product->exists ? route('admin.concession-products.update', $product) : route('admin.concession-products.store') }}"
          enctype="multipart/form-data"
          class="cinema-panel p-4">
        @csrf
        @if ($product->exists) @method('PUT') @endif

        <div class="mb-3">
            <label for="product-name" class="form-label">Tên sản phẩm *</label>
            <input id="product-name" type="text" name="name" class="form-control" maxlength="150" value="{{ old('name', $product->name) }}" required>
        </div>

        <div class="row g-3">
            <div class="col-md-6">
                <label for="product-category" class="form-label">Loại sản phẩm *</label>
                <select id="product-category" name="category" class="form-select" required>
                    <option value="food" @selected(old('category', $product->category) === 'food')>Đồ ăn</option>
                    <option value="drink" @selected(old('category', $product->category) === 'drink')>Thức uống</option>
                    <option value="combo" @selected(old('category', $product->category) === 'combo')>Combo</option>
                </select>
            </div>
            <div class="col-md-6">
                <label for="product-price" class="form-label">Giá bán (đ) *</label>
                <input id="product-price" type="number" name="price" class="form-control" min="1000" max="5000000" step="1" value="{{ old('price', $product->price !== null ? (int) $product->price : null) }}" required>
            </div>
        </div>

        <div class="my-3">
            <label for="product-description" class="form-label">Mô tả</label>
            <textarea id="product-description" name="description" rows="4" maxlength="5000" class="form-control">{{ old('description', $product->description) }}</textarea>
        </div>

        <div class="mb-3">
            <label for="product-image" class="form-label">Ảnh sản phẩm (JPG, PNG, WebP; tối đa 5 MB)</label>
            <input id="product-image" type="file" name="image" class="form-control" accept="image/jpeg,image/png,image/webp">
            @if ($product->image_path)
                <img src="{{ Storage::disk('public')->url($product->image_path) }}" alt="Ảnh hiện tại của {{ $product->name }}" class="img-thumbnail mt-3 ys-maxw-220">
            @endif
        </div>

        <input type="hidden" name="is_active" value="0">
        <div class="form-check mb-4">
            <input id="product-active" type="checkbox" name="is_active" value="1" class="form-check-input" @checked(old('is_active', $product->is_active))>
            <label for="product-active" class="form-check-label">Đang kinh doanh</label>
        </div>

        <button type="submit" class="btn btn-red">{{ $product->exists ? 'Lưu thay đổi' : 'Tạo sản phẩm' }}</button>
        <a href="{{ route('admin.concession-products.index') }}" class="btn btn-outline-light ms-2">Quay lại</a>
    </form>
</div>
@endsection
