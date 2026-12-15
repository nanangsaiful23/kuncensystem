@extends('layout.user', ['role' => 'admin', 'title' => 'Data Toko', 'default' => ['page_name' => 'Data Toko']])

@section('content')
<style>
  .wt-wrap { padding: 15px; max-width: 900px; }
  .wt-card { background: #fff; border: 1px solid #ddd; border-radius: 6px; padding: 15px; margin-bottom: 15px; }
  .wt-judul { display: flex; align-items: center; gap: 8px; margin: 0 0 12px; }
  .wt-judul b { font-size: 16px; font-weight: 600; }
  .wt-kode { font-size: 12px; color: #555; border: 1px solid #ccc; border-radius: 3px; padding: 0 6px; }
  .wt-nonaktif { font-size: 12px; color: #a94442; }

  /* contoh header, sama susunannya dengan header dashboard */
  .wt-header { display: flex; height: 46px; border: 1px solid #ddd; border-radius: 4px; overflow: hidden; margin-bottom: 14px; }
  .wt-header .wt-logo { width: 130px; flex: none; background: #fff; display: flex; align-items: center; padding: 0 12px; border-right: 1px solid #eee; font-size: 13px; font-weight: 600; white-space: nowrap; overflow: hidden; }
  .wt-header .wt-bar { flex: 1; display: flex; align-items: center; gap: 14px; padding: 0 14px; transition: background-color .15s; }
  .wt-header .wt-bar span, .wt-header .wt-bar i { color: inherit !important; }
  .wt-header .wt-spasi { flex: 1; }
  .wt-header .wt-pilih { background: #fff; border-radius: 4px; padding: 3px 9px; font-weight: 600 !important; font-size: 13px; white-space: nowrap; }
  @media (max-width: 480px) { .wt-header .wt-logo { display: none; } }
  .wt-header .wt-akun { font-size: 13px; white-space: nowrap; }

  .wt-pilihan { display: flex; flex-wrap: wrap; gap: 6px 4px; margin-bottom: 10px; }
  .wt-swatch { position: relative; width: 66px; margin: 0; text-align: center; font-size: 11px; font-weight: 400; line-height: 1.3; cursor: pointer; }
  .wt-swatch input[type=radio] { position: absolute; top: 8px; left: 50%; opacity: 0; }
  .wt-bulat { display: block; width: 38px; height: 38px; margin: 0 auto 3px; border-radius: 50%; border: 3px solid #fff; box-shadow: 0 0 0 1px #bbb; }
  .wt-swatch input:checked + .wt-bulat { box-shadow: 0 0 0 3px #111; }
  .wt-swatch input:focus-visible + .wt-bulat { outline: 2px dashed #111; outline-offset: 3px; }
  .wt-swatch.wt-terpakai { cursor: not-allowed; }
  .wt-swatch.wt-terpakai .wt-bulat { opacity: .35; }
  .wt-swatch .wt-catatan { display: block; color: #888; }
  .wt-lain .wt-bulat-lain { background: conic-gradient(#e33, #eb0, #3b3, #0bd, #33e, #d3d, #e33); }
  .wt-lain input[type=color] { position: absolute; top: 0; left: 14px; width: 38px; height: 38px; opacity: 0; cursor: pointer; border: 0; padding: 0; }

  .wt-aksi { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
  .wt-peringatan { font-size: 13px; }
  .wt-peringatan.mirip { color: #8a6d3b; }
  .wt-peringatan.sama { color: #a94442; font-weight: 600; }

  .wt-header .wt-logo img { max-height: 30px; max-width: 40px; object-fit: contain; margin-right: 6px; flex: none; }
  .wt-logo-atur { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; border-top: 1px solid #eee; margin-top: 14px; padding-top: 12px; }
  .wt-logo-atur .wt-logo-kini { width: 64px; height: 64px; border: 1px solid #ddd; border-radius: 6px; display: flex; align-items: center; justify-content: center; background: #fafafa; flex: none; }
  .wt-logo-atur .wt-logo-kini img { max-width: 56px; max-height: 56px; object-fit: contain; }
  .wt-logo-atur form { margin: 0; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
  .wt-logo-atur input[type=file] { max-width: 230px; font-size: 13px; }
  .wt-logo-catatan { font-size: 12px; color: #777; width: 100%; margin: 0; }

  .wt-data { border-bottom: 1px solid #eee; margin-bottom: 14px; padding-bottom: 12px; }
  .wt-data .wt-baris { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 12px; margin-bottom: 8px; }
  .wt-data label { display: block; font-size: 12px; font-weight: 600; color: #555; margin: 0 0 2px; }
  .wt-data .wt-lebar { grid-column: 1 / -1; }
  .wt-data .wt-ket { font-size: 12px; color: #777; margin: 0 0 8px; }
  @media (max-width: 600px) { .wt-data .wt-baris { grid-template-columns: 1fr; } }
</style>

<div class="content-wrapper">
<div class="wt-wrap">
  <h3 style="margin-top:0">Data Toko</h3>
  <p>Nama, alamat, telepon, dan kaki struk tiap toko dipakai di struk dan label harga. Alamat atau telepon yang kosong tidak dicetak.</p>
  <p>Tiap toko punya warna sendiri di dashboard: bar atas, nama toko di logo, label dan garis tepi sidebar. Semua akun yang sedang bekerja di toko itu (admin, supervisor, kasir web)
     melihat warna yang sama, dan saat admin berganti toko warnanya ikut berganti. Judul tab browser juga diawali kode toko, mis.
     <b>{{ $toko->first()?->code ?? 'NTN' }} · Laporan Penjualan</b>.</p>
  <p>Pilih warna yang jelas berbeda antartoko. Satu warna tidak bisa dipakai dua toko.</p>

  @if(session('warna_toko_ok'))
    <div class="alert alert-success">{{ session('warna_toko_ok') }}</div>
  @endif
  @if($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
  @endif
  @unless($siap)
    <div class="alert alert-warning">
      Kolom warna belum ada di database, jadi warna belum bisa disimpan (yang tampil sekarang warna bawaan). Jalankan dulu:<br>
      <code>php artisan migrate --path=database/migrations/2026_12_19_000001_add_color_to_stores.php</code>
    </div>
  @endunless
  @if($siap && ! $siapLogo)
    <div class="alert alert-warning">
      Kolom logo belum ada di database, jadi logo belum bisa diunggah. Jalankan dulu:<br>
      <code>php artisan migrate --path=database/migrations/2026_12_20_000001_add_logo_to_stores.php</code>
    </div>
  @endif

  @foreach($toko as $s)
    @php $warna = $dipakai[$s->id]; @endphp
    <div class="wt-card">
      <div class="wt-judul">
        <b>{{ $s->name }}</b> <span class="wt-kode">{{ $s->code }}</span>
        @unless($s->is_active) <span class="wt-nonaktif">nonaktif</span> @endunless
      </div>

      @php $f = 'data-' . $s->id; $o = fn ($k) => old('_form') === $f ? old($k) : $s->$k; @endphp
      <form method="POST" action="{{ route('admin.warna-toko.identitas', $s->id) }}" class="wt-data">
        {{ csrf_field() }}
        <input type="hidden" name="_form" value="{{ $f }}">
        @if((int) $s->id === \App\Services\TokoAktif::BAWAAN)
          <p class="wt-ket">Struk dan label web {{ $s->name }} masih memakai teks lama dari pengaturan server ({{ config('app.name') }}). Alamat, telepon, dan kaki struk di sini dikirim ke Kasir HP.</p>
        @endif
        <div class="wt-baris">
          <div><label for="nama-{{ $s->id }}">Nama toko</label><input id="nama-{{ $s->id }}" name="name" class="form-control input-sm" maxlength="100" required value="{{ $o('name') }}"></div>
          <div><label for="telp-{{ $s->id }}">Telepon</label><input id="telp-{{ $s->id }}" name="phone" class="form-control input-sm" maxlength="30" value="{{ $o('phone') }}"></div>
          <div class="wt-lebar"><label for="alamat-{{ $s->id }}">Alamat</label><input id="alamat-{{ $s->id }}" name="address" class="form-control input-sm" maxlength="255" value="{{ $o('address') }}"></div>
          <div class="wt-lebar"><label for="kaki-{{ $s->id }}">Kaki struk <span style="font-weight:400">(baris tambahan di bawah struk, mis. "Barang yang sudah dibeli tidak dapat ditukar")</span></label><input id="kaki-{{ $s->id }}" name="receipt_footer" class="form-control input-sm" maxlength="255" value="{{ $o('receipt_footer') }}"></div>
        </div>
        <button class="btn btn-sm btn-primary">Simpan data {{ $s->name }}</button>
      </form>

      <div class="wt-header" aria-hidden="true">
        <div class="wt-logo" id="wt-logo-{{ $s->id }}" style="color: {{ $warna }}; border-left: 5px solid {{ $warna }};"><img src="{{ $s->logoUrl() }}" alt="">{{ $s->name }}</div>
        <div class="wt-bar" id="wt-bar-{{ $s->id }}" style="background-color: {{ $warna }}; color: {{ $s->warnaTeks() }};">
          <i class="fa fa-bars"></i>
          <span class="wt-spasi"></span>
          <span class="wt-pilih" id="wt-pilih-{{ $s->id }}" style="color: {{ $warna }} !important;"><i class="fa fa-building"></i> {{ $s->name }} <i class="fa fa-caret-down"></i></span>
          <span class="wt-akun hidden-xs">{{ \Auth::user()->name }} | admin</span>
          <i class="fa fa-power-off"></i>
        </div>
      </div>

      <form method="POST" action="{{ route('admin.warna-toko.update', $s->id) }}" class="wt-form" data-toko="{{ $s->id }}">
        {{ csrf_field() }}
        <div class="wt-pilihan" role="radiogroup" aria-label="Warna {{ $s->name }}">
          @foreach($pilihan as $hex => $nama)
            @php $pemakai = $toko->first(fn ($t) => $t->id !== $s->id && $dipakai[$t->id] === $hex); @endphp
            <label class="wt-swatch {{ $pemakai ? 'wt-terpakai' : '' }}" title="{{ $pemakai ? 'Sudah dipakai ' . $pemakai->name : $nama }}">
              <input type="radio" name="color" value="{{ $hex }}" @checked($warna === $hex) @disabled($pemakai)>
              <span class="wt-bulat" style="background-color: {{ $hex }}"></span>
              {{ $nama }}
              @if($pemakai)<span class="wt-catatan">dipakai {{ $pemakai->code }}</span>@endif
            </label>
          @endforeach
          @php $lain = ! isset($pilihan[$warna]); @endphp
          <label class="wt-swatch wt-lain" title="Pilih warna sendiri">
            <input type="radio" name="color" value="{{ $warna }}" class="wt-radio-lain" @checked($lain)>
            <span class="wt-bulat wt-bulat-lain" @if($lain) style="background: {{ $warna }}" @endif></span>
            <input type="color" class="wt-input-lain" value="{{ $warna }}" aria-label="Warna lain untuk {{ $s->name }}">
            Warna lain
          </label>
        </div>

        <div class="wt-aksi">
          <button class="btn btn-sm" @disabled(! $siap)>Simpan warna {{ $s->name }}</button>
          <span class="wt-peringatan" aria-live="polite"></span>
        </div>
      </form>

      <div class="wt-logo-atur">
        <div class="wt-logo-kini"><img src="{{ $s->logoUrl() }}" alt="Logo {{ $s->name }}" id="wt-logo-kini-{{ $s->id }}"></div>
        <form method="POST" action="{{ route('admin.warna-toko.logo', $s->id) }}" enctype="multipart/form-data">
          {{ csrf_field() }}
          <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" required aria-label="Berkas logo {{ $s->name }}"
                 onchange="if (this.files[0]) { var u = URL.createObjectURL(this.files[0]); document.getElementById('wt-logo-kini-{{ $s->id }}').src = u; document.querySelector('#wt-logo-{{ $s->id }} img').src = u; }">
          <button class="btn btn-sm" @disabled(! $siapLogo)><i class="fa fa-upload"></i> Unggah logo {{ $s->name }}</button>
        </form>
        @if($s->punyaLogo())
          <form method="POST" action="{{ route('admin.warna-toko.logo.hapus', $s->id) }}"
                onsubmit="return confirm({{ \Illuminate\Support\Js::from('Hapus logo ' . $s->name . ' dan kembali ke logo bawaan?') }})">
            {{ csrf_field() }}
            <button class="btn btn-sm">Hapus logo</button>
          </form>
        @endif
        <p class="wt-logo-catatan">{{ $s->punyaLogo() ? 'Logo sendiri.' : 'Masih logo bawaan.' }} PNG, JPG, atau WEBP, paling besar 1 MB. Sebaiknya bentuk kotak dengan latar transparan atau putih. Logo tampil di pojok kiri atas dashboard dan sebagai ikon tab browser.</p>
      </div>
    </div>
  @endforeach

  @php $baru = old('_form') === 'tambah'; @endphp
  <div class="wt-card" id="tambah-toko">
    <div class="wt-judul"><b>Tambah toko</b></div>
    <p class="wt-ket" style="font-size:13px;color:#555">Toko baru langsung bisa dipilih di header. Harganya ikut NTN sampai diatur di <a href="{{ route('admin.harga-toko.index') }}">Harga Toko</a>,
       stoknya mulai kosong (isi lewat <a href="{{ route('admin.stok-toko.index') }}">Stok Toko</a> atau Transfer Stok). Kode toko tidak bisa diubah sesudah dibuat.</p>
    <form method="POST" action="{{ route('admin.warna-toko.tambah') }}" class="wt-data" style="border:0;margin:0;padding:0">
      {{ csrf_field() }}
      <input type="hidden" name="_form" value="tambah">
      <div class="wt-baris">
        <div><label for="kode-baru">Kode toko <span style="font-weight:400">(singkat, mis. JG)</span></label><input id="kode-baru" name="code" class="form-control input-sm" maxlength="10" pattern="[A-Za-z0-9]+" required value="{{ $baru ? old('code') : '' }}" style="text-transform:uppercase"></div>
        <div><label for="nama-baru">Nama toko</label><input id="nama-baru" name="name" class="form-control input-sm" maxlength="100" required value="{{ $baru ? old('name') : '' }}"></div>
        <div class="wt-lebar"><label for="alamat-baru">Alamat</label><input id="alamat-baru" name="address" class="form-control input-sm" maxlength="255" value="{{ $baru ? old('address') : '' }}"></div>
        <div><label for="telp-baru">Telepon</label><input id="telp-baru" name="phone" class="form-control input-sm" maxlength="30" value="{{ $baru ? old('phone') : '' }}"></div>
        <div><label for="kaki-baru">Kaki struk</label><input id="kaki-baru" name="receipt_footer" class="form-control input-sm" maxlength="255" value="{{ $baru ? old('receipt_footer') : '' }}"></div>
      </div>
      <button class="btn btn-sm btn-primary"
              onclick="return !this.form.checkValidity() || confirm('Buat toko baru? Toko tidak bisa dihapus dari halaman ini.')"><i class="fa fa-plus"></i> Buat toko</button>
    </form>
  </div>
</div>
</div>
@endsection

@section('js-addon')
<script>
  (function () {
    var toko = @json($toko->map(fn ($s) => ['id' => $s->id, 'nama' => $s->name, 'warna' => $dipakai[$s->id]])->values());

    function rgb(hex) {
      return [1, 3, 5].map(function (i) { return parseInt(hex.substr(i, 2), 16); });
    }

    // Sama dengan Store::teksUntuk(): putih atau hitam, mana yang lebih kontras.
    function teksUntuk(hex) {
      var c = rgb(hex).map(function (v) {
        v /= 255;
        return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
      });
      var l = 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
      return 1.05 / (l + 0.05) >= (l + 0.05) / 0.05 ? '#FFFFFF' : '#111111';
    }

    // Jarak warna kasar (RGB berbobot); di bawah 90 = mudah tertukar sekilas.
    function jarak(a, b) {
      var x = rgb(a), y = rgb(b), r = (x[0] + y[0]) / 2;
      var dr = x[0] - y[0], dg = x[1] - y[1], db = x[2] - y[2];
      return Math.sqrt((2 + r / 256) * dr * dr + 4 * dg * dg + (2 + (255 - r) / 256) * db * db);
    }

    document.querySelectorAll('.wt-form').forEach(function (form) {
      var id = +form.dataset.toko;
      var bar = document.getElementById('wt-bar-' + id);
      var pilih = document.getElementById('wt-pilih-' + id);
      var logo = document.getElementById('wt-logo-' + id);
      var peringatan = form.querySelector('.wt-peringatan');
      var tombol = form.querySelector('button');
      var radioLain = form.querySelector('.wt-radio-lain');
      var inputLain = form.querySelector('.wt-input-lain');
      var bulatLain = form.querySelector('.wt-bulat-lain');

      function tampilkan() {
        var r = form.querySelector('input[name=color]:checked');
        if (!r) return;
        var hex = r.value.toUpperCase();
        bar.style.backgroundColor = hex;
        bar.style.color = teksUntuk(hex);
        pilih.style.setProperty('color', hex, 'important');
        logo.style.color = hex;
        logo.style.borderLeftColor = hex;

        var sama = null, mirip = null;
        toko.forEach(function (t) {
          if (t.id === id) return;
          if (t.warna === hex) sama = t;
          else if (!mirip && jarak(t.warna, hex) < 90) mirip = t;
        });
        peringatan.className = 'wt-peringatan' + (sama ? ' sama' : mirip ? ' mirip' : '');
        peringatan.textContent = sama ? 'Warna ini sudah dipakai ' + sama.nama + '.'
          : mirip ? 'Mirip dengan warna ' + mirip.nama + ', sebaiknya pilih yang lebih beda.' : '';
        if (!tombol.hasAttribute('data-mati')) tombol.disabled = !!sama;
      }

      if (tombol.disabled) tombol.setAttribute('data-mati', '1'); // kolom warna belum ada
      form.addEventListener('change', tampilkan);
      inputLain.addEventListener('input', function () {
        radioLain.value = inputLain.value.toUpperCase();
        radioLain.checked = true;
        bulatLain.style.background = inputLain.value;
        tampilkan();
      });
      tampilkan();
    });
  })();
</script>
@endsection
