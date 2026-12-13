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
</style>

<div class="content-wrapper">
<div class="aa-wrap">
  <h3 style="margin-top:0">Akun Admin</h3>
  <p>Atur toko untuk tiap akun admin. <b>Semua toko</b>: akun bisa berpindah toko lewat pilihan di bagian atas halaman
     (untuk owner dan admin barang). <b>Satu toko</b>: akun hanya melihat dan bekerja di toko itu (misalnya supervisor toko).
     Perubahan berlaku pada halaman berikutnya yang dibuka akun tersebut.</p>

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
        <tr><th>Nama</th><th>Login</th><th>Role</th><th>Status</th><th>Toko</th></tr>
      </thead>
      <tbody>
        @forelse($admins as $a)
          <tr class="{{ $a->is_active ? '' : 'aa-row-off' }}">
            <td><b>{{ $a->name }}</b>@if($a->id === \Auth::id()) <span class="text-muted">(Anda)</span>@endif</td>
            <td>{{ $a->email }}</td>
            <td>{{ \App\Services\MenuAkses::roles()[$a->role] ?? $a->role }}</td>
            <td><span class="aa-badge {{ $a->is_active ? 'aa-on' : 'aa-off' }}">{{ $a->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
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
          </tr>
        @empty
          <tr><td colspan="5" class="text-muted">Belum ada akun admin.</td></tr>
        @endforelse
      </tbody>
    </table>
    </div>
  </div>
</div>
</div>
@endsection
