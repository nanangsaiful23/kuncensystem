{{-- Form tambah/ubah pegawai. $p = Cashier (baru atau lama), $action, $tombol, $toko = toko aktif. --}}
@php
  $isOld = old('_pegawai', '') === (string) ($p->id ?? 'baru');
  $jenis = $isOld ? old('jenis') : $p->jenis;
  $tokoPegawai = (string) ($isOld ? old('store_id') : ($p->store_id ?: tokoAktif()));
@endphp
<form method="POST" action="{{ $action }}" class="pg-form">
  {{ csrf_field() }}
  <input type="hidden" name="_pegawai" value="{{ $p->id ?? 'baru' }}">
  <input type="text" name="name" class="form-control pg-name" placeholder="Nama pegawai" maxlength="255" required
         value="{{ $isOld ? old('name') : $p->name }}">
  <select name="jenis" class="form-control" onchange="pgJenis(this)">
    @foreach(\App\Cashier::JENIS as $kode => $label)
      <option value="{{ $kode }}" {{ $jenis === $kode ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
  </select>
  <select name="store_id" class="form-control" required title="Toko tempat pegawai bekerja">
    <option value="">- Toko -</option>
    @foreach($toko as $t)
      <option value="{{ $t->id }}" {{ $tokoPegawai === (string) $t->id ? 'selected' : '' }}>{{ $t->name }}</option>
    @endforeach
  </select>
  <div class="pg-login" style="{{ $jenis === 'kasir' ? '' : 'display:none' }}">
    <input type="email" name="email" class="form-control" placeholder="Email login kasir" maxlength="255"
           value="{{ $isOld ? old('email') : $p->email }}">
    <input type="password" name="password" class="form-control" autocomplete="new-password" maxlength="100"
           placeholder="{{ $p->password ? 'Password baru (kosongkan bila tetap)' : 'Password login kasir' }}">
  </div>
  <button class="btn btn-primary">{{ $tombol }}</button>
</form>
