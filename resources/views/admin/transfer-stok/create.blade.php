@extends('layout.user', ['role' => 'admin', 'title' => 'Kirim Barang ke Toko Lain', 'default' => ['page_name' => 'Transfer Stok']])

@section('content')
@include('admin.transfer-stok.gaya')
<style>
  .ts-cari { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 10px; }
  .ts-cari input { max-width: 320px; }
  #ts-hasil { max-height: 260px; overflow-y: auto; border: 1px solid #eee; border-radius: 4px; display: none; margin-bottom: 10px; }
  #ts-hasil div { padding: 7px 10px; cursor: pointer; border-bottom: 1px solid #f2f2f2; }
  #ts-hasil div:hover { background: #f0f7ff; }
  .ts-minus { color: #a94442; font-weight: bold; }
</style>

<div class="content-wrapper">
<div class="ts-wrap">
  <div class="ts-head">
    <h3 style="margin:0">Kirim barang dari {{ \App\Services\TokoAktif::nama() }}</h3>
    <a href="{{ route('admin.transfer-stok.index') }}" class="btn btn-default"><i class="fa fa-arrow-left"></i> Daftar transfer</a>
  </div>

  @if($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
  @endif

  @if($tokoLain->isEmpty())
    <div class="alert alert-info">Belum ada toko lain yang aktif.</div>
  @else
  <form method="POST" action="{{ route('admin.transfer-stok.store') }}" id="form-kirim">
    {{ csrf_field() }}
    <div class="ts-card">
      <div class="ts-info">
        <div>
          <b>Kirim ke toko</b>
          <select name="to_store_id" class="form-control" required>
            @if($tokoLain->count() > 1)<option value="">- pilih toko -</option>@endif
            @foreach($tokoLain as $s)
              <option value="{{ $s->id }}" @selected((int) old('to_store_id') === (int) $s->id)>{{ $s->name }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <b>Catatan (boleh kosong)</b>
          <input type="text" name="note" class="form-control" maxlength="200" value="{{ old('note') }}" placeholder="mis. kiriman sore, sopir Budi">
        </div>
      </div>
    </div>

    <div class="ts-card">
      <div class="ts-cari">
        <input type="text" id="ts-barcode" class="form-control" placeholder="Scan barcode lalu Enter" autocomplete="off">
        <input type="text" id="ts-kata" class="form-control" placeholder="Cari nama barang lalu Enter" autocomplete="off">
        <button type="button" class="btn btn-default" onclick="tsCariNama()"><i class="fa fa-search"></i> Cari</button>
      </div>
      <div id="ts-hasil"></div>

      <div class="ts-scroll">
      <table class="ts-table" id="ts-tabel">
        <thead>
          <tr><th>Barang</th><th>Satuan</th><th class="num">Stok di sini</th><th class="num">Jumlah kirim</th><th class="num">Harga beli</th><th class="num">Nilai</th><th></th></tr>
        </thead>
        <tbody></tbody>
        <tfoot>
          <tr><td colspan="5">Total nilai (harga beli {{ \App\Services\TokoAktif::nama() }})</td><td class="num" id="ts-total">Rp0</td><td></td></tr>
        </tfoot>
      </table>
      </div>
      <p class="ts-muted" id="ts-kosong">Belum ada barang. Scan barcode atau cari nama barang di atas.</p>

      <p class="ts-muted" style="margin-top:12px">Setelah disimpan, stok {{ \App\Services\TokoAktif::nama() }} langsung berkurang. Stok toko tujuan bertambah
        setelah kiriman diterima di sana. Selama belum diterima, transfer masih bisa dibatalkan.</p>
      <button type="submit" class="btn btn-primary"><i class="fa fa-truck"></i> Kirim</button>
    </div>
  </form>
  @endif
</div>
</div>
@endsection

@section('js-addon')
<script>
(function () {
  var dasar = @json(url('/admin/good'));
  var nomor = 0;

  function rupiah(n) { return 'Rp' + Math.round(n || 0).toLocaleString('id-ID'); }
  // Sama dengan parseNumber() di server: "1.500" = 1500, "1,5" = 1.5, "1.5" = 1.5.
  function angka(teks) {
    var s = String(teks || '').replace(/[^0-9.,\-]/g, '');
    var titik = s.lastIndexOf('.'), koma = s.lastIndexOf(',');
    if (titik >= 0 && koma >= 0) {
      var des = titik > koma ? '.' : ',';
      s = s.split(des === '.' ? ',' : '.').join('').replace(des, '.');
    } else if (titik >= 0 || koma >= 0) {
      var sep = titik >= 0 ? '.' : ',', bag = s.split(sep);
      var ribuan = bag.length > 2 || (bag[bag.length - 1].length === 3 && bag[0] !== '' && bag[0] !== '0');
      s = ribuan ? bag.join('') : bag.join('.');
    }
    var n = parseFloat(s);
    return isNaN(n) ? 0 : n;
  }
  function esc(t) { return $('<div>').text(t == null ? '' : t).html(); }

  function hitung() {
    var total = 0;
    $('#ts-tabel tbody tr').each(function () {
      var opsi = $(this).find('select option:selected');
      var qty = angka($(this).find('.ts-qty').val());
      var harga = parseFloat(opsi.data('harga')) || 0;
      var stok = parseFloat(opsi.data('stok')) || 0;
      $(this).find('.ts-harga').text(rupiah(harga));
      $(this).find('.ts-nilai').text(rupiah(qty * harga));
      $(this).find('.ts-stok').text(stok.toLocaleString('id-ID', {maximumFractionDigits: 3}))
        .toggleClass('ts-minus', qty > stok);
      total += qty * harga;
    });
    $('#ts-total').text(rupiah(total));
    $('#ts-kosong').toggle($('#ts-tabel tbody tr').length === 0);
  }

  function tambah(units) {
    if (!units || !units.length) { alert('Barang tidak ditemukan.'); return; }
    var u0 = units[0];
    var opsi = units.map(function (u) {
      var stok = (parseFloat(u.stock) || 0) * (parseFloat(u.good_base_qty) || 1) / (parseFloat(u.unit_qty) || 1);
      var pilih = (parseFloat(u.unit_qty) === parseFloat(u.good_base_qty)) ? ' selected' : '';
      return '<option value="' + u.good_unit_id + '" data-harga="' + (parseFloat(u.buy_price) || 0) + '" data-stok="' + (Math.round(stok * 1000) / 1000) + '"' + pilih + '>' + esc(u.unit) + '</option>';
    }).join('');
    nomor++;
    var tr = $('<tr>' +
      '<td>' + esc(u0.name) + (u0.code ? '<br><small class="ts-muted">' + esc(u0.code) + '</small>' : '') + '</td>' +
      '<td><select name="good_unit_ids[]" class="form-control">' + opsi + '</select></td>' +
      '<td class="num ts-stok"></td>' +
      '<td class="num"><input type="text" inputmode="decimal" name="quantities[]" class="form-control ts-qty" value="1"></td>' +
      '<td class="num ts-harga"></td><td class="num ts-nilai"></td>' +
      '<td><button type="button" class="btn btn-xs btn-danger ts-hapus" title="Hapus baris">&times;</button></td></tr>');
    $('#ts-tabel tbody').append(tr);
    hitung();
    tr.find('.ts-qty').focus().select();
  }

  function ambilBarang(id) {
    $('#ts-hasil').hide().empty();
    $.get(dasar + '/searchById/' + encodeURIComponent(id), function (r) { tambah(r.units); });
  }

  window.tsCariNama = function () {
    var kata = $('#ts-kata').val().trim();
    if (!kata || window._tsCari) return;
    window._tsCari = true;
    $.get(dasar + '/searchByKeyword/' + encodeURIComponent(kata), function (r) {
      var list = (r.goods || []);
      var box = $('#ts-hasil').empty().show();
      if (!list.length) { box.append('<div class="ts-muted">Tidak ada barang yang cocok.</div>'); return; }
      list.forEach(function (g) {
        $('<div>').text(g.name + (g.code ? '  (' + g.code + ')' : '')).on('click', function () { ambilBarang(g.id); $('#ts-kata').val(''); }).appendTo(box);
      });
    }).always(function () { window._tsCari = false; });
  };

  $('#ts-barcode').on('keydown', function (e) {
    if (e.keyCode !== 13) return;
    e.preventDefault();
    var kode = $(this).val().trim();
    $(this).val('');
    if (!kode) return;
    $.get(dasar + '/searchByBarcode/' + encodeURIComponent(kode), function (r) {
      if (r && r.good) ambilBarang(r.good.id); else alert('Barcode ' + kode + ' tidak ditemukan.');
    });
  });
  $('#ts-kata').on('keydown', function (e) { if (e.keyCode === 13) { e.preventDefault(); tsCariNama(); } });
  $('#ts-tabel').on('input change', 'select, .ts-qty', hitung);
  $('#ts-tabel').on('keydown', '.ts-qty', function (e) { if (e.keyCode === 13) { e.preventDefault(); $('#ts-barcode').focus(); } });
  $('#ts-tabel').on('click', '.ts-hapus', function () { $(this).closest('tr').remove(); hitung(); });

  $('#form-kirim').on('submit', function () {
    if ($('#ts-tabel tbody tr').length === 0) { alert('Isi minimal satu barang.'); return false; }
    var tujuan = $('select[name=to_store_id] option:selected').text();
    return confirm('Kirim ' + $('#ts-tabel tbody tr').length + ' barang ke ' + tujuan + ' senilai ' + $('#ts-total').text() + '?');
  });

  hitung();
  $('#ts-barcode').focus();
})();
</script>
@endsection
