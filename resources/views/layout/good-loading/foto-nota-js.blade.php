/* ═══════ ISI DARI FOTO NOTA (window.ntnNota) ════════════════════════════
   1. foto dipilih → diperkecil di browser (±3 MP, JPEG) → POST api/loading-read-nota
      (AI membaca isi nota; foto tidak disimpan)
   2. nama-nama di nota dicocokkan lewat GET api/loading-match (alias distributor dulu)
   3. user mengecek barang, satuan & isi per satuan nota → ntnLoading.fill().
   Konversi "per satuan nota = isi satuan form" (1 BOX = 10 pcs, atau 12 PCS = 1 renteng):
   jumlah di form = jumlah nota × isi ÷ per; harga beli per satuan form = subtotal nota ÷ jumlah form.
   Kalau harga per satuan nota jauh dari harga beli lama, ditawarkan konversi (tebakIsi) — tidak otomatis.
   Angka nota (jumlah, harga, diskon, subtotal, total) bisa dibetulkan user sebelum diisi;
   cek hitungan (sama dengan BacaNota::cekHitungan) dihitung ulang di sini setiap ada perubahan.
   Tidak menyimpan: Simpan tetap diklik user (alias tersimpan saat itu).
   ═══════════════════════════════════════════════════════════════════════ */
window.ntnNota = (function(){
    var URL_READ  = "{!! url('admin/api/loading-read-nota') !!}";
    var URL_MATCH = "{!! url('admin/api/loading-match') !!}";
    var MAKS_FOTO = {{ \App\Services\BacaNota::MAKS_FOTO }};
    var MAKS_PIKSEL = 3200000;
    var URL_BARU  = "{!! url('admin/good/store') !!}";
    var SEL_SATUAN = '#ng-units .ng-unit:first';           /* daftar satuan di form Tambah Barang Baru */
    var BISA_BARU = _sup && $('#modal-good').length > 0;   /* sama dengan tombol "Tambah Barang Baru" */
    var BATAS_MS  = {{ (\App\Services\BacaNota::batasDetik() + 20) * 1000 }};

    var st = { foto: [], nota: null, cek: null, rows: [], matchSeq: 0 };
    var unitCache = {};
    var $m = $('#modal-foto-nota');

    function step(nama){
        $m.find('.fn-step').removeClass('on');
        $('#fn-step-' + nama).addClass('on');
        $('#fn-baca').toggle(nama === 'pilih');
        $('#fn-isi').toggle(nama === 'cek');
        $('#fn-kembali').toggle(nama === 'cek');
        $('#fn-ai-info').toggle(nama === 'cek');
    }

    /* isi pilihan distributor dari daftar di form (sekali), pakai select2 kalau ada */
    function siapkanDistributor($sel){
        if ($sel.data('siap')) return;
        $('#all_distributor option').each(function(){
            $sel.append($('<option>').val(this.value).text(this.value === 'null' ? '— pilih distributor —' : $(this).text()));
        });
        if ($.fn.select2) $sel.select2({ dropdownParent: $m, width: '100%' });
        $sel.data('siap', true);
    }
    function setDistributor($sel, val){
        $sel.val(val);
        if ($sel.data('select2')) $sel.trigger('change.select2');   /* tampilan saja, tanpa memicu cocokkan */
    }
    function distAwal(){
        var v = $('#fn-dist-awal').val();
        return v && v !== 'null' ? v : null;
    }

    function buka(){
        siapkanDistributor($('#fn-dist-awal'));
        siapkanDistributor($('#fn-distributor'));
        if (!st.nota) {
            step('pilih');
            var f = $('#all_distributor').val();
            setDistributor($('#fn-dist-awal'), f && f !== 'null' ? f : 'null');   /* ikut form kalau sudah dipilih di sana */
        }
        $m.modal('show');
    }

    /* ── 1. foto ─────────────────────────────────────────────────────── */
    function kecilkan(file){
        var d = $.Deferred();
        var url = URL.createObjectURL(file);
        var img = new Image();
        img.onload = function(){
            var w = img.naturalWidth, h = img.naturalHeight;
            var s = Math.min(1, Math.sqrt(MAKS_PIKSEL / (w * h)));
            var c = document.createElement('canvas');
            c.width = Math.round(w * s); c.height = Math.round(h * s);
            var ctx = c.getContext('2d');
            ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
            ctx.drawImage(img, 0, 0, c.width, c.height);
            URL.revokeObjectURL(url);
            c.toBlob(function(b){ b ? d.resolve(b) : d.reject('Foto gagal diproses'); }, 'image/jpeg', 0.85);
        };
        img.onerror = function(){ URL.revokeObjectURL(url); d.reject('Foto "' + file.name + '" tidak bisa dibuka (format HEIC? ubah ke JPG dulu)'); };
        img.src = url;
        return d.promise();
    }

    function tambahFoto(files){
        $('#fn-pilih-err').hide();
        $.each(files, function(_, f){
            if (st.foto.length >= MAKS_FOTO) { errPilih('Maksimal ' + MAKS_FOTO + ' foto per nota.'); return false; }
            var item = { blob: null, url: null };
            st.foto.push(item);
            kecilkan(f).done(function(b){
                item.blob = b; item.url = URL.createObjectURL(b);
                gambarThumbs();
            }).fail(function(msg){
                st.foto.splice(st.foto.indexOf(item), 1);
                errPilih(msg);
                gambarThumbs();
            });
        });
        gambarThumbs();
    }

    function gambarThumbs(){
        var $t = $('#fn-thumbs').empty();
        $.each(st.foto, function(i, f){
            var $d = $('<div class="fn-thumb">');
            if (f.url) $d.append($('<img>').attr('src', f.url)).append($('<span class="sz">').text(Math.round(f.blob.size / 1024) + ' KB'));
            else $d.append('<div class="fn-wait" style="padding:50px 0"><i class="fa fa-spinner fa-spin" style="font-size:18px"></i></div>');
            $d.append($('<button type="button" class="x" title="Hapus">&times;</button>').on('click', function(){
                if (f.url) URL.revokeObjectURL(f.url);
                st.foto.splice(i, 1); gambarThumbs();
            }));
            $t.append($d);
        });
        var siap = st.foto.length > 0 && st.foto.every(function(f){ return !!f.blob; });
        $('#fn-baca').prop('disabled', !siap);
    }

    function errPilih(msg){ $('#fn-pilih-err').text(msg).show(); }

    function baca(){
        var fd = new FormData();
        $.each(st.foto, function(i, f){ fd.append('foto[]', f.blob, 'nota-' + (i + 1) + '.jpg'); });
        step('baca');
        var detik = 0, t = setInterval(function(){
            detik++;
            $('#fn-baca-teks').text('AI sedang membaca nota... ' + detik + ' detik' + (detik > 30 ? ' (server AI sedang lambat/ramai, dicoba ulang otomatis)' : ''));
        }, 1000);
        $.ajax({
            url: URL_READ, method: 'POST', data: fd, processData: false, contentType: false, timeout: BATAS_MS,
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') }
        }).done(function(res){
            st.nota = res.nota; st.cek = res.cek;
            tampilkan(res);
        }).fail(function(xhr, status){
            var msg = status === 'timeout' ? 'Terlalu lama menunggu AI. Coba lagi.'
                : (xhr.responseJSON && xhr.responseJSON.message) || ('Gagal membaca nota (' + xhr.status + ').');
            if (xhr.responseJSON && xhr.responseJSON.errors) msg = $.map(xhr.responseJSON.errors, function(v){ return v.join(' '); }).join(' ');
            step('pilih'); errPilih(msg);
        }).always(function(){ clearInterval(t); $('#fn-baca-teks').text('AI sedang membaca nota... biasanya 10–40 detik.'); });
    }

    /* ── 2. hasil ────────────────────────────────────────────────────── */
    function tampilkan(res){
        var n = res.nota;
        /* pilihan user didahulukan; tebakan dari nama di nota hanya kalau user tidak memilih */
        var dipilih = distAwal();
        var pilih = dipilih || (res.distributor ? String(res.distributor.id) : 'null');
        setDistributor($('#fn-distributor'), pilih);
        var info = n.distributor ? 'Di nota: <b>' + esc(n.distributor) + '</b>' : 'Nama distributor tidak terbaca di nota.';
        if (dipilih) info += ' <span class="fn-dinota">· dipakai pilihan Anda</span>';
        else if (res.distributor) info += ' <span class="fn-warn">— ditebak dari nama di nota, pastikan benar</span>';
        else if (n.distributor) info += ' <span class="fn-warn">— tidak ketemu di daftar, pilih manual</span>';
        $('#fn-dist-nota').html(info);
        $('#fn-tanggal').val(n.tanggal || '');
        $('#fn-no').val(n.no_nota || '');
        $('#fn-catatan').toggle(!!n.catatan).html(n.catatan ? '<i class="fa fa-info-circle"></i> Catatan AI: ' + esc(n.catatan) : '');
        $('.fn-harga').toggle(_sup);
        $('#fn-total-nota').val(numFmt(n.total_nota || 0)).removeClass('ubah');
        $('#fn-diskon-nota').val(numFmt(n.diskon_nota || 0)).removeClass('ubah');
        $('#fn-ppn-nota').val(numFmt(n.ppn || 0)).removeClass('ubah');

        var ai = res.ai || {};
        $('#fn-ai-info').text((ai.model || '') + (ai.duration_ms ? ' · ' + (ai.duration_ms / 1000).toFixed(1) + ' dtk' : '') + (ai.total_tokens ? ' · ' + numFmt(ai.total_tokens) + ' token' : ''));

        st.rows = $.map(n.items, function(it, i){
            return { i: i, it: it, ikut: true, status: null, good_id: null, good_name: null, candidates: [], alias: null,
                     unit_id: null, isi: 1, per: 1, units: null, cari: false, ubah: {} };
        });
        cekNomor();
        cekUlang();
        step('cek');
        if (!n.items.length) {
            $('#fn-rows').html('<tr><td colspan="6" class="text-center" style="padding:20px;color:#b91c1c">Tidak ada baris barang yang terbaca. Coba foto ulang lebih jelas.</td></tr>');
            ringkasan();
            return;
        }
        cocokkan();
    }

    function cocokkan(){
        var dist = $('#fn-distributor').val();
        var seq = ++st.matchSeq;
        $.each(st.rows, function(_, r){ r.status = null; r.good_id = null; r.candidates = []; r.alias = null; r.units = null; r.unit_id = null; r.isi = 1; r.per = 1; });
        if (!dist || dist === 'null') { gambarBaris('Pilih distributor dulu untuk mencocokkan barang.'); return; }
        gambarBaris('<i class="fa fa-spinner fa-spin"></i> Mencocokkan barang...');
        $.ajax({ url: URL_MATCH, data: {
            distributor_id: dist,
            names: $.map(st.rows, function(r){ return r.it.nama; }),
            codes: $.map(st.rows, function(r){ return r.it.kode || ''; })
        }}).done(function(res){
            if (seq !== st.matchSeq) return;
            $.each(res.results || [], function(k, h){
                var r = st.rows[k]; if (!r) return;
                r.status = h.status;
                if (h.status === 'alias' && h.good) {
                    r.alias = h; r.good_id = h.good_id; r.good_name = h.good.name;
                    r.candidates = [{ good_id: h.good_id, name: h.good.name }];
                } else if (h.candidates && h.candidates.length) {
                    r.candidates = $.map(h.candidates, function(c){
                        var info = $.grep([c.kode_cocok ? '✓ kode nota ada di barcode' : '', c.last_distributor ? 'terakhir dari ' + c.last_distributor : ''], Boolean).join(' · ');
                        return { good_id: c.good_id, name: c.name, info: info };
                    });
                    r.good_id = r.candidates[0].good_id; r.good_name = r.candidates[0].name;
                } else {
                    r.status = 'tidak_ditemukan';
                }
            });
            gambarBaris();
            $.each(st.rows, function(_, r){ if (r.good_id) muatSatuan(r); });
        }).fail(function(xhr){
            if (seq !== st.matchSeq) return;
            gambarBaris('<span class="fn-err">Gagal mencocokkan (' + xhr.status + '). Ganti distributor untuk mencoba lagi.</span>');
        });
    }

    function muatSatuan(r){
        var gid = String(r.good_id);
        function pakai(units){
            if (String(r.good_id) !== gid) return;
            r.units = units || [];
            pilihSatuan(r);
            gambarSatu(r);
            ringkasan();
        }
        if (unitCache[gid]) { pakai(unitCache[gid]); return; }
        $.ajax({ url: URL_BYID + encodeURIComponent(gid) }).done(function(res){
            unitCache[gid] = res && res.units ? res.units : [];
            pakai(unitCache[gid]);
        }).fail(function(){ pakai([]); });
    }

    /* satuan awal: dari alias; kalau tidak, satuan yang namanya sama dengan satuan di nota; kalau tidak, satuan dasar */
    function pilihSatuan(r){
        if (!r.units.length) { r.unit_id = null; return; }
        if (r.alias && String(r.alias.good_id) === String(r.good_id)) {
            var ada = $.grep(r.units, function(u){ return String(u.unit_id) === String(r.alias.unit_id); })[0];
            r.unit_id = ada ? ada.unit_id : dasar(r.units).unit_id;
            r.isi = r.alias.unit_qty > 0 ? r.alias.unit_qty : 1;
            r.per = r.alias.nota_qty > 0 ? r.alias.nota_qty : 1;
            return;
        }
        var sat = (r.it.satuan || '').toUpperCase().replace(/[^A-Z]/g, '');
        var sama = sat ? $.grep(r.units, function(u){
            var nm = String(u.unit || '').toUpperCase().replace(/[^A-Z]/g, '');
            return nm && (nm === sat || nm.indexOf(sat) === 0 || sat.indexOf(nm) === 0);
        })[0] : null;
        r.unit_id = (sama || dasar(r.units)).unit_id;
        r.isi = 1; r.per = 1;
    }
    function dasar(units){
        var d = $.grep(units, function(u){ return numParse(u.unit_qty) === numParse(u.good_base_qty); })[0];
        return d || units[0];
    }
    function satuanDipilih(r){
        return r.units ? $.grep(r.units, function(u){ return String(u.unit_id) === String(r.unit_id); })[0] : null;
    }

    function subtotal(it){
        if (it.subtotal === null || it.subtotal === undefined) return null;
        return it.subtotal || Math.max(0, it.qty * it.harga_satuan - it.diskon);
    }
    function hitung(r){
        var qty = numRound(r.it.qty * (r.isi > 0 ? r.isi : 1) / (r.per > 0 ? r.per : 1));
        var sub = subtotal(r.it);
        return { qty: qty, buy: (sub && qty > 0) ? Math.round(sub / qty * 100) / 100 : null };
    }

    /* ── cek hitungan (port BacaNota::cekHitungan) ───────────────────── */
    var TOLERANSI = 2;
    function bulat2(n){ return Math.round(n * 100) / 100; }
    function selisih(a, b){ return Math.abs(a - b) > Math.max(TOLERANSI, Math.abs(b) * 0.001); }
    function hitungNota(it){ return bulat2((it.qty || 0) * (it.harga_satuan || 0) - (it.diskon || 0)); }
    function cekUlang(){
        if (!_sup || !st.nota) { st.cek = null; return; }
        var n = st.nota, baris = {}, rasio = [], jumlah = 0, berharga = 0;
        $.each(st.rows, function(_, r){
            var it = r.it, h = hitungNota(it);
            jumlah += it.subtotal || h;
            if (it.subtotal > 0 && it.harga_satuan > 0) berharga++;
            if (it.subtotal && selisih(h, it.subtotal)) {
                baris[r.i] = h;
                rasio.push(h > 0 ? it.subtotal / h : 0);
            }
        });
        /* semua selisih karena pajak yang sama di tiap baris (kolom "Rp + PPN"): bukan salah baca */
        var ppnBaris = null;
        if (rasio.length && rasio.length === berharga) {
            var min = Math.min.apply(null, rasio), max = Math.max.apply(null, rasio);
            if (min > 1.005 && max < 1.2 && max - min < 0.006) {
                var rata = rasio.reduce(function(a, b){ return a + b; }, 0) / rasio.length;
                ppnBaris = Math.round((rata - 1) * 1000) / 10;
                baris = {};
            }
        }
        var harusnya = bulat2(jumlah - (n.diskon_nota || 0) + (n.ppn || 0));
        st.cek = {
            baris: baris, jumlah_baris: bulat2(jumlah), hitung_total: harusnya, ppn_baris: ppnBaris,
            total_cocok: !(n.total_nota > 0) || Math.abs(harusnya - n.total_nota) <= Math.max(TOLERANSI * Math.max(1, st.rows.length), n.total_nota * 0.001)
        };
    }
    function cekHtml(r){
        if (!st.cek) return '';
        var h = st.cek.baris[r.i], it = r.it;
        if (h !== undefined) {
            return '<div class="fn-warn"><i class="fa fa-exclamation-triangle"></i> jumlah × harga − diskon = ' + numFmt(h)
                + ', subtotal ' + numFmt(it.subtotal) + '. Cocokkan dengan nota'
                + (h >= 0 ? ' atau <a href="#" class="fn-pakai" data-v="' + h + '">pakai ' + numFmt(h) + '</a>' : '') + '.</div>';
        }
        if (!it.harga_satuan && !it.subtotal) return '<div class="fn-warn">harga 0 (bonus?)</div>';
        return '';
    }

    /* ── barang baru dari baris nota ─────────────────────────────────── */
    /* pilihan dari form Tambah Barang Baru, tanpa "Seluruh ..." (value 'all', bukan data sungguhan) */
    function opsiDari(sel){
        return $(sel + ' option').filter(function(){ return this.value !== 'all'; })
            .map(function(){ return $('<option>').val(this.value).text($(this).text())[0]; }).get();
    }
    /* satuan sistem untuk satuan di nota. Satuan di sistem berupa isi ("pcs (PCS)",
       "24 pcs (PCS24)", "Lusin (DOZ)"): yang dicocokkan nama/kode persis; selain itu pcs. */
    function tebakUnit(satuan){
        var sat = String(satuan || '').toUpperCase().replace(/[^A-Z]/g, ''), cocok = null, pcs = null;
        var sinonim = { LSN: 'LUSIN', DZ: 'LUSIN', DOZ: 'LUSIN', PC: 'PCS', BIJI: 'PCS', BH: 'PCS', BUAH: 'PCS' };
        sat = sinonim[sat] || sat;
        $(SEL_SATUAN + ' option').each(function(){
            var m = /^\s*(.*?)\s*\(([^)]*)\)\s*$/.exec($(this).text()), nama, kode;
            if (!m) return;
            nama = m[1].toUpperCase(); kode = m[2].toUpperCase();
            if (sat && !cocok && (nama === sat || kode === sat)) cocok = this.value;
            if (!pcs && kode === 'PCS') pcs = this.value;
        });
        return cocok || pcs || '';
    }
    function formBaru(r){
        var it = r.it, f = r.formBaru || (r.formBaru = {
            name: it.nama, code: '', category_id: '', type_id: '',
            unit_id: tebakUnit(it.satuan), buy: it.qty > 0 && subtotal(it) ? Math.round(subtotal(it) / it.qty * 100) / 100 : '', sell: ''
        });
        function baris(label, $el){ return $('<div style="display:flex;gap:6px;align-items:center;margin-top:4px">').append($('<span class="fn-dinota" style="width:72px;flex:none">').text(label), $el.css('flex', '1')); }
        var $box = $('<div class="fn-baru" style="margin-top:6px;padding:8px;border:1px dashed #a5b4fc;border-radius:6px;background:#eef2ff">').data('r', r);
        $box.append(baris('Nama', $('<input type="text" class="form-control" data-f="name">').val(f.name)));
        $box.append(baris('Kategori', $('<select class="form-control" data-f="category_id">').append(opsiDari('#category_id')).val(f.category_id)));
        $box.append(baris('Jenis', $('<select class="form-control" data-f="type_id">').append(opsiDari('#type_id')).val(f.type_id)));
        $box.append(baris('Satuan', $('<select class="form-control" data-f="unit_id">').append(opsiDari(SEL_SATUAN)).val(f.unit_id)));
        $box.append(baris('Barcode', $('<input type="text" class="form-control" data-f="code" placeholder="kosong = otomatis">').val(f.code)));
        $box.append(baris('Harga beli', $('<input type="text" class="form-control" data-f="buy" inputmode="decimal">').val(f.buy === '' ? '' : numFmt(f.buy))));
        $box.append(baris('Harga jual', $('<input type="text" class="form-control" data-f="sell" inputmode="decimal" placeholder="wajib">').val(f.sell === '' ? '' : numFmt(f.sell))));
        $box.append($('<div class="fn-dinota" style="margin-top:4px">').text('Harga beli per 1 ' + (it.satuan || 'satuan nota') + ' dari nota (sesudah diskon/pajak). Barang langsung tersimpan di master barang saat dibuat.'));
        $box.append($('<button type="button" class="btn btn-sm btn-primary fn-buat" style="margin-top:6px">').html('<i class="fa fa-plus"></i> Buat barang baru'));
        return $box;
    }
    function buatBarang(r, $box){
        var f = r.formBaru;
        $box.find('[data-f]').each(function(){ f[$(this).data('f')] = $.trim($(this).val()); });
        var unitTeks = $.trim($box.find('[data-f=unit_id] option:selected').text());
        var buy = numParse(f.buy), sell = numParse(f.sell);
        if (!f.name) { alert('Isi nama barang.'); return; }
        if (!/^\d+$/.test(String(f.category_id || ''))) { alert('Pilih kategori.'); return; }
        if (!/^\d+$/.test(String(f.type_id || ''))) f.type_id = '';
        if (!f.unit_id) { alert('Pilih satuan.'); return; }
        if (!(buy > 0)) { alert('Isi harga beli.'); return; }
        if (!(sell > 0)) { alert('Isi harga jual.'); return; }
        if (!confirmPrices([{ label: f.name, buy: buy, sell: sell, buyEl: $box.find('[data-f=buy]')[0], sellEl: $box.find('[data-f=sell]')[0] }])) return;
        if (!confirm('Buat barang baru di master barang?\n\n'
            + 'Nama     : ' + f.name + '\n'
            + 'Kategori : ' + $.trim($box.find('[data-f=category_id] option:selected').text()) + '\n'
            + 'Satuan   : ' + unitTeks + '\n'
            + 'Barcode  : ' + (f.code || '(otomatis)') + '\n'
            + 'Harga beli ' + numFmt(buy) + ' · harga jual ' + numFmt(sell) + '\n\n'
            + 'Barang langsung tersimpan walaupun loading ini nanti tidak jadi disimpan.')) return;

        var $btn = $box.find('.fn-buat').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Membuat...');
        $.ajax({ url: URL_BARU, type: 'POST', headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: { role: 'admin', category_id: f.category_id, type_id: f.type_id, code: f.code, name: f.name,
                    brand_id: $('#brand_id').val(), unit_id: f.unit_id, price: numPlain(buy), selling_price: numPlain(sell) }
        }).done(function(res){
            var g = res && res.good;
            if (!g || !g.id) { alert('Barang tidak bisa dibuat (jawaban server kosong).'); $btn.prop('disabled', false).html('<i class="fa fa-plus"></i> Buat barang baru'); return; }
            var sudahAda = g.unit_id === undefined;   /* server memakai barang lama yang namanya sama persis */
            r.candidates.unshift({ good_id: g.id, name: g.name || f.name, info: sudahAda ? 'sudah ada, dipakai' : 'baru dibuat' });
            r.good_id = parseInt(g.id, 10); r.good_name = g.name || f.name;
            r.baru = false; r.cari = false; r.status = sudahAda ? 'manual' : 'baru';
            r.unit_id = null; r.isi = 1; r.per = 1; r.units = null; delete unitCache[String(g.id)];
            muatSatuan(r);
            gambarSatu(r); ringkasan();
            notify(sudahAda ? 'Barang "' + f.name + '" sudah ada di master, barang itu yang dipakai.' : 'Barang baru "' + f.name + '" dibuat.', sudahAda ? 'warning' : 'success');
        }).fail(function(xhr){
            var e = xhr.responseJSON && xhr.responseJSON.errors, lines = [];
            for (var k in e) lines = lines.concat(e[k]);
            alert(lines.length ? lines.join('\n') : ((xhr.responseJSON && xhr.responseJSON.message) || 'Gagal membuat barang (' + xhr.status + ').'));
            $btn.prop('disabled', false).html('<i class="fa fa-plus"></i> Buat barang baru');
        });
    }

    /* ── 3. tabel ────────────────────────────────────────────────────── */
    function gambarBaris(pesan){
        var $tb = $('#fn-rows').empty();
        $.each(st.rows, function(_, r){ $tb.append($('<tr>').attr('id', 'fn-r-' + r.i)); gambarSatu(r, pesan); });
        ringkasan();
    }

    function gambarSatu(r, pesan){
        var it = r.it, $tr = $('#fn-r-' + r.i).empty().toggleClass('off', !r.ikut);
        $tr.append($('<td>').append($('<input type="checkbox" class="fn-ikut">').prop('checked', r.ikut).data('r', r)));
        var digit = /(\d{4})$/.exec(String(it.kode || '').replace(/\s+/g, ''));
        var no = it.no > 0 ? '<span class="fn-no" title="nomor di nota">' + it.no + '</span>' : '<span class="fn-no urut" title="urutan baca (nota tanpa nomor)">' + (r.i + 1) + '.</span>';
        $tr.append($('<td>').html(no + '<b>' + esc(it.nama) + '</b>' + (r.lompat ? '<div class="fn-warn"><i class="fa fa-exclamation-triangle"></i> ' + esc(r.lompat) + '</div>' : '') + (it.kode ? '<div class="fn-dinota">kode ' + esc(it.kode)
                + (digit ? ' · <a href="#" class="fn-cari-kode" data-q="' + digit[1] + '" title="Cari barang yang barcodenya berisi ' + digit[1] + '">cari ' + digit[1] + ' di barcode</a>' : '') + '</div>' : '')
            + (it.expired ? '<div class="fn-dinota">ED ' + esc(it.expired) + '</div>' : '')));
        $tr.append($('<td class="num">').append(inputAngka(r, 'qty'), ' ',
            $('<input type="text" class="form-control fn-sat" placeholder="sat." title="satuan di nota (ubah kalau salah baca, mis. BOX → PCS)">').val(it.satuan || '').toggleClass('ubah', !!r.ubah.satuan).data('r', r)));
        if (_sup) {
            $tr.append($('<td class="num fn-angka">').append(
                $('<div>').append('<span class="fn-lbl">harga</span>', inputAngka(r, 'harga_satuan')),
                $('<div>').append('<span class="fn-lbl">diskon</span>', inputAngka(r, 'diskon')),
                $('<div>').append('<span class="fn-lbl">subtotal</span>', inputAngka(r, 'subtotal')),
                $('<div class="fn-cek">').html(cekHtml(r))));
        }

        /* barang */
        var $b = $('<td>');
        if (pesan !== undefined && r.status === null) { $b.html(pesan); $tr.append($b, $('<td>')); return; }
        var label = { alias: 'cocok (alias)', kandidat: 'kandidat, cek', tidak_ditemukan: 'tidak ditemukan', manual: 'dipilih manual', baru: 'barang baru' }[r.status] || '';
        $b.append($('<span class="fn-badge">').addClass(r.status).text(label));
        var $sel = $('<select class="form-control fn-good">').data('r', r);
        $.each(r.candidates, function(_, c){ $sel.append($('<option>').val(c.good_id).text(c.name + (c.info ? ' — ' + c.info : ''))); });
        $sel.append('<option value="">— lewati baris ini —</option>').append('<option value="cari">🔍 cari barang lain...</option>');
        if (BISA_BARU) $sel.append('<option value="baru">➕ buat barang baru dari nota ini...</option>');
        $sel.val(r.good_id ? String(r.good_id) : (r.baru ? 'baru' : (r.cari ? 'cari' : '')));
        $b.append($sel);
        if (r.baru) { $b.append(formBaru(r)); $tr.append($b, $('<td>').html('<span class="fn-dinota">isi form barang baru dulu</span>')); return; }
        if (r.cari || !r.candidates.length) {
            $b.append($('<div class="fn-cari">').append(
                $('<input type="text" class="form-control fn-cari-input" placeholder="Ketik nama barang lalu Enter...">').data('r', r)
                    .val(r.cari_q || ''), $('<div class="fn-cari-list" style="display:none">')));
        }
        $tr.append($b, selSatuan(r));
    }

    function inputAngka(r, k){
        return $('<input type="text" class="form-control fn-n" inputmode="decimal">').attr('data-k', k).data('r', r)
            .val(numFmt(r.it[k] || 0)).toggleClass('ubah', !!r.ubah[k]);
    }

    /* kolom satuan & isi (digambar ulang sendiri kalau angka nota diubah) */
    function selSatuan(r){
        var it = r.it, $s = $('<td class="fn-c-sat">');
        if (!r.good_id) { $s.html('<span class="fn-dinota">—</span>'); }
        else if (!r.units) { $s.html('<i class="fa fa-spinner fa-spin"></i>'); }
        else if (!r.units.length) { $s.html('<span class="fn-err">satuan barang tidak terbaca</span>'); }
        else {
            var $u = $('<select class="form-control fn-unit" style="display:inline-block;width:auto;max-width:110px">').data('r', r);
            $.each(r.units, function(_, u){ $u.append($('<option>').val(u.unit_id).text(u.unit)); });
            $u.val(String(r.unit_id));
            var $isi = $('<input type="text" class="form-control fn-isi" style="display:inline-block;width:56px;text-align:right" inputmode="decimal" title="isi dalam satuan form">').val(numFmt(r.isi)).data('r', r);
            var $per = $('<input type="text" class="form-control fn-per" style="display:inline-block;width:50px;text-align:right" inputmode="decimal" title="banyak satuan nota">').val(numFmt(r.per)).data('r', r);
            $s.append($('<div style="white-space:nowrap">').append($per, '<span class="fn-dinota"> ' + esc(it.satuan || 'sat. nota') + ' = </span>', $isi, ' ', $u));
            var h = hitung(r), su = satuanDipilih(r);
            var info = '→ ' + numFmt(h.qty) + ' ' + esc(su ? su.unit : '');
            if (_sup) info += h.buy ? ' @ ' + numFmt(h.buy) : ' · harga beli lama';
            $s.append($('<div class="fn-hasil">').html(info));
            var satNota = (it.satuan || '').toUpperCase().replace(/[^A-Z]/g, ''), satForm = String(su ? su.unit : '').toUpperCase().replace(/[^A-Z]/g, '');
            if (!r.alias && satNota && r.isi === 1 && r.per === 1 && satNota !== satForm && satForm.indexOf(satNota) !== 0 && satNota.indexOf(satForm) !== 0)
                $s.append('<div class="fn-warn"><i class="fa fa-exclamation-triangle"></i> satuan nota ' + esc(it.satuan) + ' ≠ ' + esc(su ? su.unit : '') + ', isi sudah benar?</div>');
            var bh = bandingHarga(r);
            if (bh) {
                var lama = bh.lama;
                $s.append(hargaBerubahHtml(bh));
                /* belum ada konversi & harga jauh berbeda: mungkin satuan nota ≠ satuan toko (per pcs vs per renteng) */
                if (r.isi === 1 && r.per === 1) {
                    var nPer = lama / h.buy >= 1.5 ? tebakIsi(lama / h.buy) : null;
                    var nIsi = h.buy / lama >= 1.5 ? tebakIsi(h.buy / lama) : null;
                    var sat = esc(it.satuan || 'sat. nota'), un = esc(su.unit);
                    if (nPer) $s.append('<div class="fn-saran">mungkin <b>' + nPer + ' ' + sat + ' nota = 1 ' + un + '</b> (' + numFmt(h.buy * nPer) + ' per ' + un + ') <a href="#" class="fn-pakai-isi" data-per="' + nPer + '" data-isi="1">pakai</a></div>');
                    else if (nIsi) $s.append('<div class="fn-saran">mungkin <b>1 ' + sat + ' nota = ' + nIsi + ' ' + un + '</b> (' + numFmt(h.buy / nIsi) + ' per ' + un + ') <a href="#" class="fn-pakai-isi" data-per="1" data-isi="' + nIsi + '">pakai</a></div>');
                }
            }
        }
        return $s;
    }

    /* harga beli dari nota dibanding harga beli lama satuan yang dipilih: {lama, baru, beda (rasio)}.
       null kalau tidak bisa dibandingkan (bukan pemegang info harga beli, harga belum ada). */
    function bandingHarga(r){
        if (!_sup || !r.good_id || !r.units) return null;
        var su = satuanDipilih(r), h = hitung(r);
        if (!su || !h.buy || !(numParse(su.buy_price) > 0)) return null;
        var lama = numParse(su.buy_price);
        return { lama: lama, baru: h.buy, beda: (h.buy - lama) / lama, sama: Math.abs(h.buy - lama) < 0.5 };
    }
    function persen(beda){
        var p = Math.abs(beda) * 100;
        return numFmt(p >= 10 ? Math.round(p) : Math.round(p * 10) / 10) + '%';
    }
    function hargaBerubahHtml(bh){
        if (bh.sama) return '<div class="fn-harga-sama">= harga lama ' + numFmt(bh.lama) + '</div>';
        return bh.baru > bh.lama
            ? '<div class="fn-naik"><i class="fa fa-arrow-up"></i> naik ' + persen(bh.beda) + ' (+' + numFmt(bh.baru - bh.lama) + ') · lama ' + numFmt(bh.lama) + '</div>'
            : '<div class="fn-turun"><i class="fa fa-arrow-down"></i> turun ' + persen(bh.beda) + ' (−' + numFmt(bh.lama - bh.baru) + ') · lama ' + numFmt(bh.lama) + '</div>';
    }

    /* banyak isi yang paling masuk akal dari perbandingan harga (12,1 → 12), null kalau tidak meyakinkan.
       Ukuran kemasan umum didahulukan; selain itu bilangan bulat terdekat kalau selisihnya kecil. */
    var KEMASAN = [2, 3, 4, 5, 6, 8, 10, 12, 15, 16, 20, 24, 25, 30, 36, 40, 48, 50, 60, 72, 100, 120, 144];
    function tebakIsi(x){
        var best = null, err = Infinity;
        $.each(KEMASAN, function(_, k){ var e = Math.abs(x - k) / k; if (e < err) { err = e; best = k; } });
        if (err <= 0.12) return best;
        var n = Math.round(x);
        return n >= 2 && Math.abs(x - n) / n <= 0.06 ? n : null;
    }

    /* nomor baris nota (kolom NO): yang melompat/terulang ditandai, supaya baris terlewat/dobel ketahuan */
    function cekNomor(){
        var sebelum = 0;
        st.lompat = [];
        $.each(st.rows, function(_, r){
            var no = r.it.no || 0;
            r.lompat = '';
            if (!no) return;
            if (sebelum && no === sebelum) r.lompat = 'nomor ' + no + ' terbaca dua kali — baris dobel?';
            else if (no > sebelum + 1 && (sebelum || no <= 30)) {
                var dari = sebelum + 1, sampai = no - 1;
                r.lompat = 'nomor ' + (dari === sampai ? dari : dari + '–' + sampai) + ' tidak ada — baris terlewat?';
                st.lompat.push(dari === sampai ? String(dari) : dari + '–' + sampai);
            } else if (sebelum && no < sebelum) r.lompat = 'urutan nomor mundur (' + sebelum + ' → ' + no + ')';
            sebelum = Math.max(sebelum, no);
        });
    }

    /* angka nota diubah user. Baris yang tadinya cocok tetap cocok: subtotal ikut dihitung ulang.
       Baris yang tadinya tidak cocok: subtotal dibiarkan (sedang dibetulkan bagian lain) — peringatannya diperbarui. */
    function ubahAngka(r, k, v){
        var it = r.it, cocok = !st.cek || st.cek.baris[r.i] === undefined;
        it[k] = v; r.ubah[k] = true;
        if (k !== 'subtotal' && _sup && cocok && it.harga_satuan > 0) {
            var f = st.cek && st.cek.ppn_baris ? 1 + st.cek.ppn_baris / 100 : 1;
            it.subtotal = Math.max(0, bulat2(hitungNota(it) * f));
            r.ubah.subtotal = true;
        }
        cekUlang();
        $.each(st.rows, function(_, x){
            var $tr = $('#fn-r-' + x.i);
            $tr.find('.fn-cek').html(cekHtml(x));
            if (x === r) {
                $tr.find('.fn-n').each(function(){ $(this).val(numFmt(it[$(this).data('k')] || 0)).toggleClass('ubah', !!r.ubah[$(this).data('k')]); });
                if ($tr.find('.fn-c-sat').length) $tr.find('.fn-c-sat').replaceWith(selSatuan(r));
            }
        });
        ringkasan();
    }

    function ringkasan(){
        var ikut = 0, siap = 0, total = 0, naik = 0, turun = 0;
        $.each(st.rows, function(_, r){
            if (!r.ikut) return;
            ikut++;
            if (r.good_id && r.units && r.units.length) siap++;
            total += subtotal(r.it) || 0;
            var bh = bandingHarga(r);
            if (bh && !bh.sama) { if (bh.baru > bh.lama) naik++; else turun++; }
        });
        var html = (st.lompat && st.lompat.length ? '<span class="fn-warn"><i class="fa fa-exclamation-triangle"></i> nomor nota tidak ada: <b>' + esc(st.lompat.join(', ')) + '</b></span>' : '')
            + (naik ? '<span class="fn-naik"><i class="fa fa-arrow-up"></i> <b>' + naik + '</b> barang harga beli naik</span>' : '')
            + (turun ? '<span class="fn-turun"><i class="fa fa-arrow-down"></i> <b>' + turun + '</b> barang harga beli turun</span>' : '')
            + '<span>Baris nota: <b>' + st.rows.length + '</b></span><span>Diikutkan: <b>' + ikut + '</b></span><span>Siap diisi: <b>' + siap + '</b></span>';
        var warn = '';
        if (_sup && st.nota) {
            if (st.cek) html += '<span>Jumlah semua baris: <b>' + numFmt(st.cek.jumlah_baris) + '</b></span>'
                + (st.cek.hitung_total !== st.cek.jumlah_baris ? '<span>Dihitung dengan diskon/PPN nota: <b>' + numFmt(st.cek.hitung_total) + '</b></span>' : '');
            if (ikut < st.rows.length) html += '<span>Baris diikutkan: <b>' + numFmt(total) + '</b></span>';
            var nSalah = st.cek ? Object.keys(st.cek.baris).length : 0;
            if (nSalah) html += '<span class="fn-warn"><b>' + nSalah + '</b> baris hitungannya tidak cocok</span>';
            else if (st.cek && st.cek.total_cocok && st.nota.total_nota > 0) html += '<span style="color:#15803d"><i class="fa fa-check"></i> cocok dengan total nota</span>';
            if (st.cek && !st.cek.total_cocok) warn = 'Jumlah semua baris ' + ((st.nota.diskon_nota || st.nota.ppn) ? '(' + numFmt(st.cek.jumlah_baris) + (st.nota.diskon_nota ? ' − diskon ' + numFmt(st.nota.diskon_nota) : '') + (st.nota.ppn ? ' + PPN ' + numFmt(st.nota.ppn) : '') + ' = ' + numFmt(st.cek.hitung_total) + ')' : numFmt(st.cek.hitung_total)) + ' tidak sama dengan total di nota (' + numFmt(st.nota.total_nota) + '): ' + (st.cek.hitung_total > st.nota.total_nota ? 'lebih ' : 'kurang ') + numFmt(Math.abs(st.cek.hitung_total - st.nota.total_nota)) + '. Mungkin ada baris yang terlewat atau salah baca — cocokkan dengan nota dan betulkan angkanya di tabel.';
            else if (st.cek && st.cek.ppn_baris) warn = 'Jumlah per baris di nota sudah termasuk pajak ±' + numFmt(st.cek.ppn_baris) + '% (kolom "Rp + PPN"): harga beli di form ikut memakai harga sesudah diskon & pajak.';
            else if (st.nota.ppn) warn = 'Nota punya PPN untuk seluruh nota. Harga beli di form memakai harga per baris; sesuaikan manual kalau perlu.' + (st.nota.diskon_nota && $('#discount').length ? ' Diskon nota diisi ke Potongan Nota.' : '');
            else if (st.nota.diskon_nota && !$('#discount').length) warn = 'Nota punya diskon untuk seluruh nota. Harga beli di form memakai harga per baris; sesuaikan manual kalau perlu.';
        }
        $('#fn-sum').html(html);
        $('#fn-total-warn').toggle(!!warn).text(warn);
        $('#fn-isi').prop('disabled', siap === 0);
    }

    /* cari barang untuk satu baris nota: hanya saat Enter, bukan tiap huruf */
    function fnCariBarang($inp){
        var r = $inp.data('r'), q = $.trim($inp.val()), $list = $inp.next('.fn-cari-list');
        if (!r) return;
        r.cari_q = q;
        if (q.length < 2) { $list.html('<div class="fn-dinota" style="padding:6px">Ketik minimal 2 huruf.</div>').show(); return; }
        $list.html('<div class="fn-dinota" style="padding:6px">Mencari...</div>').show();
        $.ajax({ url: URL_KEYWORD + encodeURIComponent(q) }).done(function(res){
            if (r.cari_q !== q) return;
            $list.empty();
            $.each((res.goods || []).slice(0, 15), function(_, g){
                $('<a href="#">').text(g.name + (g.code ? ' (' + g.code + ')' : '')).data('g', g).appendTo($list);
            });
            if (!$list.children().length) $list.append('<div class="fn-dinota" style="padding:6px">Tidak ada hasil.</div>');
            $list.show();
        }).fail(function(){
            if (r.cari_q === q) $list.html('<div class="fn-dinota" style="padding:6px;color:#dc2626">Gagal mengambil data.</div>').show();
        });
    }

    /* ── 4. isi ke form ──────────────────────────────────────────────── */
    function isi(){
        var dist = $('#fn-distributor').val();
        if (!dist || dist === 'null') { alert('Pilih distributor dulu.'); return; }
        var gabung = {}, urut = [], lewat = 0;
        $.each(st.rows, function(_, r){
            if (!r.ikut || !r.good_id || !r.units || !r.units.length) { if (r.ikut) lewat++; return; }
            var h = hitung(r), key = r.good_id + ':' + r.unit_id;
            if (h.qty <= 0) { lewat++; return; }
            var sub = subtotal(r.it);
            if (!gabung[key]) {
                gabung[key] = { good_id: r.good_id, unit_id: r.unit_id, qty: 0, sub: 0, adaHarga: true,
                                nota_name: r.it.nama, nota_code: r.it.kode || null, unit_qty: r.isi, nota_qty: r.per, expired: r.it.expired || null };
                urut.push(key);
            }
            gabung[key].qty += h.qty;
            if (sub) gabung[key].sub += sub; else gabung[key].adaHarga = false;
        });
        var items = $.map(urut, function(k){
            var g = gabung[k];
            return { good_id: g.good_id, unit_id: g.unit_id, qty: numRound(g.qty),
                     buy_price: _sup && g.adaHarga && g.sub > 0 ? Math.round(g.sub / g.qty * 100) / 100 : null,
                     nota_name: g.nota_name, nota_code: g.nota_code, unit_qty: g.unit_qty, nota_qty: g.nota_qty, expired: g.expired || undefined };
        });
        if (!items.length) { alert('Belum ada baris yang siap diisi.'); return; }

        var p = { distributor_id: parseInt(dist, 10), items: items };
        var tgl = $.trim($('#fn-tanggal').val());
        if (/^\d{4}-\d{2}-\d{2}$/.test(tgl)) p.tanggal = tgl;
        var no = $.trim($('#fn-no').val());
        if (no && !$.trim($('#note').val())) p.catatan = 'Nota ' + no;
        /* diskon di bawah total nota -> kolom Potongan Nota (bukan dibagi ke harga barang) */
        if ($('#discount').length && st.nota && st.nota.diskon_nota > 0) p.potongan = st.nota.diskon_nota;

        var naik = $.grep(st.rows, function(r){
            var bh = r.ikut ? bandingHarga(r) : null;
            return bh && !bh.sama && bh.baru > bh.lama;
        }).length;
        var $btn = $('#fn-isi').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Mengisi...');
        ntnLoading.fill(p).done(function(res){
            $m.modal('hide');
            st.nota = null; st.rows = [];
            $.each(st.foto, function(_, f){ if (f.url) URL.revokeObjectURL(f.url); });
            st.foto = []; gambarThumbs();
            var pesan = res.rows_added + ' baris diisi dari nota' + (lewat ? ', ' + lewat + ' baris dilewati' : '') + '.'
                + (naik ? ' ' + naik + ' barang harga belinya naik (ditandai ▲ merah di kolom harga beli) — cek harga jualnya.' : '');
            if (res.errors && res.errors.length) alert(pesan + '\n\nCatatan:\n- ' + res.errors.join('\n- '));
            else notify(pesan + ' Periksa lalu klik Simpan.', naik ? 'warning' : 'success');
        }).always(function(){
            $btn.prop('disabled', false).html('<i class="fa fa-check"></i> Isi ke Form');
        });
    }

    /* ── event ───────────────────────────────────────────────────────── */
    $('#fn-kamera, #fn-file').on('change', function(){ tambahFoto(Array.prototype.slice.call(this.files || [])); this.value = ''; });
    $('#fn-baca').on('click', baca);
    $('#fn-isi').on('click', isi);
    $('#fn-kembali').on('click', function(){ step('pilih'); });
    $('#fn-distributor').on('change', cocokkan);
    /* modal ada di dalam <form> loading: Enter di kolom modal tidak boleh mengirim form */
    $m.on('keydown', 'input', function(e){
        if (e.keyCode !== 13) return;
        e.preventDefault();
        if ($(this).is('.fn-cari-input')) { fnCariBarang($(this)); return; }
        if (!$(this).is('.fn-n')) { $(this).trigger('change'); return; }
        var semua = $m.find('input.fn-n:visible'), i = semua.index(this);
        $(this).trigger('change');   /* menggambar ulang sebagian baris; cari lagi sesudahnya */
        var lanjut = $m.find('input.fn-n:visible').eq(i + 1);
        if (lanjut.length) lanjut.focus();
    }).on('focus', 'input.fn-n, .fn-nota-angka input', function(){
        var el = this; setTimeout(function(){ el.select(); }, 0);
    });
    $('#fn-total-nota, #fn-diskon-nota, #fn-ppn-nota').on('change', function(){
        if (!st.nota) return;
        var v = numParse($(this).val()); v = v > 0 ? v : 0;
        st.nota[$(this).data('k')] = v;
        $(this).val(numFmt(v)).addClass('ubah');
        cekUlang();
        $.each(st.rows, function(_, x){ $('#fn-r-' + x.i + ' .fn-cek').html(cekHtml(x)); });
        ringkasan();
    });
    $('#fn-semua').on('change', function(){
        var on = this.checked;
        $.each(st.rows, function(_, r){ r.ikut = on; gambarSatu(r); });
        ringkasan();
    });
    $('#fn-rows').on('change', '.fn-ikut', function(){
        var r = $(this).data('r'); r.ikut = this.checked; gambarSatu(r); ringkasan();
    }).on('change', '.fn-good', function(){
        var r = $(this).data('r'), v = $(this).val();
        r.cari = v === 'cari';
        r.baru = v === 'baru';
        if (v && v !== 'cari' && v !== 'baru') {
            var c = $.grep(r.candidates, function(x){ return String(x.good_id) === v; })[0];
            r.good_id = parseInt(v, 10); r.good_name = c ? c.name : '';
            r.units = null; muatSatuan(r);
        } else { r.good_id = null; r.units = null; }
        gambarSatu(r); ringkasan();
        if (r.cari) $('#fn-r-' + r.i + ' .fn-cari-input').focus();
    }).on('change', '.fn-unit', function(){
        var r = $(this).data('r'); r.unit_id = parseInt($(this).val(), 10); gambarSatu(r); ringkasan();
    }).on('change', '.fn-n', function(){
        var v = numParse($(this).val());
        ubahAngka($(this).data('r'), $(this).data('k'), v > 0 ? v : 0);
    }).on('click', '.fn-pakai', function(e){
        e.preventDefault();
        var r = $(this).closest('tr').find('.fn-ikut').data('r');
        ubahAngka(r, 'subtotal', parseFloat($(this).data('v')) || 0);
    }).on('change', '.fn-isi', function(){
        var r = $(this).data('r'), v = numParse($(this).val());
        r.isi = v > 0 ? v : 1; gambarSatu(r); ringkasan();
    }).on('change', '.fn-sat', function(){
        var r = $(this).data('r'), v = $.trim($(this).val()).toUpperCase();
        if (v === (r.it.satuan || '')) return;
        r.it.satuan = v; r.ubah.satuan = true;
        if (r.formBaru) r.formBaru.unit_id = tebakUnit(v);
        /* satuan form ikut dipilih ulang dari satuan nota yang baru, kecuali sudah dari alias */
        if (r.units && r.units.length && !(r.alias && String(r.alias.good_id) === String(r.good_id))) pilihSatuan(r);
        gambarSatu(r); ringkasan();
    }).on('change', '.fn-per', function(){
        var r = $(this).data('r'), v = numParse($(this).val());
        r.per = v > 0 ? v : 1; gambarSatu(r); ringkasan();
    }).on('click', '.fn-pakai-isi', function(e){
        e.preventDefault();
        var r = $(this).closest('tr').find('.fn-ikut').data('r');
        r.per = parseFloat($(this).data('per')) || 1; r.isi = parseFloat($(this).data('isi')) || 1;
        gambarSatu(r); ringkasan();
    }).on('click', '.fn-cari-kode', function(e){
        e.preventDefault();
        var r = $(this).closest('tr').find('.fn-ikut').data('r'), q = String($(this).data('q'));
        r.cari = true; r.baru = false; r.good_id = null; r.units = null; r.cari_q = q;
        gambarSatu(r); ringkasan();
        fnCariBarang($('#fn-r-' + r.i + ' .fn-cari-input').val(q).focus());
    }).on('input', '.fn-cari-input', function(){
        /* mengetik belum mencari ke server; cari saat Enter (lihat keydown di atas) */
        var r = $(this).data('r'), q = $.trim($(this).val()), $list = $(this).next('.fn-cari-list');
        r.cari_q = q;
        if (q.length < 2) { $list.hide(); return; }
        $list.html('<div class="fn-dinota" style="padding:6px">Tekan Enter untuk mencari</div>').show();
    }).on('input change', '.fn-baru [data-f]', function(){
        var r = $(this).closest('.fn-baru').data('r');
        if (r && r.formBaru) r.formBaru[$(this).data('f')] = $(this).val();
    }).on('click', '.fn-buat', function(){
        var $box = $(this).closest('.fn-baru');
        buatBarang($box.data('r'), $box);
    }).on('click', '.fn-cari-list a', function(e){
        e.preventDefault();
        var g = $(this).data('g'), r = $(this).closest('.fn-cari').find('.fn-cari-input').data('r');
        if (!$.grep(r.candidates, function(x){ return String(x.good_id) === String(g.id); }).length)
            r.candidates.unshift({ good_id: g.id, name: g.name });
        r.good_id = parseInt(g.id, 10); r.good_name = g.name; r.cari = false; r.status = 'manual';
        r.units = null; muatSatuan(r);
        gambarSatu(r); ringkasan();
    });

    return { buka: buka };
})();
