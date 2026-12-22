@include('layout.good-loading.style')

<?php $distributors = getDistributors(); $canEditName = true; if (!isset($SubmitButtonText)) { $SubmitButtonText = 'Tambah'; } $fotoNota = ($role ?? '') === 'admin' && $SubmitButtonText === 'Tambah' && \App\Models\AiSetting::aktif(); ?>

<div class="loading-shell">

    {{-- SEARCH BAR: barcode + nama barang digabung --}}
    <div class="search-bar" id="sr-wrap">
        <h5 class="page-title">{{ $default['page_name'] }}</h5>
        @if(($type ?? 'normal') === 'internal')
            <span class="type-badge internal">Loading internal</span>
        @elseif(($type ?? 'normal') === 'transaction-internal')
            <span class="type-badge transaction-internal">Loading &amp; transaksi internal</span>
        @endif
        <span class="sdiv"></span>
        <i class="fa fa-search" style="color:var(--clr-muted);font-size:13px;"></i>
        <div class="sg">
            <label for="all_search">Cari Barang</label>
            <div class="iw">
                <input type="text" id="all_search" autocomplete="off" placeholder="Scan barcode, atau ketik nama barang lalu Enter..."
                       oninput="onSearchInput()" onkeydown="onSearchKeydown(event)">
                <span class="si" onclick="focusSearch()" title="Fokus ke pencarian (F2)"><i class="fa fa-barcode"></i></span>
            </div>
        </div>
        <span id="sr-busy"><i class="fa fa-spinner fa-spin"></i> Menambahkan barang...</span>
        <span class="kbd-hint"><kbd>F2</kbd> cari &middot; <kbd>F3</kbd> / <kbd>&darr;</kbd> ke tabel &middot; <kbd>Ctrl</kbd>+<kbd>Enter</kbd> simpan</span>

        <div class="sr-panel" id="sr-panel">
            <div class="sr-mask"><i class="fa fa-spinner fa-spin"></i> Menambahkan barang ke tabel...</div>
            <div class="sr-head">
                <span id="sr-info"></span>
                <span><kbd>&uarr;</kbd><kbd>&darr;</kbd> pilih &middot; <kbd>Insert</kbd> / <kbd>Shift</kbd>+<kbd>&uarr;&darr;</kbd> centang &middot; <kbd>Enter</kbd> tambahkan &middot; <kbd>Esc</kbd> tutup</span>
            </div>
            <div class="sr-list" id="sr-list"></div>
            <div class="sr-foot">
                <button type="button" class="sr-btn" onclick="srCheckAll()">Centang semua</button>
                <button type="button" class="sr-btn primary is-empty" id="sr-add" onclick="srAddChecked()">
                    <i class="fa fa-plus sr-ic"></i><i class="fa fa-spinner fa-spin sr-spin"></i>
                    <span class="sr-lbl">Tambahkan</span><span class="sr-cnt"> (<span id="sr-count">0</span>)</span>
                </button>
            </div>
        </div>
    </div>

    <div class="loading-body">

        {{-- TABEL --}}
        <div class="panel-table">
            <div class="panel-table-header">
                <h6><i class="fa fa-list-ul"></i> Daftar Barang</h6>
                <span class="tbl-hint"><kbd>Enter</kbd> kolom berikut &middot; <kbd>&uarr;</kbd><kbd>&darr;</kbd> baris &middot; <kbd>&larr;</kbd><kbd>&rarr;</kbd> kolom &middot; <kbd>Esc</kbd> cari &middot; <kbd>Alt</kbd>+<kbd>Del</kbd> hapus &middot; klik nama / <kbd>F4</kbd> ubah nama</span>
                <span class="badge-count" id="badge-item-count">0 item</span>
            </div>
            <div class="panel-table-scroll">
                <table class="tbl-items">
                    <thead>
                        <tr>
                            <th class="col-no">#</th>
                            <th class="col-name">Nama Barang</th>
                            <th class="col-barcode">Barcode</th>
                            <th class="col-exp">Tgl Expired</th>
                            <th class="col-qty">Jml</th>
                            <th class="col-unit">Satuan</th>
                            <th class="col-stock">Stok Lama</th>
                            <th class="col-stock">Stok Baru</th>
                            @if(canMenu('info.harga_beli'))
                            <th class="col-price">Harga Beli</th>
                            <th class="col-price">Total</th>
                            <th class="col-price">Harga Jual</th>
                            <th class="col-change" title="Harga beli dibanding harga beli lama, dan laba">Perubahan</th>
                            @endif
                            <th class="col-act"></th>
                        </tr>
                    </thead>
                    <tbody id="table-transaction">
                        <?php $i = 1; ?>
                        <tr id="row-data-{{ $i }}" class="group-odd">
                            <input type="hidden" name="base_qtys[]" id="base_qty-{{ $i }}">
                            <td class="col-no td-merged td-no"   id="td-no-{{ $i }}"        rowspan="1"></td>
                            <td class="col-name td-merged"        id="td-name-{{ $i }}"      rowspan="1">
                                <div class="cell-txt{{ $canEditName ? ' name-click' : '' }}" id="name_display-{{ $i }}"@if($canEditName) title="Klik untuk mengubah nama"@endif></div>
                                <input type="hidden" name="names[]"      id="name-{{ $i }}">
                                <input type="hidden" name="name_temps[]" id="name_temp-{{ $i }}">
                                <input type="hidden" name="name_changed[]" id="name_changed-{{ $i }}" value="0">
                                <input type="hidden" name="nota_names[]" id="nota_name-{{ $i }}">
                                <input type="hidden" name="nota_codes[]" id="nota_code-{{ $i }}">
                                <input type="hidden" name="nota_unit_qtys[]" id="nota_unit_qty-{{ $i }}">
                                <input type="hidden" name="nota_qtys[]" id="nota_qty-{{ $i }}">
                            </td>
                            <td class="col-barcode td-merged"     id="td-barcode-{{ $i }}"   rowspan="1">
                                <div class="cell-txt sm" id="barcode_display-{{ $i }}"></div>
                                <input type="hidden" name="barcodes[]" id="barcode-{{ $i }}">
                            </td>
                            <td class="col-exp td-merged"         id="td-exp-{{ $i }}"       rowspan="1">
                                <input type="text" class="fc" name="exp_dates[]" id="exp-{{ $i }}" placeholder="yyyy-mm-dd">
                            </td>
                            <td class="col-qty">
                                <input type="text" class="fc" name="quantities[]" id="quantity-{{ $i }}"
                                    onchange="editPrice('{{ $i }}')" onkeypress="editPrice('{{ $i }}')" onkeyup="editPrice('{{ $i }}')">
                            </td>
                            <td class="col-unit">
                                <input type="hidden" name="units[]" id="unit-{{ $i }}">
                                <div class="cell-txt sm" id="unit_display-{{ $i }}"></div>
                                <div class="unit-add" id="unit_add-{{ $i }}"></div>
                            </td>
                            <td class="col-stock td-merged"       id="td-old-stock-{{ $i }}" rowspan="1">
                                <div class="cell-txt sm" id="old_stock_display-{{ $i }}">—</div>
                                <input type="hidden" name="old_stocks[]" id="old_stock-{{ $i }}">
                            </td>
                            <td class="col-stock td-merged"       id="td-new-stock-{{ $i }}" rowspan="1">
                                <div class="cell-txt sm" id="new_stock_display-{{ $i }}">—</div>
                                <input type="hidden" name="new_stocks[]" id="new_stock-{{ $i }}">
                            </td>
                            {{-- kolom harga selalu ada (disembunyikan tanpa hak lihat harga beli), sama seperti buildRow() --}}
                            <?php $ps = canMenu('info.harga_beli') ? '' : ' style="display:none"'; ?>
                            <td class="col-price"{!! $ps !!}><input type="text" class="fc" name="prices[]"       id="price-{{ $i }}"       onchange="editBuyPrice('{{ $i }}')" onkeyup="editBuyPrice('{{ $i }}')"></td>
                            <td class="col-price"{!! $ps !!}><input type="text" class="fc" name="total_prices[]" id="total_price-{{ $i }}" readonly></td>
                            <td class="col-price"{!! $ps !!}><input type="text" class="fc" name="sell_prices[]"  id="sell_price-{{ $i }}" oninput="checkRowPrice('{{ $i }}')"></td>
                            <td class="col-change"{!! $ps !!} id="price_info-{{ $i }}"></td>
                            <td class="col-act td-merged"         id="td-act-{{ $i }}"       rowspan="1">
                                <button type="button" class="btn-delete" onclick="deleteGroup('{{ $i }}')" title="Hapus"><i class="fa fa-trash"></i></button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        {{-- SIDEBAR --}}
        <div class="panel-sidebar">
            @if($fotoNota)
            <button type="button" class="btn-add-good btn-foto-nota" onclick="ntnNota.buka()" title="Foto nota distributor dibaca AI, lalu barangnya diisi ke form">
                <i class="fa fa-camera"></i> Isi dari Foto Nota
            </button>
            @endif
            @if(canMenu('info.harga_beli'))
            <button type="button" class="btn-add-good" data-toggle="modal" data-target="#modal-good">
                <i class="fa fa-plus-circle"></i> Tambah Barang Baru
            </button>
            @endif

            <div class="sidebar-card" style="flex:1;overflow-y:auto;">
                <p class="card-title"><i class="fa fa-file-text-o"></i> Detail Pembelian</p>
                <div class="field-row">
                    <label>Distributor</label>
                    @if($SubmitButtonText == 'View')
                        {!! Form::text('distributor', null, ['class'=>'form-control','readonly'=>'readonly']) !!}
                    @else
                        <input type="text" name="distributor_name" id="distributor_name" style="display:none;">
                        <select class="form-control select2" style="width:100%;" name="distributor_id" id="all_distributor">
                            <option value="null">Pilih distributor...</option>
                            @foreach($distributors as $d)
                                <option value="{{ $d->id }}">{{ $d->name }}</option>
                            @endforeach
                        </select>
                    @endif
                </div>
                <div class="field-row">
                    <label>Tanggal Pembelian</label>
                    <div class="input-group date">
                        <input type="text" class="form-control" required name="loading_date" id="loading_date" placeholder="yyyy-mm-dd">
                    </div>
                </div>
                <div class="field-row">
                    <label>Jenis Pembayaran</label>
                    {!! Form::select('payment', getLoadingPaymentType(), null, ['class'=>'form-control select2','style'=>'width:100%','id'=>'payment']) !!}
                </div>
                @if(\App\Models\GoodLoading::punyaKolomLaci())
                {{-- Wajib kalau dibayar dari 1111 Kas di Tangan: perkiraan laci itu di Tutup Kasir ikut berkurang. --}}
                <div class="field-row" id="cash_drawer_row" style="display:none;">
                    <label>Diambil dari laci/kasir</label>
                    <select name="cash_drawer" id="cash_drawer" class="form-control select2" style="width:100%;">
                        <option value="">Pilih laci/kasir...</option>
                        @foreach(\App\Services\TutupKasir::pilihanLaci() as $laciKey => $laciNama)
                            <option value="{{ $laciKey }}" @selected(old('cash_drawer') === $laciKey)>{{ $laciNama }}</option>
                        @endforeach
                    </select>
                    <small style="color:var(--clr-muted);">Uang loading keluar dari laci ini; perkiraan lacinya di Tutup Kasir ikut berkurang.</small>
                </div>
                @endif
                <div class="field-row">
                    <label>PIC Check Barang</label>
                    <input type="text" name="checker" class="form-control" id="checker" placeholder="Nama checker...">
                </div>
                <div class="field-row">
                    <label>Catatan</label>
                    <textarea name="note" class="form-control" id="note" placeholder="Opsional..."></textarea>
                </div>
                @if(canMenu('info.harga_beli'))
                @if(\App\Models\GoodLoading::punyaKolomPotongan())
                {{-- Potongan di bawah total nota, bukan per barang: harga beli barang tetap seperti di nota. --}}
                <div class="field-row">
                    <label>Potongan Nota (Rp)</label>
                    <input type="text" name="discount" id="discount" class="form-control" inputmode="decimal" placeholder="0"
                           oninput="changeTotal()" onchange="formatNumber('discount'); changeTotal();">
                    <small style="color:var(--clr-muted);">Potongan untuk seluruh nota (di bawah total). Harga beli tiap barang tidak berubah.</small>
                </div>
                @endif
                <div class="total-price-display">
                    <div class="lbl">Total Harga</div>
                    <div class="val" id="total_price_display">Rp 0</div>
                    <div class="sub" id="total_discount_info" style="display:none;"></div>
                    <input type="hidden" name="total_item_price" id="total_item_price">
                </div>
                @endif
                 @if($SubmitButtonText == 'Edit')
                {!! Form::submit('Edit', ['class'=>'btn-submit edit']) !!}
            @elseif($SubmitButtonText == 'Tambah')
                @if($role == 'admin' && \App\Services\SemuaToko::tampil())
                {{-- Admin semua toko: harga baru dari loading ini juga disimpan di toko yang dicentang (stoknya tidak berubah). --}}
                <div class="field-row" id="harga-toko-lain" style="border:1px solid #bce8f1; background:#f4fbfd; border-radius:6px; padding:10px 12px;">
                    <label style="margin-bottom:4px;">Terapkan harga baru juga ke toko:</label>
                    <div style="display:flex; flex-wrap:wrap; gap:14px;">
                        @foreach(\App\Services\SemuaToko::toko() as $tokoHarga)
                            @continue((int) $tokoHarga->id === tokoAktif())
                            <label style="font-weight:normal; margin:0; display:flex; align-items:center; gap:6px; cursor:pointer;">
                                <input type="checkbox" name="harga_toko_ids[]" value="{{ $tokoHarga->id }}" class="harga-toko-lain"> {{ $tokoHarga->name }}
                            </label>
                        @endforeach
                    </div>
                    <small style="color:var(--clr-muted);">Harga beli &amp; jual tiap barang di loading ini ikut disimpan di toko yang dicentang, seperti Ubah Harga. Stok toko itu tidak berubah. Pilihan diingat di perangkat ini.</small>
                </div>
                <script>
                  (function () {
                    var key = 'loadingHargaTokoLain';
                    var simpan = [];
                    try { simpan = JSON.parse(localStorage.getItem(key) || '[]'); } catch (e) {}
                    document.querySelectorAll('.harga-toko-lain').forEach(function (cb) {
                      cb.checked = simpan.indexOf(cb.value) !== -1;
                      cb.addEventListener('change', function () {
                        var v = [];
                        document.querySelectorAll('.harga-toko-lain:checked').forEach(function (c) { v.push(c.value); });
                        try { localStorage.setItem(key, JSON.stringify(v)); } catch (e) {}
                      });
                    });
                  })();
                </script>
                @endif
                <button type="button" class="btn-submit tambah" onclick="event.preventDefault(); submitForm();">
                    <i class="fa fa-check-circle"></i> {{ $default['page_name'] }}
                </button>
            @endif
            </div>

            {{ csrf_field() }}

           
        </div>
    </div>
</div>

<div id="toast-box"></div>

@if(canMenu('info.harga_beli'))
<div class="modal fade" id="modal-good">
    <div class="modal-dialog"><div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            <h4 class="modal-title"><i class="fa fa-plus"></i> Barang Baru</h4>
        </div>
        <div class="modal-body"><div class="col-sm-12">
            <div class="form-group"><label class="col-sm-4 control-label">Kategori</label><div class="col-sm-8">{!! Form::select('category_id', getCategories(), null, ['class'=>'form-control select2','style'=>'width:100%','id'=>'category_id']) !!}</div></div>
            <div class="form-group"><label class="col-sm-4 control-label">Jenis Barang</label><div class="col-sm-8">{!! Form::select('type_id', getGoodTypes(), null, ['class'=>'form-control select2','style'=>'width:100%','id'=>'type_id']) !!}</div></div>
            <div class="form-group"><label class="col-sm-4 control-label">Barcode</label><div class="col-sm-8">{!! Form::text('code', null, ['class'=>'form-control','id'=>'code']) !!}</div></div>
            <div class="form-group"><label class="col-sm-4 control-label">Nama Barang</label><div class="col-sm-8">{!! Form::text('name', null, ['class'=>'form-control','required'=>'required','id'=>'name']) !!}</div></div>
            <div class="form-group"><label class="col-sm-4 control-label">Brand / Merek</label><div class="col-sm-8">{!! Form::select('brand_id', getBrands(), null, ['class'=>'form-control select2','style'=>'width:100%','id'=>'brand_id']) !!}</div></div>
            <table class="ng-tbl">
                <thead><tr><th style="width:38%">Satuan</th><th>Harga Beli</th><th>Harga Jual</th><th style="width:30px"></th></tr></thead>
                <tbody id="ng-units"></tbody>
            </table>
            <button type="button" class="btn btn-default btn-sm" onclick="ngAddRow(true)"><i class="fa fa-plus"></i> Tambah satuan</button>
            <p class="help-block" style="margin-bottom:0;">
                Harga beli cukup diisi di satu satuan, satuan lain dihitung otomatis dari isinya.
                @if(\App\Services\SemuaToko::toko()->count() > 1) Satuan dan harga ini berlaku untuk semua toko. @endif
            </p>
        </div></div>
        <div class="modal-footer">
            <button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
            <button type="button" class="btn btn-success" onclick="event.preventDefault(); addNewGood();"><i class="fa fa-plus"></i> Tambah</button>
        </div>
    </div></div>
</div>
@endif

@if($fotoNota)
    @include('layout.good-loading.foto-nota-modal')
@endif

{!! Form::close() !!}

@section('js-addon')
@include('layout.good-loading.number-js')
@include('layout.good.price-check-js')
<script>
/* ═══════ STATE ═══════════════════════════════════════════════════════════ */
var next_idx        = 2;
var blank_idx       = 1;
var total_real_item = 0;
var total_good      = 0;
var group_map       = {};   /* good_id → { rows[], name, barcode, old_stock } */
var row_group       = {};   /* rowIdx  → good_id */
var group_order     = 0;
var group_parity    = {};   /* good_id → 'odd'|'even' */

/* ═══════ INIT ════════════════════════════════════════════════════════════ */
$(document).ready(function () {
    $('.select2').select2();
    $('#all_search').focus();
    $('#loading_date').datepicker({ autoclose:true, format:'yyyy-mm-dd', todayHighlight:true });
    $('#exp-1').datepicker({ autoclose:true, format:'yyyy-mm-dd', todayHighlight:true });
    /* "Diambil dari laci/kasir" hanya untuk 1111 Kas di Tangan */
    function toggleCashDrawer(){ $('#cash_drawer_row').toggle($('#payment').val()==='1111'); }
    $('#payment').on('change', toggleCashDrawer);
    toggleCashDrawer();
});

/* ═══════ BADGE ══════════════════════════════════════════════════════════ */
function updateBadge(){
    document.getElementById('badge-item-count').textContent = total_real_item + ' item';
}

/* ═══════════════════════════════════════════════════════════════════════
   REBUILD MERGE
   Kolom yang di-merge (rowspan) per grup barang:
     td-no, td-name, td-barcode, td-exp, td-old-stock, td-new-stock, td-act
   Cara kerja:
     - Baris PERTAMA grup → rowspan = jumlah baris, display tampil
     - Baris ke-2 dst    → td tersebut di-hide (display:none)
   ═══════════════════════════════════════════════════════════════════════ */
var MERGED_COLS = ['td-no-','td-name-','td-barcode-','td-exp-','td-old-stock-','td-new-stock-','td-act-'];

function rebuildGroupMerge(good_id) {
    if (!group_map[good_id]) return;
    var g        = group_map[good_id];
    var rows     = g.rows;
    if (!rows.length) return;
    var firstIdx = rows[0];
    var count    = rows.length;
    var parity   = group_parity[good_id] || 'odd';

    for (var ri = 0; ri < rows.length; ri++) {
        var idx = rows[ri];
        /* Stripe warna baris */
        $('#row-data-'+idx).removeClass('group-odd group-even').addClass('group-'+parity);

        for (var ci = 0; ci < MERGED_COLS.length; ci++) {
            var $cell = $('#'+MERGED_COLS[ci]+idx);
            if (ri === 0) {
                $cell.attr('rowspan', count).show();
            } else {
                $cell.hide();
            }
        }
    }

    /* Isi konten sel merged di baris pertama */
    if (!$('#td-no-'+firstIdx).text()) $('#td-no-'+firstIdx).text(total_good + 1);   /* grup digambar ulang (+ satuan): nomor tetap */
    renderNameCell(good_id);
    $('#barcode_display-'+firstIdx).text(g.barcode || '');
    $('#old_stock_display-'+firstIdx).text(g.old_stock !== '' ? g.old_stock : '—');
    refreshNewStock(good_id);
    renderUnitAdd(good_id);
}

/* Hitung stok baru = stok lama + total qty semua satuan x isi satuannya (stok dalam satuan dasar) */
function refreshNewStock(good_id) {
    if (!group_map[good_id]) return;
    var rows  = group_map[good_id].rows;
    var first = rows[0];
    var old   = parseFloat(group_map[good_id].old_stock) || 0;
    var qty   = 0;
    for (var i = 0; i < rows.length; i++) {
        qty += (numParse($('#quantity-'+rows[i]).val()) || 0) * (parseFloat($('#base_qty-'+rows[i]).val()) || 1);
    }
    var nv = numRound(old + qty);
    $('#new_stock-'+first).val(nv);
    $('#new_stock_display-'+first).text(nv);
}

/* ═══════ BUILD ROW HTML ═════════════════════════════════════════════════ */
var _uopts = '<option value="">Pilih satuan</option>'
    @foreach(getUnits() as $uid => $uname)
    + '<option value="{{ $uid }}">{{ addslashes($uname) }}</option>'
    @endforeach
;
var _sup = @if(canMenu('info.harga_beli')) true @else false @endif;
var _canEditName = @if(isset($canEditName) && $canEditName) true @else false @endif;   /* ubah nama barang (klik nama) */
/* Isi, dasar & nama tiap satuan (units.quantity, units.base). Harga beli satuan = harga beli dasar
   barang (per kg/pcs, group_map[gid].dasar) x isi satuan; lihat App\Services\HargaBeliDasar. */
var _unitInfo = {!! json_encode((object) \App\Models\Unit::get(['id', 'name', 'code', 'quantity', 'base'])->mapWithKeys(fn ($u) => [$u->id => ['q' => (float) $u->quantity, 'b' => $u->base, 'n' => $u->name . ' (' . $u->code . ')']])->all(), JSON_HEX_TAG) !!};
var BATAS_DASAR = {{ (float) \App\Services\HargaBeliDasar::batasPersen() }};   /* % perubahan harga dasar yang harus dikonfirmasi; 0 = tidak */
function unitQty(uid){ var u=_unitInfo[uid]; return u && u.q>0 ? u.q : 0; }
function unitBase(uid){ var u=_unitInfo[uid]; return u ? $.trim(String(u.b||'')).toLowerCase() : ''; }
function unitName(uid){ var u=_unitInfo[uid]; return u ? u.n : ''; }
function rowUnitName(i){ return unitName($('#unit-'+i).val()); }

function buildRow(i) {
    var ps = _sup ? '' : ' style="display:none"';
    return '<tr id="row-data-'+i+'" class="group-odd">'
    +'<input type="hidden" name="base_qtys[]" id="base_qty-'+i+'">'
    /* MERGED */
    +'<td class="col-no td-merged td-no"   id="td-no-'+i+'"        rowspan="1"></td>'
    +'<td class="col-name td-merged"        id="td-name-'+i+'"      rowspan="1">'
    +  '<div class="cell-txt'+(_canEditName?' name-click':'')+'" id="name_display-'+i+'"'+(_canEditName?' title="Klik untuk mengubah nama"':'')+'></div>'
    +  '<input type="hidden" name="names[]"      id="name-'+i+'">'
    +  '<input type="hidden" name="name_temps[]" id="name_temp-'+i+'">'
    +  '<input type="hidden" name="name_changed[]" id="name_changed-'+i+'" value="0">'
    /* nama/kode barang di nota distributor (window.ntnLoading.fill): jadi alias saat disimpan */
    +  '<input type="hidden" name="nota_names[]" id="nota_name-'+i+'">'
    +  '<input type="hidden" name="nota_codes[]" id="nota_code-'+i+'">'
    +  '<input type="hidden" name="nota_unit_qtys[]" id="nota_unit_qty-'+i+'">'
    +  '<input type="hidden" name="nota_qtys[]" id="nota_qty-'+i+'">'
    +'</td>'
    +'<td class="col-barcode td-merged"     id="td-barcode-'+i+'"   rowspan="1">'
    +  '<div class="cell-txt sm" id="barcode_display-'+i+'"></div>'
    +  '<input type="hidden" name="barcodes[]" id="barcode-'+i+'">'
    +'</td>'
    +'<td class="col-exp td-merged"         id="td-exp-'+i+'"       rowspan="1">'
    +  '<input type="text" class="fc" name="exp_dates[]" id="exp-'+i+'" placeholder="yyyy-mm-dd">'
    +'</td>'
    /* PER SATUAN */
    +'<td class="col-qty"><input type="text" class="fc" name="quantities[]" id="quantity-'+i+'"'
    +' onchange="editPrice('+i+')" onkeypress="editPrice('+i+')" onkeyup="editPrice('+i+')"></td>'
    /* satuan hanya tampilan; satuan lain ditambah lewat "+ satuan" (renderUnitAdd) */
    +'<td class="col-unit"><input type="hidden" name="units[]" id="unit-'+i+'">'
    +  '<div class="cell-txt sm" id="unit_display-'+i+'"></div><div class="unit-add" id="unit_add-'+i+'"></div></td>'
    /* MERGED stok */
    +'<td class="col-stock td-merged" id="td-old-stock-'+i+'" rowspan="1">'
    +  '<div class="cell-txt sm" id="old_stock_display-'+i+'">—</div>'
    +  '<input type="hidden" name="old_stocks[]" id="old_stock-'+i+'">'
    +'</td>'
    +'<td class="col-stock td-merged" id="td-new-stock-'+i+'" rowspan="1">'
    +  '<div class="cell-txt sm" id="new_stock_display-'+i+'">—</div>'
    +  '<input type="hidden" name="new_stocks[]" id="new_stock-'+i+'">'
    +'</td>'
    /* Harga */
    +'<td class="col-price"'+ps+'><input type="text" class="fc" name="prices[]"       id="price-'+i+'"       onchange="editBuyPrice('+i+')" onkeyup="editBuyPrice('+i+')"></td>'
    +'<td class="col-price"'+ps+'><input type="text" class="fc" name="total_prices[]" id="total_price-'+i+'" readonly></td>'
    +'<td class="col-price"'+ps+'><input type="text" class="fc" name="sell_prices[]"  id="sell_price-'+i+'" oninput="checkRowPrice('+i+')"></td>'
    +'<td class="col-change"'+ps+' id="price_info-'+i+'"></td>'
    /* MERGED action */
    +'<td class="col-act td-merged" id="td-act-'+i+'" rowspan="1">'
    +  '<button type="button" class="btn-delete" onclick="deleteGroup('+i+')" title="Hapus"><i class="fa fa-trash"></i></button>'
    +'</td>'
    +'</tr>';
}

/* ═══════ FILL ITEM — dipanggil sekali per satuan ════════════════════════ */
function fillItem(good, _u, idx, total) {
    if (!good || good.length===0) { alert('Barang tidak ditemukan'); return; }
    var gid    = String(good.id);
    var isFirst = idx===0;
    var isLast  = idx===total;

    if (isFirst) {
        if (group_map[gid]) {
            notify('Barang "'+good.name+'" sudah ada.', 'warning');
            return;
        }
        group_parity[gid] = (group_order%2===0)?'odd':'even';
        group_order++;
        var gp = good.getPcsSellingPrice, d0 = numParse(gp.base_buy_price)/(numParse(gp.base_qty)||1);
        /* dasar: harga beli per kg/pcs sekarang di form; dasar_lama: di master; acuan: baris yang terakhir diketik */
        group_map[gid] = { rows:[], name:good.name, barcode:good.code, old_stock:good.old_stock,
                           dasar:d0, dasar_lama:d0, per:(_unitInfo[gp.unit_id]||{}).b || 'satuan dasar', acuan:null };
        total_real_item++; updateBadge();
    }

    var ri;
    if (isFirst) {
        ri = blank_idx;
    } else {
        ri = next_idx++;
        $('#row-data-'+blank_idx).after(buildRow(ri));
        $('#exp-'+ri).datepicker({autoclose:true,format:'yyyy-mm-dd',todayHighlight:true});
    }

    group_map[gid].rows.push(ri);
    row_group[ri] = gid;
    populateRow(ri, good);

    if (isLast) {
        rebuildGroupMerge(gid);
        total_good++;
        var ni = next_idx++;
        $('#table-transaction').prepend(buildRow(ni));
        $('#exp-'+ni).datepicker({autoclose:true,format:'yyyy-mm-dd',todayHighlight:true});
        blank_idx = ni;
    }
}

function populateRow(ri, good) {
    var gps = good.getPcsSellingPrice;
    $('#name-'+ri).val(good.id);
    $('#name_temp-'+ri).val(good.name);
    $('#barcode-'+ri).val(good.code);
    $('#old_stock-'+ri).val(good.old_stock);
    $('#new_stock-'+ri).val(parseFloat(good.old_stock)||0);
    $('#base_qty-'+ri).val(gps.unit_qty);
    $('#quantity-'+ri).val(0);   /* default 0: isi manual; 0 tetap boleh (mis. hanya ganti harga, stok tetap) */
    $('#price-'+ri).val(numFmt(group_map[row_group[ri]].dasar*numParse(gps.unit_qty)));
    $('#sell_price-'+ri).val(numFmt(gps.selling_price));
    $('#unit-'+ri).val(gps.unit_id);
    $('#unit_display-'+ri).text(rowUnitName(ri));
    changePriceByUnit(ri);
    editPrice(ri);
}

/* ═══════ TAMBAH SATUAN KE BARANG DI TABEL ═══════════════════════════════
   "+ satuan" di baris terakhir tiap barang: pilih satuan yang belum dipunyai barang itu
   (sejenis: kg dengan kg, pcs dengan pcs) → jadi baris baru, harga beli = harga dasar x isi,
   harga jual diisi manual. Satuannya baru dibuat (untuk semua toko) saat loading disimpan;
   jumlah boleh 0 kalau hanya ingin menambah satuan.
   ═══════════════════════════════════════════════════════════════════════ */
function lastRowOfGroup(gid){
    var last=null;
    $.each(group_map[gid].rows, function(_, ri){ if(last===null || $('#row-data-'+ri).index()>$('#row-data-'+last).index()) last=ri; });
    return last;
}

function availableUnits(gid){
    var used={}, bases={}, out=[];
    $.each(group_map[gid].rows, function(_, ri){ var u=$('#unit-'+ri).val(); used[u]=true; bases[unitBase(u)]=true; });
    for(var id in _unitInfo){ if(!used[id] && unitQty(id)>0 && bases[unitBase(id)]) out.push(id); }
    return out.sort(function(a,b){ return unitQty(a)-unitQty(b); });
}

function renderUnitAdd(gid){
    var g=group_map[gid];
    if(!g) return;
    $.each(g.rows, function(_, ri){
        var $c=$('#unit_add-'+ri).empty();
        if(g.baru && g.baru[ri]) $c.append('<span class="unit-new">baru</span> <a href="#" class="unit-del" data-i="'+ri+'" title="Batal menambah satuan ini">hapus</a>');
    });
    if(_sup && availableUnits(gid).length)
        $('#unit_add-'+lastRowOfGroup(gid)).append(' <a href="#" class="unit-plus" data-gid="'+gid+'" title="Tambah satuan lain untuk barang ini">+ satuan</a>');
}

function addUnitRow(gid, uid){
    var g=group_map[gid], ri=next_idx++;
    $('#row-data-'+lastRowOfGroup(gid)).after(buildRow(ri));
    g.rows.push(ri);
    row_group[ri]=gid;
    (g.baru=g.baru||{})[ri]=true;
    populateRow(ri, { id:gid, name:g.name, code:g.barcode, old_stock:g.old_stock,
                      getPcsSellingPrice:{ unit_id:uid, unit_qty:unitQty(uid), selling_price:0 } });
    $('#name_changed-'+ri).val($('#name_changed-'+g.rows[0]).val());
    rebuildGroupMerge(gid);
    return ri;
}

function removeUnitRow(ri){
    var gid=row_group[ri], g=group_map[gid];
    if(!g || !g.baru || !g.baru[ri]) return;
    $('#row-data-'+ri).remove();
    delete row_group[ri]; delete g.baru[ri];
    g.rows=$.grep(g.rows, function(r){ return r!==ri; });
    if(g.acuan===ri) g.acuan=null;
    rebuildGroupMerge(gid);
    changeTotal();
}

$(document).on('click', '.unit-del', function(e){ e.preventDefault(); removeUnitRow(parseInt($(this).data('i'),10)); });
$(document).on('click', '.unit-plus', function(e){
    e.preventDefault();
    var gid=String($(this).data('gid')), $c=$(this).closest('.unit-add');
    var $s=$('<select style="width:100%"><option value=""></option></select>');
    $.each(availableUnits(gid), function(_, id){ $s.append($('<option>').val(id).text(unitName(id))); });
    $c.empty().append($s);
    $s.select2({ placeholder:'Pilih satuan...', dropdownAutoWidth:true, width:'100%' })
      .on('select2:close', function(){
          setTimeout(function(){       /* sesudah pilihan (kalau ada) masuk ke select */
              var uid=$s.val();
              if($s.data('select2')) $s.select2('destroy');
              if(!group_map[gid]) return;
              if(!uid){ renderUnitAdd(gid); return; }
              var ri=addUnitRow(gid, uid);
              notify('Satuan '+unitName(uid)+' ditambahkan. Isi harga jualnya; jumlah boleh 0. Tersimpan bersama loading.', 'info');
              focusCtl(document.getElementById('quantity-'+ri));
          }, 0);
      }).select2('open');
});

/* ═══════ DELETE GROUP ═══════════════════════════════════════════════════ */
function deleteGroup(anyRowIdx) {
    anyRowIdx = parseInt(anyRowIdx);
    var gid = row_group[anyRowIdx];
    if (!gid) return;
    if (!confirm('Hapus "'+group_map[gid].name+'" beserta semua satuannya?')) return;
    var rows = group_map[gid].rows.slice();
    for (var i=0;i<rows.length;i++) { $('#row-data-'+rows[i]).remove(); delete row_group[rows[i]]; }
    delete group_map[gid]; delete group_parity[gid];
    total_real_item=Math.max(0,total_real_item-1);
    total_good=Math.max(0,total_good-1);
    updateBadge(); changeTotal();
    var n=1;
    for (var g in group_map) {
        if (group_map[g].rows.length) $('#td-no-'+group_map[g].rows[0]).text(n++);
    }
    total_good=n-1;
}

/* ═══════ PENCARIAN TERPADU (barcode + nama barang) ═══════════════════════
   - Angka saja (>= 6 digit) dianggap barcode: dicoba langsung. Cocok -> langsung masuk tabel
     (fokus tetap di kolom cari agar bisa scan terus). Tidak cocok -> dicari sebagai keyword.
   - Selain itu dianggap keyword: hasil tampil di panel dan bisa dicentang beberapa sekaligus.
   - Jumlah barang yang baru ditambahkan = 0, harus diisi manual (menghindari salah loading).
   ═══════════════════════════════════════════════════════════════════════ */
var URL_BARCODE = "{!! url($role.'/good/searchByBarcode/') !!}/";
var URL_KEYWORD = "{!! url($role.'/good/searchForLoading/') !!}/";   /* ringan: id, nama, barcode, maks. 50 */
var URL_BYID    = "{!! url($role.'/good/searchById/') !!}/";

var sr = { timer:null, seq:0, items:[], active:-1, open:false, query:'', adding:false, queue:[], xhr:null };

/* satu pencarian saja yang berjalan: pencarian lama dibatalkan saat mengetik lagi */
function searchAjax(url, handlers){
    if (sr.xhr && sr.xhr.readyState !== 4) sr.xhr.abort();
    sr.xhr = $.ajax($.extend({ url:url }, handlers));
    return sr.xhr;
}

function focusSearch(){ $('#all_search').focus().select(); }
function isBarcodeLike(v){ return /^\d{6,}$/.test(v); }

function notify(msg, type){
    var $t = $('<div class="toast-item ' + (type || 'info') + '"></div>').text(msg);
    $('#toast-box').append($t);
    setTimeout(function(){ $t.fadeOut(300, function(){ $t.remove(); }); }, 3800);
}

function onSearchInput(){
    clearTimeout(sr.timer);
    var v = $.trim($('#all_search').val());
    sr.seq++; if (sr.xhr) sr.xhr.abort();
    if (!v || isBarcodeLike(v)) { closeResults(); return; }    /* barcode: tunggu Enter dari scanner */
    /* Pencarian ke server HANYA saat Enter (atau panah bawah), bukan tiap huruf */
    showPanel();
    sr.items = []; sr.active = -1; sr.query = '';
    $('#sr-info').text('');
    $('#sr-list').html('<div class="sr-state">Tekan Enter untuk mencari "' + esc(v) + '"</div>');
    updateSrFoot();
}

function runSearch(v, viaEnter){
    clearTimeout(sr.timer);
    var seq = ++sr.seq;
    if (isBarcodeLike(v)) {
        searchAjax(URL_BARCODE + encodeURIComponent(v), {
            success: function(r){
                if (seq !== sr.seq) return;
                if (r && r.good && r.good.id) addGoods([String(r.good.id)], { focusQty:false });
                else keywordSearch(v, seq, viaEnter);
            },
            error: function(){ if (seq === sr.seq) keywordSearch(v, seq, viaEnter); }
        });
    } else {
        keywordSearch(v, seq, viaEnter);
    }
}

function keywordSearch(v, seq, viaEnter){
    showPanel();
    $('#sr-info').text('');
    $('#sr-list').html('<div class="sr-state"><i class="fa fa-spinner fa-spin"></i> Mencari...</div>');
    searchAjax(URL_KEYWORD + encodeURIComponent(v), {
        success: function(res){ if (seq === sr.seq) renderResults(res.goods || [], v, viaEnter); },
        error: function(){
            if (seq !== sr.seq) return;
            $('#sr-list').html('<div class="sr-state" style="color:#DC2626">Gagal mengambil data.</div>');
        }
    });
}

function renderResults(list, v, viaEnter){
    sr.query  = v;
    sr.items  = [];
    for (var i = 0; i < list.length; i++) {
        var id = String(list[i].id);
        sr.items.push({ id:id, name:list[i].name, code:list[i].code || '', exists:!!group_map[id], checked:false });
    }

    if (!sr.items.length) {
        sr.active = -1;
        $('#sr-list').html('<div class="sr-state">Tidak ada hasil untuk "' + esc(v) + '".</div>');
        $('#sr-info').text('0 hasil');
        updateSrFoot();
        return;
    }

    // Enter + hanya 1 hasil yang bisa ditambah -> langsung masuk tabel
    var avail = $.grep(sr.items, function(it){ return !it.exists; });
    if (viaEnter && sr.items.length === 1 && avail.length === 1) {
        addGoods([avail[0].id], { focusQty:true, fromPanel:true });
        return;
    }

    sr.active = -1;
    for (var k = 0; k < sr.items.length; k++) { if (!sr.items[k].exists) { sr.active = k; break; } }
    paintResults();
}

function paintResults(){
    var scroll = $('#sr-list').scrollTop();
    var h = '';
    for (var i = 0; i < sr.items.length; i++) {
        var it = sr.items[i];
        h += '<div class="sr-item' + (it.exists ? ' disabled' : '') + (it.checked ? ' checked' : '') + (i === sr.active ? ' active' : '') + '" data-i="' + i + '">'
           +   '<input type="checkbox" tabindex="-1"' + (it.checked ? ' checked' : '') + (it.exists ? ' disabled' : '') + '>'
           +   '<span class="sr-name">' + esc(it.name) + '</span>'
           +   (it.code ? '<span class="sr-code">' + esc(it.code) + '</span>' : '')
           +   (it.exists ? '<span class="sr-tag">Sudah ada</span>' : '')
           + '</div>';
    }
    $('#sr-list').html(h).scrollTop(scroll);
    $('#sr-info').text(sr.items.length >= 50 ? '50+ hasil, ketik lebih spesifik' : sr.items.length + ' hasil');
    updateSrFoot();

    var el = $('#sr-list .sr-item.active')[0];
    if (el && el.scrollIntoView) { el.scrollIntoView({ block:'nearest' }); }
}

function updateSrFoot(){
    var n = checkedIds().length;
    $('#sr-count').text(n);
    $('#sr-add').toggleClass('is-empty', n === 0);
}

function checkedIds(){
    var ids = [];
    for (var i = 0; i < sr.items.length; i++) { if (sr.items[i].checked && !sr.items[i].exists) ids.push(sr.items[i].id); }
    return ids;
}

function toggleCheck(i, force){
    if (sr.adding) return;
    var it = sr.items[i];
    if (!it || it.exists) return;
    it.checked = (force === undefined) ? !it.checked : force;
    $('#sr-list .sr-item').eq(i).toggleClass('checked', it.checked).find('input').prop('checked', it.checked);
    updateSrFoot();
}

function setActive(i){
    sr.active = i;
    var $it = $('#sr-list .sr-item').removeClass('active').eq(i).addClass('active');
    if ($it[0] && $it[0].scrollIntoView) $it[0].scrollIntoView({ block:'nearest' });
}

function moveActive(d){
    var i = sr.active;
    while (true) {
        i += d;
        if (i < 0 || i >= sr.items.length) return;
        if (!sr.items[i].exists) { setActive(i); return; }
    }
}

function srCheckAll(){
    if (sr.adding) return;
    for (var i = 0; i < sr.items.length; i++) { if (!sr.items[i].exists) sr.items[i].checked = true; }
    paintResults();
}

function srAddChecked(){
    if (sr.adding) return;                       // cegah klik ganda
    var ids = checkedIds();
    if (!ids.length) {
        var it = sr.items[sr.active];
        if (it && !it.exists) ids = [it.id];
    }
    if (ids.length) addGoods(ids, { focusQty:true, fromPanel:true });
}

function showPanel(){ sr.open = true; $('#sr-panel').show(); }
function closeResults(){ sr.open = false; sr.items = []; sr.active = -1; sr.query = ''; $('#sr-panel').hide(); }

function handleSearchEnter(){
    clearTimeout(sr.timer);
    if (sr.adding && sr.open) return;
    var v = $.trim($('#all_search').val());
    if (!v) return;
    if (!sr.open || sr.query !== v) { runSearch(v, true); return; }

    var ids = checkedIds();
    if (!ids.length) {
        var it = sr.items[sr.active];
        if (!it) return;
        if (it.exists) { notify('"' + it.name + '" sudah ada di tabel', 'warning'); flashGroup(it.id); return; }
        ids = [it.id];
    }
    addGoods(ids, { focusQty:true, fromPanel:true });
}

function onSearchKeydown(e){
    var k = e.keyCode;
    if (k === 13) { e.preventDefault(); handleSearchEnter(); return; }

    var val = $.trim($('#all_search').val());

    if (!sr.open) {
        if (k === 40 || k === 38) {
            e.preventDefault();
            if (e.repeat) return;                 // tombol ditahan tidak boleh terus berpindah
            if (k === 40) {
                if (val) runSearch(val, false);   // ada teks -> cari
                else focusFirstRow();             // kosong -> turun ke tabel
            }
        } else if (k === 27) { $('#all_search').val(''); }
        return;
    }

    if (k === 40 && !sr.items.length && val && !sr.adding) {   // panel petunjuk: panah bawah = cari
        e.preventDefault();
        if (!e.repeat) runSearch(val, false);
        return;
    }

    if (k === 40 || k === 38) {
        e.preventDefault();
        if (sr.adding) return;
        if (e.shiftKey) toggleCheck(sr.active, true);
        moveActive(k === 40 ? 1 : -1);
    } else if (k === 45) {                       // Insert
        e.preventDefault();
        toggleCheck(sr.active);
    } else if (k === 27) {                       // Esc
        e.preventDefault();
        if (!sr.adding) closeResults();
    }
}

/* ═══════ TAMBAH KE TABEL (dengan antrian + indikator loading) ═══════════ */
function setBusy(on, fromPanel){
    $('#sr-busy').toggle(!!on);
    if (fromPanel !== undefined) {
        $('#sr-panel').toggleClass('busy', !!(on && fromPanel));
        $('#sr-add').toggleClass('loading', !!(on && fromPanel)).prop('disabled', !!(on && fromPanel));
        $('#sr-add .sr-lbl').text(on && fromPanel ? 'Menambahkan...' : 'Tambahkan');
    }
}

function addGoods(ids, opts){
    opts = opts || {};
    if (!ids || !ids.length) return;
    if (opts.fromPanel && sr.adding) return;     // klik/Enter ganda dari panel diabaikan

    sr.queue.push({ ids:ids, opts:opts });
    $('#all_search').val('');                    // siap untuk scan berikutnya
    if (!sr.adding) processQueue();
    else setBusy(true);
}

function processQueue(){
    var job = sr.queue.shift();
    if (!job) { sr.adding = false; setBusy(false, false); return; }

    sr.adding = true;
    sr.seq++;                                    // batalkan pencarian yang masih berjalan
    setBusy(true, !!job.opts.fromPanel);

    var calls = [];
    $.each(job.ids, function(_, id){
        var d = $.Deferred();
        $.ajax({ url: URL_BYID + id })
            .done(function(res){ d.resolve(res); })
            .fail(function(){ d.resolve(null); });
        calls.push(d.promise());
    });

    $.when.apply($, calls).done(function(){
        var results = (calls.length === 1) ? [arguments[0]] : Array.prototype.slice.call(arguments);
        var added = [], dup = [], minus = [], failed = 0;

        try {
            for (var n = 0; n < results.length; n++) {
                var res = results[n];
                if (!res || !res.units || !res.units.length) { failed++; continue; }
                var r = res.units, gid = String(r[0].good_id);

                if (group_map[gid]) { dup.push(r[0].name); flashGroup(gid); continue; }

                for (var i = 0; i < r.length; i++) {
                    var gps = { unit_id:r[i].unit_id, unit_qty:r[i].unit_qty, base_buy_price:r[i].good_base_buy_price, base_qty:r[i].good_base_qty, selling_price:r[i].selling_price };
                    fillItem({ id:r[i].good_id, name:r[i].name, code:r[i].code, getPcsSellingPrice:gps, old_stock:r[i].stock }, -1, i, r.length - 1);
                }
                added.push(gid);
                if (parseFloat(r[0].stock) < 0) minus.push(r[0].name);
            }
        } catch (err) {
            notify('Terjadi kesalahan saat menambahkan barang', 'error');
            if (window.console) console.error(err);
        }

        closeResults();

        if (added.length) notify(added.length + ' barang ditambahkan. Tekan panah bawah untuk mengisi jumlah (0 = hanya ubah harga, stok tetap).', 'success');
        if (dup.length)   notify('Sudah ada: ' + dup.join(', '), 'warning');
        if (minus.length) notify('Stok minus, lakukan stock opname: ' + minus.join(', '), 'warning');
        if (failed)       notify(failed + ' barang gagal diambil', 'error');

        if (sr.queue.length) { processQueue(); return; }   // masih ada antrian (mis. scan beruntun)

        sr.adding = false;
        setBusy(false, false);

        focusSearch();                                // fokus tetap di cari -> bisa langsung cari/scan lagi; tekan panah bawah untuk ke tabel
    });
}

function focusQtyOfGroup(gid){
    var g = group_map[String(gid)];
    if (!g || !g.rows.length) { focusSearch(); return; }
    var el = document.getElementById('quantity-' + g.rows[0]);
    if (el) { el.focus(); if (el.scrollIntoView) el.scrollIntoView({ block:'nearest' }); }
}

function flashGroup(gid){
    var g = group_map[String(gid)];
    if (!g) return;
    var $rows = $();
    for (var i = 0; i < g.rows.length; i++) { $rows = $rows.add($('#row-data-' + g.rows[i])); }
    $rows.addClass('flash');
    setTimeout(function(){ $rows.removeClass('flash'); }, 1500);
    if ($rows[0] && $rows[0].scrollIntoView) $rows[0].scrollIntoView({ block:'nearest' });
}

/* ═══════ KEYBOARD DI TABEL ═══════════════════════════════════════════════
   Enter / Shift+Enter  : kolom berikutnya / sebelumnya (Jumlah -> Harga Beli -> Harga Jual -> baris berikutnya)
   Panah atas/bawah     : baris atas / bawah di kolom yang sama
   Panah kiri/kanan     : kolom sebelah (Jumlah, Harga Beli, Harga Jual) saat isi kolom terblok / kursor di tepi
   Esc                  : kembali ke kolom cari
   Alt+Delete           : hapus barang di baris ini
   ═══════════════════════════════════════════════════════════════════════ */
var FLOW_TYPES = ['quantity', 'price', 'sell_price'];
var ROW_TYPES  = ['quantity', 'price', 'sell_price'];

function dataRows(){
    return $('#table-transaction tr').filter(function(){
        return /^row-data-\d+$/.test(this.id) && this.id !== 'row-data-' + blank_idx;
    });
}

function ctl($tr, type){
    var el = $tr.find('[id^="' + type + '-"]')[0];
    if (!el || el.readOnly || !$(el).is(':visible')) return null;
    return el;
}

function focusCtl(el){
    if (!el) return false;
    el.focus();
    if (el.scrollIntoView) el.scrollIntoView({ block:'nearest' });
    return true;
}

function focusFirstRow(){
    var $rows = dataRows();
    if (!$rows.length) { notify('Belum ada barang di tabel', 'info'); return; }
    focusCtl(ctl($rows.eq(0), 'quantity'));
}

function visibleTypes($tr, types){
    var out = [];
    for (var i = 0; i < types.length; i++) { if (ctl($tr, types[i])) out.push(types[i]); }
    return out;
}

function moveFlow(idx, type, dir){
    var $tr = $('#row-data-' + idx);
    var flow = visibleTypes($tr, FLOW_TYPES);
    var cur  = flow.indexOf(type);
    var $rows = dataRows(), ri = $rows.index($tr);

    if (dir > 0) {
        if (cur + 1 < flow.length) { focusCtl(ctl($tr, flow[cur + 1])); return; }
        // akhir baris: lanjut ke baris berikutnya, jika sudah paling bawah kembali ke kolom cari
        if (ri + 1 >= $rows.length) { focusSearch(); return; }
        focusCtl(ctl($rows.eq(ri + 1), 'quantity'));
    } else {
        if (cur - 1 >= 0) { focusCtl(ctl($tr, flow[cur - 1])); return; }
        var $prev = $rows.eq(ri - 1);
        if (ri - 1 < 0 || !$prev.length) { focusSearch(); return; }
        var pf = visibleTypes($prev, FLOW_TYPES);
        focusCtl(ctl($prev, pf[pf.length - 1] || 'quantity'));
    }
}

function moveVertical(idx, type, d){
    var $rows = dataRows(), ri = $rows.index($('#row-data-' + idx)) + d;
    if (ri < 0) { focusSearch(); return; }
    if (ri >= $rows.length) return;
    focusCtl(ctl($rows.eq(ri), type));
}

function moveHorizontal(idx, type, d){
    var $tr = $('#row-data-' + idx);
    var types = visibleTypes($tr, ROW_TYPES), p = types.indexOf(type) + d;
    if (p >= 0 && p < types.length) focusCtl(ctl($tr, types[p]));
}

function handleTableKey(e, t, type, idx){
    var k = e.keyCode;

    if (k === 27) { e.preventDefault(); focusSearch(); return; }                                // Esc
    if (e.altKey && k === 46) { e.preventDefault(); deleteGroup(idx); return; }                // Alt+Delete
    if (type === 'exp') return;                                                                 // tanggal: ketik manual / Tab

    if (e.repeat && (k === 13 || (k >= 37 && k <= 40))) { e.preventDefault(); return; }         // tombol ditahan: 1 langkah saja

    if (k === 13 && type === 'quantity' && isBarcodeLike($.trim(t.value))) {
        /* barcode ter-scan saat kursor masih di kolom Jumlah: jangan jadi qty jutaan,
           kembalikan jumlah lama dan cari barcodenya */
        e.preventDefault(); e.stopPropagation();
        var code = $.trim(t.value);
        t.value = (t._prev !== undefined) ? t._prev : 0;
        editPrice(idx);
        notify('Barcode ' + code + ' ter-scan di kolom Jumlah: dipindah ke kolom cari.', 'warning');
        $('#all_search').val(code).focus();
        runSearch(code, true);
        return;
    }

    if (k === 13) { e.preventDefault(); e.stopPropagation(); moveFlow(idx, type, e.shiftKey ? -1 : 1); return; }

    if (k === 40 || k === 38) { e.preventDefault(); moveVertical(idx, type, k === 40 ? 1 : -1); return; }

    if (k === 39 || k === 37) {
        var len = t.value.length, s = t.selectionStart, en = t.selectionEnd;
        var all = (s === 0 && en === len);
        if (k === 39 && (all || (s === len && en === len))) { e.preventDefault(); moveHorizontal(idx, type, 1); }
        if (k === 37 && (all || (s === 0 && en === 0)))     { e.preventDefault(); moveHorizontal(idx, type, -1); }
    }
}

function keyboardSubmit(){
    if (total_real_item === 0) { notify('Belum ada barang di tabel', 'warning'); focusSearch(); return; }
    var z = countZeroQty();
    var msg = 'Simpan data ini?' + (z ? '\n\n' + z + ' barang berjumlah 0: hanya harga yang diperbarui, stok tetap.' : '');
    if (!confirm(msg)) return;
    if ($('.btn-submit.tambah').length) submitForm();
    else if ($('.btn-submit.edit').length) $('.btn-submit.edit').click();
}

/* Jumlah 0 diperbolehkan (mis. ganti harga massal, stok tetap) -> hanya dihitung untuk info */
function countZeroQty(){
    var n = 0;
    $('#table-transaction tr').each(function(){
        var m = /^row-data-(\d+)$/.exec(this.id);
        if (!m) return;
        var idx = parseInt(m[1], 10);
        if (!row_group[idx]) return;
        if ((numParse($('#quantity-' + idx).val()) || 0) <= 0) n++;
    });
    return n;
}

$(document).ready(function(){
    // Keyboard tabel (fase capture agar tidak terblokir script lain)
    document.addEventListener('keydown', function(e){
        var t = e.target;
        if (!t || !t.closest || !t.closest('#table-transaction')) return;
        if (t.tagName !== 'INPUT') return;
        var m = /^(quantity|price|sell_price|exp)-(\d+)$/.exec(t.id);
        if (!m) return;
        handleTableKey(e, t, m[1], parseInt(m[2], 10));
    }, true);

    // Isi kolom otomatis terblok saat fokus (klik maupun keyboard)
    $(document).on('focus', '#table-transaction input.fc', function(){
        if (/^exp-/.test(this.id)) return;
        var el = this;
        el._prev = el.value;      /* untuk dikembalikan kalau barcode ter-scan ke kolom Jumlah */
        el._sel = true;
        el.select();
        setTimeout(function(){ el.select(); }, 0);
    });
    $(document).on('mouseup', '#table-transaction input.fc', function(e){
        if (this._sel) { this._sel = false; e.preventDefault(); }
    });

    // klik di luar panel = tutup
    $(document).on('mousedown', function(e){
        if (!$(e.target).closest('#sr-wrap').length && !sr.adding) closeResults();
    });
    // klik di panel tidak boleh memindahkan fokus dari kolom cari
    $('#sr-panel').on('mousedown', function(e){ e.preventDefault(); });
    $('#sr-list').on('click', '.sr-item', function(){ if (sr.adding) return; var i = parseInt($(this).data('i'), 10); sr.active = i; toggleCheck(i); });
    $('#sr-list').on('dblclick', '.sr-item', function(){
        if (sr.adding) return;
        var it = sr.items[parseInt($(this).data('i'), 10)];
        if (it && !it.exists) addGoods([it.id], { focusQty:true, fromPanel:true });
    });

    // Shortcut global
    $(document).on('keydown', function(e){
        var tag = (e.target.tagName || '').toLowerCase();
        var typing = tag === 'input' || tag === 'textarea' || tag === 'select' || e.target.isContentEditable;
        if (e.keyCode === 113) { e.preventDefault(); focusSearch(); }                       // F2 -> cari
        else if (e.keyCode === 114) { e.preventDefault(); focusFirstRow(); }                // F3 -> tabel
        else if (e.key === '/' && !typing) { e.preventDefault(); focusSearch(); }           // /
        else if (e.ctrlKey && e.keyCode === 13) { e.preventDefault(); keyboardSubmit(); }   // Ctrl+Enter
    });

});


/* ═══════ UBAH NAMA BARANG ════════════════════════════════════════════════
   Klik nama barang (atau F4 saat fokus di baris) -> kolom nama bisa diedit.
   Enter = simpan lalu terkunci lagi. Esc / klik di luar = batal.
   Shift+Enter = baris baru. Terkunci kembali sampai nama diklik lagi.
   ═══════════════════════════════════════════════════════════════════════ */
var URL_RENAME = null;   // Isi bila sudah ada endpoint penyimpanan nama ke master barang, mis. "{!! url($role.'/good/updateName') !!}"
                         // (POST: good_id, name). Bila null, nama baru dikirim saat form disimpan lewat name_temps[] + name_changed[] (=1).
var nameEdit = { gid:null, saving:false };

function renderNameCell(gid){
    var g = group_map[String(gid)];
    if (!g || !g.rows.length) return;
    var count = g.rows.length;
    $('#name_display-' + g.rows[0]).html(
        esc(g.name)
        + (count > 1 ? '<small>' + count + ' satuan</small>' : '')
        + (g.renamed ? '<small class="renamed-tag">nama diubah</small>' : '')
    );
}

function startNameEdit(gid){
    if (!_canEditName || nameEdit.gid || sr.adding) return;
    var g = group_map[String(gid)];
    if (!g) return;

    var $div = $('#name_display-' + g.rows[0]);
    var $ta  = $('<textarea class="fc name-edit" rows="2" maxlength="255"></textarea>').val(g.name);
    nameEdit.gid = String(gid);
    nameEdit.saving = false;
    $div.hide().after($ta);

    $ta.on('keydown', function(e){
        if (e.keyCode === 13 && !e.shiftKey) { e.preventDefault(); e.stopPropagation(); commitNameEdit(); }
        else if (e.keyCode === 27) { e.preventDefault(); e.stopPropagation(); endNameEdit(true); }
    }).on('blur', function(){
        setTimeout(function(){
            if (nameEdit.gid && !nameEdit.saving) {
                endNameEdit(false);
                notify('Perubahan nama dibatalkan. Tekan Enter untuk menyimpan.', 'info');
            }
        }, 120);
    });
    $ta.focus().select();
}

function endNameEdit(refocus){
    var gid = nameEdit.gid;
    if (!gid) return;
    var g = group_map[gid];
    nameEdit.gid = null;
    nameEdit.saving = false;
    if (g) {
        var $div = $('#name_display-' + g.rows[0]);
        $div.next('textarea.name-edit').remove();
        $div.show();
        if (refocus) focusQtyOfGroup(gid);
    }
}

function applyRename(gid, name, savedToServer){
    var g = group_map[String(gid)];
    if (!g) return;
    g.name = name;
    g.renamed = true;
    for (var i = 0; i < g.rows.length; i++) {
        $('#name_temp-' + g.rows[i]).val(name);
        $('#name_changed-' + g.rows[i]).val(savedToServer ? 0 : 1);   // 1 = backend perlu memperbarui nama master saat simpan
    }
    renderNameCell(gid);
    notify('Nama diubah menjadi "' + name + '"', 'success');
}

function commitNameEdit(){
    var gid = nameEdit.gid, g = group_map[gid];
    if (!g || nameEdit.saving) return;
    var $ta = $('#name_display-' + g.rows[0]).next('textarea.name-edit');
    var val = $.trim($ta.val().replace(/\s+/g, ' '));

    if (!val) { notify('Nama barang tidak boleh kosong', 'warning'); $ta.focus(); return; }
    if (val === g.name) { endNameEdit(true); return; }

    if (!URL_RENAME) { applyRename(gid, val, false); endNameEdit(true); return; }

    nameEdit.saving = true;
    $ta.prop('disabled', true);
    $.ajax({
        url: URL_RENAME, type: 'POST',
        headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
        data: { good_id: gid, name: val, role: '{{ $role }}' },
        success: function(res){
            var nm = (res && res.good && res.good.name) ? res.good.name : val;
            applyRename(gid, nm, true);
            endNameEdit(true);
        },
        error: function(){
            nameEdit.saving = false;
            $ta.prop('disabled', false).focus();
            notify('Gagal menyimpan nama barang', 'error');
        }
    });
}

$(document).ready(function(){
    $(document).on('click', '.name-click', function(){
        var idx = parseInt(this.id.split('-')[1], 10);
        var gid = row_group[idx];
        if (gid) startNameEdit(gid);
    });

    // F4 saat fokus di salah satu kolom baris
    document.addEventListener('keydown', function(e){
        if (e.keyCode !== 115) return;
        var t = e.target;
        if (!t || !t.closest || !t.closest('#table-transaction')) return;
        var m = /-(\d+)$/.exec(t.id || '');
        if (!m) return;
        var gid = row_group[parseInt(m[1], 10)];
        if (gid) { e.preventDefault(); startNameEdit(gid); }
    }, true);
});


/* ═══════ PRICE ══════════════════════════════════════════════════════════ */
function editPrice(i){
    i=parseInt(i);
    var p=parseFloat(unf($('#price-'+i).val()))||0;
    var q=numParse($('#quantity-'+i).val())||0;
    $('#total_price-'+i).val(fmt(p*q));
    if(row_group[i]) $('#quantity-'+i).toggleClass('is-zero', q<=0).attr('title', q<=0 ? 'Jumlah 0: hanya harga yang diperbarui, stok tetap' : '');
    changeTotal();
    var gid=row_group[i]; if(gid) refreshNewStock(gid);
    checkRowPrice(i);
}

function editBuyPrice(i){
    i=parseInt(i);
    var bq=parseFloat($('#base_qty-'+i).val())||1;   /* isi satuan baris ini (ikut diganti saat satuan diganti) */
    var bp=parseFloat(unf($('#price-'+i).val()))/bq;
    var gid=row_group[i];
    if(gid&&group_map[gid]&&isFinite(bp)){ group_map[gid].dasar=bp; group_map[gid].acuan=i; }
    if(gid&&group_map[gid]){
        group_map[gid].rows.forEach(function(ri){
            if(parseInt(ri)!==i){
                var b=parseFloat($('#base_qty-'+ri).val())||1;
                var np=b*bp;
                $('#price-'+ri).val(numFmt(np));
                $('#total_price-'+ri).val(fmt(np*(numParse($('#quantity-'+ri).val())||0)));
                checkRowPrice(ri);
            }
        });
    }
    editPrice(i);
}

function changeTotal(){
    var t=0;
    for(var ri in row_group){ var el=document.getElementById('total_price-'+ri); if(el) t+=parseFloat(unf(el.value))||0; }
    $('#total_item_price').val(numPlain(t));   /* jumlah harga barang; potongan dikurangi di server */
    var disc=numParse($('#discount').val())||0;
    var d=document.getElementById('total_price_display');
    if(d) d.textContent='Rp '+numFmt(t-disc);
    $('#total_discount_info').toggle(disc>0).html(disc>0
        ? 'Barang Rp '+numFmt(t)+' &minus; potongan Rp '+numFmt(disc)+(disc>=t?' <b style="color:#DC2626">(potongan melebihi total)</b>':'')
        : '');
}

/* Baris dimuat: harga beli = harga dasar barang x isi satuan, harga jual dari master satuan itu.
   Satuan yang baru ditambahkan (+ satuan) belum ada di master: harga jual diisi manual. */
function changePriceByUnit(i){
    var q=unitQty($('#unit-'+i).val()), gid=row_group[i], g=gid&&group_map[gid];
    if(q>0) $('#base_qty-'+i).val(q);
    if(g && g.baru && g.baru[i]){
        $('#price-'+i).data('lama', g.dasar_lama*q);
        $('#sell_price-'+i).data('lama', 0).val('');
        return;
    }
    $.ajax({ url:"{!! url($role.'/good/getPriceUnit/') !!}/"+$('#name-'+i).val()+'/'+$('#unit-'+i).val(),
        success:function(res){
            var gu=res.good_unit;
            var beli=(g && g.dasar>0 && q>0) ? g.dasar*q : (gu?numParse(gu.buy_price):0);
            /* harga beli & jual sekarang di master: pembanding naik/turun dan laba lama */
            $('#price-'+i).data('lama', gu?numParse(gu.buy_price):((g && g.dasar_lama>0 && q>0) ? g.dasar_lama*q : 0));
            $('#sell_price-'+i).data('lama', gu?numParse(gu.selling_price):0);
            $('#price-'+i).val(numFmt(beli));
            $('#sell_price-'+i).val(numFmt(gu?gu.selling_price:0));
            editPrice(i);
        }
    });
}

/* ═══════ CEK HARGA BELI & HARGA JUAL (layout/good/price-check-js) ═══════
   Kolom merah = harga salah (tidak bisa disimpan), kuning = harga jual sama dengan harga beli.
   ═══════════════════════════════════════════════════════════════════════ */
function checkRowPrice(i){
    i=parseInt(i);
    var b=document.getElementById('price-'+i), s=document.getElementById('sell_price-'+i);
    if(!b||!s) return;
    markPriceInputs(b, s, row_group[i] ? priceProblem(b.value, s.value) : null);
    showBuyPriceDelta(i);
}

/* ═══════ HARGA BELI BERUBAH ═════════════════════════════════════════════
   Harga beli baris dibanding harga beli sekarang di master (diambil saat satuan dimuat),
   ditulis ringkas di kolom "Perubahan" (maks. 2 baris, tinggi baris tabel tidak bertambah):
     ▲ 5,7%  lama 113.500                 ← naik merah / turun hijau
     laba −1,3% · dulu 4,4%  [jual 125.300] ← tombol = harga jual dengan persen laba
                                              seperti dulu (diklik = diisi; tidak otomatis)
   Rincian rupiahnya ada di tooltip.
   ═══════════════════════════════════════════════════════════════════════ */
function buyPriceDelta(i){
    var lama=$('#price-'+i).data('lama'), baru=numParse($('#price-'+i).val());
    if(!row_group[i] || !(lama>0) || !(baru>0) || Math.abs(baru-lama)<0.5) return null;
    return { lama:lama, baru:baru, beda:(baru-lama)/lama };
}
function persenTeks(r){ var p=Math.abs(r)*100; return numFmt(p>=10?Math.round(p):Math.round(p*10)/10)+'%'; }
/* harga jual dengan persen laba yang sama, dibulatkan ke atas (100; di bawah 1.000: 50) */
function saranJual(jualLama, beliLama, beliBaru){
    var x=jualLama*beliBaru/beliLama, step=x>=1000?100:50;
    return Math.ceil(x/step - 1e-9)*step;
}
function showBuyPriceDelta(i){
    var $c=$('#price_info-'+i), d=buyPriceDelta(i);
    if(!$c.length) return;
    if(!d){ $c.empty().removeAttr('title'); return; }
    var naik=d.beda>0, rp=function(n){ return (n<0?'−':'')+numFmt(Math.abs(n)); };
    var tip=['Harga beli lama '+numFmt(d.lama)+' → baru '+numFmt(d.baru)+' ('+(naik?'+':'−')+numFmt(Math.abs(d.baru-d.lama))+')'];
    var h='<div class="pc-l"><b class="pc-arah '+(naik?'up':'down')+'">'+(naik?'&#9650; ':'&#9660; ')+persenTeks(d.beda)+'</b>'
        + ' <span class="pc-lama">lama '+numFmt(d.lama)+'</span></div>';

    var jual=numParse($('#sell_price-'+i).val()), jualLama=numParse($('#sell_price-'+i).data('lama'));
    if(jual>0){
        var laba=jual-d.baru, labaLama=jualLama>0 ? jualLama-d.lama : null;
        var kls=laba<=0 ? 'rugi' : (labaLama!==null && laba<labaLama-0.5 ? 'kurang' : '');
        var l2='<span class="pc-laba '+kls+'">laba '+(laba<0?'−':'')+persenTeks(laba/d.baru)+'</span>';
        tip.push('Laba sekarang '+rp(laba)+' (jual '+numFmt(jual)+')');
        if(labaLama!==null){
            l2+=' <span class="pc-dulu">· dulu '+(labaLama<0?'−':'')+persenTeks(labaLama/d.lama)+'</span>';
            tip.push('Laba dulu '+rp(labaLama)+' (jual lama '+numFmt(jualLama)+')');
            var saran=naik && labaLama>0 ? saranJual(jualLama, d.lama, d.baru) : 0;
            if(saran>jual){
                l2+=' <a href="#" class="jaga-laba" data-i="'+i+'" data-v="'+saran+'" title="Isi harga jual '+numFmt(saran)+' supaya persen laba sama seperti dulu">jual '+numFmt(saran)+'</a>';
                tip.push('Saran harga jual (persen laba sama): '+numFmt(saran));
            }
        }
        h+='<div class="pc-l">'+l2+'</div>';
    }
    $c.html(h).attr('title', tip.join('\n'));
}
$(document).on('click', '.jaga-laba', function(e){
    e.preventDefault();
    var i=$(this).data('i');
    $('#sell_price-'+i).val(numFmt($(this).data('v')));
    checkRowPrice(i);
});

/* ═══════ FORM TAMBAH BARANG BARU: BEBERAPA SATUAN ════════════════════════
   Satu harga beli dasar (per kg/pcs) untuk semua satuan: harga beli yang diketik di satu
   baris dihitung ke baris lain sesuai isi satuannya. Harga jual diisi per satuan.
   ═══════════════════════════════════════════════════════════════════════ */
var ng = { dasar:0, src:null };   /* harga dasar; baris yang harga belinya terakhir diketik */

function ngAddRow(focus){
    var $tr=$('<tr><td><select class="form-control ng-unit" style="width:100%">'+_uopts+'</select></td>'
        +'<td><input type="text" class="form-control ng-buy" inputmode="decimal"></td>'
        +'<td><input type="text" class="form-control ng-sell" inputmode="decimal"><small class="ng-note"></small></td>'
        +'<td><button type="button" class="btn btn-link btn-sm ng-del" title="Hapus satuan ini"><i class="fa fa-times"></i></button></td></tr>');
    $('#ng-units').append($tr);
    $tr.find('.ng-unit').select2({ dropdownParent:$('#modal-good') });
    ngToggleDel();
    if(focus) $tr.find('.ng-unit').select2('open');
}
function ngToggleDel(){ $('#ng-units .ng-del').toggle($('#ng-units tr').length>1); }
function ngReset(){ ng.dasar=0; ng.src=null; $('#ng-units').empty(); ngAddRow(false); }

/* harga beli baris lain = harga dasar x isi satuannya */
function ngHitung(){
    $('#ng-units tr').each(function(){
        var q=unitQty($(this).find('.ng-unit').val());
        if(this!==ng.src && ng.dasar>0 && q>0) $(this).find('.ng-buy').val(numFmt(ng.dasar*q));
        ngNote($(this));
    });
}
function ngDasarDari(tr){
    var q=unitQty($(tr).find('.ng-unit').val()), b=numParse($(tr).find('.ng-buy').val());
    ng.src=tr;
    ng.dasar=(q>0 && b>0) ? b/q : 0;
    ngHitung();
}
function ngNote($tr){
    var $b=$tr.find('.ng-buy'), $s=$tr.find('.ng-sell');
    var isi=$.trim($b.val())!=='' && $.trim($s.val())!=='', p=isi ? priceProblem($b.val(), $s.val()) : null;
    markPriceInputs($b[0], $s[0], p);
    $tr.find('.ng-note').text(p ? p.msg : (isi ? priceMarginText($b.val(), $s.val()) : '')).toggleClass('bad', !!p);
}

$(document).ready(function(){
    if(!$('#ng-units').length) return;
    ngReset();
    $('#ng-units')
        .on('input', '.ng-buy', function(){ ngDasarDari($(this).closest('tr')[0]); })
        .on('input', '.ng-sell', function(){ ngNote($(this).closest('tr')); })
        .on('change', '.ng-buy, .ng-sell', function(){ if(this.value!=='') this.value=numFmt(this.value); })
        .on('change', '.ng-unit', function(){
            var tr=$(this).closest('tr')[0];
            if(tr===ng.src) ngDasarDari(tr); else ngHitung();
        })
        .on('click', '.ng-del', function(){
            var tr=$(this).closest('tr')[0];
            if(ng.src===tr) ng.src=null;
            $(tr).find('.ng-unit').select2('destroy');
            $(tr).remove(); ngToggleDel();
        });
});

/* semua baris barang di tabel, urut dari atas */
function loadingPriceChecks(){
    var checks=[];
    $('#table-transaction tr').each(function(){
        var m=/^row-data-(\d+)$/.exec(this.id);
        if(!m) return;
        var idx=parseInt(m[1],10), gid=row_group[idx];
        if(!gid) return;
        var unit=rowUnitName(idx);
        checks.push({
            label : group_map[gid].name+(unit?' ('+unit+')':''),
            buy   : $('#price-'+idx).val(),
            sell  : $('#sell_price-'+idx).val(),
            buyEl : document.getElementById('price-'+idx),
            sellEl: document.getElementById('sell_price-'+idx)
        });
    });
    return checks;
}

/* ═══════ ADD NEW GOOD ═══════════════════════════════════════════════════ */
function addNewGood(){
    var nama=$.trim($('#name').val()), salah=[], pakai={}, dasar={}, units=[], checks=[];
    if(ng.menyimpan) return;
    if(!$('#category_id').val()) salah.push('Pilih kategori');
    if(!nama) salah.push('Isi nama barang');
    $('#ng-units tr').each(function(n){
        var uid=$(this).find('.ng-unit').val(), $b=$(this).find('.ng-buy'), $s=$(this).find('.ng-sell');
        if(!uid){ salah.push('Pilih satuan di baris '+(n+1)); return; }
        if(pakai[uid]) salah.push('Satuan '+unitName(uid)+' dipilih dua kali');
        pakai[uid]=true; dasar[unitBase(uid)]=true;
        units.push({ unit_id:uid, price:numPlain($b.val()), selling_price:numPlain($s.val()) });
        checks.push({ label:nama+' ('+unitName(uid)+')', buy:$b.val(), sell:$s.val(), buyEl:$b[0], sellEl:$s[0] });
    });
    if(units.length>1 && Object.keys(dasar).length>1) salah.push('Satuan satu barang harus sejenis (semua kg, semua pcs, atau semua meter)');
    if(salah.length){ alert(salah.join('\n')); return; }
    if(!confirmPrices(checks)) return;

    ng.menyimpan=true;
    $.ajax({ url:"{!! url($role.'/good/store/') !!}", type:'POST',
        headers:{'X-CSRF-TOKEN':$('meta[name="csrf-token"]').attr('content')},
        data:{role:'{{ $role }}',category_id:$('#category_id').val(),type_id:$('#type_id').val(),code:$('#code').val(),name:nama,brand_id:$('#brand_id').val(),units:units},
        success:function(res){
            var g=res.good;
            if(g.unit_id===undefined) notify('Barang "'+nama+'" sudah ada di master: barang itu yang dipakai, satuan dan harganya tidak diubah.', 'warning');
            $('#code,#name').val('');
            ngReset();
            $('#modal-good').modal('hide');
            addGoods([String(g.id)]);      /* sama seperti dari pencarian: semua satuannya masuk tabel */
        }, error:function(xhr){
            var e=xhr.responseJSON&&xhr.responseJSON.errors, lines=[];
            for(var k in e){ lines=lines.concat(e[k]); }
            alert(lines.length ? lines.join('\n') : 'Barang gagal disimpan ('+xhr.status+').');
        }, complete:function(){ ng.menyimpan=false; }
    });
}

/* baris dengan jumlah >= 10.000: hampir pasti salah ketik / barcode ter-scan */
var QTY_WARN = 10000;
function bigQtyRows(){
    var out=[];
    $('#table-transaction tr').each(function(){
        var m=/^row-data-(\d+)$/.exec(this.id);
        if(!m) return;
        var idx=parseInt(m[1],10), gid=row_group[idx];
        if(!gid) return;
        var q=numParse($('#quantity-'+idx).val())||0;
        if(q>=QTY_WARN){
            var unit=rowUnitName(idx);
            out.push('- '+group_map[gid].name+(unit?' ('+unit+')':'')+': '+numFmt(q));
        }
    });
    return out;
}

/* barang yang harga beli dasarnya (per kg/pcs) berubah lebih dari BATAS_DASAR % */
function bigBaseChanges(){
    var out=[];
    if(!(BATAS_DASAR>0)) return out;
    for(var gid in group_map){
        var g=group_map[gid];
        if(!(g.dasar_lama>0) || !(g.dasar>0)) continue;
        var p=(g.dasar-g.dasar_lama)/g.dasar_lama*100;
        if(Math.abs(p)>BATAS_DASAR+1e-9) out.push('- '+g.name+': per '+g.per+' '+numFmt(g.dasar_lama)+' → '+numFmt(g.dasar)+' ('+(p>0?'naik ':'turun ')+Math.round(Math.abs(p))+'%)');
    }
    return out;
}

function setHidden(form, name, value){
    var el=form.querySelector('input[type=hidden][name="'+name+'"]');
    if(!el){ el=document.createElement('input'); el.type='hidden'; el.name=name; form.appendChild(el); }
    el.value=value;
}

/* Semua baris dikirim sebagai SATU field JSON (rows_json) + jumlahnya (row_count), bukan
   17 isian per baris: loading besar tidak terpotong batas max_input_vars PHP. Isian baris
   aslinya dinonaktifkan supaya tidak ikut terkirim. */
var ROW_FIELDS = { names:'name-', name_temps:'name_temp-', name_changed:'name_changed-', nota_names:'nota_name-',
    nota_codes:'nota_code-', nota_unit_qtys:'nota_unit_qty-', nota_qtys:'nota_qty-', barcodes:'barcode-',
    exp_dates:'exp-', quantities:'quantity-', units:'unit-', old_stocks:'old_stock-', new_stocks:'new_stock-',
    prices:'price-', total_prices:'total_price-', sell_prices:'sell_price-', base_qtys:'base_qty-' };
function packRows(form){
    var cols={ acuan:[] }, n=0;
    for(var k in ROW_FIELDS) cols[k]=[];
    $('#table-transaction tr').each(function(){
        var m=/^row-data-(\d+)$/.exec(this.id);
        if(!m) return;
        var idx=parseInt(m[1],10), gid=row_group[idx];
        for(var k in ROW_FIELDS){ var el=document.getElementById(ROW_FIELDS[k]+idx); cols[k].push(el ? el.value : ''); }
        cols.acuan.push(gid && group_map[gid] && group_map[gid].acuan===idx ? '1' : '');
        n++;
    });
    for(var k in ROW_FIELDS){
        $(form).find('[name="'+k+'[]"]').prop('disabled', true);
    }
    setHidden(form, 'rows_json', JSON.stringify(cols));
    setHidden(form, 'row_count', String(n));
}
/* kembali ke halaman ini lewat tombol Back: isian baris aktif lagi */
window.addEventListener('pageshow', function(){
    for(var k in ROW_FIELDS) $('[name="'+k+'[]"]').prop('disabled', false);
});

/* ═══════ SUBMIT ═════════════════════════════════════════════════════════ */
function submitForm(){
    var ok=true;
    if($('#distributor_name').val()===''&&$('#all_distributor').val()==='null'){ok=false;alert('Pilih distributor');}
    if($('#loading_date').val()===''){ok=false;alert('Isi tanggal pembelian');}
    if(total_real_item===0){ok=false;alert('Pilih minimal satu barang');}
    if($('#payment').val()==='0000'){alert('Cek jenis pembayaran');}
    if(ok && $('#payment').val()==='1111' && $('#cash_drawer').length && !$('#cash_drawer').val()){ok=false;alert('Pilih "Diambil dari laci/kasir" untuk pembayaran 1111 Kas di Tangan');}
    if(ok && $('#discount').length){
        var disc=numParse($('#discount').val())||0, tot=numParse($('#total_item_price').val())||0;
        if(disc<0 || (disc>0 && disc>=tot)){ ok=false; alert('Potongan nota harus lebih kecil dari jumlah harga barang (Rp '+numFmt(tot)+')'); $('#discount').focus(); }
    }
    if(ok && !window._submitting){
        var big=bigQtyRows();
        if(big.length && !confirm('Jumlah sangat besar (mungkin barcode ter-scan ke kolom Jumlah):\n\n'+big.join('\n')+'\n\nTetap simpan?')) ok=false;
    }
    if(ok && !window._submitting && !confirmPrices(loadingPriceChecks())) ok=false;
    if(ok && !window._submitting){
        var bd=bigBaseChanges();
        if(bd.length){
            if(confirm('Harga beli dasar berubah lebih dari '+numFmt(BATAS_DASAR)+'% (salah satuan atau salah ketik?):\n\n'+bd.join('\n')+'\n\nTetap simpan?')) setHidden(document.getElementById('loading-form'), 'konfirmasi_harga', '1');
            else ok=false;
        }
    }
    if(ok){
        if(window._submitting) return;
        window._submitting=true;
        $('.btn-submit.tambah').prop('disabled',true).html('<i class="fa fa-spinner fa-spin"></i> Menyimpan...');
        numNormalizeForm(document.getElementById('loading-form'));
        packRows(document.getElementById('loading-form'));
        document.getElementById('loading-form').submit();
    }
}

@if(($role ?? '') === 'admin' && ($SubmitButtonText ?? '') === 'Tambah')
/* ═══════ ISI DARI FOTO NOTA (window.ntnLoading) ═════════════════════════
   ntnLoading.fill({distributor_id, tanggal, payment_account, cash_drawer, pic, catatan, potongan,
                    items:[{good_id, qty, buy_price, sell_price, expired, unit_id,
                            nota_name, nota_code, unit_qty, nota_qty}]})
     Mengisi form seperti input manual: barang ditambahkan lewat jalur yang sama dengan
     pencarian (fillItem, semua satuannya), lalu jumlah & harga diketik ke baris satuannya
     dan total/stok/cek harga dihitung ulang. TIDAK menyimpan: Simpan tetap diklik user.
     - unit_id   : satuan baris yang diisi (kosong = satuan dasar barang).
     - satuan_baru: true = kalau unit_id belum ada di barang itu, tambahkan sebagai satuan baru (seperti "+ satuan").
     - buy_price : harga beli per satuan itu; null = harga beli saat ini.
     - sell_price: null = harga jual saat ini.
     - nota_name / nota_code / unit_qty / nota_qty: nama & kode barang di nota dan konversinya
       ("nota_qty satuan nota = unit_qty satuan baris", mis. 12 PCS nota = 1 renteng);
       saat loading disimpan jadi alias distributor (lihat /admin/loading-alias).
     - potongan  : potongan di bawah total nota (rupiah), bukan per barang.
     - Barang yang sudah ada di form tidak ditambah lagi; barisnya diisi ulang.
     Mengembalikan Promise → {ok, rows_added, goods_added, total, errors:[...]}.
   ntnLoading.read() → isi form saat ini (header + baris berjumlah > 0 / dari nota).
   ═══════════════════════════════════════════════════════════════════════ */
window.ntnLoading = (function(){
    function hasOption(sel, val){
        return $(sel).find('option').filter(function(){ return this.value === String(val); }).length > 0;
    }
    function optNum(v){ return (v === null || v === undefined || v === '') ? null : numParse(v); }
    function rowNum(id){ var v = $(id).val(); return (v === undefined || v === '') ? null : numParse(v); }

    function fetchUnits(gid){
        var d = $.Deferred();
        $.ajax({ url: URL_BYID + encodeURIComponent(gid) })
            .done(function(res){ d.resolve(res && res.units && res.units.length ? res.units : null); })
            .fail(function(){ d.resolve(null); });
        return d.promise();
    }

    /* baris grup untuk satuan itu; rows[i] sejajar dengan satuan ke-i saat ditambahkan */
    function rowForUnit(gid, unitId){
        var rows = group_map[gid].rows;
        for (var i = 0; i < rows.length; i++) {
            if (unitId ? String($('#unit-' + rows[i]).val()) === String(unitId)
                       : numParse($('#base_qty-' + rows[i]).val()) === group_map[gid].base_qty) return rows[i];
        }
        return unitId ? null : rows[0];
    }

    function setHeader(p, errors){
        if (p.distributor_id !== undefined && p.distributor_id !== null) {
            if (hasOption('#all_distributor', p.distributor_id)) $('#all_distributor').val(String(p.distributor_id)).trigger('change');
            else errors.push('distributor_id ' + p.distributor_id + ' tidak ada di daftar distributor');
        }
        if (p.tanggal) {
            if (/^\d{4}-\d{2}-\d{2}$/.test(p.tanggal)) { $('#loading_date').datepicker('update', p.tanggal); $('#loading_date').val(p.tanggal); }
            else errors.push('tanggal harus yyyy-mm-dd: ' + p.tanggal);
        }
        if (p.payment_account) {
            if (hasOption('#payment', p.payment_account)) $('#payment').val(String(p.payment_account)).trigger('change');
            else errors.push('payment_account ' + p.payment_account + ' tidak ada di pilihan Jenis Pembayaran');
        }
        if (p.cash_drawer) {
            if (hasOption('#cash_drawer', p.cash_drawer)) $('#cash_drawer').val(String(p.cash_drawer)).trigger('change');
            else errors.push('cash_drawer ' + p.cash_drawer + ' tidak ada di pilihan laci/kasir');
        }
        if (p.pic !== undefined && p.pic !== null) $('#checker').val(p.pic);
        if (p.catatan !== undefined && p.catatan !== null) $('#note').val(p.catatan);
        if (p.potongan !== undefined && p.potongan !== null) {
            var pot = optNum(p.potongan);
            if (!$('#discount').length) errors.push('potongan: kolom Potongan Nota tidak ada di form ini');
            else if (pot === null || pot < 0) errors.push('potongan harus angka >= 0');
            else { $('#discount').val(pot > 0 ? numFmt(pot) : ''); changeTotal(); }
        }
    }

    function fill(p){
        p = p || {};
        var errors = [];
        setHeader(p, errors);

        var items = $.isArray(p.items) ? p.items : [];
        if (sr.adding) {
            errors.push('Form sedang menambahkan barang; panggil fill() lagi sebentar lagi');
            return $.Deferred().resolve({ ok:false, rows_added:0, goods_added:0, total:currentTotal(), errors:errors }).promise();
        }

        var ids = [];
        $.each(items, function(n, it){
            var gid = it && it.good_id ? String(parseInt(it.good_id, 10)) : '';
            if (!gid || gid === 'NaN') { errors.push('items[' + n + ']: good_id kosong'); return; }
            if (!group_map[gid] && ids.indexOf(gid) < 0) ids.push(gid);
        });

        sr.adding = true;
        setBusy(true, false);
        var calls = $.map(ids, fetchUnits);
        var d = $.Deferred();

        var goodsAdded = 0, rowsAdded = 0;
        function finish(){
            sr.adding = false;
            setBusy(false, false);
            if (sr.queue.length) processQueue();
            if (rowsAdded) notify(p.pesan || (rowsAdded + ' baris diisi dari nota. Periksa lalu klik Simpan.'), 'success');
            if (errors.length) notify(errors.length + ' catatan saat mengisi dari nota (lihat hasil fill)', 'warning');
            d.resolve({ ok: errors.length === 0, rows_added: rowsAdded, goods_added: goodsAdded, total: currentTotal(), errors: errors });
        }

        $.when.apply($, calls.length ? calls : [null]).done(function(){
            var results = calls.length === 1 ? [arguments[0]] : Array.prototype.slice.call(arguments);
            try {
                /* 1. tambah barang yang belum ada, persis seperti dari pencarian */
                $.each(ids, function(n, gid){
                    var r = results[n];
                    if (!r) { errors.push('good_id ' + gid + ' tidak ditemukan'); return; }
                    /* satuan yang diminta harus ada di barang ini; kalau tidak ada item yang valid, barang tidak ditambahkan */
                    var unitIds = $.map(r, function(u){ return String(u.unit_id); }), anyValid = false;
                    $.each(items, function(k, it){
                        if (!it || String(parseInt(it.good_id, 10)) !== gid) return;
                        if (it.unit_id && unitIds.indexOf(String(it.unit_id)) < 0 && !(it.satuan_baru && unitQty(it.unit_id))) {
                            errors.push('items[' + k + '] (good_id ' + gid + '): satuan unit_id ' + it.unit_id + ' tidak ada di barang ini');
                            it._skip = true;
                        } else anyValid = true;
                    });
                    if (!anyValid) return;
                    for (var i = 0; i < r.length; i++) {
                        var gps = { unit_id:r[i].unit_id, unit_qty:r[i].unit_qty, base_buy_price:r[i].good_base_buy_price, base_qty:r[i].good_base_qty, selling_price:r[i].selling_price };
                        fillItem({ id:r[i].good_id, name:r[i].name, code:r[i].code, getPcsSellingPrice:gps, old_stock:r[i].stock }, -1, i, r.length - 1);
                    }
                    group_map[gid].base_qty = numParse(r[0].good_base_qty);
                    goodsAdded++;
                });
            } catch (err) {
                errors.push('Kesalahan saat menambahkan barang: ' + (err && err.message ? err.message : err));
                if (window.console) console.error(err);
            }
            /* baris baru memicu changePriceByUnit (AJAX) yang menulis harga satuan;
               tunggu selesai supaya tidak menimpa harga dari nota */
            waitAjaxIdle(function(){ applyItems(items, errors); finish(); });
        });

        function applyItems(items, errors){
            var used = {}, priced = [];
            try {
                /* 2. ketik jumlah, harga, expired ke baris satuannya */
                $.each(items, function(n, it){
                    var gid = it && it.good_id ? String(parseInt(it.good_id, 10)) : '';
                    if (!gid || !group_map[gid] || it._skip) return;
                    var label = 'items[' + n + '] (good_id ' + gid + ')';
                    var ri = rowForUnit(gid, it.unit_id);
                    if (!ri && it.satuan_baru && availableUnits(gid).indexOf(String(it.unit_id)) >= 0) ri = addUnitRow(gid, it.unit_id);
                    if (!ri) { errors.push(label + ': satuan unit_id ' + it.unit_id + ' tidak ada di barang ini'); return; }
                    if (used[ri] !== undefined) { errors.push(label + ': baris satuan yang sama sudah diisi oleh items[' + used[ri] + ']; jumlahkan jadi satu item'); return; }
                    var qty = optNum(it.qty), buy = optNum(it.buy_price), sell = optNum(it.sell_price);
                    if (qty === null || qty < 0) { errors.push(label + ': qty harus angka >= 0'); return; }
                    if (buy !== null && !(buy > 0)) { errors.push(label + ': buy_price harus > 0'); return; }
                    if (sell !== null && !(sell > 0)) { errors.push(label + ': sell_price harus > 0'); return; }
                    if (it.expired && !/^\d{4}-\d{2}-\d{2}$/.test(it.expired)) errors.push(label + ': expired harus yyyy-mm-dd, diabaikan');
                    used[ri] = n;

                    $('#quantity-' + ri).val(numFmt(qty));
                    if (buy !== null) { $('#price-' + ri).val(numFmt(buy)); editBuyPrice(ri); priced.push([ri, buy]); }   /* harga satuan lain ikut menyesuaikan, seperti diketik */
                    else editPrice(ri);
                    if (sell !== null) { $('#sell_price-' + ri).val(numFmt(sell)); checkRowPrice(ri); }
                    if (it.expired && /^\d{4}-\d{2}-\d{2}$/.test(it.expired)) {
                        var first = group_map[gid].rows[0];
                        $('#exp-' + first).val(it.expired);
                        if (ri !== first) $('#exp-' + ri).val(it.expired);
                    }
                    /* hanya ditimpa kalau dikirim: fill ulang tanpa nama nota tidak menghapusnya */
                    if (it.nota_name !== undefined) $('#nota_name-' + ri).val(it.nota_name ? String(it.nota_name) : '');
                    if (it.nota_code !== undefined) $('#nota_code-' + ri).val(it.nota_code ? String(it.nota_code) : '');
                    if (it.unit_qty !== undefined)  $('#nota_unit_qty-' + ri).val(optNum(it.unit_qty) > 0 ? numPlain(it.unit_qty) : '');
                    if (it.nota_qty !== undefined)  $('#nota_qty-' + ri).val(optNum(it.nota_qty) > 0 ? numPlain(it.nota_qty) : '');
                    rowsAdded++;
                });

                /* 3. dua satuan dari barang yang sama sama-sama diberi harga: harga yang dikirim yang dipakai */
                $.each(priced, function(_, x){ $('#price-' + x[0]).val(numFmt(x[1])); editPrice(x[0]); });
                changeTotal();
            } catch (err) {
                errors.push('Kesalahan saat mengisi form: ' + (err && err.message ? err.message : err));
                if (window.console) console.error(err);
            }
        }

        return d.promise();
    }

    /* jalankan cb setelah tidak ada AJAX jQuery yang berjalan (maks. 15 detik) */
    function waitAjaxIdle(cb){
        var start = Date.now();
        (function tick(){
            if ($.active === 0 || Date.now() - start > 15000) cb();
            else setTimeout(tick, 50);
        })();
    }

    function currentTotal(){
        var t = 0;
        for (var ri in row_group) t += numParse($('#total_price-' + ri).val()) || 0;
        return numRound(t);
    }

    function read(){
        var rows = [], skipped = 0;
        $('#table-transaction tr').each(function(){
            var m = /^row-data-(\d+)$/.exec(this.id);
            if (!m) return;
            var idx = parseInt(m[1], 10), gid = row_group[idx];
            if (!gid) return;
            var qty = numParse($('#quantity-' + idx).val()) || 0, nota = $('#nota_name-' + idx).val();
            if (qty <= 0 && !nota) { skipped++; return; }
            var buy = rowNum('#price-' + idx), sell = rowNum('#sell_price-' + idx), first = group_map[gid].rows[0];
            var problem = priceProblem(buy, sell);
            rows.push({
                good_id: parseInt(gid, 10), row: idx, name: group_map[gid].name,
                unit_id: parseInt($('#unit-' + idx).val(), 10) || null,
                unit: rowUnitName(idx),
                qty: qty, buy_price: buy, sell_price: sell,
                subtotal: rowNum('#total_price-' + idx),
                old_stock: numParse($('#old_stock-' + first).val()), new_stock: numParse($('#new_stock-' + first).val()),
                expired: $('#exp-' + idx).val() || $('#exp-' + first).val() || null,
                nota_name: nota || null, nota_code: $('#nota_code-' + idx).val() || null,
                unit_qty: rowNum('#nota_unit_qty-' + idx), nota_qty: rowNum('#nota_qty-' + idx),
                price_problem: problem ? problem.msg : null
            });
        });
        var dist = $('#all_distributor').val();
        return {
            distributor_id: dist && dist !== 'null' ? parseInt(dist, 10) : null,
            distributor: dist && dist !== 'null' ? $.trim($('#all_distributor option:selected').text()) : null,
            tanggal: $('#loading_date').val() || null,
            payment_account: $('#payment').val() || null,
            cash_drawer: $('#cash_drawer').length ? ($('#cash_drawer').val() || null) : null,
            pic: $('#checker').val() || null,
            catatan: $('#note').val() || null,
            potongan: numParse($('#discount').val()) || 0,
            goods: total_real_item,
            total: currentTotal(),
            items: rows,
            zero_qty_rows_hidden: skipped
        };
    }

    return { fill: fill, read: read };
})();

@php $barisLama = old('rows_json'); @endphp
@if($barisLama)
/* Simpan ditolak server: isi ulang baris yang tadi dikirim (rows_json), jadi isian tidak hilang. */
$(function(){
    var c=null;
    try { c=JSON.parse(@json($barisLama)); } catch(e) { c=null; }
    if(!c || !$.isArray(c.names)) return;
    var col=function(k,i){ return c[k] && c[k][i]!==undefined && c[k][i]!==null ? c[k][i] : ''; }, items=[];
    for(var i=0;i<c.names.length;i++){
        if(!c.names[i]) continue;
        items.push({ good_id:c.names[i], unit_id:col('units',i)||null, satuan_baru:true, qty:col('quantities',i)||0,
            buy_price:numParse(col('prices',i))>0 ? col('prices',i) : null, sell_price:numParse(col('sell_prices',i))>0 ? col('sell_prices',i) : null,
            expired:col('exp_dates',i)||null, nota_name:col('nota_names',i), nota_code:col('nota_codes',i),
            unit_qty:col('nota_unit_qtys',i), nota_qty:col('nota_qtys',i) });
    }
    window.ntnLoading.fill({
        distributor_id: @json(old('distributor_id')), tanggal: @json(old('loading_date')), payment_account: @json(old('payment')),
        cash_drawer: @json(old('cash_drawer')), pic: @json(old('checker')), catatan: @json(old('note')), potongan: @json(old('discount')),
        items: items, pesan: 'Isian loading yang belum tersimpan dikembalikan (' + items.length + ' baris). Perbaiki lalu klik Simpan lagi.'
    });
});
@endif

@if($fotoNota)
@include('layout.good-loading.foto-nota-js')
@endif
@endif

/* ═══════ UTILS ══════════════════════════════════════════════════════════ */
function esc(s){ return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;'); }
/* numbers: see layout/good-loading/number-js.blade.php */
function unf(v){ return numParse(v); }
function fmt(n){ return numFmt(n); }
function formatNumber(id){ var el=document.getElementById(id); if(el){ var n=parseFloat(unf(el.value))||0; el.value=fmt(n); } }
function unFormatNumber(v){ return unf(v); }
</script>
@endsection