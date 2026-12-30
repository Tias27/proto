{{--
    Teks hasil perbedaan per kata (FR-REV-02). $ops: daftar [same|del|add, teks]; $side: 'del' untuk revisi asal
    (kata yang dihapus dicoret), 'add' untuk revisi tujuan (kata yang ditambah disorot). Tidak hanya warna: <del> dicoret.
--}}
@foreach ($ops as [$op, $text])
    @if ($op === 'same')
        {{ $text }}
    @elseif ($op === $side && $side === 'del')
        <del class="rounded bg-red-200/70 px-0.5 text-red-900">{{ $text }}</del>
    @elseif ($op === $side)
        <ins class="rounded bg-emerald-200/70 px-0.5 font-medium text-emerald-900 no-underline">{{ $text }}</ins>
    @endif
@endforeach
