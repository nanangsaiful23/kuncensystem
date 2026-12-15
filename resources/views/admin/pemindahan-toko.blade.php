@extends('layout.user', ['role' => 'admin', 'title' => 'Pemindahan Toko', 'default' => ['page_name' => 'Pemindahan Toko']])

@section('content')
@php
  use App\Services\PencocokanBarang as PB;
  $rp = fn ($n) => number_format((float) $n, 0, ',', '.');
  $qty = fn ($n) => $n === null ? '-' : rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',');
  $tokoParam = $toko ? ['toko' => $toko->id] : [];
  $caraLabel = [PB::CARA_BARCODE => 'Barcode', PB::CARA_NAMA => 'Nama sama', PB::CARA_MIRIP => 'Nama mirip', PB::CARA_MANUAL => 'Dipilih admin'];
@endphp
<style>
  .pt-wrap { padding: 15px; }
  .pt-card { background: #fff; border: 1px solid #ddd; border-radius: 6px; padding: 15px; margin-bottom: 15px; }
  .pt-table { width: 100%; border-collapse: collapse; }
  .pt-table th, .pt-table td { padding: 6px 8px; border-bottom: 1px solid #eee; text-align: left; vertical-align: top; }
  .pt-table th { background: #f4f4f4; }
  .pt-table .num { text-align: right; white-space: nowrap; }
  .pt-scroll { overflow-x: auto; }
  .pt-kecil { color: #777; font-size: 12px; }
  .pt-cek { display: flex; gap: 10px; padding: 8px 10px; border-radius: 4px; margin-bottom: 6px; }
  .pt-cek.ok { background: #dff0d8; border: 1px solid #b2dba1; }
  .pt-cek.salah { background: #f2dede; border: 1px solid #e4b9b9; }
  .pt-cek.info { background: #fcf8e3; border: 1px solid #f0d78c; }
  .pt-cek .tanda { font-weight: bold; min-width: 70px; }
  .pt-row-lewat { background: #fafafa; color: #888; }
</style>

<div class="content-wrapper">
<div class="pt-wrap">
  <h3 style="margin-top:0">Pemindahan Toko</h3>
  <p>Menulis <b>stok awal</b> toko tujuan dari hasil <a href="{{ route('admin.pencocokan-barang.index', $tokoParam) }}">Pencocokan Barang</a>:
     hanya baris <b>Otomatis</b> dan <b>Disetujui</b>, sebagai <b>satu loading</b> "Stok awal dari Jadigrosir".
     Harga beli = harga beli toko tujuan (salinan NTN); harga toko tidak diubah. Jurnal: D 1141 Persediaan / K 3001 Modal Pemilik.
     Barang usulan, ditolak, dan tidak cocok mulai dengan stok 0 lalu diisi lewat stok opname.</p>

  @if(session('pemindahan_ok'))
    <div class="alert alert-success">{{ session('pemindahan_ok') }}</div>
  @endif
  @if($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
  @endif

  @if($tokoLain->count() > 1)
    <form method="get" class="pt-card">
      Toko tujuan:
      <select name="toko" class="form-control" style="display:inline-block;width:auto" onchange="this.form.submit()">
        @foreach($tokoLain as $t)
          <option value="{{ $t->id }}" {{ $toko && $toko->id === $t->id ? 'selected' : '' }}>{{ $t->name }}</option>
        @endforeach
      </select>
    </form>
  @endif

  @if(! $toko)
    <div class="alert alert-warning">Belum ada toko selain toko 1.</div>
  @else
    <div class="pt-card">
      <h4 style="margin-top:0">Urutan hari H untuk {{ $toko->name }}</h4>
      <ol>
        <li>Pengaturan > <a href="{{ route('admin.stok-toko.index') }}">Stok Toko</a> > <b>Isi stok awal</b> ({{ $toko->name }}).</li>
        <li>Pengaturan > <a href="{{ route('admin.harga-toko.index') }}">Harga Toko</a> > <b>Salin harga NTN</b> ({{ $toko->name }}).</li>
        <li>Kalau Jadigrosir masih berjualan sesudah database lama disalin: salin ulang database, lalu <a href="{{ route('admin.pencocokan-barang.index', $tokoParam) }}">Pencocokan Barang</a> > Jalankan lagi.</li>
        <li>Putuskan usulan di Pencocokan Barang (yang tidak diputuskan tidak terbawa).</li>
        <li><b>Jalankan pemindahan</b> (di bawah), lalu baca laporan pemeriksaan: semua harus hijau.</li>
      </ol>
    </div>

    @if(! $pemindahan)
      <div class="pt-card">
        <h4 style="margin-top:0">Belum dijalankan</h4>
        @if($ringkasan)
          <p>Akan ditulis: <b>{{ $rp($ringkasan['terbawa']['jumlah']) }}</b> barang (nilai lama Rp {{ $rp($ringkasan['terbawa']['nilai']) }}).
             Tidak terbawa: {{ $rp($ringkasan['tidak_terbawa']['jumlah']) }} barang (Rp {{ $rp($ringkasan['tidak_terbawa']['nilai']) }}),
             di antaranya usulan belum diputuskan: {{ $rp($ringkasan['status'][PB::USULAN]['jumlah']) }}.</p>
        @endif
        @foreach($peringatan as $w)
          <div class="alert alert-warning" style="margin-bottom:6px">{{ $w }}</div>
        @endforeach
        <form method="post" action="{{ route('admin.pemindahan-toko.jalankan') }}"
              onsubmit="return confirm('Jalankan pemindahan stok ke {{ $toko->name }}? Stok awal akan ditulis sebagai satu loading. Bisa dihapus lagi kalau salah.')">
          @csrf
          <input type="hidden" name="store_id" value="{{ $toko->id }}">
          <button class="btn btn-primary btn-lg" {{ ($ringkasan['total'] ?? 0) === 0 ? 'disabled' : '' }}><i class="fa fa-truck"></i> Jalankan pemindahan</button>
        </form>
        <p class="pt-kecil" style="margin-top:8px">Bisa juga lewat terminal: <code>php artisan pemindahan:barang {{ $toko->id }}</code></p>
      </div>

      @if($takWajar)
        <div class="pt-card" id="satuan">
          <h4 style="margin-top:0">Periksa satuan ({{ count($takWajar) }} barang)</h4>
          <p>Nilai dengan harga beli {{ $toko->name }} lebih dari {{ \App\Services\PemindahanBarang::RASIO_NAIK }}x atau kurang dari
             {{ \App\Services\PemindahanBarang::RASIO_TURUN }}x nilai lama. Biasanya satuannya beda arti di kedua toko
             (mis. "PCS" di NTN ternyata satu pak isi 10), jadi stok hasil konversi salah. Klik nama barang, lalu di Pencocokan Barang buka
             <b>"Pilih barang lain / isi stok"</b>, isi stok yang benar (dalam satuan NTN), dan setujui. Kalau ternyata benar, biarkan saja.</p>
          <div class="pt-scroll"><table class="pt-table">
            <tr><th>Barang lama</th><th class="num">Stok lama</th><th class="num">Harga lama</th><th>Barang NTN</th>
                <th class="num">Stok ditulis</th><th class="num">Harga toko</th><th class="num">Nilai lama</th><th class="num">Nilai baru</th></tr>
            @foreach($takWajar as $r)
              <tr>
                <td><a href="{{ route('admin.pencocokan-barang.index', ['toko' => $toko->id, 'cari' => $r->sumber_name]) }}#hasil">{{ $r->sumber_name }}</a>
                    @if($r->stok_manual !== null)<br><span class="pt-kecil">stok diisi admin</span>@endif</td>
                <td class="num">{{ $qty($r->sumber_stock) }} {{ $r->sumber_unit }}</td>
                <td class="num">{{ $rp($r->sumber_buy_price) }}</td>
                <td>{{ \App\Models\Good::formatName($r->ntn_jenis, $r->ntn_name) }}</td>
                <td class="num"><b>{{ $qty($r->stok) }} {{ $r->ntn_unit }}</b></td>
                <td class="num">{{ $rp($r->harga) }}</td>
                <td class="num">{{ $rp($r->nilai_lama) }}</td>
                <td class="num"><b>{{ $rp($r->nilai) }}</b></td>
              </tr>
            @endforeach
          </table></div>
        </div>
      @endif
    @else
      <div class="pt-card">
        <h4 style="margin-top:0">Pemindahan #{{ $pemindahan->id }}</h4>
        <p>Dijalankan {{ $pemindahan->created_at }} oleh {{ $pemindahan->role === 'admin' ? ($namaAdmin[$pemindahan->role_id] ?? $pemindahan->role_id) : $pemindahan->role . ' ' . $pemindahan->role_id }}
           ({{ $pemindahan->detik }} detik).
           Loading <a href="{{ url('/admin/good-loading/' . $pemindahan->good_loading_id . '/detail') }}">ID {{ $pemindahan->good_loading_id }}</a>:
           <b>{{ $rp($pemindahan->jumlah_ditulis) }}</b> barang ditulis, {{ $rp($pemindahan->jumlah_dilewati) }} dilewati,
           nilai <b>Rp {{ $rp($pemindahan->nilai) }}</b> (nilai lama Jadigrosir Rp {{ $rp($pemindahan->nilai_lama) }}).</p>
        <a class="btn btn-default btn-sm" href="{{ route('admin.pemindahan-toko.unduh', $tokoParam) }}"><i class="fa fa-download"></i> Unduh log (CSV)</a>
      </div>
    @endif

    <div class="pt-card">
      <h4 style="margin-top:0">Laporan pemeriksaan</h4>
      @foreach($periksa['cek'] as $c)
        <div class="pt-cek {{ $c['ok'] === true ? 'ok' : ($c['ok'] === false ? 'salah' : 'info') }}">
          <div class="tanda">{{ $c['ok'] === true ? '✔ COCOK' : ($c['ok'] === false ? '✘ SELISIH' : '• INFO') }}</div>
          <div><b>{{ $c['judul'] }}</b><br><span>{{ $c['rincian'] }}</span></div>
        </div>
      @endforeach

      @if($periksa['selisih'])
        <h5>Daftar selisih ({{ count($periksa['selisih']) }}, dalam satuan terkecil/dasar)</h5>
        <div class="pt-scroll"><table class="pt-table">
          <tr><th>Barang NTN</th><th>Jenis</th><th class="num">Seharusnya</th><th class="num">Tercatat</th></tr>
          @foreach(array_slice($periksa['selisih'], 0, 200) as $s)
            <tr>
              <td>#{{ $s['good_id'] }} {{ isset($namaBarang[$s['good_id']]) ? $namaBarang[$s['good_id']]->getFullName() : '' }}</td>
              <td>{{ ['loading' => 'Isi loading vs log', 'cache' => 'Stok tersimpan vs hitungan', 'stok' => 'Stok toko vs log'][$s['jenis']] }}</td>
              <td class="num">{{ $qty($s['log']) }}</td>
              <td class="num">{{ $qty($s['nyata']) }}</td>
            </tr>
          @endforeach
        </table></div>
      @endif
    </div>

    @if($pemindahan)
      <div class="pt-card" id="log">
        <h4 style="margin-top:0">Log pemindahan</h4>
        <form method="get" class="form-inline" style="margin-bottom:8px" action="{{ route('admin.pemindahan-toko.index') }}#log">
          <input type="hidden" name="toko" value="{{ $toko->id }}">
          <select name="lihat" class="form-control">
            <option value="">Semua baris</option>
            <option value="dilewati" {{ request('lihat') === 'dilewati' ? 'selected' : '' }}>Dilewati saja</option>
            <option value="nilai" {{ request('lihat') === 'nilai' ? 'selected' : '' }}>Urut nilai terbesar</option>
          </select>
          <input type="text" name="cari" class="form-control" value="{{ request('cari') }}" placeholder="Nama / barcode">
          <button class="btn btn-default">Tampilkan</button>
        </form>
        <div class="pt-scroll"><table class="pt-table">
          <tr>
            <th>Barang lama (Jadigrosir)</th><th class="num">Stok lama</th><th class="num">Nilai lama</th>
            <th>Barang NTN tujuan</th><th class="num">Stok ditulis</th><th class="num">Harga beli</th><th class="num">Nilai</th>
            <th>Cara</th><th>Disetujui</th><th>Catatan</th>
          </tr>
          @foreach($log as $r)
            <tr class="{{ $r->ditulis ? '' : 'pt-row-lewat' }}">
              <td>#{{ $r->sumber_good_id }} {{ $r->sumber_name }}<br><span class="pt-kecil">{{ $r->sumber_code }}</span></td>
              <td class="num">{{ $qty($r->sumber_stock) }} {{ $r->sumber_unit }}</td>
              <td class="num">{{ $rp($r->nilai_lama) }}</td>
              <td>#{{ $r->good_id }} {{ $r->good_id ? \App\Models\Good::formatName($r->ntn_jenis, $r->ntn_name) : '' }}<br><span class="pt-kecil">{{ $r->ntn_code }}</span></td>
              <td class="num">{{ $r->ditulis ? $qty($r->stok) . ' ' . $r->ntn_unit : '-' }}</td>
              <td class="num">{{ $r->ditulis ? $rp($r->harga_beli) : '-' }}</td>
              <td class="num">{{ $r->ditulis ? $rp($r->nilai) : '-' }}</td>
              <td>{{ $caraLabel[$r->cara] ?? $r->cara }}<br><span class="pt-kecil">{{ $r->status === PB::SETUJU ? 'Disetujui' : 'Otomatis' }}</span></td>
              <td class="pt-kecil">{{ $r->diputuskan_oleh ? ($namaAdmin[$r->diputuskan_oleh] ?? $r->diputuskan_oleh) . ' ' . $r->diputuskan_at : '-' }}</td>
              <td class="pt-kecil">{{ $r->catatan }}</td>
            </tr>
          @endforeach
        </table></div>
        {{ $log->links() }}
      </div>

      <div class="pt-card" style="border-color:#e4b9b9">
        <h4 style="margin-top:0">Hapus pemindahan (untuk mengulang)</h4>
        <p>Menghapus loading ID {{ $pemindahan->good_loading_id }} beserta detail, jurnal, dan log-nya. Stok {{ $toko->name }} kembali seperti sebelum pemindahan.
           Kalau toko sudah berjualan, stok barang yang terjual bisa menjadi minus sampai pemindahan dijalankan lagi.</p>
        <form method="post" action="{{ route('admin.pemindahan-toko.hapus') }}" class="form-inline"
              onsubmit="return confirm('Hapus pemindahan #{{ $pemindahan->id }} dan loading-nya?')">
          @csrf
          <input type="hidden" name="store_id" value="{{ $toko->id }}">
          <input type="text" name="konfirmasi" class="form-control" placeholder="Ketik HAPUS" autocomplete="off">
          <button class="btn btn-danger"><i class="fa fa-trash"></i> Hapus pemindahan</button>
        </form>
      </div>
    @endif
  @endif
</div>
</div>
@endsection
