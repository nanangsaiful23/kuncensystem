@extends('layout.user', ['role' => 'admin', 'title' => 'Stok Toko', 'default' => ['page_name' => 'Stok Toko']])

@section('content')
<style>
  .st-wrap { padding: 15px; max-width: 1000px; }
  .st-card { background: #fff; border: 1px solid #ddd; border-radius: 6px; padding: 15px; margin-bottom: 15px; }
  .st-table { width: 100%; border-collapse: collapse; }
  .st-table th, .st-table td { padding: 8px 10px; border-bottom: 1px solid #eee; text-align: left; vertical-align: middle; }
  .st-table th { background: #f4f4f4; }
  .st-table td.num, .st-table th.num { text-align: right; }
  .st-scroll { overflow-x: auto; }
  .st-kurang { color: #a94442; font-weight: bold; }
</style>

<div class="content-wrapper">
<div class="st-wrap">
  <h3 style="margin-top:0">Stok Toko</h3>
  <p>Setiap toko menyimpan stok barangnya sendiri. Barang yang belum pernah bergerak di sebuah toko belum punya baris stok di toko itu.
     <b>Isi stok awal</b> membuat baris stok 0 untuk barang-barang itu, lalu menyamakan stok barang yang sudah punya riwayat loading/transaksi
     di toko tersebut. Stok sebenarnya tetap diisi lewat loading atau stok opname. Tombol ini aman diklik berulang.</p>

  @if(session('stok_toko_ok'))
    <div class="alert alert-success">{{ session('stok_toko_ok') }}</div>
  @endif
  @if($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
  @endif

  <div class="st-card">
    <div class="st-scroll">
    <table class="st-table">
      <thead>
        <tr><th>Toko</th><th class="num">Barang aktif</th><th class="num">Punya baris stok</th><th class="num">Belum punya</th><th class="num">Stok bukan 0</th><th></th></tr>
      </thead>
      <tbody>
        @foreach($ringkasan as $r)
          <tr>
            <td><b>{{ $r['nama'] }}</b></td>
            <td class="num">{{ number_format($r['barang'], 0, ',', '.') }}</td>
            <td class="num">{{ number_format($r['baris'], 0, ',', '.') }}</td>
            <td class="num {{ $r['kurang'] ? 'st-kurang' : '' }}">{{ number_format($r['kurang'], 0, ',', '.') }}</td>
            <td class="num">{{ number_format($r['berstok'], 0, ',', '.') }}</td>
            <td>
              <form method="POST" action="{{ route('admin.stok-toko.isi') }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Isi stok awal untuk ' . $r['nama'] . '?') }})">
                {{ csrf_field() }}
                <input type="hidden" name="store_id" value="{{ $r['id'] }}">
                <button class="btn btn-sm {{ $r['kurang'] ? 'btn-primary' : 'btn-default' }}">Isi stok awal</button>
              </form>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
    </div>
  </div>
</div>
</div>
@endsection
