@extends('layout.user', ['role' => 'admin', 'title' => 'Cek Stok Rutin', 'default' => ['page_name' => 'Cek Stok Rutin']])

@section('content')
<style>
  .cs-wrap { padding: 15px; max-width: 1000px; }
  .cs-card { background: #fff; border: 1px solid #ddd; border-radius: 6px; padding: 15px; margin-bottom: 15px; }
  .cs-row { display: flex; gap: 20px; flex-wrap: wrap; align-items: flex-start; margin-bottom: 14px; }
  .cs-row > div { min-width: 180px; }
  .cs-label { font-weight: 700; display: block; margin-bottom: 4px; }
  .cs-muted { color: #888; font-size: 12px; }
  .cs-check { display: inline-flex; align-items: center; gap: 5px; margin: 0 12px 6px 0; font-weight: normal; }
  .cs-list { list-style: none; padding: 0; margin: 6px 0; counter-reset: n; }
  .cs-list li { display: flex; align-items: center; gap: 8px; padding: 6px 8px; border-bottom: 1px solid #eee; counter-increment: n; }
  .cs-list li::before { content: counter(n) "."; width: 24px; color: #888; }
  .cs-list li span { flex: 1; }
  .cs-results { border: 1px solid #ddd; border-radius: 4px; max-height: 240px; overflow-y: auto; display: none; }
  .cs-results button { display: block; width: 100%; text-align: left; border: 0; border-bottom: 1px solid #eee; background: #fff; padding: 7px 10px; }
  .cs-results button:hover { background: #f4f8ff; }
  .cs-table { width: 100%; border-collapse: collapse; }
  .cs-table th, .cs-table td { padding: 7px 10px; border-bottom: 1px solid #eee; text-align: left; }
  .cs-table th { background: #f4f4f4; }
  .cs-badge { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 12px; }
  .cs-selesai { background: #dff0d8; color: #3c763d; }
  .cs-berjalan { background: #d9edf7; color: #31708f; }
  .cs-terlewat, .cs-tidak { background: #f2dede; color: #a94442; }
  .cs-tabs { display: flex; gap: 6px; margin-bottom: 15px; }
  .cs-tabs button { padding: 8px 18px; border: 1px solid #d5d5d5; border-radius: 4px; background: #fff; }
  .cs-tabs button.aktif { font-weight: 600; background: {{ $mudaToko ?? '#89CFFD' }}; border-color: transparent; }
  .cs-aksi { white-space: nowrap; }
  .cs-aksi form { display: inline-block; margin: 0 0 0 6px; }
  .cs-aksi select { display: inline-block; width: auto; height: 28px; padding: 2px 6px; }
</style>

<div class="content-wrapper">
<div class="cs-wrap">
  <h3 style="margin-top:0">Cek Stok Rutin</h3>

  @if(session('cek_stok_ok'))
    <div class="alert alert-success">{{ session('cek_stok_ok') }}</div>
  @endif
  @if($errors->any())
    <div class="alert alert-danger">{{ implode(' ', $errors->all()) }}</div>
  @endif

  @if(! $siap)
    <div class="alert alert-danger">Tabel cek stok rutin gagal dibuat. Muat ulang halaman ini; kalau tetap gagal, hubungi pengembang.</div>
  @else
  @if($toko->count() > 1)
    <form method="GET" class="cs-card" style="padding:10px 15px">
      <label class="cs-label" style="display:inline">Toko:</label>
      <select name="toko" class="form-control" style="display:inline-block;width:auto" onchange="this.form.submit()">
        @foreach($toko as $t)
          <option value="{{ $t->id }}" @selected($t->id == $storeId)>{{ $t->name }}</option>
        @endforeach
      </select>
    </form>
  @endif

  <div class="cs-tabs">
    <button type="button" data-tab="hasil" class="{{ $tab === 'hasil' ? 'aktif' : '' }}">Hasil</button>
    <button type="button" data-tab="atur" class="{{ $tab === 'atur' ? 'aktif' : '' }}">Atur Tugas</button>
  </div>

  <div id="cs-tab-hasil" @if($tab !== 'hasil') style="display:none" @endif>
  @if($semua->isNotEmpty())
  <div class="cs-card">
    <h4 style="margin-top:0">Hasil {{ \App\Http\Controllers\Admin\CekStokRutinController::HARI_RIWAYAT }} hari terakhir</h4>
    @if(! $riwayat)
      <p class="cs-muted">Belum ada tugas.</p>
    @else
    <div style="overflow-x:auto">
    <table class="cs-table">
      <tr><th>Tanggal</th><th>Tugas</th><th>Status</th><th>Dihitung oleh</th><th>Barang</th><th>Selisih kurang</th><th>Selisih lebih</th><th></th></tr>
      @foreach($riwayat as $r)
        <tr>
          <td>{{ $r['tanggal']->translatedFormat('D, d/m/Y') }}</td>
          <td>{{ $r['nama'] }}</td>
          <td>
            <span class="cs-badge cs-{{ $r['status'] }}">{{ \App\Services\HasilCekStok::LABEL[$r['status']] }}</span>
            @if($r['status'] === 'selesai')<div class="cs-muted">jam {{ $r['tugas']->finished_at->format('H:i') }}</div>@endif
          </td>
          @if($r['tugas'])
            <td>{{ $r['tugas']->counted_by ?: '-' }}</td>
            <td>{{ $r['ringkas']['total'] }} / {{ $r['jumlah'] }}</td>
            <td>{{ $r['ringkas']['minus'] }} barang @if($r['ringkas']['minus'])<div class="cs-muted">Rp {{ number_format(abs($r['ringkas']['minus_value']), 0, ',', '.') }}</div>@endif</td>
            <td>{{ $r['ringkas']['plus'] }} barang @if($r['ringkas']['plus'])<div class="cs-muted">Rp {{ number_format(abs($r['ringkas']['plus_value']), 0, ',', '.') }}</div>@endif</td>
            <td><a href="{{ route('admin.sidak.show', $r['tugas']->id) }}">detail</a></td>
          @else
            <td colspan="5" class="cs-muted">Tidak ada pegawai yang membuka tugas ini hari itu.</td>
          @endif
        </tr>
      @endforeach
    </table>
    </div>
    @endif
  </div>
  @endif
  @if($semua->isEmpty())
    <div class="cs-card">Toko ini belum punya tugas cek stok. Buat dulu di tab <b>Atur Tugas</b>.</div>
  @endif
  </div>

  <div id="cs-tab-atur" @if($tab !== 'atur') style="display:none" @endif>
  <p>Tugas cek stok fisik yang muncul sendiri di aplikasi <b>Kasir HP</b> setiap hari jadwal, mulai jam yang diatur.
     Cukup diatur sekali; tugas berulang terus sampai diubah atau dimatikan.
     Supaya daftarnya tidak terlalu panjang, buat <b>beberapa tugas</b> (mis. Rokok, Sembako, Sabun); pegawai memilih mau mengerjakan yang mana.
     Tiap tugas berisi <b>barang tetap</b> ditambah beberapa <b>barang acak</b> yang masih berstok.
     Tugas yang belum selesai bisa dilanjutkan pegawai lain yang dicentang, kasir maupun bukan.
     Pegawai tidak melihat stok sistem (hitung buta). Hasilnya masuk ke <a href="{{ route('admin.sidak.index') }}">Sidak Stok</a>; stok tidak diubah.</p>

  @php
    $hariPilih = old('days', $jadwal ? $jadwal->daftarHari() : array_keys(\App\Models\StockCheckSchedule::HARI));
    // Pegawai sama untuk semua tugas toko, jadi tugas baru mengikuti yang sudah ada.
    $pegawaiPilih = old('cashier_ids', ($jadwal ?? $semua->first())?->pegawai() ?? []);
  @endphp

  @if($semua->isNotEmpty())
  <div class="cs-card">
    <h4 style="margin-top:0">Daftar tugas</h4>
    <div style="overflow-x:auto">
    <table class="cs-table">
      <tr><th>Tugas</th><th>Mulai jam</th><th>Hari</th><th>Barang</th><th></th></tr>
      @foreach($semua as $s)
        @php $nTetap = count($s->barangTetap()); @endphp
        <tr>
          <td><b>{{ $s->namaTugas() }}</b>@unless($s->is_active) <span class="cs-badge cs-tidak">dimatikan</span>@endunless</td>
          <td>{{ $s->check_time }}</td>
          <td>{{ count($s->daftarHari()) === 7 ? 'Setiap hari' : implode(', ', array_map(fn ($h) => \App\Models\StockCheckSchedule::HARI[$h], $s->daftarHari())) }}</td>
          <td>{{ $nTetap }} tetap + {{ $s->random_count }} acak</td>
          <td class="cs-aksi">
            <a class="btn btn-sm btn-default" href="{{ route('admin.cek-stok-rutin.index', ['toko' => $storeId, 'tugas' => $s->id]) }}">Ubah</a>
            @if($banyak && $nTetap >= 2)
              <form method="POST" action="{{ route('admin.cek-stok-rutin.bagi', $s->id) }}"
                    onsubmit="return confirm('Bagi ' + {{ $nTetap }} + ' barang tetap tugas ini rata menjadi ' + this.jumlah.value + ' tugas?')">
                @csrf
                <select name="jumlah" class="form-control" aria-label="Bagi menjadi berapa tugas">
                  @for($n = 2; $n <= min($nTetap, 7); $n++)<option value="{{ $n }}">jadi {{ $n }}</option>@endfor
                </select>
                <button type="submit" class="btn btn-sm btn-default">Bagi</button>
              </form>
            @endif
            <form method="POST" action="{{ route('admin.cek-stok-rutin.hapus', $s->id) }}" onsubmit="return confirm('Hapus tugas ini? Hasil lama tetap ada di Sidak Stok.')">
              @csrf
              <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
            </form>
          </td>
        </tr>
      @endforeach
    </table>
    </div>
    @if($banyak && $semua->count() < \App\Models\StockCheckSchedule::MAX_TUGAS)
      <p style="margin:12px 0 0"><a class="btn btn-primary" href="{{ route('admin.cek-stok-rutin.index', ['toko' => $storeId, 'tugas' => 'baru']) }}">+ Tugas baru</a></p>
    @endif
  </div>
  @endif

  @if($formulir)
  <form method="POST" action="{{ route('admin.cek-stok-rutin.update') }}" class="cs-card" id="cs-form">
    @csrf
    <input type="hidden" name="store_id" value="{{ $storeId }}">
    @if($jadwal)<input type="hidden" name="id" value="{{ $jadwal->id }}">@endif
    <h4 style="margin-top:0">{{ $jadwal ? 'Ubah tugas ' . $jadwal->namaTugas() : 'Tugas baru' }}</h4>

    @if($banyak)
    <div class="cs-row">
      <div style="flex:1;max-width:420px">
        <label class="cs-label" for="cs-nama">Nama tugas</label>
        <input type="text" id="cs-nama" name="name" class="form-control" maxlength="50" placeholder="mis. Rokok, Sembako, Rak depan"
               value="{{ old('name', $jadwal ? $jadwal->namaTugas() : '') }}">
        <div class="cs-muted">Nama ini yang dilihat pegawai saat memilih tugas.</div>
      </div>
    </div>
    @endif

    <div class="cs-row">
      <div>
        <label class="cs-check" style="font-weight:700">
          <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $jadwal ? $jadwal->is_active : true))> Tugas aktif
        </label>
        <div class="cs-muted">Matikan untuk berhenti sementara.</div>
      </div>
      <div>
        <label class="cs-label" for="check_time">Muncul mulai jam</label>
        <input type="time" id="check_time" name="check_time" class="form-control" style="width:auto"
               value="{{ old('check_time', $jadwal->check_time ?? '20:30') }}" required>
      </div>
      <div>
        <span class="cs-label">Hari</span>
        @foreach(\App\Models\StockCheckSchedule::HARI as $n => $label)
          <label class="cs-check"><input type="checkbox" name="days[]" value="{{ $n }}" @checked(in_array($n, array_map('intval', (array) $hariPilih)))> {{ $label }}</label>
        @endforeach
      </div>
    </div>

    <div class="cs-row">
      <div style="flex:1;min-width:300px">
        <span class="cs-label">Barang tetap (dicek setiap kali tugas ini muncul)</span>
        <input type="text" id="cs-q" class="form-control" placeholder="Cari nama / kode / barcode lalu klik untuk menambah" autocomplete="off">
        <div class="cs-results" id="cs-results"></div>
        <ul class="cs-list" id="cs-tetap">
          @foreach($tetap as $g)
            <li data-id="{{ $g['id'] }}"><span>{{ $g['name'] }} <small class="cs-muted">{{ $g['code'] }}</small></span>
              <input type="hidden" name="fixed_good_ids[]" value="{{ $g['id'] }}">
              <button type="button" class="btn btn-xs btn-default" data-hapus>hapus</button></li>
          @endforeach
        </ul>
        <div class="cs-muted"><span id="cs-jumlah">{{ count($tetap) }}</span> barang tetap (maks. {{ \App\Models\StockCheckSchedule::MAX_FIXED }}).</div>
      </div>
      <div>
        <label class="cs-label" for="random_count">Barang acak per hari</label>
        <input type="number" id="random_count" name="random_count" class="form-control" style="width:100px" min="0"
               max="{{ \App\Models\StockCheckSchedule::MAX_RANDOM }}" value="{{ old('random_count', $jadwal->random_count ?? 5) }}" required>
        <div class="cs-muted">Dipilih sendiri dari barang<br>yang masih berstok, beda tiap hari.</div>
      </div>
    </div>

    <div class="cs-row">
      <div style="flex:1">
        <span class="cs-label">Pegawai yang bisa membuka menu Cek Stok di Kasir HP (berlaku untuk semua tugas toko ini)</span>
        @forelse($pegawai as $p)
          <label class="cs-check"><input type="checkbox" name="cashier_ids[]" value="{{ $p->id }}" @checked(in_array($p->id, array_map('intval', (array) $pegawaiPilih)))> {{ $p->name }}{{ $p->isKasir() ? '' : ' (non-kasir)' }}</label>
        @empty
          <div class="cs-muted">Belum ada pegawai aktif di toko ini.</div>
        @endforelse
        <div class="cs-muted">Menu <b>Cek Stok</b> muncul di halaman depan aplikasi: di HP toko yang bermenu Kasir (pengecek memilih namanya),
          dan di HP pribadi yang pemiliknya dicentang di sini. Memilih tugas butuh aplikasi Kasir HP 1.5.0;
          versi lama menampilkan tugas satu per satu.</div>
      </div>
    </div>

    <button type="submit" class="btn btn-primary">Simpan tugas</button>
    @if($semua->isNotEmpty())<a class="btn btn-default" href="{{ route('admin.cek-stok-rutin.index', ['toko' => $storeId]) }}">Batal</a>@endif
  </form>
  @endif
  </div>

  @endif
</div>
</div>

<script>
(function () {
  var tombol = document.querySelectorAll('.cs-tabs button');
  tombol.forEach(function (b) {
    b.addEventListener('click', function () {
      tombol.forEach(function (x) {
        x.classList.toggle('aktif', x === b);
        document.getElementById('cs-tab-' + x.dataset.tab).style.display = x === b ? '' : 'none';
      });
    });
  });
})();
(function () {
  var q = document.getElementById('cs-q');
  if (!q) return;
  var box = document.getElementById('cs-results');
  var list = document.getElementById('cs-tetap');
  var max = {{ \App\Models\StockCheckSchedule::MAX_FIXED }};
  var timer = null;
  function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; }
  function hitung() { document.getElementById('cs-jumlah').textContent = list.children.length; }
  q.addEventListener('input', function () {
    clearTimeout(timer);
    var v = q.value.trim();
    if (v.length < 2) { box.style.display = 'none'; return; }
    timer = setTimeout(function () {
      fetch('{{ route('admin.cek-stok-rutin.cari') }}?q=' + encodeURIComponent(v), { headers: { Accept: 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          box.innerHTML = d.goods.length ? d.goods.map(function (g) {
            return '<button type="button" data-id="' + g.id + '" data-name="' + esc(g.name) + '" data-code="' + esc(g.code) + '">'
              + esc(g.name) + ' <small class="cs-muted">' + esc(g.code) + '</small></button>';
          }).join('') : '<div class="cs-muted" style="padding:8px">Tidak ditemukan.</div>';
          box.style.display = 'block';
        });
    }, 250);
  });
  box.addEventListener('click', function (e) {
    var b = e.target.closest('button[data-id]');
    if (!b) return;
    if (list.querySelector('li[data-id="' + b.dataset.id + '"]')) { alert('Barang ini sudah ada di daftar.'); return; }
    if (list.children.length >= max) { alert('Paling banyak ' + max + ' barang tetap.'); return; }
    var li = document.createElement('li');
    li.dataset.id = b.dataset.id;
    li.innerHTML = '<span>' + esc(b.dataset.name) + ' <small class="cs-muted">' + esc(b.dataset.code) + '</small></span>'
      + '<input type="hidden" name="fixed_good_ids[]" value="' + b.dataset.id + '">'
      + '<button type="button" class="btn btn-xs btn-default" data-hapus>hapus</button>';
    list.appendChild(li);
    hitung();
    q.value = ''; box.style.display = 'none'; q.focus();
  });
  list.addEventListener('click', function (e) {
    if (e.target.closest('[data-hapus]')) { e.target.closest('li').remove(); hitung(); }
  });
  // Enter di kotak cari jangan mengirim formulir.
  q.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
})();
</script>
@endsection
