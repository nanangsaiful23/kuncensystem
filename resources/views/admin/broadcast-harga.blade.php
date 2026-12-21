@extends('layout.user', ['role' => 'admin', 'title' => 'Broadcast Harga WA'])

@section('content')
@php
    $rp = fn ($v) => number_format((float) $v, 0, ',', '.');
    $awal = array_map(fn ($d) => ['good_unit_id' => $d['good_unit_id'], 'label' => $d['label'], 'nama' => $d['nama'], 'harga' => $d['harga'], 'judul' => $d['judul']], $daftar);
@endphp
<style>
    .bh { font-size:15px; }
    .bh .box-title { font-size:18px; font-weight:700; }
    .bh .hint { color:#666; font-size:13.5px; margin:4px 0 8px; }
    .bh .pratinjau { white-space:pre-wrap; background:#e7ffdb; border:1px solid #c6e9b4; border-radius:8px; padding:12px 14px;
        font-family:inherit; font-size:15px; line-height:1.45; max-height:460px; overflow:auto; }
    .bh .tombol-salin { display:flex; gap:8px; flex-wrap:wrap; margin-top:10px; }
    .bh .tombol-salin .btn { font-size:16px; padding:9px 16px; }
    .bh table.table { background:#fff; font-size:14px; margin-bottom:8px; }
    .bh table.table th { background:#f4f4f4; }
    .bh td.n { text-align:right; white-space:nowrap; }
    .bh tr.judul td { background:#f7f7f7; font-weight:700; }
    .bh input.label { width:100%; font-size:14px; }
    .bh .aksi { white-space:nowrap; }
    .bh .aksi .btn { padding:2px 8px; }
    .bh .cari-wrap { position:relative; }
    .bh .hasil-cari { position:absolute; z-index:20; left:0; right:0; background:#fff; border:1px solid #d2d6de; max-height:320px; overflow:auto; box-shadow:0 4px 12px rgba(0,0,0,.12); }
    .bh .hasil-cari div { padding:7px 10px; cursor:pointer; border-bottom:1px solid #f0f0f0; }
    .bh .hasil-cari div:hover { background:#eaf3fb; }
    .bh .hasil-cari .h { float:right; color:#00a65a; font-weight:700; }
    .bh textarea { font-size:14px; }
    .bh code { font-size:13px; }
    .bh .tautan input { width:100%; font-size:13px; }
</style>
<div class="content-wrapper bh">
<section class="content">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    <div class="row">
        <div class="col-md-5">
            <div class="box box-success">
                <div class="box-header with-border"><h3 class="box-title">💬 Pesan hari ini</h3></div>
                <div class="box-body">
                    <div class="hint">Harga diambil dari harga jual sekarang. Ubah harga barang dulu kalau perlu, lalu salin.</div>
                    <div class="pratinjau" id="bh-teks">{{ $pesan['teks'] }}</div>
                    <div class="tombol-salin">
                        <button type="button" class="btn btn-success" onclick="bhSalin(this)"><i class="fa fa-copy"></i> Salin teks</button>
                        <a class="btn btn-default" target="_blank" rel="noopener" href="https://wa.me/?text={{ rawurlencode($pesan['teks']) }}"><i class="fa fa-whatsapp"></i> Kirim ke WA</a>
                    </div>
                    <hr>
                    <div class="tautan">
                        <div class="hint"><b>Tanpa buka sistem:</b> buka alamat ini di HP lalu "Tambahkan ke layar utama", isinya pesan yang sama dengan tombol Salin &amp; Kirim ke WA (tanpa login).</div>
                        <input type="text" readonly value="{{ $tautan }}" onclick="this.select()">
                        <div class="hint" style="margin-top:8px">Untuk widget Android (JSON, kolom <code>teks</code>):</div>
                        <input type="text" readonly value="{{ $tautanApi }}" onclick="this.select()">
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-7">
            <form method="POST" action="{{ route('admin.broadcast-harga.simpan') }}" onsubmit="return bhKirim()">
                @csrf
                <input type="hidden" name="items" id="bh-items">
                <div class="box box-primary">
                    <div class="box-header with-border"><h3 class="box-title">Daftar barang</h3></div>
                    <div class="box-body">
                        <div class="hint">Cari barang lalu klik untuk menambah. Kolom "Nama di pesan" boleh diubah (mis. "Beras Rojolele 5 kg"). Baris judul untuk mengelompokkan (mis. "🍚 BERAS").</div>
                        <div class="row" style="margin-bottom:8px">
                            <div class="col-sm-8 cari-wrap">
                                <input type="text" class="form-control" id="bh-cari" placeholder="Cari barang: beras, telur, gula, tepung, mie..." autocomplete="off">
                                <div class="hasil-cari" id="bh-hasil" style="display:none"></div>
                            </div>
                            <div class="col-sm-4"><button type="button" class="btn btn-default btn-block" onclick="bhTambahJudul()"><i class="fa fa-header"></i> Tambah judul</button></div>
                        </div>
                        <table class="table table-bordered">
                            <thead><tr><th style="width:40px">#</th><th>Nama di pesan</th><th class="n">Harga</th><th style="width:120px"></th></tr></thead>
                            <tbody id="bh-baris"></tbody>
                        </table>
                        <div class="hint" id="bh-kosong">Belum ada barang. Cari barang di atas.</div>

                        <div class="row">
                            <div class="col-sm-6">
                                <label>Kalimat pembuka</label>
                                <textarea name="header" class="form-control" rows="3">{{ $pengaturan['header'] }}</textarea>
                            </div>
                            <div class="col-sm-6">
                                <label>Kalimat penutup</label>
                                <textarea name="footer" class="form-control" rows="3">{{ $pengaturan['footer'] }}</textarea>
                            </div>
                        </div>
                        <div class="hint">Penanda: <code>{toko}</code> <code>{hari}</code> <code>{tanggal}</code>. Teks di antara bintang <code>*tebal*</code> jadi tebal di WA.</div>
                    </div>
                    <div class="box-footer"><button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Simpan daftar</button></div>
                </div>
            </form>
        </div>
    </div>
</section>
</div>
<script>
    var bhData = @json($awal);
    function bhRp(v) { return Math.round(v || 0).toLocaleString('id-ID'); }
    function bhEsc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]; }); }
    function bhGambar() {
        var html = '';
        bhData.forEach(function (d, i) {
            html += '<tr class="' + (d.judul ? 'judul' : '') + '"><td>' + (i + 1) + '</td>'
                + '<td><input class="form-control input-sm label" value="' + bhEsc(d.label) + '" placeholder="' + bhEsc(d.judul ? 'Judul kelompok' : d.nama) + '" oninput="bhData[' + i + '].label=this.value"></td>'
                + '<td class="n">' + (d.judul ? '<span class="text-muted">judul</span>' : 'Rp ' + bhRp(d.harga)) + '</td>'
                + '<td class="aksi"><button type="button" class="btn btn-default btn-xs" onclick="bhGeser(' + i + ',-1)" title="Naik">▲</button> '
                + '<button type="button" class="btn btn-default btn-xs" onclick="bhGeser(' + i + ',1)" title="Turun">▼</button> '
                + '<button type="button" class="btn btn-danger btn-xs" onclick="bhHapus(' + i + ')" title="Hapus">✕</button></td></tr>';
        });
        document.getElementById('bh-baris').innerHTML = html;
        document.getElementById('bh-kosong').style.display = bhData.length ? 'none' : '';
    }
    function bhGeser(i, arah) {
        var j = i + arah;
        if (j < 0 || j >= bhData.length) return;
        var t = bhData[i]; bhData[i] = bhData[j]; bhData[j] = t; bhGambar();
    }
    function bhHapus(i) { bhData.splice(i, 1); bhGambar(); }
    function bhTambahJudul() {
        var j = prompt('Judul kelompok (mis. 🍚 BERAS):');
        if (j && j.trim()) { bhData.push({good_unit_id: null, label: j.trim(), nama: j.trim(), harga: null, judul: true}); bhGambar(); }
    }
    function bhKirim() {
        document.getElementById('bh-items').value = JSON.stringify(bhData.map(function (d) { return {good_unit_id: d.good_unit_id, label: d.label}; }));
        return true;
    }
    function bhSalin(btn) {
        var teks = document.getElementById('bh-teks').innerText;
        var selesai = function () { var a = btn.innerHTML; btn.innerHTML = '✓ Tersalin'; setTimeout(function () { btn.innerHTML = a; }, 1500); };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(teks).then(selesai);
        } else {
            var ta = document.createElement('textarea'); ta.value = teks; document.body.appendChild(ta); ta.select();
            document.execCommand('copy'); document.body.removeChild(ta); selesai();
        }
    }
    (function () {
        var input = document.getElementById('bh-cari'), kotak = document.getElementById('bh-hasil'), jeda, hasil = [];
        input.addEventListener('input', function () {
            clearTimeout(jeda);
            var q = input.value.trim();
            if (q.length < 2) { kotak.style.display = 'none'; return; }
            jeda = setTimeout(function () {
                fetch('{{ route('admin.broadcast-harga.cari') }}?q=' + encodeURIComponent(q), {headers: {'Accept': 'application/json'}})
                    .then(function (r) { return r.json(); })
                    .then(function (rows) {
                        hasil = rows;
                        kotak.innerHTML = rows.length ? rows.map(function (r, i) {
                            return '<div data-i="' + i + '"><span class="h">Rp ' + bhRp(r.harga) + '</span>' + bhEsc(r.nama) + '</div>';
                        }).join('') : '<div class="text-muted">Tidak ditemukan</div>';
                        kotak.style.display = '';
                    });
            }, 250);
        });
        kotak.addEventListener('click', function (e) {
            var el = e.target.closest('[data-i]');
            if (!el) return;
            var r = hasil[+el.getAttribute('data-i')];
            bhData.push({good_unit_id: r.good_unit_id, label: '', nama: r.nama, harga: r.harga, judul: false});
            bhGambar(); kotak.style.display = 'none'; input.value = ''; input.focus();
        });
        document.addEventListener('click', function (e) { if (!e.target.closest('.cari-wrap')) kotak.style.display = 'none'; });
    })();
    bhGambar();
</script>
@endsection
