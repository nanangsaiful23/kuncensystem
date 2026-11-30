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
	// jarak per kolom 21,8 mm -> total 9 kolom 194,4 mm. Kertas di printer: ukuran kustom 210 x 165 mm.
	// Koreksi dari foto cetak barang 30 Nov (calV 2): cetakan baris 1 ~0,5 mm terlalu atas dan ~0,6 mm
	// terlalu kiri, makin ke bawah makin naik (~0,05 mm per baris) -> tepi atas 3,45, tepi kiri 8,1,
	// jarak per baris 9,40 mm (total 14 baris 130,2 mm).
	// Baris 14 terpotong di bawah karena printer tidak bisa mencetak beberapa mm terakhir lembar (garis
	// kalibrasi berhenti ~1,4 mm sebelum tepi bawah label), jadi isinya dimampatkan ke 6,2 mm teratas (lastRowH).
	var DEF = {
		paperW: 210, paperH: 165, cols: 9, rows: 14, labelW: 20, labelH: 8,
		marginL: 8.1, marginT: 3.45, areaW: 194.4, areaH: 130.2,
		offX: 0, offY: 0, lastRowH: 6.2, calV: 2
	};
	// Angka posisi yang ikut diganti angka bawaan baru bila versi kalibrasi (calV) di browser masih lama.
	var CAL_KEYS = ['paperW', 'paperH', 'cols', 'rows', 'labelW', 'labelH', 'marginL', 'marginT', 'areaW', 'areaH',
		'offX', 'offY', 'lastRow', 'lastRowH'];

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

	/**
	 * Pengaturan tersimpan di browser ini, dilengkapi angka bawaan (+ bawaan khusus halaman).
	 * Angka posisi dari kalibrasi versi lama dibuang supaya koreksi terbaru langsung terpakai.
	 */
	function load(extraDefaults) {
		var st = readJson(KEY);
		if (st.calV !== DEF.calV) {
			CAL_KEYS.forEach(function (k) { delete st[k]; });
			st.calV = DEF.calV;
			try { localStorage.setItem(KEY, JSON.stringify(st)); } catch (e) { /* abaikan */ }
		}
		return Object.assign({}, DEF, extraDefaults || {}, st);
	}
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
	/** Susun kata ke paling banyak `lines` baris selebar maxW; null kalau tidak muat. */
	function wrapLines(words, size, maxW, lines) {
		var out = [], i = 0;
		while (i < words.length) {
			if (out.length === lines || measure(words[i], size, 400) > maxW) return null;
			var l = words[i++];
			while (i < words.length && measure(l + ' ' + words[i], size, 400) <= maxW) l += ' ' + words[i++];
			out.push(l);
		}
		return out;
	}

	/**
	 * Nama barang di label, paling banyak `lines` baris. Kalau tidak muat semua, yang pasti tampil adalah
	 * bagian pembeda item.key = [awal, akhir) (indeks kata; dihitung server dari nama barang yang paling
	 * mirip), lalu ditambah kata di sekitarnya: ke kiri dulu, lalu ke kanan (biasanya satuan), terakhir
	 * kata pertama (biasanya jenis). Kata yang tidak tampil ditandai "…".
	 * Contoh: "Mangkok 7" bunga kupu-kupu hijau lusin" (pembeda "hijau") -> "…kupu-kupu hijau…".
	 */
	function labelName(item, size, maxW, lines) {
		var words = String(item.name || '').split(/\s+/).filter(Boolean), n = words.length;
		var all = wrapLines(words, size, maxW, lines);
		if (all || !n) return all || [];
		var k = item.key || [n > 1 ? 1 : 0, n];
		var a = Math.max(0, Math.min(k[0], n - 1)), b = Math.max(a + 1, Math.min(k[1], n));
		function win(a, b) {
			var w = words.slice(a, b);
			if (a > 0) w[0] = '…' + w[0];
			if (b < n) w[w.length - 1] += '…';
			return w;
		}
		function fits(a, b) { return wrapLines(win(a, b), size, maxW, lines); }
		var best = fits(a, b), r;
		if (!best) { // bagian pembeda pun terlalu panjang: isi baris sebisanya, ujungnya dipotong
			var w = win(a, b), res = [], i = 0;
			while (res.length < lines && i < w.length) {
				var l = '';
				while (i < w.length && measure(l ? l + ' ' + w[i] : w[i], size, 400) <= maxW) l = l ? l + ' ' + w[i++] : w[i++];
				if (!l) l = w[i++];
				res.push(l);
			}
			if (i < w.length) res[res.length - 1] += ' ' + w.slice(i).join(' ');
			return res.map(function (l) { return cut(l, size, 400, maxW); });
		}
		for (;;) {
			if (a > 1 && (r = fits(a - 1, b))) { a--; best = r; continue; }
			if (b < n && (r = fits(a, b + 1))) { b++; best = r; continue; }
			if (a === 1 && (r = fits(0, b))) { a = 0; best = r; continue; }
			return best;
		}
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
	 * short: isi dimampatkan ke tinggi ch (label baris paling bawah yang bawahnya terpotong printer).
	 */
	function content2D(t, cw, ch, short) {
		var k = ch / 8, s = Math.min(ch / 6, 1.15);
		// Posisi tulisan: normal mengikuti tinggi label; mampat memakai jarak baris tetap supaya tidak berimpit.
		var P = short
			? { code: 2.3 * s, name: 1.35 * s, tag: 1.1 * s, yc: 2.15 * s, y1: 3.6 * s, y2: 5.15 * s }
			: { code: 2.6 * k, name: 1.5 * k, tag: 1.2 * k, yc: 3.1 * k, y1: 4.95 * k, y2: 6.8 * k };
		var r = bwipjs.raw(t.kind === 'qr'
			? { bcid: 'qrcode', text: t.item.code, eclevel: 'H' }
			: { bcid: 'datamatrix', text: t.item.code })[0];
		var mod = t.kind === 'qr' ? t.mod : t.size / r.pixx;
		if (t.kind === 'qr' && t.maxSize && r.pixx * mod > t.maxSize) mod = t.maxSize / r.pixx; // kode panjang: QR lebih rapat
		if (r.pixy * mod > ch - 0.7) mod = (ch - 0.7) / r.pixy; // label pendek: sisakan 0,35 mm atas-bawah
		// Jarak ke tepi kiri/kanan 1 mm / 0,8 mm: pojok label membulat dan posisi cetak bisa meleset ±0,5 mm.
		var size = r.pixx * mod, px = 1.0, py = (ch - r.pixy * mod) / 2;
		var out = '<path d="' + matrixPath(r) + '" fill="#000" shape-rendering="crispEdges" transform="translate(' + f(px) + ' ' + f(py) + ') scale(' + f(mod) + ')"/>';

		var x0 = px + size + 0.7, right = cw - 0.8, avail = right - x0;
		var tagW = t.id ? measure(t.id, P.tag, 400) + 0.4 : 0;
		var codeSize = P.code, codeAvail = avail - tagW, cwid = measure(t.item.code, codeSize, 700);
		if (cwid > codeAvail) codeSize = codeSize * codeAvail / cwid;
		out += txt(t.item.code, x0, P.yc, codeSize, 700);
		if (t.id) out += txt(t.id, right, P.yc, P.tag, 400, 'end');
		var lines = labelName(t.item, P.name, avail, 2);
		if (!lines.length) lines = [''];
		out += txt(lines[0], x0, P.y1, P.name, 400);
		if (lines[1]) out += txt(lines[1], x0, P.y2, P.name, 400);
		return out;
	}

	/**
	 * Barcode garis Code128 di atas, kode (+ nama) di bawah.
	 * t: { item: {code, name}, mod (mm per garis tertipis), withName, id (opsional, untuk uji) }
	 * short: isi dimampatkan ke tinggi ch (garis dipendekkan, tulisan sedikit diperkecil).
	 */
	function contentC128(t, cw, ch, short) {
		var k = ch / 8, s = Math.min(ch / 6, 1.15);
		var r = bwipjs.raw({ bcid: 'code128', text: t.item.code })[0];
		var total = r.sbs.reduce(function (a, b) { return a + b; }, 0);
		// Sisakan ruang kosong 10 garis di kiri-kanan (syarat scanner); kode panjang: garis diperkecil.
		var mod = Math.min(t.mod, (cw - 0.4) / (total + 20));
		// Normal: garis 0,8-5,4 mm, tulisan di 7 mm (sisa ~0,7 mm atas-bawah untuk posisi cetak yang meleset).
		var size = short ? 1.35 * s : 1.5 * k, tagSize = short ? 1.1 * s : 1.2 * k;
		var base = short ? ch - 0.55 * s : ch - 1.0 * k;
		var top = short ? 0.4 * s : 0.8 * k;
		var bh = short
			? base - 0.75 * (t.withName ? size : 1.5 * s) - 0.3 * s - top // berhenti 0,3 mm di atas tulisan
			: 4.6 * k;
		var w = total * mod, x = (cw - w) / 2;
		var out = '';
		r.sbs.forEach(function (v, i) {
			if (i % 2 === 0) out += '<rect x="' + f(x) + '" y="' + f(top) + '" width="' + f(v * mod) + '" height="' + f(bh) + '" fill="#000"/>';
			x += v * mod;
		});
		// Tulisan di pojok bawah: beri jarak 0,9 mm dari tepi kiri/kanan (pojok label membulat).
		var right = cw - 0.9, tagW = t.id ? measure(t.id, tagSize, 400) + 0.5 : 0;
		if (t.id) out += txt(t.id, right, base, tagSize, 400, 'end');
		if (t.withName) {
			var left = 0.9, codeW = measure(t.item.code, size, 700);
			out += txt(t.item.code, left, base, size, 700);
			var nameX = left + codeW + 0.45, nameAvail = right - tagW - nameX;
			if (nameAvail > 1) out += txt(labelName(t.item, size, nameAvail, 1)[0] || '', nameX, base, size, 400);
		} else {
			out += txt(t.item.code, cw / 2, base, short ? 1.5 * s : 1.7 * k, 700, 'middle');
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
	 * useH (opsional): tinggi isi yang boleh dipakai dari atas label; lebih kecil dari tinggi label
	 * berarti isi dimampatkan ke atas (baris paling bawah yang terpotong printer).
	 */
	function labelSvg(spec, W, H, row, col, edge, useH) {
		var portrait = W < H, cw = portrait ? H : W, ch = portrait ? W : H, inner;
		var short = !!useH && useH < ch - 0.01 && spec !== 'KAL';
		if (short) ch = useH;
		try {
			if (spec === 'KAL') inner = contentCal(cw, ch, row, col);
			else if (spec.kind === 'c128') inner = contentC128(spec, cw, ch, short);
			else inner = content2D(spec, cw, ch, short);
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
