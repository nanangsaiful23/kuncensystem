@extends('layout.user', ['role' => 'admin', 'title' => 'Pencocokan Barang', 'default' => ['page_name' => 'Pencocokan Barang']])

@section('content')
@php
  use App\Services\PencocokanBarang as PB;
  $rp = fn ($n) => number_format((float) $n, 0, ',', '.');
  $qty = fn ($n) => $n === null ? '-' : rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',');
  $statusLabel = [
      PB::OTOMATIS => ['Otomatis', 'label-success'], PB::SETUJU => ['Disetujui', 'label-success'],
      PB::USULAN => ['Usulan', 'label-warning'], PB::TOLAK => ['Ditolak', 'label-danger'], PB::TIDAK => ['Tidak cocok', 'label-default'],
  ];
  $caraLabel = [PB::CARA_BARCODE => 'Barcode', PB::CARA_NAMA => 'Nama sama', PB::CARA_MIRIP => 'Nama mirip', PB::CARA_MANUAL => 'Dipilih admin', PB::CARA_TIDAK => '-'];
  $tokoParam = $toko ? ['toko' => $toko->id] : [];
  $link = fn (array $f) => route('admin.pencocokan-barang.index', $tokoParam + $f) . '#hasil';
@endphp
<style>
  .pb-wrap { padding: 15px; }
  .pb-card { background: #fff; border: 1px solid #ddd; border-radius: 6px; padding: 15px; margin-bottom: 15px; }
  .pb-table { width: 100%; border-collapse: collapse; }
  .pb-table th, .pb-table td { padding: 6px 8px; border-bottom: 1px solid #eee; text-align: left; vertical-align: top; }
  .pb-table th { background: #f4f4f4; }
  .pb-table .num { text-align: right; white-space: nowrap; }
  .pb-scroll { overflow-x: auto; }
  .pb-kecil { color: #777; font-size: 12px; }
  .pb-penanda { display: inline-block; background: #fcf8e3; border: 1px solid #f0d78c; color: #8a6d3b; border-radius: 3px; padding: 0 4px; font-size: 11px; margin: 1px 0; }
  .pb-ok { color: #3c763d; font-weight: bold; }
  .pb-salah { color: #a94442; font-weight: bold; }
  .pb-row-usulan { background: #fffdf5; }
  .pb-row-tolak, .pb-row-tidak { background: #fafafa; }
  .pb-aksi form { display: inline-block; margin: 0 2px 2px 0; }
  .pb-aksi details { margin-top: 4px; }
  .pb-aksi details form { display: block; }
  .pb-aksi input[type=text], .pb-aksi input[type=number], .pb-aksi select { width: 100%; margin-bottom: 4px; }
  .pb-filter .form-control { display: inline-block; width: auto; margin: 0 4px 4px 0; }
</style>

<div class="content-wrapper">
<div class="pb-wrap">
  <h3 style="margin-top:0">Pencocokan Barang</h3>
  <p>Mencocokkan barang <b>berstok</b> di database lama Jadigrosir dengan daftar barang NTN, supaya stoknya bisa dibawa ke toko tujuan.
     Halaman ini <b>tidak mengubah</b> barang, stok, atau harga. Stok baru ditulis nanti oleh alat pemindahan, hanya untuk baris
     <b>Otomatis</b> dan <b>Disetujui</b>.</p>
  <ol class="pb-kecil" style="padding-left:18px">
    <li><b>Barcode sama</b> → otomatis. Barcode kurang dari {{ PB::MIN_BARCODE }} karakter, barcode yang sama dengan id barangnya, dan barcode
        yang dipakai lebih dari satu barang <b>tidak dipakai</b> (itu id buatan sistem, pasti beda antar toko).</li>
    <li><b>Nama + satuan sama</b> (huruf besar/kecil, spasi, "gram"/"gr" disamakan) → otomatis. Nama sama tapi satuan beda → usulan.</li>
    <li><b>Nama mirip</b> → usulan, perlu disetujui atau ditolak.</li>
    <li>Lainnya → <b>tidak cocok</b>: stok 0 di toko tujuan, diisi lewat stok opname.</li>
  </ol>

  @php $adaDaftar = $toko && $ringkasan && $ringkasan['total'] > 0; @endphp
  @unless($adaDaftar)
    @if(session('pencocokan_ok'))
      <div class="alert alert-success">{{ session('pencocokan_ok') }}</div>
    @endif
    @if($errors->any())
      <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif
  @endunless

  {{-- Sumber dan tombol jalankan --}}
  <div class="pb-card">
    <h4 style="margin-top:0">Database toko lama</h4>
    @if($sumberError)
      <div class="alert alert-warning" style="margin-bottom:0">{{ $sumberError }}
        <br><span class="pb-kecil">Atur di <code>.env</code>: <code>JG_DB_DATABASE</code> (dan bila perlu <code>JG_DB_USERNAME</code>, <code>JG_DB_PASSWORD</code>).</span></div>
    @else
      <p style="margin-bottom:8px">Database <code>{{ $sumber['database'] }}</code>: {{ $rp($sumber['barang']) }} barang aktif,
        <b>{{ $rp($sumber['berstok']) }} berstok</b>, {{ $rp($sumber['minus']) }} stok minus (tidak dibawa).
        @if($sumber['transaksi_terakhir']) Transaksi terakhir: <b>{{ \Carbon\Carbon::parse($sumber['transaksi_terakhir'])->format('d-m-Y H:i') }}</b>. @endif
      </p>
      @if($toko)
        <form method="POST" action="{{ route('admin.pencocokan-barang.jalankan') }}" class="form-inline"
              onsubmit="return !this.ulang.checked || confirm('Semua keputusan setuju/tolak akan dibuang. Lanjutkan?')">
          {{ csrf_field() }}
          @if($tokoLain->count() > 1)
            <select name="store_id" class="form-control">
              @foreach($tokoLain as $t)<option value="{{ $t->id }}" @selected($t->id === $toko->id)>{{ $t->name }}</option>@endforeach
            </select>
          @else
            <input type="hidden" name="store_id" value="{{ $toko->id }}">
          @endif
          <button class="btn btn-primary">Jalankan pencocokan untuk {{ $tokoLain->count() > 1 ? 'toko ini' : $toko->name }}</button>
          <label style="font-weight:normal;margin-left:10px"><input type="checkbox" name="ulang" value="1"> ulang dari awal (buang keputusan setuju/tolak)</label>
        </form>
        <p class="pb-kecil" style="margin:6px 0 0">Aman diulang, misalnya sesudah database lama diganti ekspor terbaru: keputusan setuju/tolak dipertahankan.</p>
      @endif
    @endif
    @if(! $toko)
      <p class="pb-salah" style="margin:8px 0 0">Belum ada toko aktif selain toko 1.</p>
    @endif
  </div>

  @if($adaDaftar)
  {{-- Ringkasan --}}
  <div class="pb-card">
    <h4 style="margin-top:0">Ringkasan untuk {{ $toko->name }}
      <span class="pb-kecil">(dicocokkan {{ \Carbon\Carbon::parse($ringkasan['terakhir'])->format('d-m-Y H:i') }})</span></h4>
    <div class="pb-scroll">
    <table class="pb-table" style="max-width:700px">
      <thead><tr><th>Hasil</th><th class="num">Barang</th><th class="num">Nilai stok lama (Rp)</th></tr></thead>
      <tbody>
        <tr><td><a href="{{ $link(['status' => PB::OTOMATIS]) }}">Otomatis</a>
              <span class="pb-kecil">(barcode {{ $rp($ringkasan['otomatis_cara']['barcode'] ?? 0) }}, nama {{ $rp($ringkasan['otomatis_cara']['nama'] ?? 0) }})</span></td>
            <td class="num">{{ $rp($ringkasan['status'][PB::OTOMATIS]['jumlah']) }}</td><td class="num">{{ $rp($ringkasan['status'][PB::OTOMATIS]['nilai']) }}</td></tr>
        <tr><td><a href="{{ $link(['status' => PB::SETUJU]) }}">Disetujui admin</a></td>
            <td class="num">{{ $rp($ringkasan['status'][PB::SETUJU]['jumlah']) }}</td><td class="num">{{ $rp($ringkasan['status'][PB::SETUJU]['nilai']) }}</td></tr>
        <tr><td><a href="{{ $link(['status' => PB::USULAN, 'urut' => 'skor']) }}"><b>Usulan, perlu keputusan</b></a></td>
            <td class="num"><b>{{ $rp($ringkasan['status'][PB::USULAN]['jumlah']) }}</b></td><td class="num">{{ $rp($ringkasan['status'][PB::USULAN]['nilai']) }}</td></tr>
        <tr><td><a href="{{ $link(['status' => PB::TOLAK]) }}">Ditolak</a></td>
            <td class="num">{{ $rp($ringkasan['status'][PB::TOLAK]['jumlah']) }}</td><td class="num">{{ $rp($ringkasan['status'][PB::TOLAK]['nilai']) }}</td></tr>
        <tr><td><a href="{{ $link(['status' => PB::TIDAK]) }}">Tidak cocok</a></td>
            <td class="num">{{ $rp($ringkasan['status'][PB::TIDAK]['jumlah']) }}</td><td class="num">{{ $rp($ringkasan['status'][PB::TIDAK]['nilai']) }}</td></tr>
        <tr style="border-top:2px solid #ccc"><td><b>Total barang berstok</b></td>
            <td class="num"><b>{{ $rp($ringkasan['total']) }}</b></td><td class="num"><b>{{ $rp($ringkasan['nilai']) }}</b></td></tr>
        <tr><td class="pb-ok">Akan terbawa (otomatis + disetujui)</td>
            <td class="num pb-ok">{{ $rp($ringkasan['terbawa']['jumlah']) }}</td><td class="num pb-ok">{{ $rp($ringkasan['terbawa']['nilai']) }}</td></tr>
        <tr><td>Tidak terbawa (usulan + ditolak + tidak cocok), diisi lewat stok opname</td>
            <td class="num">{{ $rp($ringkasan['tidak_terbawa']['jumlah']) }}</td><td class="num">{{ $rp($ringkasan['tidak_terbawa']['nilai']) }}</td></tr>
      </tbody>
    </table>
    </div>
    @php $pas = $ringkasan['total'] === $ringkasan['terbawa']['jumlah'] + $ringkasan['tidak_terbawa']['jumlah']
             && (! $sumber || $sumber['berstok'] === $ringkasan['total']); @endphp
    <p style="margin:8px 0 0" class="{{ $pas ? 'pb-ok' : 'pb-salah' }}">
      {{ $pas ? '✓' : '✗' }} Jumlah barang: {{ $rp($ringkasan['total']) }} = {{ $rp($ringkasan['terbawa']['jumlah']) }} terbawa + {{ $rp($ringkasan['tidak_terbawa']['jumlah']) }} tidak terbawa
      @if($sumber && $sumber['berstok'] !== $ringkasan['total'])
        — tetapi database lama sekarang punya {{ $rp($sumber['berstok']) }} barang berstok. Jalankan pencocokan lagi.
      @endif
    </p>
    <p style="margin:8px 0 0">Perlu dilihat:
      @foreach(PB::PENANDA as $k => $label)
        <a href="{{ $link(['penanda' => $k]) }}" class="pb-penanda" title="{{ $label }}">{{ $label }}: {{ $rp($ringkasan['penanda'][$k] ?? 0) }}</a>
      @endforeach
    </p>
  </div>

  {{-- Cari barang NTN --}}
  <div class="pb-card">
    <form method="GET" action="{{ route('admin.pencocokan-barang.index') }}" class="form-inline">
      @foreach($tokoParam + $filter as $k => $v)@if($v !== '' && $v !== null)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
      <b>Cari barang NTN</b> (untuk dipilih manual):
      <input type="text" name="cari_ntn" value="{{ $cariNtn }}" class="form-control" placeholder="nama atau barcode" style="min-width:260px">
      <button class="btn btn-default">Cari</button>
    </form>
    @if($cariNtn !== '')
      <div class="pb-scroll" style="margin-top:8px">
        @if($ntnCari->isEmpty())
          <p class="pb-kecil">Tidak ada barang NTN yang cocok.</p>
        @else
          <table class="pb-table">
            <thead><tr><th>ID</th><th>Barcode</th><th>Nama</th><th>Satuan dasar</th></tr></thead>
            <tbody>
              @foreach($ntnCari as $g)
                <tr><td>#{{ $g->id }}</td><td>{{ $g->code }}</td><td>{{ $g->nama }}</td><td>{{ $g->unit }}</td></tr>
              @endforeach
            </tbody>
          </table>
          <p class="pb-kecil" style="margin:4px 0 0">Salin barcode atau #ID ke kolom "Barcode / #ID barang NTN lain" pada baris yang ingin diubah.</p>
        @endif
      </div>
    @endif
  </div>

  {{-- Daftar --}}
  <div class="pb-card" id="hasil">
    @if(session('pencocokan_ok'))
      <div class="alert alert-success">{{ session('pencocokan_ok') }}</div>
    @endif
    @if($errors->any())
      <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif
    <form method="GET" action="{{ route('admin.pencocokan-barang.index') }}#hasil" class="pb-filter">
      @if($toko)<input type="hidden" name="toko" value="{{ $toko->id }}">@endif
      <select name="status" class="form-control input-sm">
        <option value="">Semua status</option>
        <option value="terbawa" @selected($filter['status'] === 'terbawa')>Akan terbawa</option>
        @foreach($statusLabel as $k => [$label])<option value="{{ $k }}" @selected($filter['status'] === $k)>{{ $label }}</option>@endforeach
      </select>
      <select name="cara" class="form-control input-sm">
        <option value="">Semua cara cocok</option>
        @foreach($caraLabel as $k => $label)@if($k !== PB::CARA_TIDAK)<option value="{{ $k }}" @selected($filter['cara'] === $k)>{{ $label }}</option>@endif @endforeach
        <option value="{{ PB::CARA_TIDAK }}" @selected($filter['cara'] === PB::CARA_TIDAK)>Tidak cocok</option>
      </select>
      <select name="penanda" class="form-control input-sm">
        <option value="">Semua penanda</option>
        @foreach(PB::PENANDA as $k => $label)<option value="{{ $k }}" @selected($filter['penanda'] === $k)>{{ $label }}</option>@endforeach
      </select>
      <input type="number" step="0.05" min="0" max="1" name="skor_maks" value="{{ $filter['skor_maks'] }}" class="form-control input-sm" placeholder="skor maks" style="width:100px" title="Tampilkan yang skor namanya paling tinggi segini">
      <input type="text" name="cari" value="{{ $filter['cari'] }}" class="form-control input-sm" placeholder="cari nama / barcode">
      <select name="urut" class="form-control input-sm">
        <option value="nilai" @selected($filter['urut'] === 'nilai')>Urut nilai stok terbesar</option>
        <option value="skor" @selected($filter['urut'] === 'skor')>Urut skor terendah</option>
        <option value="nama" @selected($filter['urut'] === 'nama')>Urut nama</option>
      </select>
      <button class="btn btn-default btn-sm">Saring</button>
      <a href="{{ route('admin.pencocokan-barang.unduh', $tokoParam + array_filter($filter, fn ($v) => $v !== '')) }}" class="btn btn-default btn-sm"><i class="fa fa-download"></i> Unduh Excel (CSV)</a>
    </form>

    <form method="POST" action="{{ route('admin.pencocokan-barang.massal', array_filter($filter, fn ($v) => $v !== '') + ['page' => $rows->currentPage()]) }}" id="form-massal"
          onsubmit="return confirm(this.aksi.value === 'setuju' ? 'Setujui semua baris yang dicentang?' : 'Tolak semua baris yang dicentang?')" style="margin:6px 0">
      {{ csrf_field() }}
      <input type="hidden" name="aksi" value="setuju">
      <label style="font-weight:normal"><input type="checkbox" onclick="document.querySelectorAll('.pb-cek').forEach(c => c.checked = this.checked)"> centang semua di halaman ini</label>
      <button class="btn btn-success btn-sm" onclick="this.form.aksi.value='setuju'">Setujui yang dicentang</button>
      <button class="btn btn-danger btn-sm" onclick="this.form.aksi.value='tolak'">Tolak yang dicentang</button>
      <span class="pb-kecil">{{ $rp($rows->total()) }} baris</span>
    </form>

    <div class="pb-scroll">
    <table class="pb-table">
      <thead>
        <tr>
          <th></th>
          <th>Barang lama (Jadigrosir)</th>
          <th class="num">Stok lama</th>
          <th class="num">Nilai (Rp)</th>
          <th>Barang NTN</th>
          <th>Cara</th>
          <th class="num">Stok ditulis</th>
          <th>Status</th>
          <th style="min-width:210px">Aksi</th>
        </tr>
      </thead>
      <tbody>
        @forelse($rows as $r)
          @php
            $kandidat = json_decode((string) $r->kandidat, true) ?: [];
            [$sLabel, $sClass] = $statusLabel[$r->status] ?? [$r->status, 'label-default'];
            $stokTulis = $r->stok_manual ?? $r->stok;
          @endphp
          <tr class="pb-row-{{ $r->status }}">
            <td>@if($r->good_id && in_array($r->status, [PB::USULAN, PB::OTOMATIS, PB::TOLAK], true))<input type="checkbox" class="pb-cek" name="ids[]" value="{{ $r->id }}" form="form-massal">@endif</td>
            <td>{{ $r->sumber_name }}<br><span class="pb-kecil">{{ $r->sumber_code }} · {{ $r->sumber_unit ?? '?' }} · id {{ $r->sumber_good_id }}</span></td>
            <td class="num">{{ $qty($r->sumber_stock) }}</td>
            <td class="num">{{ $rp($r->sumber_stock * $r->sumber_buy_price) }}</td>
            <td>
              @if($r->good_id)
                {{ \App\Models\Good::formatName($r->ntn_jenis, $r->ntn_name) }}<br>
                <span class="pb-kecil">{{ $r->ntn_code }} · {{ $r->ntn_unit ?? '?' }} · #{{ $r->good_id }}</span>
              @else
                <span class="pb-kecil">-</span>
              @endif
            </td>
            <td>{{ $caraLabel[$r->cara] ?? $r->cara }}@if($r->skor !== null && $r->cara !== PB::CARA_BARCODE)<br><span class="pb-kecil">skor {{ number_format((float) $r->skor, 2, ',', '.') }}</span>@endif</td>
            <td class="num">
              {{ $qty($stokTulis) }}
              @if($r->konversi !== null && abs((float) $r->konversi - 1) > 1e-9)<br><span class="pb-kecil">× {{ $qty($r->konversi) }}</span>@endif
              @if($r->stok_manual !== null)<br><span class="pb-kecil">diisi admin</span>@endif
            </td>
            <td>
              <span class="label {{ $sClass }}">{{ $sLabel }}</span>
              @foreach(array_filter(explode(',', (string) $r->penanda)) as $p)
                <br><span class="pb-penanda">{{ PB::PENANDA[$p] ?? $p }}</span>
              @endforeach
              @if($r->catatan)<br><span class="pb-kecil">{{ $r->catatan }}</span>@endif
              @if($r->diputuskan_oleh)<br><span class="pb-kecil">oleh {{ $namaAdmin[$r->diputuskan_oleh] ?? '#' . $r->diputuskan_oleh }}</span>@endif
            </td>
            <td class="pb-aksi">
              @if($r->good_id && $r->status === PB::USULAN && $r->stok !== null)
                <form method="POST" action="{{ route('admin.pencocokan-barang.setuju', [$r->id] + array_filter($filter, fn ($v) => $v !== '') + ['page' => $rows->currentPage()]) }}">
                  {{ csrf_field() }}<button class="btn btn-success btn-xs">Setujui</button>
                </form>
              @endif
              @if($r->good_id && in_array($r->status, [PB::USULAN, PB::OTOMATIS, PB::SETUJU], true))
                <form method="POST" action="{{ route('admin.pencocokan-barang.tolak', [$r->id] + array_filter($filter, fn ($v) => $v !== '') + ['page' => $rows->currentPage()]) }}">
                  {{ csrf_field() }}<button class="btn btn-danger btn-xs">Tolak</button>
                </form>
              @endif
              @if(in_array($r->status, [PB::SETUJU, PB::TOLAK], true))
                <form method="POST" action="{{ route('admin.pencocokan-barang.batal', [$r->id] + array_filter($filter, fn ($v) => $v !== '') + ['page' => $rows->currentPage()]) }}">
                  {{ csrf_field() }}<button class="btn btn-default btn-xs">Batalkan keputusan</button>
                </form>
              @endif
              <details @if($r->good_id && $r->status === PB::USULAN && $r->stok === null) open @endif>
                <summary class="pb-kecil" style="cursor:pointer">Pilih barang lain / isi stok</summary>
                <form method="POST" action="{{ route('admin.pencocokan-barang.setuju', [$r->id] + array_filter($filter, fn ($v) => $v !== '') + ['page' => $rows->currentPage()]) }}">
                  {{ csrf_field() }}
                  @if($kandidat || $r->good_id)
                    <select name="good_id" class="input-sm">
                      @if($r->good_id)<option value="{{ $r->good_id }}">{{ \App\Models\Good::formatName($r->ntn_jenis, $r->ntn_name) }} (sekarang)</option>@endif
                      @foreach($kandidat as $k)
                        @if((int) $k['good_id'] !== (int) $r->good_id)
                          <option value="{{ $k['good_id'] }}">{{ $k['name'] }} · {{ $k['unit'] }} (skor {{ number_format((float) $k['skor'], 2, ',', '.') }}){{ ! empty($k['terpakai']) ? ' - sudah dipakai barang lama lain' : '' }}</option>
                        @endif
                      @endforeach
                    </select>
                  @endif
                  <input type="text" name="ntn_kode" class="input-sm" placeholder="Barcode / #ID barang NTN lain">
                  <input type="number" name="stok" step="0.01" min="0" class="input-sm" placeholder="Stok di toko tujuan{{ $stokTulis !== null ? ' (hitungan: ' . $qty($stokTulis) . ')' : '' }}">
                  <button class="btn btn-primary btn-xs">Setujui pilihan ini</button>
                </form>
              </details>
            </td>
          </tr>
        @empty
          <tr><td colspan="9" class="pb-kecil">Tidak ada baris.</td></tr>
        @endforelse
      </tbody>
    </table>
    </div>
    {{ $rows->fragment('hasil')->links() }}
  </div>
  @if(session('pencocokan_ok') || $errors->any())
    <script>window.addEventListener('load', () => setTimeout(() => document.getElementById('hasil').scrollIntoView(), 50));</script>
  @endif
  @elseif($toko && ! $sumberError)
    <div class="pb-card"><p style="margin:0">Belum ada hasil untuk {{ $toko->name }}. Klik <b>Jalankan pencocokan</b>.</p></div>
  @endif
</div>
</div>
@endsection
