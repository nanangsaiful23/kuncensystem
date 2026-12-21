{{-- Form tambah/ubah pegawai. $p = Cashier (baru atau lama), $action, $tombol, $toko = toko aktif. --}}
@php
  $isOld = old('_pegawai', '') === (string) ($p->id ?? 'baru');
  $jenis = $isOld ? old('jenis') : $p->jenis;
  $tokoPegawai = (string) ($isOld ? old('store_id') : ($p->store_id ?: tokoAktif()));
  // Toko tambahan: pegawai yang bergantian di beberapa toko cukup satu akun.
  $tokoLain = array_map('strval', $isOld ? (array) old('toko_lain', []) : ($p->exists && ($tabelToko ?? false) ? $p->tokoTambahan->pluck('id')->all() : []));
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
  @if(($tabelToko ?? false) && count($toko) > 1)
    <div class="pg-toko-lain" title="Toko lain tempat pegawai ini juga bekerja. Kasir bisa berjualan di toko utama dan toko yang dicentang.">
      <span>Juga bekerja di:</span>
      @foreach($toko as $t)
        <label><input type="checkbox" name="toko_lain[]" value="{{ $t->id }}" {{ in_array((string) $t->id, $tokoLain, true) ? 'checked' : '' }}> {{ $t->name }}</label>
      @endforeach
    </div>
  @endif
  <div class="pg-login" style="{{ $jenis === 'kasir' ? '' : 'display:none' }}">
    <input type="email" name="email" class="form-control" placeholder="Email login kasir" maxlength="255"
           value="{{ $isOld ? old('email') : $p->email }}">
    <input type="password" name="password" class="form-control" autocomplete="new-password" maxlength="100"
           placeholder="{{ $p->password ? 'Password baru (kosongkan bila tetap)' : 'Password login kasir' }}">
  </div>
  <button class="btn btn-primary">{{ $tombol }}</button>
</form>
