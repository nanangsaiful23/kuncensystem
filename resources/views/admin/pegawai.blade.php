@extends('layout.user', ['role' => 'admin', 'title' => 'Pegawai', 'default' => ['page_name' => 'Pegawai']])

@section('content')
<style>
  .pg-wrap { padding: 15px; max-width: 1000px; }
  .pg-card { background: #fff; border: 1px solid #ddd; border-radius: 6px; padding: 15px; margin-bottom: 15px; }
  .pg-table { width: 100%; border-collapse: collapse; }
  .pg-table th, .pg-table td { padding: 8px 10px; border-bottom: 1px solid #eee; text-align: left; vertical-align: top; }
  .pg-table th { background: #f4f4f4; }
  .pg-muted { color: #888; font-size: 12px; }
  .pg-badge { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 12px; }
  .pg-on { background: #dff0d8; color: #3c763d; }
  .pg-off { background: #f2dede; color: #a94442; }
  .pg-kasir { background: #d9edf7; color: #31708f; }
  .pg-non { background: #f5f5f5; color: #555; }
  .pg-row-off td { color: #999; }
  .pg-edit { background: #fafafa; }
  .pg-form { display: flex; gap: 8px; flex-wrap: wrap; align-items: flex-start; }
  .pg-form .form-control { width: auto; }
  .pg-form .pg-name { flex: 1; min-width: 180px; }
  .pg-login { display: flex; gap: 8px; flex-wrap: wrap; }
  .pg-toko-lain { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; padding-top: 6px; }
  .pg-toko-lain label { font-weight: normal; margin: 0; }
  .pg-tambahan { color: #777; font-size: 12px; }
  .pg-scroll { overflow-x: auto; }
</style>

<div class="content-wrapper">
<div class="pg-wrap">
  <h3 style="margin-top:0">Pegawai</h3>
  <p>Semua pegawai toko. <b>Kasir</b> bisa login kasir (web, Kasir HP, Kasir PC) dengan email &amp; password.
     <b>Non-kasir</b> (gudang, sopir, dll.) tidak bisa login kasir; cukup nama, nanti dipakai untuk absen dari HP masing-masing.
     Setiap pegawai terikat ke satu <b>toko</b>; kasir hanya bisa berjualan di toko itu.</p>

  @if(session('pegawai_ok'))
    <div class="alert alert-success">{{ session('pegawai_ok') }}</div>
  @endif
  @if($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
  @endif

  @if(! $kolomAda)
    <div class="alert alert-warning">
      Kolom pegawai belum ada dan gagal dibuat otomatis (akun database mungkin tidak boleh mengubah tabel).
      Jalankan sekali file <code>docs/sql/2026-12-06-pegawai-dan-menu-perangkat.sql</code> di phpMyAdmin, lalu buka halaman ini lagi.
    </div>
  @else

  <div class="pg-card">
    <h4 style="margin-top:0">Daftar pegawai</h4>
    <div class="pg-scroll">
    <table class="pg-table">
      <thead>
        <tr><th>Nama</th><th>Toko</th><th>Jenis</th><th>Login kasir</th><th>HP pribadi</th><th>Status</th><th></th></tr>
      </thead>
      <tbody>
        @forelse($pegawai as $p)
          <tr class="{{ $p->is_active ? '' : 'pg-row-off' }}">
            <td><b>{{ $p->name }}</b></td>
            <td>{{ $namaToko[$p->store_id] ?? '-' }}
              @if($tabelToko && $p->tokoTambahan->isNotEmpty())
                <div class="pg-tambahan">+ {{ $p->tokoTambahan->map(fn ($t) => $namaToko[$t->id] ?? 'Toko ' . $t->id)->implode(', ') }}</div>
              @endif
            </td>
            <td><span class="pg-badge {{ $p->isKasir() ? 'pg-kasir' : 'pg-non' }}">{{ \App\Cashier::JENIS[$p->jenis] ?? $p->jenis }}</span></td>
            <td>{{ $p->email ?: '-' }}</td>
            <td>
              @forelse($p->relationLoaded('devices') ? $p->devices : [] as $d)
                <div>{{ $d->code }} · {{ $d->name }}</div>
              @empty
                <span class="pg-muted">-</span>
              @endforelse
            </td>
            <td><span class="pg-badge {{ $p->is_active ? 'pg-on' : 'pg-off' }}">{{ $p->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
            <td style="white-space:nowrap">
              <button type="button" class="btn btn-xs btn-default" onclick="pgEdit({{ $p->id }})">Ubah</button>
              <form method="POST" action="{{ route('admin.pegawai.toggle', $p) }}" style="display:inline"
                    onsubmit="return {{ $p->is_active ? "confirm('Nonaktifkan " . e($p->name) . "?" . ($p->isKasir() ? ' Akun ini tidak bisa dipakai transaksi lagi.' : '') . "')" : 'true' }}">
                {{ csrf_field() }}
                <button class="btn btn-xs {{ $p->is_active ? 'btn-danger' : 'btn-success' }}">{{ $p->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
              </form>
            </td>
          </tr>
          <tr id="pg-edit-{{ $p->id }}" class="pg-edit" style="{{ old('_pegawai') == $p->id ? '' : 'display:none' }}">
            <td colspan="7">
              @include('admin.pegawai-form', ['p' => $p, 'action' => route('admin.pegawai.update', $p), 'tombol' => 'Simpan'])
            </td>
          </tr>
        @empty
          <tr><td colspan="7" class="pg-muted">Belum ada pegawai.</td></tr>
        @endforelse
      </tbody>
    </table>
    </div>
  </div>

  <div class="pg-card">
    <h4 style="margin-top:0">Tambah pegawai</h4>
    @include('admin.pegawai-form', ['p' => new \App\Cashier(['jenis' => 'non_kasir']), 'action' => route('admin.pegawai.store'), 'tombol' => 'Tambah pegawai'])
  </div>

  @endif
</div>
</div>

<script>
  function pgEdit(id) {
    var row = document.getElementById('pg-edit-' + id);
    row.style.display = row.style.display === 'none' ? '' : 'none';
  }
  function pgJenis(sel) {
    var login = sel.form.querySelector('.pg-login');
    login.style.display = sel.value === 'kasir' ? '' : 'none';
  }
</script>
@endsection
