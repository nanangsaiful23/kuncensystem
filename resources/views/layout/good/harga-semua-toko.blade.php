{{--
  Harga satu satuan di toko lain yang BEDA dengan toko aktif (admin semua toko).
  $harga : store_id => ['beli', 'jual', 'ikut'] (satu baris dari SemuaToko::harga())
  $beli  : tampilkan harga beli juga (canMenu('info.laba'))
  Harga yang sama tidak ditampilkan.
--}}
@include('layout.good.semua-toko-css')
@foreach(\App\Services\SemuaToko::bedaDari($harga ?? [], tokoAktif()) as $bedaHarga)
  @if($beli || $bedaHarga['beda_jual'])
    <div class="sst-harga" style="--sst: {{ $bedaHarga['toko']->warna() }}" title="Harga di {{ $bedaHarga['toko']->name }}">
      <i></i>{{ $bedaHarga['toko']->code ?: $bedaHarga['toko']->name }}: {{ showRupiah($bedaHarga['jual']) }}@if($beli) &middot; beli {{ showRupiah($bedaHarga['beli']) }}@endif
    </div>
  @endif
@endforeach
