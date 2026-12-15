{{--
  Detail Barang, admin semua toko: stok dan harga barang ini di tiap toko.
  $semua['stok']  : store_id => baris good_stocks
  $semua['harga'] : good_unit_id => store_id => ['beli', 'jual', 'ikut']
--}}
@include('layout.good.semua-toko-css')
@php
    $lihatBeli = canMenu('info.laba');
    $satuanDasar = $good->base_unit()->unit->code ?? '';
@endphp
<div class="col-sm-12" style="margin-top: 14px;">
  <div style="background:#fff; border:1px solid #d2d6de; border-radius:10px; padding:10px 14px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
      <h4 style="margin:4px 0;">Di semua toko</h4>
      <a href="{{ url($role . '/good/' . $good->id . '/editPrice') }}" class="btn btn-warning btn-sm" target="_blank()">Ubah harga (bisa sekaligus semua toko)</a>
    </div>
    <p style="color:#666; margin:0 0 8px; font-size:13px;">
      Nama, barcode, kategori, jenis, merek, dan satuan sama untuk semua toko. Stok dan harga milik masing-masing toko.
    </p>
    <div class="table-responsive">
      <table class="table table-bordered table-condensed" style="margin-bottom:4px;">
        <thead>
          <tr style="background:#f4f4f4;">
            <th>Toko</th>
            <th style="text-align:right;">Sisa stok</th>
            <th style="text-align:right;">Total loading</th>
            <th style="text-align:right;">Total keluar</th>
            <th>Loading terakhir</th>
            <th>Transaksi terakhir</th>
            @foreach($good->good_units as $unit)
              <th style="text-align:right;">Harga {{ $unit->unit->name }}</th>
            @endforeach
          </tr>
        </thead>
        <tbody>
          @foreach(\App\Services\SemuaToko::toko() as $tokoDetail)
            @php
              $s = $semua['stok'][$tokoDetail->id] ?? null;
              $aktifDetail = (int) $tokoDetail->id === tokoAktif();
              $sisa = (float) ($s->last_stock ?? 0);
            @endphp
            <tr @if($aktifDetail) style="background:#fffbea; font-weight:600;" @endif>
              <td style="white-space:nowrap;">
                <span class="sst-harga" style="--sst: {{ $tokoDetail->warna() }}; font-size:14px; color:#222; margin:0;"><i></i>{{ $tokoDetail->name }}</span>
                @if($aktifDetail) <small style="color:#888;">(toko aktif)</small> @endif
              </td>
              <td style="text-align:right; white-space:nowrap; {{ $sisa < 0 ? 'color:#dd4b39;' : '' }}">{{ $sisa . ' ' . $satuanDasar }}</td>
              <td style="text-align:right;">{{ (float) ($s->total_loading ?? 0) }}</td>
              <td style="text-align:right;">{{ (float) ($s->total_transaction ?? 0) }}</td>
              <td>{{ !empty($s->last_loading) ? displayDate($s->last_loading) : '-' }}</td>
              <td>{{ !empty($s->last_transaction) ? displayDate($s->last_transaction) : '-' }}</td>
              @foreach($good->good_units as $unit)
                @php $h = $semua['harga'][$unit->id][$tokoDetail->id] ?? null; @endphp
                <td style="text-align:right; white-space:nowrap;">
                  @if($h)
                    {{ showRupiah($h['jual']) }}
                    @if($lihatBeli)<br><small style="color:#666; font-weight:normal;">beli {{ showRupiah($h['beli']) }}</small>@endif
                    @if($h['ikut'])<br><small style="color:#888; font-weight:normal;" title="Toko ini belum punya harga sendiri untuk satuan ini, jadi mengikuti harga {{ \App\Services\TokoAktif::toko(\App\Services\TokoAktif::BAWAAN)?->name }}">ikut {{ \App\Services\TokoAktif::toko(\App\Services\TokoAktif::BAWAAN)?->code ?: "toko 1" }}</small>@endif
                  @else
                    -
                  @endif
                </td>
              @endforeach
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </div>
</div>
