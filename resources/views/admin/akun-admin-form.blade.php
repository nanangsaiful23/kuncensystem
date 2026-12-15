{{-- Form buat/ubah akun admin. $a = Admin (baru atau lama), $action, $tombol, $toko = toko aktif. --}}
@php
  $kunci = (string) ($a->id ?? 'baru');
  $isOld = old('_akun', '') === $kunci;
  $nilai = fn ($kolom) => $isOld ? old($kolom) : $a->{$kolom};
  $role  = (string) ($nilai('role') ?: 'admin');
  $tokoA = (string) $nilai('store_id');
  $diriSendiri = $a->exists && $a->id === \Auth::id();
@endphp
<form method="POST" action="{{ $action }}" class="aa-edit">
  {{ csrf_field() }}
  <input type="hidden" name="_akun" value="{{ $kunci }}">
  <label>Nama
    <input type="text" name="name" class="form-control" maxlength="255" required value="{{ $nilai('name') }}">
  </label>
  <label>Login
    <input type="text" name="email" class="form-control" maxlength="255" required autocomplete="off"
           placeholder="email atau nama login" value="{{ $nilai('email') }}">
  </label>
  <label>Role
    <select name="role" class="form-control" required>
      @foreach(\App\Admin::ROLES as $kode => $label)
        <option value="{{ $kode }}" {{ $role === $kode ? 'selected' : '' }}
                {{ $diriSendiri && $kode !== 'superadmin' ? 'disabled' : '' }}>{{ $label }}</option>
      @endforeach
    </select>
  </label>
  <label>Toko
    <select name="store_id" class="form-control">
      <option value="">Semua toko</option>
      @foreach($toko as $t)
        <option value="{{ $t->id }}" {{ $tokoA === (string) $t->id ? 'selected' : '' }}>Hanya {{ $t->name }}</option>
      @endforeach
    </select>
  </label>
  <label>Password
    <input type="password" name="password" class="form-control" autocomplete="new-password" maxlength="100"
           {{ $a->exists ? '' : 'required' }} placeholder="{{ $a->exists ? 'Kosongkan bila tetap' : 'Minimal 6 karakter' }}">
  </label>
  <button class="btn btn-primary">{{ $tombol }}</button>
</form>
