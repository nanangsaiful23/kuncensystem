/*
 * Label kecil No. 112 (20 x 8 mm, 9 kolom x 14 baris per lembar).
 * Pengaturan lembar (kalibrasi), posisi tiap label, dan gambar barcode / QR / Data Matrix dalam
 * satuan mm. Dipakai halaman uji cetak (good/labelTest) dan cetak barcode barang (good/printBarcode)
 * supaya keduanya memakai hitungan posisi yang sama persis.
 * Butuh bwip-js (bwipjs.raw) untuk pola barcode/QR; gambarnya dibuat sendiri sebagai SVG.
 */
(function (w) {
	'use strict';

	var KEY = 'label112.v1';
	var FONT = 'Arial, Helvetica, sans-serif';

	// Hasil kalibrasi lembar toko dengan Epson L3250 (dibaca dari garis milimeter label kalibrasi):
	// jarak per kolom 21,8 mm -> total 9 kolom 194,4 mm; jarak per baris 9,37 mm -> total 14 baris
	// 129,8 mm. Kertas di printer: ukuran kustom 210 x 165 mm. Baris 14 terpotong di bawah karena
	// printer tidak bisa mencetak beberapa mm terakhir lembar, jadi cetak barang berhenti di baris 13.
	var DEF = {
		paperW: 210, paperH: 165, cols: 9, rows: 14, labelW: 20, labelH: 8,
		marginL: 7.5, marginT: 3, areaW: 194.4, areaH: 129.8,
		offX: 0, offY: 0, lastRow: 13
	};

	// Isian pengaturan lembar: [kunci, label, langkah]
	var FIELDS_SHEET = [
		['paperW', 'Lebar kertas di setelan printer (mm)', 0.5],
		['paperH', 'Tinggi kertas di setelan printer (mm)', 0.5],
		['cols', 'Jumlah kolom label', 1],
		['rows', 'Jumlah baris label', 1],
		['labelW', 'Lebar 1 label (mm)', 0.1],
		['labelH', 'Tinggi 1 label (mm)', 0.1],
		['marginL', 'Tepi kiri kertas ke label pertama (mm)', 0.1],
		['marginT', 'Tepi atas kertas ke label pertama (mm)', 0.1],
		['areaW', 'Tepi kiri kolom 1 ke tepi kanan kolom terakhir (mm)', 0.1],
		['areaH', 'Tepi atas baris 1 ke tepi bawah baris terakhir (mm)', 0.1]
	];

	// ---------- util ----------
	function readJson(k) { try { return JSON.parse(localStorage.getItem(k) || '{}') || {}; } catch (e) { return {}; } }
	function num(v, d) { var n = parseFloat(String(v).replace(',', '.')); return isFinite(n) ? n : d; }
	function f(n) { return Math.round(n * 1000) / 1000; }
	function mm(n) { return (Math.round(n * 100) / 100).toString().replace('.', ','); }
	function esc(s) {
		return String(s === null || s === undefined ? '' : s)
			.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
	}

	/** Pengaturan tersimpan di browser ini, dilengkapi angka bawaan (+ bawaan khusus halaman). */
	function load(extraDefaults) { return Object.assign({}, DEF, extraDefaults || {}, readJson(KEY)); }
	function save(S) { localStorage.setItem(KEY, JSON.stringify(S)); }

	/** Posisi label di kertas (mm). Celah antar label dihitung dari ukuran total. */
	function geometry(S) {
		var W = S.labelW, H = S.labelH;
		var C = Math.max(1, Math.round(S.cols)), R = Math.max(1, Math.round(S.rows));
		var gx = C > 1 ? (S.areaW - C * W) / (C - 1) : 0;
		var gy = R > 1 ? (S.areaH - R * H) / (R - 1) : 0;
		return {
			W: W, H: H, C: C, R: R, gx: gx, gy: gy,
			left: function (c) { return S.marginL + (c - 1) * (W + gx); },
			top: function (r) { return S.marginT + (r - 1) * (H + gy); }
		};
	}

	/** Ringkasan jarak + peringatan untuk ditampilkan di bawah isian pengaturan (HTML). */
	function sheetNotes(S) {
		var g = geometry(S), notes = [
			'<b>Jarak per kolom ' + mm(g.W + g.gx) + ' mm (celah ' + mm(g.gx) + '), per baris ' + mm(g.H + g.gy) + ' mm (celah ' + mm(g.gy) + ').</b>',
			'Total ' + (g.C * g.R) + ' label per lembar.'
		];
		if (g.gx < 0 || g.gy < 0) notes.push('<span class="bad">Ukuran total lebih kecil dari jumlah label x ukuran label. Cek lagi angkanya.</span>');
		if (S.marginL + S.areaW > S.paperW + 0.01 || S.marginT + S.areaH > S.paperH + 0.01)
			notes.push('<span class="bad">Area label keluar dari ukuran kertas.</span>');
		if (S.marginL + S.offX < 3 || S.marginT + S.offY < 3)
			notes.push('<span class="warn">Label terdekat kurang dari 3 mm dari tepi kertas. Banyak printer tidak bisa mencetak sedekat itu, isi label di tepi bisa terpotong.</span>');
		return notes.join(' ');
	}

	/** Ukuran halaman cetak = ukuran kertas di setelan printer, tanpa margin. */
	function applyPageSize(styleEl, wMm, hMm) {
		styleEl.textContent = '@page { size: ' + wMm + 'mm ' + hMm + 'mm; margin: 0; }';
	}

	// ---------- teks ----------
	var measEl = null, measCache = {};
	function measure(str, size, weight) {
		if (!measEl) {
			var NS = 'http://www.w3.org/2000/svg';
			var svg = document.createElementNS(NS, 'svg');
			svg.setAttribute('width', '1000'); svg.setAttribute('height', '200'); svg.setAttribute('viewBox', '0 0 1000 200');
			svg.setAttribute('aria-hidden', 'true');
			svg.style.cssText = 'position:absolute;left:-20000px;top:0;visibility:hidden';
			measEl = document.createElementNS(NS, 'text');
			measEl.setAttribute('x', '0'); measEl.setAttribute('y', '150'); measEl.setAttribute('font-family', FONT);
			svg.appendChild(measEl);
			document.body.appendChild(svg);
		}
		var key = weight + '|' + str;
		if (!(key in measCache)) {
			measEl.setAttribute('font-size', 100);
			measEl.setAttribute('font-weight', weight);
			measEl.textContent = str;
			measCache[key] = measEl.getComputedTextLength();
		}
		return measCache[key] * size / 100;
	}
	function cut(str, size, weight, maxW) {
		if (measure(str, size, weight) <= maxW) return str;
		var s = str;
		while (s.length > 1 && measure(s + '…', size, weight) > maxW) s = s.slice(0, -1);
		return s.replace(/\s+$/, '') + '…';
	}
	function wrap2(str, size, maxW) {
		var words = String(str).split(/\s+/).filter(Boolean);
		var l1 = '', i = 0;
		while (i < words.length) {
			var t = l1 ? l1 + ' ' + words[i] : words[i];
			if (measure(t, size, 400) <= maxW) { l1 = t; i++; } else break;
		}
		if (!l1 && words.length) return [cut(words.join(' '), size, 400, maxW), ''];
		return [l1, cut(words.slice(i).join(' '), size, 400, maxW)];
	}
	function txt(s, x, y, size, weight, anchor) {
		return '<text x="' + f(x) + '" y="' + f(y) + '" font-size="' + f(size) + '" font-weight="' + weight + '"'
			+ ' text-anchor="' + (anchor || 'start') + '" font-family="' + FONT + '" fill="#000">' + esc(s) + '</text>';
	}

	// ---------- isi label (koordinat isi: cw x ch mm, mendatar) ----------
	function matrixPath(r) {
		var d = '';
		for (var y = 0; y < r.pixy; y++) {
			var x = 0;
			while (x < r.pixx) {
				if (!r.pixs[y * r.pixx + x]) { x++; continue; }
				var s = x;
				while (x < r.pixx && r.pixs[y * r.pixx + x]) x++;
				d += 'M' + s + ' ' + y + 'h' + (x - s) + 'v1h' + (s - x) + 'z';
			}
		}
		return d;
	}

	/**
	 * QR / Data Matrix di kiri, kode besar + nama 2 baris di kanan.
	 * t: { kind: 'qr'|'dm', item: {code, name}, mod (QR: mm per kotak), maxSize (QR: batas mm),
	 *      size (Data Matrix: mm), id (opsional: penanda jenis kecil di pojok, untuk uji) }
	 */
	function content2D(t, cw, ch) {
		var k = ch / 8;
		var r = bwipjs.raw(t.kind === 'qr'
			? { bcid: 'qrcode', text: t.item.code, eclevel: 'H' }
			: { bcid: 'datamatrix', text: t.item.code })[0];
		var mod = t.kind === 'qr' ? t.mod : t.size / r.pixx;
		if (t.kind === 'qr' && t.maxSize && r.pixx * mod > t.maxSize) mod = t.maxSize / r.pixx; // kode panjang: QR lebih rapat
		var size = r.pixx * mod, px = 0.8, py = (ch - r.pixy * mod) / 2;
		var out = '<path d="' + matrixPath(r) + '" fill="#000" shape-rendering="crispEdges" transform="translate(' + f(px) + ' ' + f(py) + ') scale(' + f(mod) + ')"/>';

		var x0 = px + size + 0.8, right = cw - 0.4, avail = right - x0;
		var tagSize = 1.2 * k, tagW = t.id ? measure(t.id, tagSize, 400) + 0.4 : 0;
		var codeSize = 2.6 * k, codeAvail = avail - tagW, cwid = measure(t.item.code, codeSize, 700);
		if (cwid > codeAvail) codeSize = codeSize * codeAvail / cwid;
		out += txt(t.item.code, x0, 3.2 * k, codeSize, 700);
		if (t.id) out += txt(t.id, right, 3.2 * k, tagSize, 400, 'end');
		var lines = wrap2(t.item.name, 1.5 * k, avail);
		out += txt(lines[0], x0, 5.1 * k, 1.5 * k, 400);
		if (lines[1]) out += txt(lines[1], x0, 6.95 * k, 1.5 * k, 400);
		return out;
	}

	/**
	 * Barcode garis Code128 di atas, kode (+ nama) di bawah.
	 * t: { item: {code, name}, mod (mm per garis tertipis), withName, id (opsional, untuk uji) }
	 */
	function contentC128(t, cw, ch) {
		var k = ch / 8;
		var r = bwipjs.raw({ bcid: 'code128', text: t.item.code })[0];
		var total = r.sbs.reduce(function (a, b) { return a + b; }, 0);
		// Sisakan ruang kosong 10 garis di kiri-kanan (syarat scanner); kode panjang: garis diperkecil.
		var mod = Math.min(t.mod, (cw - 0.4) / (total + 20));
		var w = total * mod, x = (cw - w) / 2, top = 0.6 * k, bh = (t.withName ? 4.9 : 5.1) * k;
		var out = '';
		r.sbs.forEach(function (v, i) {
			if (i % 2 === 0) out += '<rect x="' + f(x) + '" y="' + f(top) + '" width="' + f(v * mod) + '" height="' + f(bh) + '" fill="#000"/>';
			x += v * mod;
		});
		var base = ch - 0.75 * k, size = 1.5 * k, tagSize = 1.2 * k;
		var right = cw - 0.5, tagW = t.id ? measure(t.id, tagSize, 400) + 0.5 : 0;
		if (t.id) out += txt(t.id, right, base, tagSize, 400, 'end');
		if (t.withName) {
			var left = 0.5, codeW = measure(t.item.code, size, 700);
			out += txt(t.item.code, left, base, size, 700);
			var nameX = left + codeW + 0.5, nameAvail = right - tagW - nameX;
			if (nameAvail > 1) out += txt(cut(t.item.name, size, 400, nameAvail), nameX, base, size, 400);
		} else {
			out += txt(t.item.code, cw / 2, base, 1.7 * k, 700, 'middle');
		}
		return out;
	}

	/** Label kalibrasi: garis silang bertanda tiap 1 mm + nama posisinya. */
	function contentCal(cw, ch, row, col) {
		var k = ch / 8, cx = cw / 2, cy = ch / 2, i, L;
		var d = 'M0 ' + f(cy) + 'H' + f(cw) + 'M' + f(cx) + ' 0V' + f(ch);
		for (i = 1; i <= Math.floor(cw / 2); i++) {
			L = i % 5 === 0 ? 0.9 : 0.45;
			d += 'M' + f(cx - i) + ' ' + f(cy - L / 2) + 'v' + L + 'M' + f(cx + i) + ' ' + f(cy - L / 2) + 'v' + L;
		}
		for (i = 1; i <= Math.floor(ch / 2); i++) {
			L = i % 5 === 0 ? 0.9 : 0.45;
			d += 'M' + f(cx - L / 2) + ' ' + f(cy - i) + 'h' + L + 'M' + f(cx - L / 2) + ' ' + f(cy + i) + 'h' + L;
		}
		return '<path d="' + d + '" fill="none" stroke="#000" stroke-width="0.1"/>'
			+ '<rect x="0.075" y="0.075" width="' + f(cw - 0.15) + '" height="' + f(ch - 0.15) + '" fill="none" stroke="#000" stroke-width="0.15"/>'
			+ txt('B' + row + ' K' + col, 0.6, 2.1 * k, 1.5 * k, 700);
	}

	/**
	 * SVG satu label W x H mm. spec: 'KAL' (kalibrasi) atau objek untuk content2D / contentC128
	 * (kind 'c128' = barcode garis). Label tegak (W < H) otomatis diputar. edge: garis tepi label.
	 */
	function labelSvg(spec, W, H, row, col, edge) {
		var portrait = W < H, cw = portrait ? H : W, ch = portrait ? W : H, inner;
		try {
			if (spec === 'KAL') inner = contentCal(cw, ch, row, col);
			else if (spec.kind === 'c128') inner = contentC128(spec, cw, ch);
			else inner = content2D(spec, cw, ch);
		} catch (e) {
			inner = txt('Gagal: ' + (e && e.message || e), 0.5, ch / 2, 1.3, 400);
		}
		if (portrait) inner = '<g transform="translate(' + f(W) + ' 0) rotate(90)">' + inner + '</g>';
		var line = edge ? '<rect x="0.075" y="0.075" width="' + f(W - 0.15) + '" height="' + f(H - 0.15) + '" fill="none" stroke="#000" stroke-width="0.15"/>' : '';
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + f(W) + ' ' + f(H) + '" width="' + f(W) + 'mm" height="' + f(H) + 'mm">' + inner + line + '</svg>';
	}

	w.Label112 = {
		KEY: KEY, DEF: DEF, FIELDS_SHEET: FIELDS_SHEET,
		load: load, save: save, geometry: geometry, sheetNotes: sheetNotes, applyPageSize: applyPageSize,
		labelSvg: labelSvg, txt: txt, num: num, f: f, mm: mm, esc: esc
	};
})(window);
