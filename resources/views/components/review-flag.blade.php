@props(['reason' => null])
{{-- ReviewFlag (DESIGN 20): "Perlu review manusia" dengan ikon mata, bukan bagian dari tiga klasifikasi. --}}
<span {{ $attributes->merge(['class' => 'badge text-sky-800 bg-sky-50 ring-sky-200']) }} @if($reason) title="{{ $reason }}" @endif>
    <x-icon name="eye" class="h-3.5 w-3.5" /><span>{{ \App\Support\Ui::reviewLabel() }}</span>
</span>
