{{-- Laporan harga beli antarsatuan tidak cocok (App\Services\HargaBeliDasar::laporanTidakCocok) --}}
<?php
    $rp = function ($v) {
        $s = number_format((float) $v, 2, ',', '.');
        return rtrim(rtrim($s, '0'), ',');
    };
?>
<div class="content-wrapper">
  @include('layout' . '.alert-message', ['type' => $default['type'], 'data' => $default['data'], 'color' => $default['color']])

  <section class="content">
    @include('layout.menu-halaman', ['menu' => 'cek-harga'])
    <div class="box">
      <div class="box-header">
        <h3 class="box-title">{{ $default['page_name'] }} &mdash; {{ \App\Services\TokoAktif::nama() }}</h3>
        <p style="margin:8px 0 0; color:#555;">
          Harga beli tiap satuan seharusnya = <b>harga beli dasar</b> (per kg/pcs, dari satuan dasar barang) &times; isi satuan.
          Di bawah ini {{ $barang->count() }} barang yang punya satuan dengan selisih lebih dari {{ $rp($toleransi) }}% (dan lebih dari Rp1).
          Laporan saja: tidak ada yang diubah. Perbaiki lewat <i>Ubah Harga</i> barang atau Tambah Loading
          (saat disimpan, semua satuan mengikuti harga dasar). Saat itu jurnal selisih persediaan memakai harga dasar barang (satuan bertanda &#9733;).
        </p>
      </div>
      <div class="box-body" style="overflow-x:auto; color:black;">
        @if($barang->isEmpty())
          <div class="alert alert-success">Semua barang cocok: harga beli antarsatuannya sesuai harga dasar.</div>
        @else
        <table class="table table-bordered table-condensed" id="tabel-tidak-cocok">
          <thead>
            <tr>
              <th>No</th>
              <th>Barang</th>
              <th>Harga dasar</th>
              <th>Satuan</th>
              <th class="text-right">Isi</th>
              <th class="text-right">Harga beli sekarang</th>
              <th class="text-right">Per kg/pcs</th>
              <th class="text-right">Seharusnya</th>
              <th class="text-right">Selisih</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            @foreach($barang as $n => $b)
              @foreach($b['satuan'] as $k => $s)
                <tr @if(! $s['cocok']) style="background:#fdecea;" @endif>
                  @if($k === 0)
                    <td rowspan="{{ count($b['satuan']) }}">{{ $n + 1 }}</td>
                    <td rowspan="{{ count($b['satuan']) }}">
                      {{ $b['nama'] }} <small class="text-muted">(id {{ $b['good_id'] }})</small>
                      @if($b['discontinued'])<br><span class="label label-default">discontinued</span>@endif
                    </td>
                    <td rowspan="{{ count($b['satuan']) }}">{{ $rp($b['dasar']) }} / {{ $b['per'] }}</td>
                  @endif
                  <td>{{ $s['nama'] }} @if($s['dasar'])<span title="satuan dasar: sumber harga dasar">&#9733;</span>@endif</td>
                  <td class="text-right">{{ $rp($s['isi']) }}</td>
                  <td class="text-right">{{ $rp($s['harga']) }}</td>
                  <td class="text-right">{{ $rp($s['per_dasar']) }}</td>
                  <td class="text-right">{{ $rp($s['harusnya']) }}</td>
                  <td class="text-right">{{ $s['cocok'] ? '' : $rp($s['harga'] - $s['harusnya']) }}</td>
                  @if($k === 0)
                    <td rowspan="{{ count($b['satuan']) }}"><a href="{{ url('/admin/good/' . $b['good_id'] . '/editPrice') }}" class="btn btn-xs btn-warning" target="_blank">Ubah Harga</a></td>
                  @endif
                </tr>
              @endforeach
            @endforeach
          </tbody>
        </table>
        @endif
      </div>
    </div>
  </section>
</div>
