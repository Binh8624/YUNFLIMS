<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ConcessionProduct;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ConcessionProductController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'in:food,drink,combo'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);
        $products = ConcessionProduct::query()
            ->when(
                ! empty($filters['search']),
                fn ($query) => $query->where('name', 'like', '%'.trim($filters['search']).'%')
            )
            ->when(
                ! empty($filters['category']),
                fn ($query) => $query->where('category', $filters['category'])
            )
            ->when(
                isset($filters['status']),
                fn ($query) => $query->where('is_active', $filters['status'] === 'active')
            )
            ->orderBy('category')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('admin.concessions.index', compact('products', 'filters'));
    }

    public function create()
    {
        return view('admin.concessions.form', [
            'product' => new ConcessionProduct(['is_active' => true]),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateProduct($request);
        $imagePath = $this->storeImage($request);

        ConcessionProduct::create([
            ...$data,
            'image_path' => $imagePath,
        ]);

        return redirect()->route('admin.concession-products.index')
            ->with('success', 'Đã thêm sản phẩm.');
    }

    public function edit(ConcessionProduct $concessionProduct)
    {
        return view('admin.concessions.form', [
            'product' => $concessionProduct,
        ]);
    }

    public function update(Request $request, ConcessionProduct $concessionProduct)
    {
        $data = $this->validateProduct($request);
        $imagePath = $this->storeImage($request);

        if ($imagePath !== null) {
            $data['image_path'] = $imagePath;
        }

        $concessionProduct->update($data);

        return redirect()->route('admin.concession-products.index')
            ->with('success', 'Đã cập nhật sản phẩm.');
    }

    private function validateProduct(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', \Illuminate\Validation\Rule::unique('concession_products', 'name')->ignore($request->route()?->parameter('concession_product'))],
            'category' => ['required', 'in:food,drink,combo'],
            'description' => ['nullable', 'string', 'max:5000'],
            'price' => ['required', 'integer', 'min:1000', 'max:5000000'],
            'is_active' => ['required', 'boolean'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'name.unique' => 'Đã có sản phẩm cùng tên.',
            'price.integer' => 'Giá bán phải là số tiền nguyên (đồng).',
            'price.min' => 'Giá bán tối thiểu 1.000 đ.',
            'price.max' => 'Giá bán tối đa 5.000.000 đ.',
            'image.image' => 'Ảnh sản phẩm phải là tệp hình ảnh hợp lệ.',
            'image.max' => 'Ảnh sản phẩm không được vượt quá 5 MB.',
        ]);
        unset($data['image']);

        return $data;
    }

    private function storeImage(Request $request): ?string
    {
        if (! $request->hasFile('image')) {
            return null;
        }

        $path = Storage::disk('public')->putFile('concessions', $request->file('image'));

        if (! is_string($path) || $path === '') {
            throw new \RuntimeException('Không thể lưu ảnh sản phẩm vào kho lưu trữ.');
        }

        return $path;
    }
}
