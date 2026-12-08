@extends('layouts.app')

@section('title', 'Quản lý bắp nước - YUNFLIMS')

@section('content')
<div class="container py-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <span class="hero-kicker">QUẢN LÝ SẢN PHẨM</span>
            <h1 class="h2 mt-2 mb-0">Đồ ăn, thức uống và combo</h1>
        </div>
        <a href="{{ route('admin.concession-products.create') }}" class="btn btn-red">Thêm sản phẩm</a>
    </div>

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <form method="GET" class="row g-2 mb-4">
        <div class="col-md-5">
            <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control" placeholder="Tìm tên sản phẩm" aria-label="Tìm tên sản phẩm">
        </div>
        <div class="col-md-3">
            <select name="category" class="form-select" aria-label="Lọc loại sản phẩm">
                <option value="">Tất cả loại</option>
                <option value="food" @selected(($filters['category'] ?? '') === 'food')>Đồ ăn</option>
                <option value="drink" @selected(($filters['category'] ?? '') === 'drink')>Thức uống</option>
                <option value="combo" @selected(($filters['category'] ?? '') === 'combo')>Combo</option>
            </select>
        </div>
        <div class="col-md-2">
            <select name="status" class="form-select" aria-label="Lọc trạng thái">
                <option value="">Mọi trạng thái</option>
                <option value="active" @selected(($filters['status'] ?? '') === 'active')>Đang bán</option>
                <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Ngừng bán</option>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-outline-light flex-fill">Lọc</button>
            <a href="{{ route('admin.concession-products.index') }}" class="btn btn-outline-secondary">Xóa</a>
        </div>
    </form>

    <div class="table-responsive cinema-panel p-3">
        <table class="table table-dark table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Sản phẩm</th>
                    <th>Loại</th>
                    <th class="text-end">Giá</th>
                    <th class="text-end">Tồn kho</th>
                    <th>Trạng thái</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($products as $product)
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-3">
                                @if ($product->image_path)
                                    <img src="{{ Storage::disk('public')->url($product->image_path) }}" alt="" width="56" height="56" class="rounded object-fit-cover">
                                @else
                                    <span class="d-inline-flex align-items-center justify-content-center rounded bg-secondary" style="width:56px;height:56px" aria-hidden="true"><i class="bi bi-cup-straw"></i></span>
                                @endif
                                <div>
                                    <strong>{{ $product->name }}</strong>
                                    @if ($product->description)
                                        <div class="small text-secondary">{{ \Illuminate\Support\Str::limit($product->description, 90) }}</div>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td>{{ ['food' => 'Đồ ăn', 'drink' => 'Thức uống', 'combo' => 'Combo'][$product->category] }}</td>
                        <td class="text-end">{{ number_format((float) $product->price, 0, ',', '.') }} đ</td>
                        <td class="text-end">{{ number_format((int) $product->stock_quantity, 0, ',', '.') }}</td>
                        <td>
                            <span class="badge {{ $product->is_active ? 'bg-success' : 'bg-secondary' }}">
                                {{ $product->is_active ? 'Đang bán' : 'Ngừng bán' }}
                            </span>
                        </td>
                        <td class="text-end">
                            <a href="{{ route('admin.concession-products.edit', $product) }}" class="btn btn-sm btn-outline-light">Chỉnh sửa</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-secondary py-5">Chưa có sản phẩm phù hợp.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $products->links() }}</div>
</div>
@endsection
