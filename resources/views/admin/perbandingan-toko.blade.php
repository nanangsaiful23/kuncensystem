@extends('layout.user', ['role' => 'admin', 'title' => 'Perbandingan Toko'])

@section('content')
@php
    $rp  = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $num = fn ($v, $d = 0) => number_format((float) $v, $d, ',', '.');
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
@endphp
<style>
    .pt { font-size:15px; }
    .pt .box-title { font-size:18px; font-weight:700; }
    .pt .hint { color:#666; font-size:13.5px; margin:4px 0 10px; }
    .pt .filter { display:flex; gap:8px; align-items:center; flex-wrap:wrap; margin-top:8px; }
    .pt .filter input { font-size:15px; padding:4px 8px; }
    .pt .cepat a { margin-right:4px; margin-bottom:4px; }
    .pt table.table { font-size:15px; background:#fff; }
    .pt table.table th { background:#f4f4f4; white-space:nowrap; }
    .pt td.n, .pt th.n { text-align:right; white-space:nowrap; }
    .pt tr.grup td { background:#eef3f7; font-weight:700; font-size:13px; letter-spacing:.3px; color:#3c5a73; text-transform:uppercase; }
    .pt tr.utama td { font-weight:700; }
    .pt .sub { display:block; font-size:12px; color:#777; font-weight:normal; }
    .pt .neg { color:#dd4b39; }
    .pt th.toko { border-top:4px solid var(--warna); }
    .pt .titik { display:inline-block; width:10px; height:10px; border-radius:50%; background:var(--warna); margin-right:5px; }
    .pt .bar { height:8px; border-radius:4px; background:var(--warna); opacity:.85; margin-top:3px; }
    .pt .kartu { display:grid; grid-template-columns:repeat(auto-fill, minmax(220px, 1fr)); gap:12px; margin-bottom:14px; }
    .pt .kartu > div { background:#fff; border:1px solid #d2d6de; border-top:4px solid var(--warna); border-radius:4px; padding:10px 14px; }
    .pt .kartu .lbl { font-weight:700; font-size:15px; }
    .pt .kartu .val { font-size:22px; font-weight:700; margin:2px 0; }
    .pt .kartu .ket { font-size:13px; color:#666; }
</style>

<div class="content-wrapper pt">
  <section class="content">
    <div class="box">
      <div class="box-header">
        <h3 class="box-title">Perbandingan Toko</h3>
        <form method="GET" action="{{ route('admin.reports.perbandingan-toko') }}" class="filter">
          <label for="dari" style="margin:0">Dari</label>
          <input type="date" id="dari" name="dari" value="{{ $dari->toDateString() }}" max="{{ date('Y-m-d') }}">
          <label for="sampai" style="margin:0">sampai</label>
          <input type="date" id="sampai" name="sampai" value="{{ $sampai->toDateString() }}" max="{{ date('Y-m-d') }}">
          <button type="submit" class="btn btn-primary btn-sm">Tampilkan</button>
        </form>
        <div class="cepat" style="margin-top:8px">
          @foreach(['hari-ini' => 'Hari ini', 'kemarin' => 'Kemarin', '7-hari' => '7 hari', 'bulan-ini' => 'Bulan ini', 'bulan-lalu' => 'Bulan lalu'] as $k => $label)
            <a class="btn btn-default btn-xs" href="{{ route('admin.reports.perbandingan-toko', $k === 'bulan-ini' ? [] : ['cepat' => $k]) }}">{{ $label }}</a>
          @endforeach
        </div>
        <p class="hint">
          Semua toko dalam satu halaman, tanpa pindah toko. Penjualan dihitung dari nota (sama dengan Laporan Penjualan);
          laba rugi dan posisi kas/piutang/utang dari jurnal masing-masing toko (sama dengan Laba Rugi &amp; Ringkasan Pemilik).
          @isset($detik) <span style="color:#aaa">({{ $detik }} dtk)</span> @endisset
        </p>
      </div>

      <div class="box-body">
      @if($satuToko)
        <p>Baru ada satu toko aktif, belum ada yang dibandingkan.</p>
      @else
        @php
          $periode = $dari->isSameDay($sampai)
              ? $dari->locale('id')->isoFormat('dddd, D MMMM YYYY')
              : $dari->locale('id')->isoFormat('D MMM YYYY') . ' – ' . $sampai->locale('id')->isoFormat('D MMM YYYY');
        @endphp

        {{-- Kartu ringkas per toko --}}
        <div class="kartu">
          @foreach($toko as $t)
            @php $p = $per[$t->id]; @endphp
            <div style="--warna: {{ $t->warna() }}">
              <div class="lbl"><span class="titik"></span>{{ $t->name }}</div>
              <div class="val">{{ $rp($p['omzet_bersih']) }}</div>
              <div class="ket">{{ $num($p['nota']) }} nota &middot; laba kotor {{ $rp($p['laba_kotor']) }} ({{ $num($p['margin'], 1) }}%)</div>
              <div class="ket">porsi penjualan {{ $num($p['porsi'], 1) }}%</div>
            </div>
          @endforeach
          <div style="--warna: #555">
            <div class="lbl">Semua toko</div>
            <div class="val">{{ $rp($total['omzet_bersih']) }}</div>
            <div class="ket">{{ $num($total['nota']) }} nota &middot; laba kotor {{ $rp($total['laba_kotor']) }} ({{ $num($total['margin'], 1) }}%)</div>
            <div class="ket">{{ $periode }}</div>
          </div>
        </div>

        {{-- Tabel perbandingan --}}
        <div class="table-responsive">
          <table class="table table-bordered table-condensed">
            <thead>
              <tr>
                <th>{{ $periode }}</th>
                @foreach($toko as $t)
                  <th class="n toko" style="--warna: {{ $t->warna() }}"><span class="titik"></span>{{ $t->name }}</th>
                @endforeach
                <th class="n">Total</th>
              </tr>
            </thead>
            <tbody>
              @php
                $grup = [
                  'Penjualan (dari nota)' => [
                    ['Penjualan bersih', 'omzet_bersih', 'rp', 'utama', 'sesudah diskon, voucher, retur'],
                    ['Jumlah nota', 'nota', 'num'],
                    ['Rata-rata per nota', 'rata_nota', 'rp'],
                    ['Diskon, voucher & retur', 'diskon_retur', 'rp'],
                    ['Laba kotor', 'laba_kotor', 'rp', 'utama'],
                    ['Margin', 'margin', 'pct'],
                    ['Porsi penjualan', 'porsi', 'pct'],
                  ],
                  'Laba rugi (dari jurnal)' => [
                    ['Penjualan', 'j_penjualan', 'rp'],
                    ['HPP', 'j_hpp', 'rp'],
                    ['Beban', 'j_beban', 'rp'],
                    ['Pendapatan lain', 'j_pendapatan_lain', 'rp'],
                    ['Laba bersih', 'j_laba_bersih', 'rp', 'utama'],
                  ],
                  'Posisi per ' . $sampai->locale('id')->isoFormat('D MMM YYYY') . ' (dari jurnal)' => [
                    ['Kas', 'kas', 'rp'],
                    ['Piutang', 'piutang', 'rp'],
                    ['Persediaan', 'persediaan', 'rp'],
                    ['Utang dagang', 'utang_dagang', 'rp', '', 'termasuk utang antar toko dari transfer stok'],
                  ],
                  'Belanja & stok' => [
                    ['Belanja ke distributor', 'belanja', 'rp_n:belanja_n', '', 'loading biasa'],
                    ['Loading lain', 'loading_lain', 'rp_n:loading_lain_n', '', 'internal & terima transfer'],
                    ['Nilai stok sekarang', 'nilai_stok', 'rp', '', 'stok × harga beli toko itu'],
                    ['Barang berstok', 'berstok', 'num'],
                    ['Stok minus', 'minus', 'num_neg'],
                  ],
                ];
                $tampil = function ($b, $kunci, $format) use ($rp, $num) {
                    $v = $b[$kunci] ?? 0;
                    if (str_starts_with($format, 'rp_n:')) {
                        return $rp($v) . '<span class="sub">' . $num($b[substr($format, 5)] ?? 0) . ' loading</span>';
                    }
                    return match ($format) {
                        'rp'      => '<span class="' . ($v < 0 ? 'neg' : '') . '">' . $rp($v) . '</span>',
                        'pct'     => $num($v, 1) . '%',
                        'num_neg' => '<span class="' . ($v > 0 ? 'neg' : '') . '">' . $num($v) . '</span>',
                        default   => $num($v),
                    };
                };
              @endphp
              @foreach($grup as $judul => $isi)
                <tr class="grup"><td colspan="{{ $toko->count() + 2 }}">{{ $judul }}</td></tr>
                @foreach($isi as $r)
                  @php [$label, $kunci, $format] = $r; $kelas = $r[3] ?? ''; $sub = $r[4] ?? null; @endphp
                  <tr class="{{ $kelas }}">
                    <td>{{ $label }} @if($sub)<span class="sub">{{ $sub }}</span>@endif</td>
                    @foreach($toko as $t)
                      <td class="n">{!! $tampil($per[$t->id], $kunci, $format) !!}</td>
                    @endforeach
                    <td class="n">{!! $tampil($total, $kunci, $format) !!}</td>
                  </tr>
                @endforeach
              @endforeach
            </tbody>
          </table>
        </div>

        {{-- Penjualan per hari / per bulan --}}
        @php $maks = max(1, collect($harian)->flatMap(fn ($h) => $h['toko'])->max() ?? 1); @endphp
        <h4 style="margin-top:22px; font-weight:700;">Penjualan bersih per {{ $harianPer }}</h4>
        <div class="table-responsive">
          <table class="table table-bordered table-condensed">
            <thead>
              <tr>
                <th>{{ $harianPer === 'hari' ? 'Tanggal' : 'Bulan' }}</th>
                @foreach($toko as $t)
                  <th class="toko" style="--warna: {{ $t->warna() }}; min-width:180px;"><span class="titik"></span>{{ $t->name }}</th>
                @endforeach
                <th class="n">Total</th>
              </tr>
            </thead>
            <tbody>
              @foreach(array_reverse($harian, true) as $h)
                <tr>
                  <td style="white-space:nowrap">{{ $h['label'] }}</td>
                  @foreach($toko as $t)
                    @php $v = $h['toko'][$t->id] ?? 0; @endphp
                    <td style="--warna: {{ $t->warna() }}">
                      <div class="n" style="text-align:right">{{ $v ? $rp($v) : '-' }}</div>
                      @if($v > 0)<div class="bar" style="width: {{ max(2, round($v / $maks * 100)) }}%"></div>@endif
                    </td>
                  @endforeach
                  <td class="n"><b>{{ $h['total'] ? $rp($h['total']) : '-' }}</b></td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>

        {{-- Barang terlaris gabungan --}}
        <h4 style="margin-top:22px; font-weight:700;">20 barang terlaris semua toko</h4>
        <p class="hint">Urut dari penjualan gabungan. Kolom stok = stok sekarang di tiap toko, untuk melihat toko mana yang perlu dikirimi barang (Transfer Stok).</p>
        @if(empty($terlaris))
          <p>Belum ada penjualan di periode ini.</p>
        @else
          <div class="table-responsive">
            <table class="table table-bordered table-condensed">
              <thead>
                <tr>
                  <th rowspan="2">Barang</th>
                  @foreach($toko as $t)
                    <th colspan="3" class="toko" style="--warna: {{ $t->warna() }}; text-align:center;"><span class="titik"></span>{{ $t->name }}</th>
                  @endforeach
                  <th rowspan="2" class="n">Total</th>
                </tr>
                <tr>
                  @foreach($toko as $t)
                    <th class="n">Terjual</th><th class="n">Penjualan</th><th class="n">Stok</th>
                  @endforeach
                </tr>
              </thead>
              <tbody>
                @foreach($terlaris as $b)
                  <tr>
                    <td><a href="{{ url('admin/good/' . $b->id . '/detail') }}" target="_blank">{{ $b->nama }}</a></td>
                    @foreach($toko as $t)
                      @php $stokSkr = $b->stok[$t->id] ?? 0; @endphp
                      <td class="n">{{ isset($b->qty[$t->id]) ? $qty($b->qty[$t->id]) . ' ' . $b->satuan : '-' }}</td>
                      <td class="n">{{ isset($b->omzet[$t->id]) ? $rp($b->omzet[$t->id]) : '-' }}</td>
                      <td class="n {{ $stokSkr <= 0 ? 'neg' : '' }}">{{ $qty($stokSkr) . ' ' . $b->satuan_stok }}</td>
                    @endforeach
                    <td class="n"><b>{{ $rp($b->total) }}</b></td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @endif
      @endif
      </div>
    </div>
  </section>
</div>
@endsection
