{{--
  Biaya tambahan nota (kantong plastik, jasa bungkus kado, ...), dipakai semua halaman
  tambah transaksi. Mengirim extra_names[] & extra_nominals[]; jumlahnya (btTotal())
  ditambahkan ke Total Akhir oleh recalc()/changeTotal() halaman itu.
  Pilihan cepat diatur admin di Transaksi > Biaya Tambahan (App\Services\BiayaTambahan).
  $btTata = 'bar': satu baris memanjang di bawah tabel barang (halaman desktop); jumlahnya
  juga ditulis ke elemen .bt-sum-out (ringkasan di panel bayar), .bt-sum-line tampil kalau > 0.
--}}
@php(\App\Services\BiayaTambahan::siapkan())  {{-- buat kolom/tabel saat halaman dibuka, bukan saat menyimpan --}}
@php($btPilihan = \App\Services\BiayaTambahan::pilihan())
@php($btTata = $btTata ?? 'kotak')
<style>
.bt-box{margin-top:8px;padding-top:8px;border-top:1px dashed #d6dbe1}
.bt-head{display:flex;align-items:center;justify-content:space-between;font-weight:600;font-size:13px;margin-bottom:5px}
.bt-head .bt-sum{color:#0b7a3e}
.bt-chips{display:flex;flex-wrap:wrap;gap:5px;margin-bottom:5px}
.bt-chip{border:1px solid #9cc7a9;background:#f1faf3;color:#16502b;border-radius:14px;padding:3px 10px;font-size:12px;cursor:pointer;line-height:1.4}
.bt-chip:hover{background:#dff2e4}
.bt-chip.bt-other{border-style:dashed;background:#fff;color:#444;border-color:#bbb}
.bt-row{display:flex;gap:5px;align-items:center;margin-bottom:4px}
.bt-row input{height:30px;border:1px solid #ccd3da;border-radius:4px;padding:2px 6px;font-size:13px;min-width:0}
.bt-row .bt-name{flex:1 1 auto}
.bt-row .bt-nom{flex:0 0 90px;text-align:right}
.bt-row .bt-del{flex:0 0 26px;height:28px;border:0;background:#fde8e8;color:#b42318;border-radius:4px;cursor:pointer;font-size:16px;line-height:1}
/* tata 'bar': satu baris di bawah tabel barang */
.bt-box.bt-bar{display:flex;flex-wrap:wrap;align-items:center;gap:6px 10px;margin:0;padding:6px 12px;border:1px solid #e2e6ea;border-radius:8px;background:#fff;flex-shrink:0}
.bt-bar .bt-head{margin:0;gap:8px;justify-content:flex-start;white-space:nowrap}
.bt-bar .bt-head i{color:#6b7280}
.bt-bar .bt-chips{margin:0}
.bt-bar #bt-rows{display:flex;flex-wrap:wrap;gap:6px 10px;flex-basis:100%}
.bt-bar #bt-rows:empty{display:none}
.bt-bar .bt-row{margin:0;flex:0 1 300px}
.bt-box.bt-bar.bt-flat{border:0;border-top:1px solid #e2e6ea;border-radius:0}
</style>
<div class="bt-box{{ $btTata === 'bar' ? ' bt-bar' : '' }}{{ ! empty($btFlat) ? ' bt-flat' : '' }}" id="bt-box">
    <div class="bt-head">@if($btTata === 'bar')<i class="fa fa-shopping-bag"></i>@endif<span>Biaya tambahan</span><span class="bt-sum" id="bt-sum"></span></div>
    <div class="bt-chips">
        @foreach($btPilihan as $p)
            <button type="button" class="bt-chip" tabindex="-1" data-name="{{ $p['name'] }}" data-nominal="{{ $p['nominal'] + 0 }}"
                    onclick="btPreset(this)">+ {{ $p['name'] }}{{ $p['nominal'] > 0 ? ' ' . rupiahShort($p['nominal']) : '' }}</button>
        @endforeach
        <button type="button" class="bt-chip bt-other" tabindex="-1" onclick="btAdd('', '', true)">+ Lainnya</button>
    </div>
    <div id="bt-rows"></div>
</div>
<script>
(function(){
    function n(v){ var x = parseFloat(String(v == null ? '' : v).replace(/,/g, '')); return isFinite(x) ? x : 0; }
    function f(x){ return (Math.round(x * 100) / 100).toLocaleString('en-US', { maximumFractionDigits: 2 }); }
    function changed(){
        var t = window.btTotal();
        var s = document.getElementById('bt-sum'); if (s) s.textContent = t ? '+' + f(t) : '';
        document.querySelectorAll('.bt-sum-out').forEach(function(el){ el.textContent = '+' + f(t); });
        document.querySelectorAll('.bt-sum-line').forEach(function(el){ el.style.display = t ? '' : 'none'; });
        if (typeof window.recalc === 'function') window.recalc();
        else if (typeof window.changeTotal === 'function') window.changeTotal();
    }
    window.btTotal = function(){
        var t = 0;
        document.querySelectorAll('#bt-rows .bt-nom').forEach(function(el){ t += n(el.value); });
        return Math.round(t * 100) / 100;
    };
    window.btAdd = function(name, nominal, focusName, unit){
        var row = document.createElement('div');
        row.className = 'bt-row';
        row.innerHTML = '<input type="text" class="bt-name" name="extra_names[]" maxlength="40" placeholder="Nama biaya" autocomplete="off">'
            + '<input type="text" class="bt-nom" name="extra_nominals[]" inputmode="numeric" placeholder="0" autocomplete="off">'
            + '<button type="button" class="bt-del" tabindex="-1" title="Hapus biaya">&times;</button>';
        var nm = row.children[0], nom = row.children[1];
        nm.value = name || '';
        nom.value = nominal ? f(n(nominal)) : '';
        if (unit) { row.dataset.base = name; row.dataset.unit = unit; row.dataset.qty = 1; }
        nm.addEventListener('input', function(){ delete row.dataset.base; });
        nom.addEventListener('input', function(){ delete row.dataset.base; changed(); });
        nom.addEventListener('blur', function(){ if (nom.value !== '') nom.value = f(n(nom.value)); });
        [nm, nom].forEach(function(el){ el.addEventListener('keydown', function(e){
            if (e.keyCode === 13) { e.preventDefault(); e.stopPropagation(); (el === nm ? nom : nm).focus(); if (el === nom) nom.blur(); }
        }); });
        row.children[2].addEventListener('click', function(){ row.remove(); changed(); });
        document.getElementById('bt-rows').appendChild(row);
        changed();
        if (focusName) nm.focus();
        return row;
    };
    /* klik pilihan yang sama lagi: jumlahnya bertambah (Kantong plastik x2) */
    window.btPreset = function(btn){
        var name = btn.getAttribute('data-name'), unit = n(btn.getAttribute('data-nominal'));
        if (unit <= 0) { window.btAdd(name, '', false).children[1].focus(); return; }   /* nominal diisi kasir */
        var rows = document.querySelectorAll('#bt-rows .bt-row');
        for (var i = 0; i < rows.length; i++) {
            if (rows[i].dataset.base === name) {
                var q = n(rows[i].dataset.qty) + 1;
                rows[i].dataset.qty = q;
                rows[i].children[0].value = name + ' x' + q;
                rows[i].children[1].value = f(unit * q);
                changed();
                return;
            }
        }
        window.btAdd(name, unit, false, unit);
    };
    window.btClear = function(){ document.getElementById('bt-rows').innerHTML = ''; changed(); };
})();
</script>
