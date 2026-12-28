@extends('layout.user', ['role' => 'admin', 'title' => 'Absensi Pegawai', 'default' => ['page_name' => 'Absensi Pegawai']])

@use('App\Services\RekapAbsen')
@use('App\Models\AttendanceLog')

@section('content')
<style>
  .ab-wrap { padding: 15px; max-width: 1150px; }
  .ab-card { background: #fff; border: 1px solid #ddd; border-radius: 6px; padding: 15px; margin-bottom: 15px; }
  .ab-table { width: 100%; border-collapse: collapse; }
  .ab-table th, .ab-table td { padding: 8px 10px; border-bottom: 1px solid #eee; text-align: left; vertical-align: top; }
  .ab-table th { background: #f4f4f4; white-space: nowrap; }
  .ab-num { text-align: right !important; white-space: nowrap; }
  .ab-muted { color: #888; font-size: 12px; }
  .ab-badge { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 12px; white-space: nowrap; }
  .ab-kerja { background: #dff0d8; color: #3c763d; }
  .ab-istirahat { background: #fcf8e3; color: #8a6d3b; }
  .ab-perjalanan { background: #d9edf7; color: #31708f; }
  .ab-pulang { background: #eee; color: #555; }
  .ab-belum { background: #f2dede; color: #a94442; }
  .ab-flag { color: #a94442; font-size: 12px; }
  .ab-detail { background: #fafafa; }
  .ab-log { display: flex; gap: 10px; align-items: baseline; padding: 3px 0; flex-wrap: wrap; }
  .ab-log-time { font-family: monospace; font-weight: 700; }
  .ab-form { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
  .ab-form .form-control { width: auto; }
  .ab-scroll { overflow-x: auto; }
  .ab-luar { color: #a94442; }
</style>

<div class="content-wrapper">
<div class="ab-wrap">
  <h3 style="margin-top:0">Absensi Pegawai</h3>
  <p class="ab-muted" style="font-size:13px">Dari tombol absen di HP pribadi pegawai (menu <b>Absen</b> di aplikasi Kasir HP).
    Waktu memakai jam server, bukan jam HP. Hanya superadmin yang bisa melihat halaman ini; pegawai hanya melihat lama istirahatnya sendiri di HP.</p>

  @if(session('absensi_ok'))
    <div class="alert alert-success">{{ session('absensi_ok') }}</div>
  @endif
  @if($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
  @endif

  @if(! $tabelAda)
    <div class="alert alert-warning">
      Tabel absensi belum ada dan gagal dibuat otomatis (akun database mungkin tidak boleh membuat tabel).
      Jalankan sekali <code>docs/sql/2026-12-06-pegawai-dan-menu-perangkat.sql</code> (kalau belum) lalu
      <code>docs/sql/2026-12-08-absensi-pegawai.sql</code> di phpMyAdmin, lalu buka halaman ini lagi.
    </div>
  @else

  @if(! $adaHpAbsen)
    <div class="alert alert-info">Belum ada HP dengan menu Absen. Di <a href="{{ route('admin.kasir-hp.index') }}">Pengaturan › Kasir HP</a>,
      tambah HP pegawai (bawaannya menu Absen) dan pilih pegawai pemiliknya.</div>
  @endif

  <div class="ab-card">
    <form method="GET" action="{{ route('admin.absensi.index') }}" class="ab-form">
      <label style="margin:0">Dari</label>
      <input type="date" name="dari" class="form-control" value="{{ $dari->format('Y-m-d') }}">
      <label style="margin:0">sampai</label>
      <input type="date" name="sampai" class="form-control" value="{{ $sampai->format('Y-m-d') }}">
      <button class="btn btn-primary">Tampilkan</button>
      <a class="btn btn-default" href="{{ route('admin.absensi.index') }}">Hari ini</a>
      <a class="btn btn-default" href="{{ route('admin.absensi.index', ['dari' => today()->subDay()->format('Y-m-d'), 'sampai' => today()->subDay()->format('Y-m-d')]) }}">Kemarin</a>
      <a class="btn btn-default" href="{{ route('admin.absensi.index', ['dari' => today()->startOfMonth()->format('Y-m-d'), 'sampai' => today()->format('Y-m-d')]) }}">Bulan ini</a>
      <a class="btn btn-default" href="{{ route('admin.absensi.index', ['dari' => today()->subMonthNoOverflow()->startOfMonth()->format('Y-m-d'), 'sampai' => today()->subMonthNoOverflow()->endOfMonth()->format('Y-m-d')]) }}">Bulan lalu</a>
    </form>
  </div>

  @if(! $satuHari && $total->isNotEmpty())
    <div class="ab-card">
      <h4 style="margin-top:0">Ringkasan {{ $dari->format('d-m-Y') }} s/d {{ $sampai->format('d-m-Y') }}</h4>
      <div class="ab-scroll">
      <table class="ab-table">
        <thead><tr><th>Pegawai</th><th class="ab-num">Hari masuk</th><th class="ab-num">Total kerja</th><th class="ab-num">Total istirahat</th><th class="ab-num">Rata-rata istirahat/hari</th><th class="ab-num">Kali istirahat</th>@if($adaPerjalanan)<th class="ab-num">Total perjalanan</th>@endif</tr></thead>
        <tbody>
          @foreach($total as $t)
            <tr>
              <td><b>{{ $t['pegawai']->name }}</b></td>
              <td class="ab-num">{{ $t['hari'] }}</td>
              <td class="ab-num">{{ RekapAbsen::durasi($t['kerja']) }}
                @if($t['kerja_kosong'])<div class="ab-flag">{{ $t['kerja_kosong'] }} hari belum lengkap</div>@endif</td>
              <td class="ab-num">{{ RekapAbsen::durasi($t['istirahat']) }}</td>
              <td class="ab-num">{{ RekapAbsen::durasi(intdiv($t['istirahat'], max(1, $t['hari']))) }}</td>
              <td class="ab-num">{{ $t['jumlah_istirahat'] }}</td>
              @if($adaPerjalanan)<td class="ab-num">{{ RekapAbsen::durasi($t['perjalanan']) }}</td>@endif
            </tr>
          @endforeach
        </tbody>
      </table>
      </div>
    </div>
  @endif

  <div class="ab-card">
    <h4 style="margin-top:0">{{ $satuHari ? ($dari->isToday() ? 'Hari ini, ' : '') . RekapAbsen::tanggal($dari) : 'Per hari' }}</h4>
    <div class="ab-scroll">
    <table class="ab-table">
      <thead>
        <tr>
          @unless($satuHari)<th>Tanggal</th>@endunless
          <th>Pegawai</th><th>Status</th><th>Mulai kerja</th><th>Pulang</th><th class="ab-num">Lama kerja</th><th class="ab-num">Istirahat</th>@if($adaPerjalanan)<th class="ab-num">Perjalanan</th>@endif<th>Catatan</th><th></th>
        </tr>
      </thead>
      <tbody>
        @forelse($baris as $i => $b)
          @php $r = $b['r']; $p = $b['pegawai']; @endphp
          <tr>
            @unless($satuHari)<td style="white-space:nowrap">{{ RekapAbsen::tanggal($b['tanggal'], true) }}</td>@endunless
            <td><b>{{ $p->name }}</b>@if(! $p->isKasir())<div class="ab-muted">non-kasir</div>@endif</td>
            <td>
              @switch($r['status'])
                @case('kerja') <span class="ab-badge ab-kerja">Sedang kerja</span> @break
                @case('istirahat') <span class="ab-badge ab-istirahat">Istirahat sejak {{ $r['istirahat_sejak']->format('H:i') }}</span> @break
                @case('perjalanan') <span class="ab-badge ab-perjalanan">Perjalanan sejak {{ $r['perjalanan_sejak']->format('H:i') }}</span> @break
                @case('pulang') <span class="ab-badge ab-pulang">Pulang</span> @break
                @default <span class="ab-badge ab-belum">Belum absen</span>
              @endswitch
            </td>
            <td>{{ $r['masuk'] ? $r['masuk']->format('H:i') : '-' }}</td>
            <td>{{ $r['pulang'] ? $r['pulang']->format('H:i') : '-' }}</td>
            <td class="ab-num">{{ RekapAbsen::durasi($r['kerja']) }}</td>
            <td class="ab-num">{{ RekapAbsen::durasi($r['istirahat']) }}@if($r['jumlah_istirahat'])<div class="ab-muted">{{ $r['jumlah_istirahat'] }}x</div>@endif</td>
            @if($adaPerjalanan)<td class="ab-num">{{ RekapAbsen::durasi($r['perjalanan']) }}@if($r['jumlah_perjalanan'])<div class="ab-muted">{{ $r['jumlah_perjalanan'] }}x</div>@endif</td>@endif
            <td>@foreach($r['catatan'] as $c)<div class="ab-flag">{{ $c }}</div>@endforeach</td>
            <td><button type="button" class="btn btn-xs btn-default" onclick="abToggle({{ $i }})">Detail</button></td>
          </tr>
          <tr id="ab-d-{{ $i }}" class="ab-detail" style="{{ old('_baris') === (string) $i ? '' : 'display:none' }}">
            <td colspan="{{ ($satuHari ? 8 : 9) + ($adaPerjalanan ? 1 : 0) }}">
              @forelse($r['logs'] as $log)
                <div class="ab-log">
                  <span class="ab-log-time">{{ $log->at->format('H:i:s') }}</span>
                  <b>{{ $log->label() }}</b>
                  @if($log->source === 'admin')
                    <span class="ab-badge ab-pulang">koreksi admin</span>
                    @if($log->note)<span class="ab-muted">{{ $log->note }}</span>@endif
                  @else
                    @if($log->tempat)
                      <span class="{{ $log->tempat['luar'] ? 'ab-luar' : 'ab-muted' }}">{{ $log->tempat['label'] }}</span>
                    @endif
                    @if($log->lat !== null)
                      <a class="ab-muted" target="_blank" rel="noopener" href="https://www.google.com/maps?q={{ $log->lat }},{{ $log->lng }}">peta{{ $log->accuracy ? ' (±' . $log->accuracy . ' m)' : '' }}</a>
                    @endif
                    @if($log->offline)
                      <span class="ab-flag">terkirim terlambat {{ RekapAbsen::durasi($log->delay_seconds) }} (HP offline)</span>
                    @endif
                    @if($log->device)<span class="ab-muted">{{ $log->device->code }}</span>@endif
                  @endif
                  <form method="POST" action="{{ route('admin.absensi.log.destroy', $log) }}" style="display:inline"
                        onsubmit="return confirm('Hapus catatan {{ $log->label() }} {{ $log->at->format('H:i') }} dari rekap?')">
                    {{ csrf_field() }}
                    <button class="btn btn-xs btn-link" style="color:#a94442;padding:0">hapus</button>
                  </form>
                </div>
              @empty
                <div class="ab-muted">Belum ada catatan.</div>
              @endforelse
              <form method="POST" action="{{ route('admin.absensi.log.store') }}" class="ab-form" style="margin-top:8px">
                {{ csrf_field() }}
                <input type="hidden" name="_baris" value="{{ $i }}">
                <input type="hidden" name="cashier_id" value="{{ $p->id }}">
                <input type="hidden" name="tanggal" value="{{ $b['tanggal']->format('Y-m-d') }}">
                <span>Tambah koreksi:</span>
                <select name="type" class="form-control input-sm">
                  @foreach(AttendanceLog::TYPES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                </select>
                <input type="time" name="jam" class="form-control input-sm" required>
                <input type="text" name="note" class="form-control input-sm" maxlength="255" placeholder="Keterangan (mis. lupa tekan)">
                <button class="btn btn-sm btn-primary">Tambah</button>
              </form>
            </td>
          </tr>
        @empty
          <tr><td colspan="10" class="ab-muted">Tidak ada absen di rentang ini.</td></tr>
        @endforelse
      </tbody>
    </table>
    </div>
    @if(! $satuHari)
      <div class="ab-muted" style="margin-top:6px">Pegawai yang tidak absen sama sekali pada suatu hari tidak ditampilkan. Untuk menambah absen hari kosong, buka tanggal itu saja.</div>
    @endif
  </div>

  <div class="ab-card">
    <h4 style="margin-top:0">Perjalanan antar toko</h4>
    <p class="ab-muted" style="font-size:13px">Centang toko yang pegawainya berkumpul di toko utama dulu, lalu berangkat ke toko itu (dan kembali lagi sebelum pulang).
      Di HP pegawainya muncul tombol <b>Perjalanan</b> dan <b>Sampai</b>. Lama perjalanan dicatat terpisah, tidak ikut <b>Lama kerja</b>. Perlu aplikasi Kasir HP 1.6.0.</p>
    @if($kolomPerjalanan)
      <form method="POST" action="{{ route('admin.absensi.perjalanan.store') }}">
        {{ csrf_field() }}
        @foreach($toko as $t)
          <div style="margin-bottom:6px">
            <label style="font-weight:normal;margin:0"><input type="checkbox" name="toko[]" value="{{ $t->id }}" @checked($t->absen_perjalanan)> <b>{{ $t->name }}</b> pakai perjalanan</label>
            <div class="ab-muted" style="margin-left:18px">Pegawai: {{ $pegawaiPerToko[$t->id] ?: 'belum ada' }}</div>
          </div>
        @endforeach
        <button class="btn btn-primary">Simpan</button>
      </form>
    @else
      <div class="alert alert-warning" style="margin:0">Kolom pengaturan gagal dibuat otomatis. Jalankan sekali <code>docs/sql/2026-12-29-absen-perjalanan.sql</code> di phpMyAdmin, lalu buka halaman ini lagi.</div>
    @endif
  </div>

  <div class="ab-card">
    <h4 style="margin-top:0">Lokasi toko</h4>
    <p class="ab-muted" style="font-size:13px">Dipakai untuk menandai absen <b>di toko</b> atau <b>di luar toko</b>. Lokasi hanya dicatat; pegawai tetap bisa absen walau GPS meleset.
      Cara mengambil koordinat: buka Google Maps, tekan lama titik toko, salin angka seperti <code>-7.7956, 110.3695</code>.</p>
    @if($places->isNotEmpty())
      <table class="ab-table" style="margin-bottom:10px">
        <thead><tr><th>Nama</th><th>Koordinat</th><th class="ab-num">Radius</th><th></th></tr></thead>
        <tbody>
          @foreach($places as $pl)
            <tr>
              <td>{{ $pl->name }}</td>
              <td><a target="_blank" rel="noopener" href="https://www.google.com/maps?q={{ $pl->lat }},{{ $pl->lng }}">{{ $pl->lat }}, {{ $pl->lng }}</a></td>
              <td class="ab-num">{{ $pl->radius }} m</td>
              <td>
                <form method="POST" action="{{ route('admin.absensi.place.destroy', $pl) }}" onsubmit="return confirm('Hapus lokasi {{ e($pl->name) }}?')">
                  {{ csrf_field() }}
                  <button class="btn btn-xs btn-danger">Hapus</button>
                </form>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    @endif
    <form method="POST" action="{{ route('admin.absensi.place.store') }}" class="ab-form">
      {{ csrf_field() }}
      <input type="text" name="name" class="form-control" maxlength="100" placeholder="Nama, mis. Toko Kuncen" required value="{{ old('name') }}">
      <input type="text" name="koordinat" class="form-control" style="min-width:220px" placeholder="-7.7956, 110.3695" required value="{{ old('koordinat') }}">
      <input type="number" name="radius" class="form-control" style="width:110px" min="20" max="2000" value="{{ old('radius', 150) }}" title="Radius (meter)">
      <span class="ab-muted">meter</span>
      <button class="btn btn-primary">Simpan lokasi</button>
    </form>
  </div>

  @endif
</div>
</div>

<script>
  function abToggle(i) {
    var row = document.getElementById('ab-d-' + i);
    row.style.display = row.style.display === 'none' ? '' : 'none';
  }
</script>
@endsection
