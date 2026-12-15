@extends('layout.user', ['role' => 'admin', 'title' => 'Akun Admin', 'default' => ['page_name' => 'Akun Admin']])

@section('content')
<style>
  .aa-wrap { padding: 15px; max-width: 1000px; }
  .aa-card { background: #fff; border: 1px solid #ddd; border-radius: 6px; padding: 15px; margin-bottom: 15px; }
  .aa-table { width: 100%; border-collapse: collapse; }
  .aa-table th, .aa-table td { padding: 8px 10px; border-bottom: 1px solid #eee; text-align: left; vertical-align: middle; }
  .aa-table th { background: #f4f4f4; }
  .aa-badge { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 12px; }
  .aa-on { background: #dff0d8; color: #3c763d; }
  .aa-off { background: #f2dede; color: #a94442; }
  .aa-row-off td { color: #999; }
  .aa-form { display: flex; gap: 6px; align-items: center; }
  .aa-form .form-control { width: auto; }
  .aa-scroll { overflow-x: auto; }
  .aa-edit { display: flex; gap: 8px; flex-wrap: wrap; align-items: flex-end; }
  .aa-edit label { display: flex; flex-direction: column; font-weight: normal; margin: 0; font-size: 12px; color: #666; }
  .aa-edit .form-control { width: auto; min-width: 150px; }
</style>

<div class="content-wrapper">
<div class="aa-wrap">
  <h3 style="margin-top:0">Akun Admin</h3>
  <p>Buat akun admin baru, ubah nama, login, role, dan password, serta atur toko tiap akun. <b>Semua toko</b>: akun bisa berpindah toko lewat pilihan di bagian atas halaman
     (untuk owner dan admin barang). <b>Satu toko</b>: akun hanya melihat dan bekerja di toko itu (misalnya supervisor toko).
     Perubahan berlaku pada halaman berikutnya yang dibuka akun tersebut.
     Akun <b>Nonaktif</b> tidak bisa login (superadmin selalu bisa).</p>

  @if(session('akun_admin_ok'))
    <div class="alert alert-success">{{ session('akun_admin_ok') }}</div>
  @endif
  @if($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
  @endif

  <div class="aa-card">
    <div class="aa-scroll">
    <table class="aa-table">
      <thead>
        <tr><th>Nama</th><th>Login</th><th>Role</th><th>Status</th><th>Toko</th><th></th></tr>
      </thead>
      <tbody>
        @forelse($admins as $a)
          <tr class="{{ $a->bolehLogin() ? '' : 'aa-row-off' }}">
            <td><b>{{ $a->name }}</b>@if($a->id === \Auth::id()) <span class="text-muted">(Anda)</span>@endif</td>
            <td>{{ $a->email }}</td>
            <td>{{ \App\Services\MenuAkses::roles()[$a->role] ?? $a->role }}</td>
            <td><span class="aa-badge {{ $a->bolehLogin() ? 'aa-on' : 'aa-off' }}">{{ $a->bolehLogin() ? 'Aktif' : 'Nonaktif' }}</span></td>
            <td>
              <form method="POST" action="{{ route('admin.akun-admin.update', $a) }}" class="aa-form">
                {{ csrf_field() }}
                <select name="store_id" class="form-control input-sm" aria-label="Toko {{ $a->name }}">
                  <option value="">Semua toko</option>
                  @foreach($toko as $t)
                    <option value="{{ $t->id }}" {{ (string) $a->store_id === (string) $t->id ? 'selected' : '' }}>Hanya {{ $t->name }}</option>
                  @endforeach
                  @if($a->store_id && ! $toko->contains('id', $a->store_id))
                    <option value="{{ $a->store_id }}" selected disabled>{{ $namaToko[$a->store_id] ?? 'Toko ' . $a->store_id }} (nonaktif)</option>
                  @endif
                </select>
                <button class="btn btn-sm btn-default">Simpan</button>
              </form>
            </td>
            <td style="white-space:nowrap">
              <button type="button" class="btn btn-xs btn-default" onclick="aaEdit({{ $a->id }})">Ubah</button>
              @if($a->role !== 'superadmin')
                <form method="POST" action="{{ route('admin.akun-admin.toggle', $a) }}" style="display:inline"
                      onsubmit="return {{ $a->is_active ? "confirm('Nonaktifkan " . e($a->name) . "? Akun ini tidak bisa login lagi.')" : 'true' }}">
                  {{ csrf_field() }}
                  <button class="btn btn-xs {{ $a->is_active ? 'btn-danger' : 'btn-success' }}">{{ $a->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                </form>
              @endif
            </td>
          </tr>
          <tr id="aa-edit-{{ $a->id }}" style="{{ old('_akun') == $a->id ? '' : 'display:none' }}">
            <td colspan="6">
              @include('admin.akun-admin-form', ['a' => $a, 'action' => route('admin.akun-admin.ubah', $a), 'tombol' => 'Simpan'])
            </td>
          </tr>
        @empty
          <tr><td colspan="6" class="text-muted">Belum ada akun admin.</td></tr>
        @endforelse
      </tbody>
    </table>
    </div>
  </div>

  <div class="aa-card">
    <h4 style="margin-top:0">Buat akun admin</h4>
    <p class="text-muted" style="margin-bottom:10px">Contoh: supervisor Jadigrosir = role Supervisor, toko Hanya Jadigrosir.
       Login dipakai di halaman masuk admin (boleh alamat email atau nama tanpa spasi).</p>
    @include('admin.akun-admin-form', ['a' => new \App\Admin(['role' => 'supervisor']), 'action' => route('admin.akun-admin.store'), 'tombol' => 'Buat akun'])
  </div>
</div>
</div>
<script>
  function aaEdit(id) {
    var row = document.getElementById('aa-edit-' + id);
    row.style.display = row.style.display === 'none' ? '' : 'none';
  }
</script>
@endsection
