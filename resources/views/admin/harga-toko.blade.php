@extends('layout.user', ['role' => 'admin', 'title' => 'Harga Toko', 'default' => ['page_name' => 'Harga Toko']])

@section('content')
<style>
  .ht-wrap { padding: 15px; max-width: 1000px; }
  .ht-card { background: #fff; border: 1px solid #ddd; border-radius: 6px; padding: 15px; margin-bottom: 15px; }
  .ht-table { width: 100%; border-collapse: collapse; }
  .ht-table th, .ht-table td { padding: 8px 10px; border-bottom: 1px solid #eee; text-align: left; vertical-align: middle; }
  .ht-table th { background: #f4f4f4; }
  .ht-table td.num, .ht-table th.num { text-align: right; }
  .ht-scroll { overflow-x: auto; }
  .ht-ikut { color: #a94442; font-weight: bold; }
</style>

<div class="content-wrapper">
<div class="ht-wrap">
  <h3 style="margin-top:0">Harga Toko</h3>
  <p>Harga beli dan harga jual bisa berbeda di tiap toko. {{ $sumber }} adalah sumber harga. Satuan yang belum punya harga sendiri di
     sebuah toko <b>mengikuti harga {{ $sumber }}</b>, termasuk saat harga {{ $sumber }} diubah.</p>
  <p><b>Salin harga {{ $sumber }}</b> memberi satuan-satuan itu harga sendiri di toko tersebut, sama dengan harga {{ $sumber }} sekarang
     (barang yang sedang obral di {{ $sumber }} disalin harga normalnya). Sesudah itu harga toko tersebut tidak ikut berubah lagi.
     Harga yang sudah ada atau sudah diubah di toko itu tidak ditimpa, jadi tombol ini aman diklik berulang.</p>

  @if(session('harga_toko_ok'))
    <div class="alert alert-success">{{ session('harga_toko_ok') }}</div>
  @endif
  @if($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
  @endif

  <div class="ht-card">
    @if(empty($ringkasan))
      <p style="margin:0">Belum ada toko lain yang aktif.</p>
    @else
    <div class="ht-scroll">
    <table class="ht-table">
      <thead>
        <tr><th>Toko</th><th class="num">Satuan barang</th><th class="num">Punya harga sendiri</th><th class="num">Mengikuti {{ $sumber }}</th><th class="num">Beda dari {{ $sumber }}</th><th></th></tr>
      </thead>
      <tbody>
        @foreach($ringkasan as $r)
          <tr>
            <td><b>{{ $r['nama'] }}</b></td>
            <td class="num">{{ number_format($r['satuan'], 0, ',', '.') }}</td>
            <td class="num">{{ number_format($r['punya'], 0, ',', '.') }}</td>
            <td class="num {{ $r['ikut'] ? 'ht-ikut' : '' }}">{{ number_format($r['ikut'], 0, ',', '.') }}</td>
            <td class="num">{{ number_format($r['beda'], 0, ',', '.') }}</td>
            <td>
              <form method="POST" action="{{ route('admin.harga-toko.salin') }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Salin harga ' . $sumber . ' ke ' . $r['nama'] . ' untuk ' . number_format($r['ikut'], 0, ',', '.') . ' satuan yang belum punya harga sendiri?') }})">
                {{ csrf_field() }}
                <input type="hidden" name="store_id" value="{{ $r['id'] }}">
                <button class="btn btn-sm {{ $r['ikut'] ? 'btn-primary' : 'btn-default' }}">Salin harga {{ $sumber }}</button>
              </form>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
    </div>
    @endif
  </div>
</div>
</div>
@endsection
