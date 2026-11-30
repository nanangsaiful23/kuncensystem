<!DOCTYPE html>
<html lang="id">
<head>
	<meta charset="utf-8">
	<title>Uji Cetak Label 112</title>
	{{-- Diubah oleh script mengikuti ukuran kertas yang diisi --}}
	<style id="page-style">@page { size: 210mm 165mm; margin: 0; }</style>
	<style>
		* { box-sizing: border-box; }
		body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #222; background: #f1f1ef; }
		.wrap { max-width: 1200px; margin: 0 auto; padding: 16px; }
		h1 { font-size: 20px; margin: 0 0 4px; }
		a { color: #1f5fbf; }
		.muted { color: #666; font-size: 13px; }
		.panel { background: #fff; border: 1px solid #ddd; border-radius: 8px; padding: 12px 14px; margin: 12px 0; }
		.grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 10px 14px; margin-top: 8px; }
		.grid label { font-size: 12px; color: #555; display: block; margin-bottom: 2px; }
		.grid input[type=text], .grid select { width: 100%; padding: 5px 6px; font-size: 14px; border: 1px solid #ccc; border-radius: 4px; }
		.row { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
		button { padding: 7px 12px; font-size: 14px; border: 1px solid #bbb; border-radius: 4px; background: #fff; cursor: pointer; }
		button.primary { background: #1f6feb; color: #fff; border-color: #1f6feb; }
		.warn { color: #b45309; }
		.bad { color: #b91c1c; }
		ol.steps { margin: 6px 0 0 18px; padding: 0; font-size: 13px; line-height: 1.6; }
		table.legend { border-collapse: collapse; width: 100%; font-size: 13px; }
		table.legend th, table.legend td { border-bottom: 1px solid #eee; padding: 6px; text-align: left; vertical-align: middle; }
		.preview { overflow: auto; background: #d6d6d2; padding: 16px; border-radius: 8px; }
		.sheet { position: relative; background: #fff; overflow: hidden; box-shadow: 0 0 0 1px #999; }
		.layer { position: absolute; left: 0; top: 0; width: 100%; height: 100%; }
		.lbl { position: absolute; overflow: hidden; }
		.lbl svg { display: block; width: 100%; height: 100%; }
		.ghost { position: absolute; border: 0.1mm dashed #a0a0a0; }
		.check { display: flex; gap: 6px; align-items: center; font-size: 13px; }

		@media print {
			html, body { background: #fff; margin: 0; padding: 0; }
			.no-print { display: none !important; }
			.wrap { max-width: none; margin: 0; padding: 0; }
			.preview { padding: 0; background: none; border-radius: 0; overflow: visible; }
			.sheet { box-shadow: none; zoom: 1 !important; }
			.ghost { display: none; }
			body.hvs .ghost { display: block; border: 0.15mm solid #777; }
		}
	</style>
</head>
<body>
<div class="wrap">
	<div class="no-print">
		<div class="row" style="justify-content: space-between;">
			<div>
				<h1>Uji cetak label No. 112</h1>
				<div class="muted">Tiap percobaan memakai 1 baris dan 1 kolom (bentuk L). Percobaan berikutnya pindah ke baris dan kolom sebelahnya di lembar yang sama.</div>
			</div>
			<div class="row">
				<a href="{{ url($role . '/good/printDisplay') }}">Kembali</a>
				<button class="primary" onclick="window.print()">Cetak</button>
			</div>
		</div>

		<div class="panel">
			<b>Cara uji</b>
			<ol class="steps">
				<li>Belum punya penggaris? Di bagian 2 pilih <i>Yang dicetak: Penggaris A4</i>, cetak di HVS A4, cek skalanya pakai KTP/kartu ATM, lalu tumpuk lembar label di bawah HVS dan terawang untuk membaca ukurannya.</li>
				<li>Ukur lembar label dan isi bagian 1. Paling akurat: ukur dari tepi kiri label kolom pertama sampai tepi kanan label kolom terakhir (begitu juga untuk baris), jangan ukur celah satu per satu.</li>
				<li>Cetak dulu di kertas HVS dengan <i>Cetak kotak semua posisi</i> dicentang. Tumpuk HVS di atas lembar label, terawang ke lampu. Kalau semua meleset ke arah yang sama, isi <i>Geser cetak</i>. Kalau makin ke ujung makin meleset, berarti ukuran di bagian 1 yang perlu dibetulkan.</li>
				<li>Di jendela cetak: ukuran kertas sama dengan bagian 1, yaitu ukuran kustom seukuran lembar label (dibuat di driver resmi Epson: <i>Document Size &rarr; User-Defined</i>; kalau hanya ada driver bawaan Windows, pilih A4 dan isi 210 &times; 297 di bagian 1), <i>Margin: Tidak ada</i>, <i>Skala: Default/100%</i> (jangan "sesuaikan"), matikan <i>Header dan footer</i>.</li>
				<li>Cetak di lembar label. Scan tiap jenis (T1, T2, ...) dengan Kasir HP dan scanner USB, centang hasilnya di bagian 3.</li>
				<li>Mau ulang? Naikkan <i>Percobaan ke-</i>, cetakan pindah ke baris dan kolom berikutnya.</li>
			</ol>
		</div>

		<div class="panel">
			<b>1. Ukuran lembar label</b>
			<span class="muted">Angka bawaan hanya perkiraan. Ukur lembar Anda pakai penggaris.</span>
			<div class="grid" id="fields-sheet"></div>
			<div id="derived" class="muted" style="margin-top: 8px;"></div>
		</div>

		<div class="panel">
			<b>2. Percobaan dan posisi cetak</b>
			<div class="grid" id="fields-print"></div>
			<div class="row" style="margin-top: 10px;">
				<label class="check"><input type="checkbox" id="opt-hvs"> Cetak kotak semua posisi (untuk uji di HVS)</label>
				<label class="check"><input type="checkbox" id="opt-edge"> Garis tepi di semua label</label>
				<button type="button" onclick="resetSettings()">Kembalikan angka bawaan</button>
			</div>
			<div id="usage" class="muted" style="margin-top: 8px;"></div>
		</div>
	</div>

	<div class="preview">
		<div class="sheet" id="sheet"><div class="layer" id="layer"></div></div>
	</div>

	<div class="panel no-print">
		<b>3. Jenis label dan hasil scan</b>
		<span class="muted">Tiap jenis memakai barang berbeda, jadi dari nama barang yang muncul saat scan langsung ketahuan jenis mana yang terbaca.</span>
		<table class="legend" style="margin-top: 8px;">
			<thead><tr><th>Jenis</th><th>Bentuk</th><th>Kode</th><th>Barang</th><th>Terbaca Kasir HP</th><th>Terbaca scanner USB</th></tr></thead>
			<tbody id="legend"></tbody>
		</table>
		<form method="get" class="row" style="margin-top: 10px;">
			<span class="muted">Kode barang uji (pisahkan koma, kosongkan = pilih otomatis):</span>
			<input name="codes" value="{{ request('codes') }}" style="flex: 1; min-width: 220px; padding: 5px;">
			<button type="submit">Pakai</button>
		</form>
	</div>
</div>

{{-- bwip-js 4.11.4 (MIT): hanya dipakai untuk mendapatkan pola QR / Data Matrix / Code128 (bwipjs.raw).
     label112.js: pengaturan lembar, posisi label, dan gambar label dalam mm (sama dengan halaman cetak barcode). --}}
<script src="{{ asset('assets/plugins/bwip-js/bwip-js-min.js') }}"></script>
<script src="{{ asset('assets/js/label112.js') }}?v={{ @filemtime(public_path('assets/js/label112.js')) }}"></script>
<script>
(function () {
	var L = window.Label112;
	var ITEMS = @json($items);
	var num = L.num, f = L.f, esc = L.esc, txt = L.txt;

	// Angka bawaan lembar (hasil kalibrasi) ada di label112.js; di sini hanya tambahan khusus halaman uji.
	var DEF = Object.assign({}, L.DEF, { attempt: 1, zoom: 2, edge: false, hvs: false, mode: 'label' });
	var RKEY = 'label112.hasil.v1';
	var S = L.load(DEF);
	var RESULT = readJson(RKEY);

	var FIELDS_PRINT = [
		['attempt', 'Percobaan ke-', 1],
		['offX', 'Geser cetak ke kanan (mm, minus = ke kiri)', 0.1],
		['offY', 'Geser cetak ke bawah (mm, minus = ke atas)', 0.1]
	];

	// ---------- jenis label yang diuji ----------
	var shortItems = ITEMS.filter(function (i) { return i.code.length <= 8; });
	var longItems = ITEMS.filter(function (i) { return i.code.length > 8; });
	var pool = shortItems.length ? shortItems : longItems;
	var TYPES = pool.length ? [
		{ id: 'T1', kind: 'qr', mod: 0.254, form: 'QR 5,3 mm (kotak 0,25 mm)' },
		{ id: 'T2', kind: 'qr', mod: 0.30, form: 'QR 6,3 mm (kotak 0,30 mm)' },
		{ id: 'T3', kind: 'dm', size: 5.3, form: 'Data Matrix 5,3 mm' },
		{ id: 'T4', kind: 'dm', size: 6.4, form: 'Data Matrix 6,4 mm' },
		{ id: 'T5', kind: 'c128', mod: 0.21, withName: true, form: 'Barcode garis, garis 0,21 mm + nama' },
		{ id: 'T6', kind: 'c128', mod: 0.254, withName: false, form: 'Barcode garis, garis 0,25 mm, tanpa nama' }
	] : [];
	if (pool.length && longItems.length) {
		TYPES.push({ id: 'T7', kind: 'qr', mod: 0.254, form: 'QR 5,3 mm berisi kode 13 digit', item: longItems[0] });
	}
	TYPES.forEach(function (t, i) { if (!t.item) t.item = pool[i % pool.length]; });

	function readJson(k) { try { return JSON.parse(localStorage.getItem(k) || '{}') || {}; } catch (e) { return {}; } }
	function save() { L.save(S); }

	// ---------- tampilan ----------
	function buildFields(id, list) {
		var box = document.getElementById(id);
		list.forEach(function (fd) {
			var wrap = document.createElement('div');
			wrap.innerHTML = '<label for="f-' + fd[0] + '">' + fd[1] + '</label>';
			// Teks biasa (bukan type=number): input angka menolak koma di sebagian pengaturan bahasa,
			// lalu nilainya diam-diam kembali ke angka bawaan. Koma dan titik sama-sama diterima.
			var inp = document.createElement('input');
			inp.type = 'text'; inp.setAttribute('inputmode', 'decimal'); inp.id = 'f-' + fd[0];
			inp.value = String(S[fd[0]]).replace('.', ',');
			inp.addEventListener('input', function () { S[fd[0]] = num(inp.value, DEF[fd[0]]); save(); render(); });
			wrap.appendChild(inp);
			box.appendChild(wrap);
		});
		if (id === 'fields-print') {
			var m = document.createElement('div');
			m.innerHTML = '<label for="f-mode">Yang dicetak</label>'
				+ '<select id="f-mode"><option value="label">Label uji (lembar label)</option><option value="ruler">Penggaris A4 (HVS, untuk mengukur lembar)</option></select>';
			box.insertBefore(m, box.firstChild);
			var ms = m.querySelector('select');
			ms.value = S.mode;
			ms.addEventListener('change', function () { S.mode = ms.value; save(); render(); });

			var z = document.createElement('div');
			z.innerHTML = '<label for="f-zoom">Perbesar tampilan layar</label>'
				+ '<select id="f-zoom"><option value="1">1x (ukuran asli)</option><option value="1.5">1,5x</option><option value="2">2x</option><option value="3">3x</option></select>';
			box.appendChild(z);
			var sel = z.querySelector('select');
			sel.value = String(S.zoom);
			sel.addEventListener('change', function () { S.zoom = num(sel.value, 2); save(); render(); });
		}
	}

	function bindChecks() {
		[['opt-hvs', 'hvs'], ['opt-edge', 'edge']].forEach(function (p) {
			var el = document.getElementById(p[0]);
			el.checked = !!S[p[1]];
			el.addEventListener('change', function () { S[p[1]] = el.checked; save(); render(); });
		});
	}

	window.resetSettings = function () {
		S = Object.assign({}, DEF);
		save();
		location.reload();
	};

	function renderLegend() {
		var body = document.getElementById('legend');
		if (!TYPES.length) {
			body.innerHTML = '<tr><td colspan="6" class="bad">Tidak ada barang untuk diuji. Isi kode barang di bawah.</td></tr>';
			return;
		}
		body.innerHTML = TYPES.map(function (t) {
			var r = RESULT[t.id] || {};
			return '<tr><td><b>' + t.id + '</b></td><td>' + esc(t.form) + '</td><td>' + esc(t.item.code) + '</td><td>' + esc(t.item.name) + '</td>'
				+ '<td><input type="checkbox" data-t="' + t.id + '" data-k="hp"' + (r.hp ? ' checked' : '') + '></td>'
				+ '<td><input type="checkbox" data-t="' + t.id + '" data-k="usb"' + (r.usb ? ' checked' : '') + '></td></tr>';
		}).join('');
		body.querySelectorAll('input[type=checkbox]').forEach(function (cb) {
			cb.addEventListener('change', function () {
				var id = cb.getAttribute('data-t'), key = cb.getAttribute('data-k');
				RESULT[id] = RESULT[id] || {};
				RESULT[id][key] = cb.checked;
				localStorage.setItem(RKEY, JSON.stringify(RESULT));
			});
		});
	}

	// Kertas milimeter A4 untuk mengukur lembar label tanpa penggaris. Kotak KTP (85,6 x 54 mm)
	// untuk memastikan skala cetak 100%.
	function renderRuler() {
		var ox = 10, oy = 12, gw = 190, gh = 270, i, w, col, s = '';
		for (i = 0; i <= gw; i++) {
			w = i % 10 === 0 ? 0.14 : i % 5 === 0 ? 0.08 : 0.05;
			col = i % 10 === 0 ? '#444' : i % 5 === 0 ? '#888' : '#bbb';
			s += '<line x1="' + (ox + i) + '" y1="' + oy + '" x2="' + (ox + i) + '" y2="' + (oy + gh) + '" stroke="' + col + '" stroke-width="' + w + '"/>';
			if (i % 10 === 0) s += txt(String(i), ox + i, oy - 1.2, 2.2, 400, 'middle');
		}
		for (i = 0; i <= gh; i++) {
			w = i % 10 === 0 ? 0.14 : i % 5 === 0 ? 0.08 : 0.05;
			col = i % 10 === 0 ? '#444' : i % 5 === 0 ? '#888' : '#bbb';
			s += '<line x1="' + ox + '" y1="' + (oy + i) + '" x2="' + (ox + gw) + '" y2="' + (oy + i) + '" stroke="' + col + '" stroke-width="' + w + '"/>';
			if (i % 10 === 0 && i > 0) s += txt(String(i), ox - 1, oy + i + 0.7, 2.2, 400, 'end');
		}
		var kx = ox + 95, ky = oy + 205;
		s += '<rect x="' + kx + '" y="' + ky + '" width="85.6" height="53.98" fill="#fff" stroke="#000" stroke-width="0.3"/>'
			+ txt('Cek skala: KTP / kartu ATM', kx + 42.8, ky + 22, 3.4, 700, 'middle')
			+ txt('harus pas persis di kotak ini.', kx + 42.8, ky + 28, 3.2, 400, 'middle')
			+ txt('Kalau tidak pas, skala cetak bukan 100%.', kx + 42.8, ky + 34, 3.2, 400, 'middle')
			+ txt('Penggaris mm: taruh pojok kiri atas lembar label di titik 0, terawang ke lampu. Lebih lebar dari 19 cm? Putar lembar 90 derajat.', ox, 6.5, 2.6, 400);
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 210 297" width="210mm" height="297mm">' + s + '</svg>';
	}

	function render() {
		var sheet = document.getElementById('sheet'), layer = document.getElementById('layer');
		var pageStyle = document.getElementById('page-style');
		if (S.mode === 'ruler') {
			L.applyPageSize(pageStyle, 210, 297);
			sheet.style.width = '210mm';
			sheet.style.height = '296.7mm';
			sheet.style.zoom = S.zoom;
			layer.style.transform = 'none';
			document.body.classList.remove('hvs');
			layer.innerHTML = '<div class="lbl" style="left:0;top:0;width:210mm;height:297mm">' + renderRuler() + '</div>';
			document.getElementById('derived').innerHTML = '';
			document.getElementById('usage').innerHTML = 'Mode penggaris: cetak di HVS ukuran A4 (ukuran kertas A4, Margin: Tidak ada, Skala: 100). '
				+ 'Setelah itu kembalikan <i>Yang dicetak</i> ke <i>Label uji</i>.';
			return;
		}
		var g = L.geometry(S), W = g.W, H = g.H, C = g.C, R = g.R;
		var maxAttempt = Math.min(C, R);
		var k = Math.min(Math.max(1, Math.round(S.attempt)), maxAttempt);

		document.getElementById('derived').innerHTML = L.sheetNotes(S);

		L.applyPageSize(pageStyle, S.paperW, S.paperH);
		sheet.style.width = S.paperW + 'mm';
		sheet.style.height = (S.paperH - 0.3) + 'mm'; // sedikit lebih pendek supaya tidak tumpah ke halaman 2
		sheet.style.zoom = S.zoom;
		layer.style.transform = 'translate(' + S.offX + 'mm, ' + S.offY + 'mm)';
		document.body.classList.toggle('hvs', !!S.hvs);

		var html = '', r, c;
		for (r = 1; r <= R; r++)
			for (c = 1; c <= C; c++)
				html += '<div class="ghost" style="left:' + f(g.left(c)) + 'mm;top:' + f(g.top(r)) + 'mm;width:' + f(W) + 'mm;height:' + f(H) + 'mm"></div>';

		var pos = [];
		for (c = k; c <= C; c++) pos.push([k, c]);
		for (r = k + 1; r <= R; r++) pos.push([r, k]);
		var kal = {}; kal[k + ',' + k] = 1; kal[k + ',' + C] = 1; kal[R + ',' + k] = 1;

		var ti = 0;
		pos.forEach(function (p) {
			var type = (kal[p[0] + ',' + p[1]] || !TYPES.length) ? 'KAL' : TYPES[ti++ % TYPES.length];
			html += '<div class="lbl" style="left:' + f(g.left(p[1])) + 'mm;top:' + f(g.top(p[0])) + 'mm;width:' + f(W) + 'mm;height:' + f(H) + 'mm">'
				+ L.labelSvg(type, W, H, p[0], p[1], S.edge) + '</div>';
		});
		layer.innerHTML = html;

		var attemptInput = document.getElementById('f-attempt');
		if (attemptInput && num(attemptInput.value, 1) !== k && document.activeElement !== attemptInput) attemptInput.value = k;
		document.getElementById('usage').innerHTML =
			'Percobaan ' + k + ' dari maksimal ' + maxAttempt + ' per lembar, memakai ' + pos.length + ' label: baris ' + k + ' (kolom ' + k + ' sampai ' + C + ')'
			+ (R > k ? ' dan kolom ' + k + ' (baris ' + (k + 1) + ' sampai ' + R + ')' : '') + '. '
			+ 'Label garis silang (kalibrasi) ada di ujung-ujung L: B' + k + ' K' + k + ', B' + k + ' K' + C + ', B' + R + ' K' + k + '. '
			+ 'Garis silangnya bergaris setiap 1 mm, jadi pergeseran bisa langsung dibaca dari tepi potongan label.';
	}

	if (!window.bwipjs) {
		document.getElementById('usage').innerHTML = '<span class="bad">Library barcode (bwip-js) gagal dimuat.</span>';
	}
	buildFields('fields-sheet', L.FIELDS_SHEET);
	buildFields('fields-print', FIELDS_PRINT);
	bindChecks();
	renderLegend();
	render();
})();
</script>
</body>
</html>
