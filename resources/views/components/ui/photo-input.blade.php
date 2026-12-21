@props(['id', 'name', 'required' => false])
{{-- Ô chọn ảnh có chữ tiếng Việt (nút chọn tệp mặc định của trình duyệt có thể hiện chữ tiếng Anh). --}}
<div class="d-flex flex-wrap align-items-center gap-2" data-photo-input>
    <label class="btn btn-sm btn-outline-light mb-0" for="{{ $id }}"><i class="bi bi-camera me-1" aria-hidden="true"></i>Chọn hoặc chụp ảnh</label>
    <input type="file" id="{{ $id }}" name="{{ $name }}" accept="image/jpeg,image/png,image/webp" class="visually-hidden" @if ($required) required @endif>
    <span class="small text-secondary" data-photo-name>Chưa chọn ảnh</span>
</div>
@once
    <script>
        document.addEventListener('change', (event) => {
            const input = event.target.closest('[data-photo-input] input[type=file]');
            if (!input) return;
            const label = input.closest('[data-photo-input]').querySelector('[data-photo-name]');
            label.textContent = input.files.length ? input.files[0].name : 'Chưa chọn ảnh';
        });
    </script>
@endonce
