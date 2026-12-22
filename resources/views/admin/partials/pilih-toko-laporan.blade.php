{{--
    Pilihan toko laporan: toko aktif atau gabungan semua toko (?toko=semua).
    Hanya tampil untuk admin semua toko dengan lebih dari satu toko aktif.
    Pakai: @include('admin.partials.pilih-toko-laporan', ['semua' => $semua])
--}}
@if(\App\Services\SemuaToko::tampil())
@php
    $tokoSemua = \App\Services\SemuaToko::toko();
    $qs = request()->except(['toko', 'page']);
@endphp
<div class="pilih-toko-laporan" style="display:flex;flex-wrap:wrap;align-items:center;gap:.6rem;margin:0 0 1.2rem;font-size:1.4rem;">
    <span style="color:#64748b;">Toko:</span>
    <a href="{{ url()->current() . ($qs ? '?' . http_build_query($qs) : '') }}"
       style="padding:.4rem 1.2rem;border-radius:999px;border:1px solid #cbd5e1;text-decoration:none;{{ $semua ? 'color:#334155;background:#fff;' : 'color:#fff;background:#2563eb;border-color:#2563eb;' }}">
        {{ \App\Services\TokoAktif::nama() }}
    </a>
    <a href="{{ url()->current() . '?' . http_build_query($qs + ['toko' => 'semua']) }}"
       style="padding:.4rem 1.2rem;border-radius:999px;border:1px solid #cbd5e1;text-decoration:none;{{ $semua ? 'color:#fff;background:#2563eb;border-color:#2563eb;' : 'color:#334155;background:#fff;' }}">
        Semua Toko ({{ $tokoSemua->count() }})
    </a>
    @if($semua)
        <span style="color:#64748b;">Gabungan {{ $tokoSemua->pluck('name')->join(', ', ' dan ') }}.</span>
    @endif
</div>
@endif
