<style type="text/css">
  .pb-step { margin-bottom: 22px; }
  .pb-step-title { display: flex; align-items: center; font-size: 16px; font-weight: 700; margin: 0 0 10px; }
  .pb-step-no {
    display: inline-flex; align-items: center; justify-content: center;
    width: 26px; height: 26px; margin-right: 8px; border-radius: 50%; background: #3c8dbc; color: #fff; font-size: 14px;
  }
  .pb-info { padding: 10px 14px; border: 1px solid #e3e8ef; border-radius: 6px; background: #f4f8fb; margin-bottom: 18px; font-size: 13px; }
  .pb-search .form-control, .pb-search .btn { height: 44px; font-size: 16px; }
  .pb-hint { font-size: 12px; color: #777; margin-top: 6px; }
  .pb-table > thead > tr > th { background: #f4f8fb; font-size: 12px; text-transform: uppercase; color: #555; }
  .pb-table > tbody > tr > td { vertical-align: middle; }
  .pb-name { font-weight: 700; font-size: 15px; }
  .pb-code { font-family: Consolas, monospace; }
  .pb-warn { color: #a15c00; font-size: 12px; display: block; }
  .pb-qty { display: inline-flex; }
  .pb-qty .btn { width: 34px; padding: 0; font-size: 16px; font-weight: 700; }
  .pb-qty input { width: 60px; text-align: center; border-radius: 0; margin: 0 -1px; font-weight: 700; }
  .pb-remove { color: #d9534f; cursor: pointer; font-size: 18px; padding: 4px 8px; background: none; border: 0; }
  .pb-empty { text-align: center; color: #888; padding: 28px 10px; border: 2px dashed #e3e8ef; border-radius: 6px; }
  .pb-summary { border: 1px solid #e3e8ef; border-radius: 6px; padding: 12px 14px; background: #f4f8fb; margin: 14px 0; font-size: 15px; }
  .pb-error { display: none; }
  .pb-results { max-height: 52vh; overflow-y: auto; margin: 0 -15px; }
  .pb-result { display: flex; align-items: center; margin: 0; padding: 10px 15px; border-bottom: 1px solid #e3e8ef; cursor: pointer; font-weight: 400; }
  .pb-result:hover { background: #f4f8fb; }
  .pb-result input { margin: 0 12px 0 0; width: 18px; height: 18px; flex: none; }
  .pb-result-name { flex: 1; font-weight: 700; color: #222; }
  .pb-result .pb-code { margin-left: 10px; color: #555; }
  .pb-result.is-off { background: #f6f6f6; cursor: not-allowed; }
  .pb-result.is-off .pb-result-name { color: #999; font-weight: 400; }
  .pb-state { text-align: center; padding: 30px 10px; color: #777; }
  .pb-or { text-align: center; color: #999; margin: 12px 0; font-size: 13px; }
  .pb-btn-loading { height: 44px; font-size: 16px; }
  .pb-lfilter { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 10px; }
  .pb-lfilter input { height: 36px; }
  .pb-lfilter .pb-lkey { flex: 1; min-width: 180px; }
  .pb-loading-row { display: flex; align-items: center; padding: 10px 15px; border-bottom: 1px solid #e3e8ef; cursor: pointer; }
  .pb-loading-row:hover { background: #f4f8fb; }
  .pb-loading-main { flex: 1; }
  .pb-loading-main b { color: #222; }
  .pb-loading-sub { font-size: 12px; color: #777; }
  .pb-lhead { padding: 10px 14px; border: 1px solid #e3e8ef; border-radius: 6px; background: #f4f8fb; margin-bottom: 10px; }
  .pb-lbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px; }
  .pb-result .pb-pcs { margin-left: 10px; color: #3c8dbc; white-space: nowrap; font-size: 12px; }
</style>

<div class="content-wrapper">
  @include('layout' . '.alert-message', ['type' => $default['type'], 'data' => $default['data'], 'color' => $default['color']])

  <section class="content">
    <div class="row">
      <div class="col-xs-12">
        <div class="box">
          <div class="box-header with-border">
            <h3 class="box-title">{{ $default['page_name'] }}</h3>
          </div>

          {!! Form::open(array('url' => route($role . '.print-barcode'), 'method' => 'POST', 'id' => 'pb-form', 'target' => '_blank')) !!}
          <div class="box-body">
            <div class="pb-info">
              <i class="fa fa-info-circle"></i>
              Dicetak di kertas label <b>No. 112</b> (20 &times; 8 mm, 9 kolom &times; 14 baris). Tiap barang mendapat
              <b>2 label bersebelahan</b>: barcode garis dan QR. Posisi mulai (baris &amp; kolom) dipilih di halaman berikutnya,
              jadi sisa lembar yang sudah terpakai sebagian tetap bisa dipakai.
              Posisi cetak meleset? Atur di <a href="{{ url($role . '/good/labelTest') }}" target="_blank">halaman uji cetak label</a>.
            </div>

            <div class="pb-error alert alert-danger" id="pb-error"></div>

            <div class="pb-step">
              <h4 class="pb-step-title"><span class="pb-step-no">1</span> Cari dan tambah barang</h4>
              <div class="pb-search">
                <div class="input-group">
                  <input type="text" id="pb-keyword" class="form-control" placeholder="Ketik nama atau kode barang" autocomplete="off">
                  <span class="input-group-btn">
                    <button type="button" class="btn btn-primary btn-flat" id="pb-btn-search"><i class="fa fa-search"></i> Cari</button>
                  </span>
                </div>
                <div class="pb-hint">Tekan Enter untuk mencari. Hasil pencarian bisa dipilih beberapa sekaligus. Barang tanpa kode tidak bisa dicetak.</div>
              </div>
              <div class="pb-or">atau</div>
              <button type="button" class="btn btn-default btn-block btn-flat pb-btn-loading" id="pb-btn-loading"><i class="fa fa-truck"></i> Ambil dari loading barang</button>
              <div class="pb-hint text-center">Pilih satu loading, lalu centang barang mana saja yang mau dicetak barcodenya.</div>
            </div>

            <div class="pb-step">
              <h4 class="pb-step-title"><span class="pb-step-no">2</span> Atur jumlah pasang label</h4>
              <div id="pb-empty" class="pb-empty"><i class="fa fa-barcode" style="font-size: 30px; display: block; margin-bottom: 6px; color: #b8c4d0;"></i>Belum ada barang. Cari barang di atas lalu centang yang ingin dicetak.</div>
              <div class="table-responsive" id="pb-table-wrap" style="display: none;">
                <table class="table table-hover pb-table">
                  <thead><tr><th style="width: 40px;">#</th><th>Barang</th><th style="width: 140px;">Kode</th><th style="width: 170px; text-align: center;">Jumlah pasang</th><th style="width: 50px;"></th></tr></thead>
                  <tbody id="pb-rows"></tbody>
                </table>
              </div>
              <div class="pb-summary" id="pb-summary"></div>
            </div>

            <button type="button" class="btn btn-success btn-lg btn-block btn-flat" id="pb-btn-next"><i class="fa fa-print"></i> Lanjut: pilih posisi mulai &amp; cetak</button>
            <div class="pb-hint text-center">Halaman cetak terbuka di tab baru, jadi daftar ini tetap ada untuk cetak ulang.</div>
          </div>
          {!! Form::close() !!}
        </div>
      </div>
    </div>
  </section>
</div>

<div class="modal fade" id="pb-modal" tabindex="-1" role="dialog">
  <div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button>
        <h4 class="modal-title">Hasil pencarian: <strong id="pb-modal-keyword"></strong></h4>
      </div>
      <div class="modal-body"><div class="pb-results" id="pb-results"></div></div>
      <div class="modal-footer">
        <button type="button" class="btn btn-default pull-left" data-dismiss="modal">Batal</button>
        <button type="button" class="btn btn-primary" id="pb-btn-add" disabled><i class="fa fa-plus"></i> Tambahkan ke daftar <span id="pb-add-count"></span></button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="pb-lmodal" tabindex="-1" role="dialog">
  <div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button>
        <h4 class="modal-title" id="pb-lmodal-title">Pilih loading barang</h4>
      </div>
      <div class="modal-body">
        {{-- Langkah A: daftar loading --}}
        <div id="pb-lstep-list">
          <div class="pb-lfilter">
            <input type="date" id="pb-lfrom" class="form-control" style="width: 160px;" value="{{ date('Y-m-d', strtotime('-30 days')) }}">
            <input type="date" id="pb-lto" class="form-control" style="width: 160px;" value="{{ date('Y-m-d') }}">
            <input type="text" id="pb-lkeyword" class="form-control pb-lkey" placeholder="ID loading, distributor, atau catatan" autocomplete="off">
            <button type="button" class="btn btn-primary btn-flat" id="pb-btn-lsearch"><i class="fa fa-search"></i> Tampilkan</button>
          </div>
          <div class="pb-results" id="pb-loadings"></div>
        </div>
        {{-- Langkah B: barang dalam loading --}}
        <div id="pb-lstep-items" style="display: none;">
          <div class="pb-lhead" id="pb-lhead"></div>
          <div class="pb-lbar">
            <label style="font-weight: 400; margin: 0;"><input type="checkbox" id="pb-lall"> Pilih semua yang bisa dicetak</label>
            <div>
              Jumlah pasang:
              <label style="font-weight: 400; margin: 0 0 0 8px;"><input type="radio" name="pb-lqty" value="pieces" checked> sesuai jumlah masuk</label>
              <label style="font-weight: 400; margin: 0 0 0 8px;"><input type="radio" name="pb-lqty" value="one"> 1 pasang</label>
            </div>
          </div>
          <div class="pb-results" id="pb-litems"></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-default pull-left" id="pb-btn-lback" style="display: none;"><i class="fa fa-arrow-left"></i> Loading lain</button>
        <button type="button" class="btn btn-default pull-left" data-dismiss="modal">Batal</button>
        <button type="button" class="btn btn-primary" id="pb-btn-ladd" disabled style="display: none;"><i class="fa fa-plus"></i> Tambahkan ke daftar <span id="pb-ladd-count"></span></button>
      </div>
    </div>
  </div>
</div>

@section('js-addon')
  <script type="text/javascript">
    (function () {
      // Satu lembar 9 x 14: 4 pasang mendatar per baris + kolom 9 diisi pasangan atas-bawah (7 pasang) = 63.
      var PAIRS_PER_SHEET = 4 * 14 + 7;
      var items = [];      // {id, name, code, qty}
      var resultMap = {};  // good_id -> {id, name, code}

      function esc(s) {
        return String(s === null || s === undefined ? '' : s)
          .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
      }
      function findItem(id) {
        for (var i = 0; i < items.length; i++) if (String(items[i].id) === String(id)) return items[i];
        return null;
      }
      function showError(msg) { $('#pb-error').html('<i class="fa fa-exclamation-triangle"></i> ' + esc(msg)).show(); }
      function codeNote(code) {
        if (!code) return 'Tidak punya kode, tidak bisa dicetak';
        if (code.length > 8) return 'Kode panjang: barcode garis jadi sangat rapat (QR tetap aman). Barang ini biasanya sudah punya barcode pabrik.';
        return '';
      }

      function doSearch() {
        var keyword = $.trim($('#pb-keyword').val());
        if (keyword === '') { $('#pb-keyword').focus(); return; }
        $('#pb-modal-keyword').text(keyword);
        $('#pb-results').html('<div class="pb-state"><i class="fa fa-spinner fa-spin"></i> Mencari...</div>');
        updateAdd();
        $('#pb-modal').modal('show');
        $.ajax({
          url: "{!! url($role . '/good/searchByKeywordGoodUnit/') !!}/" + encodeURIComponent(keyword),
          success: function (result) { renderResults(result.good_units || [], keyword); },
          error: function () { $('#pb-results').html('<div class="pb-state text-red">Gagal mengambil data. Coba lagi.</div>'); }
        });
      }

      function renderResults(list, keyword) {
        resultMap = {};
        var order = [];
        for (var i = 0; i < list.length; i++) {
          var r = list[i];
          if (resultMap[r.good_id]) continue;    // satu barang bisa muncul per satuan
          resultMap[r.good_id] = { id: String(r.good_id), name: r.name, code: $.trim(r.code || '') };
          order.push(r.good_id);
        }
        if (!order.length) {
          $('#pb-results').html('<div class="pb-state">Tidak ada barang untuk "' + esc(keyword) + '".</div>');
          updateAdd();
          return;
        }
        var html = '';
        for (var k = 0; k < order.length; k++) {
          var g = resultMap[order[k]], chosen = !!findItem(g.id), noCode = g.code === '';
          html += '<label class="pb-result' + (chosen || noCode ? ' is-off' : '') + '">'
            + '<input type="checkbox" class="pb-chk" data-id="' + esc(g.id) + '"' + (chosen ? ' checked disabled' : (noCode ? ' disabled' : '')) + '>'
            + '<span class="pb-result-name">' + esc(g.name) + '</span>'
            + (chosen ? '<span class="label label-default">Sudah dipilih</span>' : '')
            + (noCode ? '<span class="label label-warning">Tanpa kode</span>' : '<span class="pb-code">' + esc(g.code) + '</span>')
            + '</label>';
        }
        $('#pb-results').html(html);
        updateAdd();
      }

      // ── Ambil dari loading ─────────────────────────────────────────────
      var loadingItems = {};   // good_id -> {id, name, code, pieces, deleted}

      function openLoadingModal() {
        showLoadingList();
        $('#pb-lmodal').modal('show');
        if (!$('#pb-loadings').children().length) loadLoadings();
      }

      function showLoadingList() {
        $('#pb-lmodal-title').text('Pilih loading barang');
        $('#pb-lstep-items, #pb-btn-lback, #pb-btn-ladd').hide();
        $('#pb-lstep-list').show();
      }

      function loadLoadings() {
        $('#pb-loadings').html('<div class="pb-state"><i class="fa fa-spinner fa-spin"></i> Memuat loading...</div>');
        $.ajax({
          url: "{!! url($role . '/good/printBarcode/loadings') !!}",
          data: { from: $('#pb-lfrom').val(), to: $('#pb-lto').val(), keyword: $.trim($('#pb-lkeyword').val()) },
          success: function (result) {
            var list = result.loadings || [], html = '';
            if (!list.length) { $('#pb-loadings').html('<div class="pb-state">Tidak ada loading pada rentang ini.</div>'); return; }
            for (var i = 0; i < list.length; i++) {
              var l = list[i];
              html += '<div class="pb-loading-row" data-id="' + esc(l.id) + '">'
                + '<div class="pb-loading-main"><b>' + esc(l.date) + ' &middot; ' + esc(l.distributor) + '</b>'
                + (l.type === 'internal' ? ' <span class="label label-default">Internal</span>' : '')
                + '<div class="pb-loading-sub">ID ' + esc(l.id) + ' &middot; ' + esc(l.items) + ' baris barang' + (l.note ? ' &middot; ' + esc(l.note) : '') + '</div></div>'
                + '<i class="fa fa-chevron-right text-muted"></i></div>';
            }
            if (list.length >= 100) html += '<div class="pb-state">Hanya 100 loading terbaru yang ditampilkan. Persempit tanggal atau kata kunci.</div>';
            $('#pb-loadings').html(html);
          },
          error: function () { $('#pb-loadings').html('<div class="pb-state text-red">Gagal mengambil data. Coba lagi.</div>'); }
        });
      }

      function openLoading(id) {
        $('#pb-lstep-list').hide();
        $('#pb-lstep-items, #pb-btn-lback, #pb-btn-ladd').show();
        $('#pb-lmodal-title').text('Barang dalam loading');
        $('#pb-lhead').html('<i class="fa fa-spinner fa-spin"></i> Memuat...');
        $('#pb-litems').html('');
        $('#pb-lall').prop('checked', false);
        loadingItems = {};
        updateLoadingAdd();
        $.ajax({
          url: "{!! url($role . '/good/printBarcode/loading') !!}/" + encodeURIComponent(id),
          success: function (result) { renderLoadingItems(result.loading, result.items || []); },
          error: function () { $('#pb-lhead').html('<span class="text-red">Loading tidak ditemukan atau gagal dimuat.</span>'); }
        });
      }

      function renderLoadingItems(l, list) {
        $('#pb-lhead').html('<b>' + esc(l.date) + ' &middot; ' + esc(l.distributor) + '</b> <span class="text-muted">(ID ' + esc(l.id) + ')</span>'
          + (l.note ? '<div class="pb-loading-sub">' + esc(l.note) + '</div>' : ''));
        if (!list.length) { $('#pb-litems').html('<div class="pb-state">Loading ini tidak berisi barang.</div>'); return; }
        var html = '';
        for (var i = 0; i < list.length; i++) {
          var g = list[i], chosen = !!findItem(g.id), noCode = g.code === '', off = chosen || noCode || g.deleted;
          loadingItems[g.id] = g;
          html += '<label class="pb-result' + (off ? ' is-off' : '') + '">'
            + '<input type="checkbox" class="pb-lchk" data-id="' + esc(g.id) + '"' + (chosen ? ' checked disabled' : (off ? ' disabled' : '')) + '>'
            + '<span class="pb-result-name">' + esc(g.name) + '</span>'
            + (chosen ? '<span class="label label-default">Sudah dipilih</span>' : '')
            + (g.deleted ? '<span class="label label-danger">Barang dihapus</span>' : '')
            + (noCode ? '<span class="label label-warning">Tanpa kode</span>' : '<span class="pb-code">' + esc(g.code) + '</span>')
            + '<span class="pb-pcs">masuk ' + esc(g.pieces) + '</span>'
            + '</label>';
        }
        $('#pb-litems').html(html);
        updateLoadingAdd();
      }

      function updateLoadingAdd() {
        var $free = $('#pb-litems .pb-lchk:not(:disabled)');
        var n = $free.filter(':checked').length;
        $('#pb-btn-ladd').prop('disabled', n === 0);
        $('#pb-ladd-count').text(n ? '(' + n + ')' : '');
        $('#pb-lall').prop('checked', $free.length > 0 && n === $free.length);
      }

      function addFromLoading() {
        var perPiece = $('input[name="pb-lqty"]:checked').val() === 'pieces';
        var added = [];
        $('#pb-litems .pb-lchk:checked:not(:disabled)').each(function () {
          var g = loadingItems[String($(this).data('id'))];
          if (!g || findItem(g.id)) return;
          var qty = perPiece ? Math.min(500, Math.max(1, parseInt(g.pieces, 10) || 1)) : 1;
          added.push({ id: g.id, name: g.name, code: g.code, qty: qty });
        });
        for (var i = added.length - 1; i >= 0; i--) items.unshift(added[i]);
        renderItems();
        $('#pb-error').hide();
        $('#pb-lmodal').modal('hide');
      }

      function updateAdd() {
        var n = $('#pb-results .pb-chk:checked:not(:disabled)').length;
        $('#pb-btn-add').prop('disabled', n === 0);
        $('#pb-add-count').text(n ? '(' + n + ')' : '');
      }

      function addSelected() {
        var added = [];
        $('#pb-results .pb-chk:checked:not(:disabled)').each(function () {
          var g = resultMap[String($(this).data('id'))];
          if (!g || findItem(g.id)) return;
          added.push({ id: g.id, name: g.name, code: g.code, qty: 1 });
        });
        for (var i = added.length - 1; i >= 0; i--) items.unshift(added[i]);
        renderItems();
        $('#pb-error').hide();
        $('#pb-modal').modal('hide');
        $('#pb-keyword').val('').focus();
      }

      function renderItems() {
        var html = '';
        for (var i = 0; i < items.length; i++) {
          var it = items[i], note = codeNote(it.code);
          html += '<tr data-id="' + esc(it.id) + '">'
            + '<td class="text-muted">' + (i + 1) + '</td>'
            + '<td><input type="hidden" name="ids[]" value="' + esc(it.id) + '"><span class="pb-name">' + esc(it.name) + '</span>'
            + (note ? '<span class="pb-warn"><i class="fa fa-exclamation-triangle"></i> ' + esc(note) + '</span>' : '') + '</td>'
            + '<td class="pb-code">' + esc(it.code) + '</td>'
            + '<td align="center"><div class="pb-qty">'
            + '<button type="button" class="btn btn-default pb-minus" tabindex="-1">&minus;</button>'
            + '<input type="number" min="1" max="500" step="1" name="quantities[]" class="form-control pb-qty-input" value="' + esc(it.qty) + '">'
            + '<button type="button" class="btn btn-default pb-plus" tabindex="-1">+</button>'
            + '</div></td>'
            + '<td><button type="button" class="pb-remove" title="Hapus"><i class="fa fa-times"></i></button></td>'
            + '</tr>';
        }
        $('#pb-rows').html(html);
        $('#pb-empty').toggle(!items.length);
        $('#pb-table-wrap').toggle(!!items.length);
        updateSummary();
      }

      function updateSummary() {
        var pairs = 0;
        for (var i = 0; i < items.length; i++) pairs += items[i].qty;
        if (!pairs) { $('#pb-summary').text('Belum ada label yang akan dicetak.'); return; }
        var sheets = Math.ceil(pairs / PAIRS_PER_SHEET);
        $('#pb-summary').html(items.length + ' barang, <b>' + pairs + ' pasang (' + (pairs * 2) + ' label)</b>. '
          + 'Satu lembar baru muat ' + PAIRS_PER_SHEET + ' pasang, jadi sekitar <b>' + sheets + ' lembar</b> bila mulai dari lembar kosong.');
      }

      function setQty(id, v) {
        var it = findItem(id);
        if (!it) return;
        var q = parseInt(v, 10);
        it.qty = isNaN(q) || q < 1 ? 1 : Math.min(q, 500);
      }

      function submitForm() {
        $('#pb-error').hide();
        if (!items.length) { showError('Belum ada barang yang dipilih. Cari barang lalu tambahkan ke daftar.'); return; }
        document.getElementById('pb-form').submit();
      }

      $(document).ready(function () {
        renderItems();
        $('#pb-btn-search').on('click', doSearch);
        $('#pb-keyword').on('keydown', function (e) { if (e.which === 13) { e.preventDefault(); doSearch(); } });
        $('#pb-results').on('change', '.pb-chk', updateAdd);
        $('#pb-btn-add').on('click', addSelected);
        $('#pb-rows').on('click', '.pb-minus, .pb-plus', function () {
          var id = $(this).closest('tr').data('id'), it = findItem(id);
          if (!it) return;
          setQty(id, it.qty + ($(this).hasClass('pb-plus') ? 1 : -1));
          $(this).closest('tr').find('.pb-qty-input').val(it.qty);
          updateSummary();
        });
        $('#pb-rows').on('input change', '.pb-qty-input', function () {
          setQty($(this).closest('tr').data('id'), $(this).val());
          updateSummary();
        });
        $('#pb-rows').on('blur', '.pb-qty-input', function () {
          var it = findItem($(this).closest('tr').data('id'));
          if (it) $(this).val(it.qty);
        });
        $('#pb-rows').on('click', '.pb-remove', function () {
          var id = String($(this).closest('tr').data('id'));
          items = items.filter(function (it) { return String(it.id) !== id; });
          renderItems();
        });
        $('#pb-btn-next').on('click', submitForm);
        $('#pb-btn-loading').on('click', openLoadingModal);
        $('#pb-btn-lsearch').on('click', loadLoadings);
        $('#pb-lkeyword').on('keydown', function (e) { if (e.which === 13) { e.preventDefault(); loadLoadings(); } });
        $('#pb-loadings').on('click', '.pb-loading-row', function () { openLoading($(this).data('id')); });
        $('#pb-btn-lback').on('click', function () {
          showLoadingList();
          if (!$('#pb-loadings').children().length) loadLoadings();
        });
        $('#pb-litems').on('change', '.pb-lchk', updateLoadingAdd);
        $('#pb-lall').on('change', function () {
          $('#pb-litems .pb-lchk:not(:disabled)').prop('checked', this.checked);
          updateLoadingAdd();
        });
        $('#pb-btn-ladd').on('click', addFromLoading);

        // Dibuka dari halaman loading: ?loading=ID langsung menampilkan barangnya.
        var fromLoading = new URLSearchParams(window.location.search).get('loading');
        if (fromLoading && /^\d+$/.test(fromLoading)) {
          $('#pb-lmodal').modal('show');
          openLoading(fromLoading);
        }
        $('#pb-form').on('keydown', 'input', function (e) { if (e.which === 13 && this.id !== 'pb-keyword') e.preventDefault(); });
      });
    })();
  </script>
@endsection
