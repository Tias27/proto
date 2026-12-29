<x-app-layout title="Unggah Laporan">
    {{-- Upload Laporan baru (DESIGN 19.3) --}}
    <x-page-header title="Unggah laporan" subtitle="Laporan masuk antrean pemrosesan setelah unggahan berhasil." />
    <div class="max-w-3xl">
        @include('reports.partials.upload-form')
    </div>
</x-app-layout>
