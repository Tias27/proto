{{-- FlashMessage (DESIGN 20): sukses hilang otomatis, gagal tetap sampai ditutup. --}}
@foreach (['success' => 'text-emerald-800 bg-emerald-50 ring-emerald-200', 'status' => 'text-ink-800 bg-white ring-ink-200', 'warning' => 'text-amber-900 bg-amber-50 ring-amber-200', 'error' => 'text-ink-900 bg-ink-100 ring-ink-300'] as $key => $classes)
    @if (session($key))
        <div class="mb-4 flex items-start gap-3 rounded-2xl px-4 py-3 text-sm ring-1 {{ $classes }}" role="{{ $key === 'error' ? 'alert' : 'status' }}" data-dismissible @if($key === 'success') data-autohide @endif>
            <x-icon :name="$key === 'success' ? 'check' : ($key === 'error' || $key === 'warning' ? 'warning' : 'info')" class="h-5 w-5 shrink-0" />
            <div class="flex-1">{{ session($key) }}</div>
            <button type="button" class="text-ink-500 hover:text-ink-800" data-dismiss aria-label="Tutup"><x-icon name="x-mark" class="h-4 w-4" /></button>
        </div>
    @endif
@endforeach
