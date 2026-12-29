{{-- Kotak hasil Cek Stok Rutin di Beranda (superadmin). $cekStok dari App\Services\HasilCekStok::beranda(). --}}
@if($cekStok)
<style>
  .csb td, .csb th { padding: 6px 10px !important; }
  .csb-status { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 12px; background: #eee; }
  .csb-selesai { background: #dff0d8; color: #3c763d; }
  .csb-berjalan { background: #d9edf7; color: #31708f; }
  .csb-terlewat, .csb-tidak { background: #f2dede; color: #a94442; }
  .csb-siap { background: #fcf8e3; color: #8a6d3b; }
</style>
<section class="col-lg-12" id="cek-stok">
  <div class="box">
    <div class="box-header">
      <h2 class="box-title">Cek Stok Rutin &mdash; {{ \App\Services\TokoAktif::nama() }}</h2>
      <a class="pull-right" href="{{ route('admin.cek-stok-rutin.index', ['toko' => tokoAktif()]) }}">Lihat semua hasil &rarr;</a>
    </div>
    <div class="box-body" style="padding-top:0; overflow-x:auto">
      @foreach($cekStok as $hari => $c)
        <p style="margin:8px 0 4px"><b>{{ $hari }}</b>:
          @if(! $c['baris'])
            tidak ada tugas.
          @else
            {{ $c['selesai'] }} dari {{ count($c['baris']) }} tugas selesai,
            @if($c['minus'])
              <b style="color:#a94442">kurang {{ $c['minus'] }} barang (Rp {{ number_format($c['minus_value'], 0, ',', '.') }})</b>
            @else
              tidak ada barang kurang.
            @endif
          @endif
        </p>
        @if($c['baris'])
          <table class="table csb" style="margin-bottom:8px">
            @foreach($c['baris'] as $b)
              <tr>
                <td style="width:28%"><b>{{ $b['nama'] }}</b></td>
                <td style="width:20%"><span class="csb-status csb-{{ $b['status'] }}">{{ \App\Services\HasilCekStok::LABEL[$b['status']] }}</span></td>
                @if($b['tugas'])
                  <td>{{ $b['ringkas']['total'] }} dari {{ $b['jumlah'] }} barang dihitung{{ $b['tugas']->counted_by ? ', oleh ' . $b['tugas']->counted_by : '' }}</td>
                  <td>{{ $b['ringkas']['minus'] ? 'kurang ' . $b['ringkas']['minus'] . ' barang' : '' }}</td>
                  <td style="text-align:right"><a href="{{ route('admin.sidak.show', $b['tugas']->id) }}">detail</a></td>
                @else
                  <td colspan="3" style="color:#777">{{ $b['status'] === 'belum' ? 'mulai jam ' . $b['jadwal']->check_time : '' }}</td>
                @endif
              </tr>
            @endforeach
          </table>
        @endif
      @endforeach
    </div>
  </div>
</section>
@endif
