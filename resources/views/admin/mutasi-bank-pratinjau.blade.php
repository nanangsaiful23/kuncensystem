@extends('layout.user', ['role' => 'admin', 'title' => 'Periksa Mutasi Bank'])

@section('content')
@php
    $rp = fn ($v) => number_format((float) $v, 0, ',', '.');
    $cek = $data['cek'];
    $baris = $data['baris'];
    $baru = count(array_filter($baris, fn ($b) => ! $b['sudah_ada']));
    $periksa = count(array_filter($baris, fn ($b) => ! empty($b['periksa'])));
@endphp
<style>
    .mbp { font-size:15px; }
    .mbp .box-title { font-size:18px; font-weight:700; }
    .mbp .kartu { display:grid; grid-template-columns:repeat(auto-fill, minmax(200px, 1fr)); gap:10px; margin-bottom:12px; }
    .mbp .kartu > div { background:#fff; border:1px solid #d2d6de; border-radius:4px; padding:8px 12px; }
    .mbp .kartu .lbl { color:#666; font-size:13px; }
    .mbp .kartu .val { font-size:19px; font-weight:700; }
    .mbp table.table { background:#fff; font-size:14px; }
    .mbp table.table th { background:#f4f4f4; white-space:nowrap; }
    .mbp td.n, .mbp th.n { text-align:right; white-space:nowrap; }
    .mbp .masuk { color:#00a65a; font-weight:700; }
    .mbp .keluar { color:#dd4b39; font-weight:700; }
    .mbp tr.periksa td { background:#fdecea; }
    .mbp tr.sudah td { color:#999; }
    .mbp .tag { font-size:11px; padding:1px 6px; border-radius:3px; background:#eee; color:#666; white-space:nowrap; }
    .mbp .tag.merah { background:#dd4b39; color:#fff; }
    .mbp .aksi-bawah { position:sticky; bottom:0; background:#fff; padding:10px 0; border-top:1px solid #ddd; display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
</style>

<div class="content-wrapper"><section class="content mbp">
    <div class="box box-primary">
        <div class="box-header with-border">
            <h3 class="box-title">Periksa hasil bacaan · {{ $akun?->code }} {{ $akun?->name }} <small>· {{ $namaToko }}</small></h3>
            <p style="color:#666;margin:4px 0 0">{{ $data['sumber'] }} @if($data['ai']) · dibaca AI ({{ $data['ai']['model'] }}) @endif</p>
        </div>
        <div class="box-body">
            <div class="kartu">
                <div><div class="lbl">Baris terbaca</div><div class="val">{{ count($baris) }}</div><div class="lbl">{{ $baru }} baru, {{ count($baris) - $baru }} sudah pernah diunggah</div></div>
                <div><div class="lbl">Total masuk</div><div class="val masuk">{{ $rp($cek['total_masuk']) }}</div></div>
                <div><div class="lbl">Total keluar</div><div class="val keluar">{{ $rp($cek['total_keluar']) }}</div></div>
                @if($cek['saldo_awal'] !== null)
                    <div><div class="lbl">Saldo awal &rarr; akhir</div><div class="val" style="font-size:16px">{{ $rp($cek['saldo_awal']) }} &rarr; {{ $rp($cek['saldo_akhir']) }}</div></div>
                @endif
            </div>

            @if($cek['berantai'] && $cek['salah'] === 0 && $cek['total_cocok'] !== false)
                <div class="alert alert-success"><i class="fa fa-check"></i> Hitungan saldo cocok di semua baris: saldo sebelumnya + masuk − keluar = saldo sesudahnya.</div>
            @elseif($cek['berantai'] && $cek['salah'] > 0)
                <div class="alert alert-danger"><i class="fa fa-warning"></i> {{ $cek['salah'] }} baris hitungan saldonya tidak pas (merah). Cocokkan dengan file aslinya; kalau salah baca, unggah ulang (mis. file CSV/Excel atau foto yang lebih jelas).</div>
            @elseif($cek['total_cocok'] === false)
                <div class="alert alert-danger"><i class="fa fa-warning"></i> Saldo awal + masuk − keluar = {{ $rp($cek['saldo_hitung']) }}, tidak sama dengan saldo akhir {{ $rp($cek['saldo_akhir']) }}. Ada baris yang terlewat atau salah baca.</div>
            @elseif($cek['total_cocok'] === true)
                <div class="alert alert-success"><i class="fa fa-check"></i> Saldo awal + masuk − keluar sama dengan saldo akhir.</div>
            @else
                <div class="alert alert-warning">File ini tidak punya kolom saldo, jadi hasil bacaan tidak bisa dicek otomatis. Cocokkan total masuk/keluar dengan aplikasi bank.</div>
            @endif
            @if(! empty($data['catatan']))<div class="alert alert-info">Catatan pembaca: {{ $data['catatan'] }}</div>@endif

            <table class="table table-bordered table-condensed">
                <tr><th>#</th><th>Tanggal</th><th>Keterangan</th><th class="n">Masuk</th><th class="n">Keluar</th><th class="n">Saldo</th><th></th></tr>
                @foreach($baris as $i => $b)
                    <tr class="{{ ! empty($b['periksa']) ? 'periksa' : '' }} {{ $b['sudah_ada'] ? 'sudah' : '' }}">
                        <td>{{ $i + 1 }}</td>
                        <td style="white-space:nowrap">{{ \Carbon\Carbon::parse($b['tanggal'])->format('d/m/Y') }} <small>{{ $b['waktu'] }}</small></td>
                        <td>{{ $b['keterangan'] }}</td>
                        <td class="n masuk">{{ $b['arah'] === 'masuk' ? $rp($b['jumlah']) : '' }}</td>
                        <td class="n keluar">{{ $b['arah'] === 'keluar' ? $rp($b['jumlah']) : '' }}</td>
                        <td class="n">{{ $b['saldo'] !== null ? $rp($b['saldo']) : '' }}</td>
                        <td>
                            @if(! empty($b['periksa']))<span class="tag merah">saldo tidak pas</span>@endif
                            @if($b['sudah_ada'])<span class="tag">sudah ada</span>@endif
                        </td>
                    </tr>
                @endforeach
            </table>

            <div class="aksi-bawah">
                <form method="POST" action="{{ route('admin.mutasi-bank.simpan') }}" @if($periksa) onsubmit="return confirm('Ada {{ $periksa }} baris yang hitungan saldonya tidak pas. Tetap simpan?')" @endif>
                    @csrf
                    <button class="btn btn-success" @disabled($baru === 0)><i class="fa fa-save"></i> Simpan {{ $baru }} mutasi baru</button>
                </form>
                <a href="{{ route('admin.mutasi-bank', ['akun' => $data['akun']]) }}" class="btn btn-default">Batal</a>
            </div>
        </div>
    </div>
</section></div>
@endsection
