{{--
  Stok satu barang di semua toko aktif (admin semua toko, SemuaToko::tampil()).
  $stok   : store_id => baris good_stocks (dari SemuaToko::stok()), boleh kosong
  $satuan : kode satuan stok (opsional)
  Toko aktif diberi bingkai; stok 0/minus abu-abu/merah.
--}}
@include('layout.good.semua-toko-css')
<div class="stok-semua-toko" title="Stok di semua toko">
  @foreach(\App\Services\SemuaToko::toko() as $tokoStok)
    @php $nStok = (float) ($stok[$tokoStok->id]->last_stock ?? 0); @endphp
    <span class="sst-chip {{ (int) $tokoStok->id === tokoAktif() ? 'aktif' : '' }} {{ $nStok < 0 ? 'minus' : ($nStok == 0 ? 'habis' : '') }}"
          style="--sst: {{ $tokoStok->warna() }}" title="Stok di {{ $tokoStok->name }}{{ (int) $tokoStok->id === tokoAktif() ? ' (toko aktif)' : '' }}">
      <i></i>{{ $tokoStok->code ?: $tokoStok->name }} <b>{{ $nStok }}</b>{{ !empty($satuan) ? ' ' . $satuan : '' }}
    </span>
  @endforeach
</div>
