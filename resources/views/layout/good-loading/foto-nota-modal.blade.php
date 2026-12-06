{{-- Isi dari Foto Nota: pilih foto → AI membaca → cek pencocokan → ntnLoading.fill(). JS: foto-nota-js. --}}
<style>
    .btn-foto-nota { background: linear-gradient(135deg,#7c3aed,#2563eb) !important; color: #fff !important; border: 0 !important; padding: 7px 8px !important; }
    .btn-foto-nota:hover { opacity: .92; }
    #modal-foto-nota .modal-dialog { width: 96%; max-width: 1180px; }
    #modal-foto-nota .fn-step { display: none; }
    #modal-foto-nota .fn-step.on { display: block; }
    .fn-drop { border: 2px dashed var(--clr-border); border-radius: 8px; padding: 22px; text-align: center; background: var(--clr-input-bg); }
    .fn-drop .btn { margin: 4px; }
    .fn-thumbs { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 12px; }
    .fn-thumb { position: relative; width: 110px; height: 140px; border: 1px solid var(--clr-border); border-radius: 6px; overflow: hidden; background: #fff; }
    .fn-thumb img { width: 100%; height: 100%; object-fit: cover; }
    .fn-thumb .x { position: absolute; top: 3px; right: 3px; background: rgba(220,38,38,.9); color: #fff; border: 0; border-radius: 50%; width: 22px; height: 22px; line-height: 20px; padding: 0; }
    .fn-thumb .sz { position: absolute; bottom: 0; left: 0; right: 0; background: rgba(0,0,0,.55); color: #fff; font-size: 11px; text-align: center; }
    .fn-wait { text-align: center; padding: 40px 10px; color: var(--clr-muted); }
    .fn-wait .fa { font-size: 34px; color: var(--clr-primary); margin-bottom: 10px; }
    .fn-head { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 10px; }
    .fn-head > div { flex: 1 1 200px; }
    .fn-head label { font-size: 12px; color: var(--clr-muted); margin-bottom: 2px; }
    .fn-dinota { font-size: 11px; color: var(--clr-muted); }
    .fn-table-wrap { max-height: 52vh; overflow: auto; border: 1px solid var(--clr-border); border-radius: 6px; }
    .fn-table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
    .fn-table th { position: sticky; top: 0; background: #f1f5f9; z-index: 1; padding: 6px; border-bottom: 1px solid var(--clr-border); white-space: nowrap; }
    .fn-table td { padding: 6px; border-bottom: 1px solid #eef2f7; vertical-align: top; }
    .fn-table td.num { text-align: right; white-space: nowrap; }
    .fn-table tr.off td { opacity: .45; }
    .fn-table select, .fn-table input[type=text], .fn-table input[type=number] { height: 28px; padding: 2px 6px; font-size: 12.5px; }
    .fn-badge { display: inline-block; font-size: 10.5px; font-weight: 700; border-radius: 9px; padding: 1px 7px; margin-bottom: 3px; }
    .fn-badge.alias { background: #dcfce7; color: #166534; }
    .fn-badge.kandidat { background: #fef3c7; color: #92400e; }
    .fn-badge.tidak_ditemukan, .fn-badge.manual-x { background: #fee2e2; color: #991b1b; }
    .fn-badge.manual { background: #e0e7ff; color: #3730a3; }
    .fn-badge.baru { background: #ede9fe; color: #5b21b6; }
    .fn-warn { color: #b45309; font-size: 11px; }
    .fn-err { color: #b91c1c; font-size: 11px; }
    /* harga beli nota vs harga beli lama */
    .fn-naik { color: #b91c1c; font-size: 11px; font-weight: 700; }
    .fn-turun { color: #15803d; font-size: 11px; font-weight: 700; }
    .fn-harga-sama { color: var(--clr-muted); font-size: 11px; }
    .fn-sum .fn-naik, .fn-sum .fn-turun { font-size: 12.5px; }
    .fn-sum .fn-naik b { color: #b91c1c; }
    .fn-sum .fn-turun b { color: #15803d; }
    .fn-cari { position: relative; margin-top: 4px; }
    .fn-cari-list { position: absolute; left: 0; right: 0; top: 30px; background: #fff; border: 1px solid var(--clr-border); border-radius: 4px; z-index: 5; max-height: 200px; overflow-y: auto; box-shadow: 0 4px 12px rgba(0,0,0,.12); }
    .fn-cari-list a { display: block; padding: 5px 8px; color: var(--clr-text); border-bottom: 1px solid #f1f5f9; }
    .fn-cari-list a:hover { background: #eff6ff; text-decoration: none; }
    .fn-hasil { font-size: 11.5px; color: var(--clr-muted); margin-top: 3px; }
    .fn-sum { display: flex; flex-wrap: wrap; gap: 14px; font-size: 12.5px; margin-top: 8px; }
    .fn-sum b { color: var(--clr-text); }
    .fn-table input.fn-n { width: 92px; height: 26px; padding: 2px 5px; text-align: right; display: inline-block; font-size: 12.5px; }
    .fn-table input.fn-n[data-k=qty] { width: 64px; }
    .fn-table input.fn-n[data-k=subtotal] { font-weight: 700; }
    .fn-table input.fn-n.ubah, .fn-nota-angka input.ubah { background: #fffbeb; border-color: #f59e0b; }
    .fn-angka > div { margin-bottom: 2px; white-space: nowrap; }
    .fn-table input.fn-sat { width: 50px; height: 26px; padding: 2px 4px; display: inline-block; font-size: 12px; text-transform: uppercase; }
    .fn-table input.fn-sat.ubah { background: #fffbeb; border-color: #f59e0b; }
    .fn-no { display: inline-block; min-width: 24px; padding: 0 5px; margin-right: 4px; border-radius: 4px; background: #e2e8f0; color: #334155; font-weight: 700; font-size: 11.5px; text-align: center; }
    .fn-no.urut { background: transparent; color: var(--clr-muted); font-weight: 400; }
    .fn-lbl { display: inline-block; width: 44px; font-size: 10.5px; color: var(--clr-muted); text-align: left; }
    .fn-cek { white-space: normal; max-width: 190px; margin-left: auto; text-align: right; }
    .fn-cek a { font-weight: 700; }
    .fn-nota-angka { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 14px; font-size: 12.5px; margin-top: 8px; }
    .fn-nota-angka input { width: 120px; height: 28px; padding: 2px 6px; text-align: right; display: inline-block; }
</style>

<div class="modal fade" id="modal-foto-nota" data-backdrop="static">
    <div class="modal-dialog"><div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            <h4 class="modal-title"><i class="fa fa-camera"></i> Isi dari Foto Nota</h4>
        </div>
        <div class="modal-body">
            {{-- 1. pilih foto --}}
            <div class="fn-step on" id="fn-step-pilih">
                <div class="fn-head" style="margin-bottom:12px">
                    <div>
                        <label>Distributor <span class="fn-dinota">(disarankan dipilih sendiri)</span></label>
                        <select id="fn-dist-awal" class="form-control" style="width:100%"></select>
                        <div class="fn-dinota">Kalau dipilih, pilihan ini yang dipakai, apa pun nama di nota. Cocok untuk distributor yang punya beberapa divisi dengan nota yang sama.
                            Kalau dikosongkan, sistem menebak dari nama di nota.</div>
                    </div>
                </div>
                <div class="fn-drop">
                    <p style="margin-bottom:8px">Foto nota distributor (maks. {{ \App\Services\BacaNota::MAKS_FOTO }} lembar untuk satu nota). Usahakan lurus, terang, dan semua tulisan masuk.</p>
                    <label class="btn btn-primary"><i class="fa fa-camera"></i> Ambil Foto
                        <input type="file" accept="image/*" capture="environment" id="fn-kamera" style="display:none"></label>
                    <label class="btn btn-default"><i class="fa fa-image"></i> Pilih dari Galeri / File
                        <input type="file" accept="image/jpeg,image/png,image/webp" multiple id="fn-file" style="display:none"></label>
                    <div class="fn-thumbs" id="fn-thumbs"></div>
                </div>
                <p class="fn-dinota" style="margin-top:8px">Foto diperkecil di HP/komputer ini lalu dikirim ke AI untuk dibaca. Foto tidak disimpan di server.</p>
                <div id="fn-pilih-err" class="alert alert-danger" style="display:none;margin-top:8px"></div>
            </div>

            {{-- 2. menunggu AI --}}
            <div class="fn-step" id="fn-step-baca">
                <div class="fn-wait">
                    <div><i class="fa fa-spinner fa-spin"></i></div>
                    <div id="fn-baca-teks">AI sedang membaca nota... biasanya 10–40 detik.</div>
                </div>
            </div>

            {{-- 3. cek hasil --}}
            <div class="fn-step" id="fn-step-cek">
                <div class="fn-head">
                    <div>
                        <label>Distributor</label>
                        <select id="fn-distributor" class="form-control" style="width:100%"></select>
                        <div class="fn-dinota" id="fn-dist-nota"></div>
                    </div>
                    <div style="flex:0 1 170px">
                        <label>Tanggal nota</label>
                        <input type="text" id="fn-tanggal" class="form-control" placeholder="yyyy-mm-dd">
                    </div>
                    <div style="flex:0 1 190px">
                        <label>No. nota</label>
                        <input type="text" id="fn-no" class="form-control">
                    </div>
                </div>
                <div id="fn-catatan" class="alert alert-warning" style="display:none;padding:8px 12px;margin-bottom:8px"></div>
                <div id="fn-total-warn" class="alert alert-danger" style="display:none;padding:8px 12px;margin-bottom:8px"></div>
                <div class="fn-table-wrap">
                    <table class="fn-table">
                        <thead><tr>
                            <th style="width:26px"><input type="checkbox" id="fn-semua" checked title="Ikutkan semua"></th>
                            <th style="min-width:150px">Di nota</th>
                            <th class="num">Jumlah di nota</th>
                            <th class="num fn-harga">Harga · diskon · subtotal</th>
                            <th style="min-width:260px">Barang di sistem</th>
                            <th style="min-width:200px">Satuan loading &amp; isi</th>
                        </tr></thead>
                        <tbody id="fn-rows"></tbody>
                    </table>
                </div>
                <div class="fn-nota-angka fn-harga">
                    <span><span class="fn-dinota">Total di nota</span> <input type="text" class="form-control" id="fn-total-nota" data-k="total_nota" inputmode="decimal"></span>
                    <span><span class="fn-dinota">Diskon nota</span> <input type="text" class="form-control" id="fn-diskon-nota" data-k="diskon_nota" inputmode="decimal"></span>
                    <span><span class="fn-dinota">PPN di bawah</span> <input type="text" class="form-control" id="fn-ppn-nota" data-k="ppn" inputmode="decimal"></span>
                    <span class="fn-dinota">Angka yang salah baca bisa dibetulkan langsung di tabel: subtotal ikut dihitung ulang, harga beli di form = subtotal ÷ jumlah.</span>
                </div>
                <div class="fn-sum" id="fn-sum"></div>
            </div>
        </div>
        <div class="modal-footer">
            <span id="fn-ai-info" class="fn-dinota pull-left" style="margin-top:8px"></span>
            <button type="button" class="btn btn-default" id="fn-kembali" style="display:none"><i class="fa fa-arrow-left"></i> Ganti Foto</button>
            <button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
            <button type="button" class="btn btn-primary" id="fn-baca" disabled><i class="fa fa-magic"></i> Baca Nota</button>
            <button type="button" class="btn btn-success" id="fn-isi" style="display:none"><i class="fa fa-check"></i> Isi ke Form</button>
        </div>
    </div></div>
</div>
