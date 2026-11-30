<!DOCTYPE html>
<html lang="id">
<head>
	<meta charset="utf-8">
	<title>Cetak Barcode Label</title>
	{{-- Diubah oleh script mengikuti ukuran kertas di pengaturan --}}
	<style id="page-style">@page { size: 210mm 165mm; margin: 0; }</style>
	<style>
		* { box-sizing: border-box; }
		body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #222; background: #f1f1ef; }
		.wrap { max-width: 1200px; margin: 0 auto; padding: 16px; }
		h1 { font-size: 20px; margin: 0 0 4px; }
		a { color: #1f5fbf; }
		.muted { color: #666; font-size: 13px; }
		.panel { background: #fff; border: 1px solid #ddd; border-radius: 8px; padding: 12px 14px; margin: 12px 0; }
		.panel.warn-box { background: #fff8e6; border-color: #f0c36d; }
		.panel.ok-box { background: #eef8ee; border-color: #9fd19f; }
		.row { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
		.grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 10px 14px; margin-top: 8px; }
		.grid label { font-size: 12px; color: #555; display: block; margin-bottom: 2px; }
		.grid input[type=text], .grid select { width: 100%; padding: 5px 6px; font-size: 14px; border: 1px solid #ccc; border-radius: 4px; }
		.start input { width: 70px; padding: 6px; font-size: 18px; font-weight: bold; text-align: center; border: 1px solid #bbb; border-radius: 4px; }
		.start label { font-size: 15px; }
		button { padding: 7px 12px; font-size: 14px; border: 1px solid #bbb; border-radius: 4px; background: #fff; cursor: pointer; }
		button.primary { background: #1f6feb; color: #fff; border-color: #1f6feb; font-size: 16px; padding: 9px 18px; }
		.warn { color: #b45309; }
		.bad { color: #b91c1c; }
		table.items { border-collapse: collapse; width: 100%; font-size: 13px; }
		table.items th, table.items td { border-bottom: 1px solid #eee; padding: 5px 6px; text-align: left; }
		details summary { cursor: pointer; font-weight: bold; }
		.preview { overflow: auto; background: #d6d6d2; padding: 16px; border-radius: 8px; }
		.sheet { position: relative; background: #fff; overflow: hidden; box-shadow: 0 0 0 1px #999; margin: 0 auto 16px; }
		.sheet-title { text-align: center; font-size: 13px; color: #444; margin: 0 0 6px; }
		.layer { position: absolute; left: 0; top: 0; width: 100%; height: 100%; }
		.lbl { position: absolute; overflow: hidden; pointer-events: none; }
		.lbl svg { display: block; width: 100%; height: 100%; }
		.ghost { position: absolute; border: 0.1mm dashed #a0a0a0; }
		.ghost.pick { cursor: pointer; }
		.ghost.pick:hover { background: rgba(31, 111, 235, .15); border-style: solid; border-color: #1f6feb; }
		.ghost.used { background: repeating-linear-gradient(45deg, #ddd 0 0.6mm, #f4f4f4 0.6mm 1.2mm); }
		.ghost.off { background: #f3e3e3; }
		.ghost.start { outline: 0.5mm solid #1f6feb; }

		@media print {
			html, body { background: #fff; margin: 0; padding: 0; }
			.no-print { display: none !important; }
			.wrap { max-width: none; margin: 0; padding: 0; }
			.preview { padding: 0; background: none; border-radius: 0; overflow: visible; }
			.sheet { box-shadow: none; zoom: 1 !important; margin: 0; page-break-after: always; break-after: page; }
			.sheet:last-child { page-break-after: auto; break-after: auto; }
			.ghost { display: none; }
		}
	</style>
</head>
<body>
<div class="wrap">
	<div class="no-print">
		<div class="row" style="justify-content: space-between;">
			<div>
				<h1>Cetak barcode label No. 112</h1>
				<div class="muted" id="summary"></div>
			</div>
			<div class="row">
				<a href="{{ url($role . '/good/printBarcode') }}">Pilih barang lain</a>
				<button class="primary" onclick="window.print()">Cetak</button>
			</div>
		</div>

		@if(count($skipped))
			<div class="panel warn-box">
				<b>Tidak ikut dicetak karena tidak punya kode barang:</b> {{ implode(', ', $skipped) }}
			</div>
		@endif

		<div class="panel ok-box" id="after-print" style="display: none;"></div>

		<div class="panel">
			<b>1. Mulai dari posisi mana?</b>
			<div class="row start" style="margin-top: 8px;">
				<label for="start-r">Baris</label> <input type="text" inputmode="numeric" id="start-r">
				<label for="start-c">Kolom</label> <input type="text" inputmode="numeric" id="start-c">
				<button type="button" id="btn-fresh">Lembar baru (baris 1, kolom 1)</button>
			</div>
			<div class="muted" id="start-note" style="margin-top: 8px;"></div>
			<div class="muted" style="margin-top: 4px;">
				Bisa juga klik kotak di gambar lembar. Kotak berarsir dianggap sudah terpakai dan tidak dicetak.
				Tiap barang = 2 label bersebelahan (kiri barcode garis, kanan QR). Kotak kolom 9 yang tersisa di ujung baris diisi pasangan atas-bawah
				(barcode di atas, QR di bawahnya), jadi semua kotak terpakai dan pasangan tidak terpisah.
				Baris 14 bawahnya terpotong printer, jadi isinya dinaikkan dan sedikit diperkecil.
			</div>
		</div>

		<div class="panel">
			<b>2. Barang yang dicetak</b>
			<table class="items" style="margin-top: 6px;">
				<thead><tr><th>Kode</th><th>Barang</th><th>Pasang</th><th></th></tr></thead>
				<tbody id="items"></tbody>
			</table>
		</div>

		<div class="panel">
			<details>
				<summary>Pengaturan posisi cetak (kalibrasi)</summary>
				<div class="muted" style="margin-top: 6px;">
					Sama dengan pengaturan di <a href="{{ url($role . '/good/labelTest') }}" target="_blank">halaman uji cetak label</a>
					dan tersimpan di browser ini. Ubah hanya kalau cetakan meleset dari label.
				</div>
				<div class="grid" id="fields"></div>
				<div class="muted" id="derived" style="margin-top: 8px;"></div>
			</details>
		</div>

		<div class="row" style="margin: 6px 0 10px;">
			<label for="f-zoom" class="muted">Perbesar tampilan layar</label>
			<select id="f-zoom"><option value="1">1x (ukuran asli)</option><option value="1.5">1,5x</option><option value="2">2x</option></select>
			<span class="muted">Di jendela cetak: printer <b>L3250 Series(Network)</b>, ukuran kertas <b>label 112</b>, Margin <b>Tidak ada</b>, Skala <b>100</b>.</span>
		</div>
	</div>

	<div class="preview" id="sheets"></div>
</div>

{{-- bwip-js 4.11.4 (MIT) untuk pola barcode/QR; label112.js untuk posisi label & gambar dalam mm
     (sama dengan halaman uji cetak, supaya hasil kalibrasi berlaku di sini). --}}
<script src="{{ asset('assets/plugins/bwip-js/bwip-js-min.js') }}"></script>
<script src="{{ asset('assets/js/label112.js') }}?v={{ @filemtime(public_path('assets/js/label112.js')) }}"></script>
<script>
(function () {
	var L = window.Label112;
	var ITEMS = @json($items);
	var esc = L.esc, f = L.f, num = L.num;

	var DEF = Object.assign({}, L.DEF, { zoom: 1.5 });
	var S = L.load(DEF);
	var NEXT_KEY = 'label112.next';

	// Desain label yang dipakai (dari uji cetak): barcode garis 0,25 mm + kode & nama, dan QR versi 1
	// 6,3 mm (kotak 0,30 mm) + kode besar & nama 2 baris.
	function barSpec(item) { return { kind: 'c128', mod: 0.254, withName: true, item: item }; }
	function qrSpec(item) { return { kind: 'qr', mod: 0.30, maxSize: 6.3, item: item }; }

	// Posisi mulai. top = kotak kolom terakhir di baris ini sudah terpakai oleh pasangan atas-bawah
	// dari baris di atasnya (hanya dari posisi tersimpan setelah cetak).
	var saved = readJson(NEXT_KEY);
	var start = { r: saved.r || 1, c: saved.c || 1, top: !!saved.top };
	var fromSaved = !!saved.r;
	var lastResult = null;

	function readJson(k) { try { return JSON.parse(localStorage.getItem(k) || '{}') || {}; } catch (e) { return {}; } }
	function clamp(v, lo, hi) { return Math.max(lo, Math.min(hi, v)); }
	// Tinggi isi label per baris: baris paling bawah dimampatkan karena bawahnya terpotong printer.
	function useH(g, r) { return r === g.R ? Math.min(g.H, Math.max(0, num(S.lastRowH, L.DEF.lastRowH))) : g.H; }
	function rowOk(g, r) { return useH(g, r) >= 3; }
	function lastRow(g) { return rowOk(g, g.R) ? g.R : Math.max(1, g.R - 1); }

	/**
	 * Susun pasangan label: kiri barcode, kanan QR. Kotak kolom terakhir yang tersisa sendirian di ujung
	 * baris (9 kolom = ganjil) dipasangkan atas-bawah dengan kotak di bawahnya: barcode di atas, QR di
	 * bawah. Jadi satu lembar terisi semua dan pasangan tidak pernah terpisah. Lanjut ke lembar berikutnya bila penuh.
	 */
	function layout() {
		var g = L.geometry(S), C = g.C, last = lastRow(g);
		var r = clamp(start.r, 1, last), c = clamp(start.c, 1, C);
		var top = !!start.top && r === start.r && c < C;
		var sheets = [{ labels: [], startR: r, startC: c, top: top }], pairs = 0;
		if (C < 2) return { g: g, sheets: sheets, pairs: 0, error: 'Butuh minimal 2 kolom untuk sepasang label.' };

		// Tempat pasangan di posisi (r, c): 'h' = mendatar (c, c+1), 'v' = atas-bawah di kolom terakhir, null = tidak muat.
		function fits(r, c, top) {
			if (c + 1 <= (top ? C - 1 : C)) return 'h';
			if (c === C && !top && r + 1 <= last) return 'v';
			return null;
		}
		ITEMS.forEach(function (item) {
			for (var q = 0; q < item.qty; q++) {
				var kind;
				while (!(kind = fits(r, c, top))) {
					r++; c = 1; top = false;
					if (r > last) { sheets.push({ labels: [], startR: 1, startC: 1, top: false }); r = 1; }
				}
				var sh = sheets[sheets.length - 1];
				if (kind === 'h') {
					sh.labels.push({ r: r, c: c, spec: barSpec(item) });
					sh.labels.push({ r: r, c: c + 1, spec: qrSpec(item) });
					c += 2;
				} else {
					sh.labels.push({ r: r, c: C, spec: barSpec(item) });
					sh.labels.push({ r: r + 1, c: C, spec: qrSpec(item) });
					r++; c = 1; top = true;
				}
				pairs++;
			}
		});
		while (r <= last && !fits(r, c, top)) { r++; c = 1; top = false; }
		var next = r > last ? { r: 1, c: 1, top: false, fresh: true } : { r: r, c: c, top: top, fresh: false };
		return { g: g, sheets: sheets, pairs: pairs, next: next, last: last };
	}

	function render() {
		var res = lastResult = layout(), g = res.g, W = g.W, H = g.H;
		L.applyPageSize(document.getElementById('page-style'), S.paperW, S.paperH);
		document.getElementById('derived').innerHTML = L.sheetNotes(S);

		var html = '', printed = res.sheets.filter(function (sh) { return sh.labels.length; }).length;
		res.sheets.forEach(function (sh, si) {
			// Lembar pertama bisa kosong bila sisa lembarnya tidak muat sepasang pun: tampil, tapi tidak ikut dicetak.
			var skip = !sh.labels.length && printed > 0, np = skip ? ' no-print' : '';
			html += '<div class="sheet-title no-print">Lembar ' + (si + 1) + ' dari ' + res.sheets.length
				+ (si === 0 && (sh.startR > 1 || sh.startC > 1) ? ' (sisa lembar, mulai baris ' + sh.startR + ' kolom ' + sh.startC + ')' : ' (lembar baru)')
				+ (skip ? ' <span class="warn">sisa kotaknya tidak muat sepasang, tidak ikut dicetak</span>' : '') + '</div>';
			html += '<div class="sheet' + np + '" style="width:' + S.paperW + 'mm;height:' + (S.paperH - 0.3) + 'mm;zoom:' + S.zoom + '">'
				+ '<div class="layer" style="transform:translate(' + S.offX + 'mm,' + S.offY + 'mm)">';
			for (var r = 1; r <= g.R; r++) {
				for (var c = 1; c <= g.C; c++) {
					var cls = 'ghost', note = '';
					if (r > res.last) { cls += ' off'; note = ' (tidak dipakai: terpotong printer)'; }
					else if (si === 0 && (r < sh.startR || (r === sh.startR && c < sh.startC) || (sh.top && r === sh.startR && c === g.C))) cls += ' used';
					if (r <= res.last && useH(g, r) < H) note = ' (bawahnya terpotong printer, isi dinaikkan)';
					if (si === 0 && r <= res.last) cls += ' pick';
					if (si === 0 && r === sh.startR && c === sh.startC) cls += ' start';
					html += '<div class="' + cls + '" data-r="' + r + '" data-c="' + c + '" title="Baris ' + r + ', kolom ' + c + note + '"'
						+ ' style="left:' + f(g.left(c)) + 'mm;top:' + f(g.top(r)) + 'mm;width:' + f(W) + 'mm;height:' + f(H) + 'mm"></div>';
				}
			}
			sh.labels.forEach(function (lb) {
				html += '<div class="lbl" style="left:' + f(g.left(lb.c)) + 'mm;top:' + f(g.top(lb.r)) + 'mm;width:' + f(W) + 'mm;height:' + f(H) + 'mm">'
					+ L.labelSvg(lb.spec, W, H, lb.r, lb.c, false, useH(g, lb.r)) + '</div>';
			});
			html += '</div></div>';
		});
		document.getElementById('sheets').innerHTML = html;

		var sh0 = res.sheets[0];
		document.getElementById('start-r').value = sh0.startR;
		document.getElementById('start-c').value = sh0.startC;
		document.getElementById('summary').innerHTML = res.error ? '<span class="bad">' + esc(res.error) + '</span>'
			: ITEMS.length + ' barang, ' + res.pairs + ' pasang (' + (res.pairs * 2) + ' label), ' + printed + ' lembar dicetak.';
		document.getElementById('start-note').innerHTML = (fromSaved && sh0.startR === saved.r && sh0.startC === saved.c)
			? 'Mulai dari sisa lembar cetakan sebelumnya. Pakai lembar kosong? Klik <i>Lembar baru</i>.'
			: (sh0.startR > 1 || sh0.startC > 1 ? 'Label sebelum baris ' + sh0.startR + ' kolom ' + sh0.startC + ' dilewati.' : 'Mulai dari lembar kosong.');
	}

	function renderItems() {
		var body = document.getElementById('items');
		if (!ITEMS.length) {
			body.innerHTML = '<tr><td colspan="4" class="bad">Tidak ada barang untuk dicetak.</td></tr>';
			return;
		}
		body.innerHTML = ITEMS.map(function (it) {
			var note = it.code.length > 8 ? '<span class="warn">Kode panjang: barcode garis sangat rapat, pakai QR untuk scan.</span>' : '';
			return '<tr><td><b>' + esc(it.code) + '</b></td><td>' + esc(it.name) + '</td><td>' + it.qty + '</td><td>' + note + '</td></tr>';
		}).join('');
	}

	function buildFields() {
		var box = document.getElementById('fields');
		var list = L.FIELDS_SHEET.concat([
			['offX', 'Geser cetak ke kanan (mm, minus = ke kiri)', 0.1],
			['offY', 'Geser cetak ke bawah (mm, minus = ke atas)', 0.1],
			['lastRowH', 'Tinggi isi label baris paling bawah (mm, bawahnya terpotong printer; 0 = baris itu tidak dipakai)', 0.1]
		]);
		list.forEach(function (fd) {
			var wrap = document.createElement('div');
			wrap.innerHTML = '<label for="f-' + fd[0] + '">' + fd[1] + '</label>';
			var inp = document.createElement('input');
			inp.type = 'text'; inp.setAttribute('inputmode', 'decimal'); inp.id = 'f-' + fd[0];
			inp.value = String(S[fd[0]]).replace('.', ',');
			inp.addEventListener('input', function () { S[fd[0]] = num(inp.value, DEF[fd[0]]); L.save(S); render(); });
			wrap.appendChild(inp);
			box.appendChild(wrap);
		});
		var reset = document.createElement('div');
		reset.innerHTML = '<label>&nbsp;</label><button type="button">Kembalikan angka bawaan</button>';
		reset.querySelector('button').addEventListener('click', function () {
			L.FIELDS_SHEET.forEach(function (fd) { S[fd[0]] = L.DEF[fd[0]]; });
			S.offX = L.DEF.offX; S.offY = L.DEF.offY; S.lastRowH = L.DEF.lastRowH; delete S.lastRow;
			L.save(S);
			location.reload();
		});
		box.appendChild(reset);
	}

	function setStart(r, c) {
		r = Math.round(r) || 1; c = Math.round(c) || 1;
		// Kotak kolom terakhir yang sudah terpakai (dari posisi tersimpan) tetap dianggap terpakai
		// selama posisi mulai masih di baris yang sama.
		start = { r: r, c: c, top: !!start.top && r === start.r && c < L.geometry(S).C };
		render();
	}

	// Setelah jendela cetak ditutup: tanyakan apakah jadi dicetak, supaya sisa lembar bisa dipakai lagi.
	window.addEventListener('afterprint', function () {
		var res = lastResult;
		if (!res || !res.pairs) return;
		var box = document.getElementById('after-print');
		var nextText = res.next.fresh ? 'lembar baru (semua lembar penuh)' : 'baris ' + res.next.r + ' kolom ' + res.next.c + ' di lembar terakhir'
			+ (res.next.top ? ' (kolom ' + res.g.C + ' baris itu sudah terisi)' : '');
		box.innerHTML = '<b>Sudah tercetak?</b> Cetakan berikutnya bisa mulai dari ' + nextText + '. '
			+ '<button type="button" id="btn-save-next">Ya, simpan posisi ini</button> <button type="button" id="btn-skip-next">Tidak jadi dicetak</button>';
		box.style.display = 'block';
		document.getElementById('btn-save-next').onclick = function () {
			localStorage.setItem(NEXT_KEY, JSON.stringify({ r: res.next.r, c: res.next.c, top: !!res.next.top }));
			box.innerHTML = 'Tersimpan. Cetakan berikutnya otomatis mulai dari ' + nextText + '.';
		};
		document.getElementById('btn-skip-next').onclick = function () { box.style.display = 'none'; };
	});

	document.getElementById('btn-fresh').addEventListener('click', function () { fromSaved = false; start.top = false; setStart(1, 1); });
	['start-r', 'start-c'].forEach(function (id) {
		document.getElementById(id).addEventListener('change', function () {
			setStart(num(document.getElementById('start-r').value, 1), num(document.getElementById('start-c').value, 1));
		});
	});
	document.getElementById('sheets').addEventListener('click', function (e) {
		var el = e.target.closest ? e.target.closest('.ghost.pick') : null;
		if (el) setStart(+el.getAttribute('data-r'), +el.getAttribute('data-c'));
	});
	var zoom = document.getElementById('f-zoom');
	zoom.value = String(S.zoom);
	if (zoom.value !== String(S.zoom)) { S.zoom = 1.5; zoom.value = '1.5'; }
	zoom.addEventListener('change', function () { S.zoom = num(zoom.value, 1.5); L.save(S); render(); });

	if (!window.bwipjs) document.getElementById('summary').innerHTML = '<span class="bad">Library barcode (bwip-js) gagal dimuat.</span>';
	buildFields();
	renderItems();
	render();
})();
</script>
</body>
</html>
