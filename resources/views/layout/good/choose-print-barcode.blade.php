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
        $('#pb-form').on('keydown', 'input', function (e) { if (e.which === 13 && this.id !== 'pb-keyword') e.preventDefault(); });
      });
    })();
  </script>
@endsection
