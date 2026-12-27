/*
 * Halaman Barang > Ubah Harga Massal (resources/views/admin/ubah-harga-massal.blade.php).
 * Rumus usulan harga jual sama dengan App\Services\UbahHargaMassal::usulan().
 */
(function (root) {
    'use strict';

    /* ---------------- rumus (juga dipakai tes node) ---------------- */

    function batasJual(aturan, beli) {
        if (!(aturan.nilai > 0)) return null;
        return aturan.jenis === 'rupiah' ? beli + aturan.nilai : beli * (1 + aturan.nilai / 100);
    }

    /* Harga beli baru x (1 + margin lama), dibatasi aturan, dibulatkan ke bawah; tidak pernah <= modal. */
    function usulan(aturan, beliBaru, beliLama, jualLama) {
        if (!(beliBaru > 0)) return 0;
        var batas = batasJual(aturan, beliBaru);
        var mentah = (beliLama > 0 && jualLama > 0) ? beliBaru * jualLama / beliLama : (batas === null ? beliBaru : batas);
        var usul = batas === null ? mentah : Math.min(mentah, batas);
        var bulat = Math.max(1, aturan.bulat || 1);
        var hasil = Math.floor((usul + 1e-6) / bulat) * bulat;
        if (hasil <= beliBaru + 1e-9) hasil = (Math.floor(beliBaru / bulat) + 1) * bulat;
        return hasil;
    }

    function hargaSatuan(dasar, isi) {
        return Math.round(dasar * isi * 100) / 100;
    }

    /*
     * Peringatan satu barang. satuan: [{isi, kelompok, beli (baru), jual (baru), nama}].
     * Hasil: daftar teks per indeks satuan.
     */
    function peringatan(satuan, aturanSemua, per) {
        var hasil = satuan.map(function () { return []; });
        satuan.forEach(function (s, i) {
            if (!(s.jual > 0)) { hasil[i].push({ jenis: 'bahaya', teks: 'Harga jual kosong' }); return; }
            if (s.jual < s.beli - 0.005) hasil[i].push({ jenis: 'bahaya', teks: 'Jual di bawah modal (rugi ' + rupiah(s.beli - s.jual) + ')' });
            else if (s.jual <= s.beli + 0.005) hasil[i].push({ jenis: 'bahaya', teks: 'Jual sama dengan modal' });
            var batas = batasJual(aturanSemua[s.kelompok] || { nilai: 0 }, s.beli);
            if (batas !== null && s.jual > batas + 0.005) hasil[i].push({ jenis: 'awas', teks: 'Lewat batas margin (maks ' + rupiah(batas) + ')' });
        });
        // Satuan besar tidak boleh lebih mahal per kg/pcs daripada satuan kecil.
        satuan.forEach(function (besar, i) {
            if (!(besar.jual > 0) || !(besar.isi > 0)) return;
            satuan.forEach(function (kecil) {
                if (kecil === besar || !(kecil.isi > 0) || kecil.isi >= besar.isi || !(kecil.jual > 0)) return;
                var pb = besar.jual / besar.isi, pk = kecil.jual / kecil.isi;
                if (pb > pk + 0.005 && !hasil[i].some(function (h) { return h.jenis === 'perkg'; })) {
                    hasil[i].push({ jenis: 'perkg', teks: 'Per ' + per + ' ' + rupiah(pb) + ', lebih mahal dari ' + kecil.nama + ' (' + rupiah(pk) + ' per ' + per + ')' });
                }
            });
        });
        return hasil;
    }

    /* ---------------- angka ---------------- */

    function rupiah(n) {
        var r = Math.round(n * 100) / 100;
        var s = Math.abs(r).toFixed(2).split('.');
        var bulat = s[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        var sen = s[1] === '00' ? '' : ',' + s[1].replace(/0$/, '');
        return (r < 0 ? '-' : '') + 'Rp' + bulat + sen;
    }

    function angka(n) {
        return rupiah(n).replace('Rp', '');
    }

    /* "15.000" / "15000" / "12,5" -> angka */
    function bacaAngka(v) {
        var s = String(v == null ? '' : v).replace(/[^0-9.,-]/g, '');
        if (s === '') return 0;
        s = s.replace(/\./g, '').replace(',', '.');
        var n = parseFloat(s);
        return isNaN(n) ? 0 : n;
    }

    function persen(jual, beli) {
        return beli > 0 ? (jual - beli) / beli * 100 : null;
    }

    var rumus = { usulan: usulan, batasJual: batasJual, hargaSatuan: hargaSatuan, peringatan: peringatan, rupiah: rupiah, bacaAngka: bacaAngka };
    if (typeof module !== 'undefined' && module.exports) { module.exports = rumus; return; }
    root.UbahHargaMassal = rumus;

    /* ---------------- halaman ---------------- */

    var cfg = root.UHM_CONFIG;
    if (!cfg) return;
    var barang = []; // {data, acuan, dasar, jual: {guId: angka}, manual: {guId: bool}}
    var el = function (id) { return document.getElementById(id); };
    var esc = function (s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };

    function aturanUntuk(s) { return cfg.aturan[s.kelompok] || cfg.aturan.lain; }

    function tambah(data) {
        if (barang.some(function (b) { return b.data.id === data.id; })) return false;
        // Harga dasar awal = harga lama satuan dasar (seperti HargaBeliDasar::dariBarang), jadi barang yang belum diketik tidak berubah.
        var acuan = data.satuan.filter(function (s) { return s.id === data.acuan; })[0] || data.satuan[0];
        var dasar = data.satuan.filter(function (s) { return s.dasar && s.isi > 0; })[0] || acuan;
        var b = { data: data, acuan: acuan.id, dasar: dasar.isi > 0 ? dasar.beli / dasar.isi : 0, jual: {}, manual: {}, paksa: false };
        barang.push(b);
        hitungUsulan(b);
        return true;
    }

    function beliBaru(b, s) { return hargaSatuan(b.dasar, s.isi); }

    /* Harga jual baru = usulan kalau harga belinya berubah (atau "Pakai semua usulan"); harga beli tetap = harga jual lama. */
    function hitungUsulan(b) {
        b.data.satuan.forEach(function (s) {
            if (b.manual[s.id]) return;
            var bb = beliBaru(b, s);
            b.jual[s.id] = (b.paksa || Math.abs(bb - s.beli) >= 0.005) ? usulan(aturanUntuk(s), bb, s.beli, s.jual) : s.jual;
        });
    }

    function muatBarang(ids) {
        if (!ids.length) return Promise.resolve(0);
        return fetch(cfg.urlBarang + '?ids=' + ids.join(','), { headers: { Accept: 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (list) {
                var n = 0;
                list.forEach(function (d) { if (tambah(d)) n++; });
                gambar();
                return n;
            });
    }

    function gambar() {
        var tb = el('uhm-isi');
        if (!barang.length) {
            tb.innerHTML = '<tr><td colspan="8" class="kosong">Belum ada barang. Cari lalu klik barangnya, atau "Tambah semua hasil".</td></tr>';
            ringkas();
            return;
        }
        var html = '';
        barang.forEach(function (b, bi) {
            var d = b.data;
            var warn = peringatan(d.satuan.map(function (s) {
                return { isi: s.isi, kelompok: s.kelompok, beli: beliBaru(b, s), jual: b.jual[s.id] || 0, nama: s.nama };
            }), cfg.aturan, d.per);
            var dasarLama = 0;
            d.satuan.forEach(function (s) { if (s.dasar && s.isi > 0) dasarLama = s.beli / s.isi; });
            if (!dasarLama && d.satuan.length) dasarLama = d.satuan[0].beli / d.satuan[0].isi;
            var berubah = persen(b.dasar, dasarLama);
            html += '<tr class="kepala" data-b="' + bi + '"><td colspan="8">'
                + '<button type="button" class="btn btn-xs btn-default pull-right uhm-hapus" title="Hapus dari daftar">&times;</button>'
                + '<b>' + esc(d.nama) + '</b> <small class="abu">' + esc(d.kode || '') + '</small>'
                + ' &middot; <span class="abu">stok ' + angka(d.stok) + ' ' + esc(d.per) + '</span>'
                + ' &middot; harga beli per ' + esc(d.per) + ': ' + rupiah(dasarLama) + ' &rarr; <b>' + rupiah(b.dasar) + '</b>'
                + (berubah !== null && Math.abs(berubah) >= 0.005 ? ' <span class="' + (Math.abs(berubah) > cfg.batasPersen && cfg.batasPersen > 0 ? 'label label-danger' : 'abu') + '">' + (berubah > 0 ? '+' : '') + berubah.toFixed(1).replace('.', ',') + '%</span>' : '')
                + '</td></tr>';
            d.satuan.forEach(function (s, si) {
                var bb = beliBaru(b, s), jb = b.jual[s.id] || 0;
                var ml = persen(s.jual, s.beli), mb = persen(jb, bb);
                var us = usulan(aturanUntuk(s), bb, s.beli, s.jual);
                var lain = (s.toko_lain || []).map(function (t) { return esc(t.nama) + ': ' + angka(t.beli) + ' / ' + angka(t.jual); }).join('; ');
                html += '<tr data-b="' + bi + '" data-s="' + si + '">'
                    + '<td>' + esc(s.nama) + (s.dasar ? ' <span title="satuan dasar">&#9733;</span>' : '') + (lain ? '<div class="lain" title="Harga toko lain (beli / jual)">' + lain + '</div>' : '') + '</td>'
                    + '<td class="n">' + angka(s.beli) + '</td>'
                    + '<td class="n"><input type="text" inputmode="decimal" class="uhm-beli' + (b.acuan === s.id ? ' acuan' : '') + '" value="' + angka(bb) + '"></td>'
                    + '<td class="n">' + angka(s.jual) + (ml !== null ? '<div class="abu">' + ml.toFixed(1).replace('.', ',') + '%</div>' : '') + '</td>'
                    + '<td class="n"><a href="#" class="uhm-pakai" title="Pakai usulan">' + angka(us) + '</a></td>'
                    + '<td class="n"><input type="text" inputmode="decimal" class="uhm-jual' + (b.manual[s.id] ? ' manual' : '') + '" value="' + angka(jb) + '"></td>'
                    + '<td class="n">' + (mb !== null ? mb.toFixed(1).replace('.', ',') + '%' : '') + '</td>'
                    + '<td class="peringatan">' + warn[si].map(function (w) { return '<span class="w-' + w.jenis + '">' + esc(w.teks) + '</span>'; }).join('') + '</td>'
                    + '</tr>';
            });
        });
        tb.innerHTML = html;
        ringkas();
    }

    function semuaPeringatan() {
        var list = [];
        barang.forEach(function (b) {
            var d = b.data;
            var warn = peringatan(d.satuan.map(function (s) {
                return { isi: s.isi, kelompok: s.kelompok, beli: beliBaru(b, s), jual: b.jual[s.id] || 0, nama: s.nama };
            }), cfg.aturan, d.per);
            warn.forEach(function (ws, i) {
                ws.forEach(function (w) { list.push({ jenis: w.jenis, teks: d.nama + ' (' + d.satuan[i].nama + '): ' + w.teks }); });
            });
        });
        return list;
    }

    function ringkas() {
        var w = semuaPeringatan();
        el('uhm-jumlah').textContent = barang.length ? barang.length + ' barang' : '';
        el('uhm-ringkas').innerHTML = w.length ? '<i class="fa fa-warning"></i> ' + w.length + ' peringatan, lihat kolom Peringatan.' : '';
        el('uhm-simpan').disabled = !barang.length;
    }

    /* ---------------- input tabel ---------------- */

    function barisDari(t) {
        var tr = t.closest('tr');
        if (!tr) return null;
        var b = barang[+tr.getAttribute('data-b')];
        var s = tr.hasAttribute('data-s') ? b.data.satuan[+tr.getAttribute('data-s')] : null;
        return { tr: tr, b: b, s: s };
    }

    function perbaruiBaris(b) {
        // Gambar ulang tanpa kehilangan fokus/kursor pada input yang sedang diketik.
        var aktif = document.activeElement, info = null;
        if (aktif && aktif.tagName === 'INPUT' && aktif.closest('#uhm-isi')) {
            var tr = aktif.closest('tr');
            info = { b: tr.getAttribute('data-b'), s: tr.getAttribute('data-s'), kelas: aktif.classList.contains('uhm-beli') ? 'uhm-beli' : 'uhm-jual', nilai: aktif.value, pos: aktif.selectionStart };
        }
        gambar();
        if (info) {
            var inp = document.querySelector('#uhm-isi tr[data-b="' + info.b + '"][data-s="' + info.s + '"] .' + info.kelas);
            if (inp) { inp.value = info.nilai; inp.focus(); try { inp.setSelectionRange(info.pos, info.pos); } catch (e) {} }
        }
    }

    el('uhm-isi').addEventListener('input', function (e) {
        var r = barisDari(e.target);
        if (!r || !r.s) return;
        if (e.target.classList.contains('uhm-beli')) {
            var v = bacaAngka(e.target.value);
            r.b.acuan = r.s.id;
            r.b.dasar = r.s.isi > 0 ? v / r.s.isi : 0;
            hitungUsulan(r.b);
        } else if (e.target.classList.contains('uhm-jual')) {
            r.b.jual[r.s.id] = bacaAngka(e.target.value);
            r.b.manual[r.s.id] = true;
        }
        perbaruiBaris(r.b);
    });

    el('uhm-isi').addEventListener('focusout', function (e) {
        if (e.target.tagName !== 'INPUT') return;
        var r = barisDari(e.target);
        if (!r || !r.s) return;
        e.target.value = angka(e.target.classList.contains('uhm-beli') ? beliBaru(r.b, r.s) : (r.b.jual[r.s.id] || 0));
    });

    el('uhm-isi').addEventListener('click', function (e) {
        var r = barisDari(e.target);
        if (!r) return;
        if (e.target.closest('.uhm-hapus')) {
            barang.splice(barang.indexOf(r.b), 1);
            gambar();
        } else if (e.target.closest('.uhm-pakai') && r.s) {
            e.preventDefault();
            r.b.manual[r.s.id] = false;
            r.b.jual[r.s.id] = usulan(aturanUntuk(r.s), beliBaru(r.b, r.s), r.s.beli, r.s.jual);
            gambar();
        }
    });

    el('uhm-semua-usulan').addEventListener('click', function () {
        barang.forEach(function (b) { b.manual = {}; b.paksa = true; hitungUsulan(b); });
        gambar();
    });

    /* ---------------- cari ---------------- */

    var hasilCari = [], timer = null;
    el('uhm-cari').addEventListener('input', function () {
        clearTimeout(timer);
        var q = this.value.trim();
        if (q.length < 2) { el('uhm-hasil').innerHTML = ''; el('uhm-hasil').style.display = 'none'; return; }
        timer = setTimeout(function () {
            fetch(cfg.urlCari + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (list) {
                    hasilCari = list;
                    var box = el('uhm-hasil');
                    if (!list.length) { box.innerHTML = '<div class="abu">Tidak ditemukan</div>'; box.style.display = 'block'; return; }
                    box.innerHTML = '<div class="semua" data-semua="1"><i class="fa fa-plus"></i> Tambah semua hasil (' + list.length + ')</div>'
                        + list.map(function (g, i) {
                            var ada = barang.some(function (b) { return b.data.id === g.id; });
                            return '<div data-i="' + i + '"' + (ada ? ' class="ada"' : '') + '>' + esc(g.nama) + ' <small class="abu">' + esc(g.kode || '') + '</small>' + (ada ? ' <small>(sudah di daftar)</small>' : '') + '</div>';
                        }).join('');
                    box.style.display = 'block';
                });
        }, 250);
    });

    el('uhm-hasil').addEventListener('click', function (e) {
        var d = e.target.closest('div[data-i], div[data-semua]');
        if (!d) return;
        var ids = d.hasAttribute('data-semua') ? hasilCari.map(function (g) { return g.id; }) : [hasilCari[+d.getAttribute('data-i')].id];
        ids = ids.filter(function (id) { return !barang.some(function (b) { return b.data.id === id; }); });
        muatBarang(ids).then(function () {
            el('uhm-hasil').style.display = 'none';
            el('uhm-cari').value = '';
            el('uhm-cari').focus();
        });
    });

    document.addEventListener('click', function (e) {
        if (!e.target.closest('.uhm-cari-wrap')) el('uhm-hasil').style.display = 'none';
    });

    /* ---------------- simpan ---------------- */

    function kirim(konfirmasi) {
        var fd = new FormData(el('uhm-form'));
        fd.set('rows_json', JSON.stringify(barang.map(function (b) {
            var acuan = b.data.satuan.filter(function (s) { return s.id === b.acuan; })[0];
            var jual = {};
            b.data.satuan.forEach(function (s) { jual[s.id] = b.jual[s.id] || 0; });
            return { good_id: b.data.id, acuan: b.acuan, beli: hargaSatuan(b.dasar, acuan.isi), jual: jual };
        })));
        fd.set('konfirmasi_harga', konfirmasi ? '1' : '0');
        el('uhm-simpan').disabled = true;
        el('uhm-galat').style.display = 'none';
        return fetch(el('uhm-form').action, { method: 'POST', body: fd, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json().then(function (j) { return { status: r.status, j: j }; }); })
            .then(function (res) {
                if (res.status === 200 && res.j.ok) { window.location = res.j.redirect; return; }
                el('uhm-simpan').disabled = false;
                var errors = (res.j && res.j.errors) || { umum: [res.j && res.j.message || 'Gagal menyimpan.'] };
                if (errors.konfirmasi_harga && Object.keys(errors).length === 1) {
                    if (confirm(errors.konfirmasi_harga.join('\n'))) kirim(true);
                    return;
                }
                var pesan = [];
                Object.keys(errors).forEach(function (k) { pesan = pesan.concat(errors[k]); });
                el('uhm-galat').innerHTML = pesan.map(esc).join('<br>');
                el('uhm-galat').style.display = 'block';
                el('uhm-galat').scrollIntoView({ block: 'center' });
            })
            .catch(function () {
                el('uhm-simpan').disabled = false;
                el('uhm-galat').textContent = 'Gagal menghubungi server. Coba lagi.';
                el('uhm-galat').style.display = 'block';
            });
    }

    el('uhm-form').addEventListener('submit', function (e) {
        e.preventDefault();
        if (!barang.length) return;
        if (!el('uhm-alasan').value.trim()) { el('uhm-alasan').focus(); alert('Isi alasan atau nomor nota dulu.'); return; }
        var w = semuaPeringatan();
        if (w.length) {
            var teks = w.slice(0, 15).map(function (x) { return '- ' + x.teks; }).join('\n') + (w.length > 15 ? '\n... dan ' + (w.length - 15) + ' lagi' : '');
            if (!confirm('Ada ' + w.length + ' peringatan:\n' + teks + '\n\nTetap simpan?')) return;
        }
        kirim(false);
    });

    gambar();
})(typeof window !== 'undefined' ? window : this);
