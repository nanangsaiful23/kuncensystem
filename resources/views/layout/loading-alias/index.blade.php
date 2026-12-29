{{-- Alias Barang Distributor: nama barang di nota → barang di sistem (LoadingAliasController) --}}
<style>
  .alias-tbl td, .alias-tbl th { vertical-align: middle !important; }
  .alias-muted { color: #777; font-size: 12px; }
  .alias-off { opacity: .55; }
  .alias-cand { padding: 6px 8px; border: 1px solid #ddd; border-radius: 4px; margin-bottom: 4px; cursor: pointer; }
  .alias-cand:hover { background: #f3f7ff; border-color: #9bb7e8; }
  .alias-cand.dipilih { background: #e6f4ea; border-color: #34a853; }
</style>

<div class="content-wrapper">
  @include('layout' . '.alert-message', ['type' => $default['type'], 'data' => $default['data'], 'color' => $default['color']])

  <section class="content">
    @include('layout.menu-halaman', ['menu' => 'loading'])
    <div class="row">
      <div class="col-xs-12">
        <div class="box">
          <div class="box-header">
            <h3 class="box-title">{{ $default['page_name'] }}</h3>
            <p class="alias-muted" style="margin:6px 0 0;">
              Nama barang di nota distributor yang sudah pernah dicocokkan ke barang di sistem. Alias dibuat/diperbarui
              otomatis saat loading yang diisi dari foto nota disimpan. Alias yang barangnya discontinue otomatis nonaktif
              (aktif lagi kalau barangnya aktif lagi).
            </p>
          </div>

          @if($errors->any())
            <div class="alert alert-danger" style="margin: 0 10px 10px;">
              @foreach($errors->all() as $error) {{ $error }}<br> @endforeach
            </div>
          @endif

          @if(! $siap)
            <div class="box-body">
              <div class="alert alert-warning">Tabel alias belum bisa dibuat otomatis. Jalankan <code>docs/sql/2026-12-03-alias-barang-distributor.sql</code> di phpMyAdmin.</div>
            </div>
          @else
          <div class="box-body">
            <form method="GET" action="{{ url($role . '/loading-alias') }}" class="form-inline" style="margin-bottom:12px;">
              <select name="distributor_id" class="form-control select2" style="min-width:220px;" onchange="this.form.submit()">
                <option value="0">Semua distributor</option>
                @foreach($distributors as $d)
                  <option value="{{ $d->id }}" @selected($distributorId == $d->id)>{{ $d->name }} ({{ $jumlahPerDistributor[$d->id] ?? 0 }})</option>
                @endforeach
              </select>
              <select name="status" class="form-control" onchange="this.form.submit()">
                <option value="aktif" @selected($status === 'aktif')>Aktif</option>
                <option value="nonaktif" @selected($status === 'nonaktif')>Nonaktif</option>
                <option value="semua" @selected($status === 'semua')>Semua</option>
              </select>
              <input type="text" name="q" value="{{ $q }}" class="form-control" placeholder="Cari nama nota / kode / barang">
              <button type="submit" class="btn btn-default"><i class="fa fa-search"></i> Cari</button>
              <span class="alias-muted" style="margin-left:8px;">{{ $aliases->total() }} alias</span>
            </form>

            <div class="table-responsive">
              <table class="table table-bordered table-striped alias-tbl">
                <thead>
                  <tr>
                    <th>Distributor</th>
                    <th>Nama di nota</th>
                    <th>Kode</th>
                    <th>Barang di sistem</th>
                    <th>Satuan</th>
                    <th>Konversi</th>
                    <th>Status</th>
                    <th>Dipakai</th>
                    <th></th>
                  </tr>
                </thead>
                <tbody>
                  @forelse($aliases as $a)
                    @php
                      $good = $a->good;
                      $units = $good ? $good->good_units->map(fn ($u) => ['id' => $u->unit_id, 'name' => optional($u->unit)->name])->values() : collect();
                      $payload = [
                        'id' => $a->id, 'distributor_id' => $a->distributor_id, 'alias_name' => $a->alias_name,
                        'alias_code' => $a->alias_code, 'good_id' => $a->good_id,
                        'good_name' => $good ? $good->getFullName() : null, 'unit_id' => $a->unit_id,
                        'unit_qty' => $a->unit_qty, 'nota_qty' => $a->nota_qty ?? 1, 'is_active' => $a->is_active, 'units' => $units,
                      ];
                    @endphp
                    <tr class="{{ $a->is_active ? '' : 'alias-off' }}">
                      <td>{{ optional($a->distributor)->name ?? ('#' . $a->distributor_id) }}</td>
                      <td><b>{{ $a->alias_name }}</b></td>
                      <td>{{ $a->alias_code }}</td>
                      <td>
                        @if($good)
                          <a href="{{ url($role . '/good/' . $good->id . '/detail') }}" target="_blank">{{ $good->getFullName() }}</a>
                          @if($good->is_discontinued) <span class="label label-default">discontinue</span> @endif
                          @if($good->trashed()) <span class="label label-danger">terhapus</span> @endif
                        @else
                          <span class="text-danger">Barang #{{ $a->good_id }} tidak ada</span>
                        @endif
                      </td>
                      <td>{{ optional($a->unit)->name ?? '—' }}</td>
                      @php $angka = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ','); @endphp
                      <td>{{ $angka($a->nota_qty ?? 1) }} nota = {{ $angka($a->unit_qty) }} {{ optional($a->unit)->name ?? 'satuan dasar' }}</td>
                      <td>
                        @if($a->is_active)
                          <span class="label label-success">aktif</span>
                        @else
                          <span class="label label-default">nonaktif{{ $a->inactive_reason ? ' (' . $a->inactive_reason . ')' : '' }}</span>
                        @endif
                      </td>
                      <td class="alias-muted">
                        {{ $a->used_count }}×
                        @if($a->last_good_loading_id)
                          <br><a href="{{ url($role . '/good-loading/' . $a->last_good_loading_id . '/detail') }}" target="_blank">loading #{{ $a->last_good_loading_id }}</a>
                        @endif
                        <br>{{ optional($a->updated_at)->format('Y-m-d') }}
                      </td>
                      <td>
                        <button type="button" class="btn btn-xs btn-warning btn-ubah-alias"
                          data-alias="{{ json_encode($payload) }}"><i class="fa fa-pencil"></i> Ubah</button>
                      </td>
                    </tr>
                  @empty
                    <tr><td colspan="9" class="text-center alias-muted">Belum ada alias.</td></tr>
                  @endforelse
                </tbody>
              </table>
            </div>
            {{ $aliases->links() }}
          </div>
          @endif
        </div>
      </div>
    </div>
  </section>
</div>

@if($siap)
<div class="modal fade" id="modal-alias">
  <div class="modal-dialog"><div class="modal-content">
    <form method="POST" id="form-alias">
      {{ csrf_field() }}
      <input type="hidden" name="_method" value="PUT">
      <div class="modal-header">
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
        <h4 class="modal-title"><i class="fa fa-pencil"></i> Ubah Alias</h4>
      </div>
      <div class="modal-body">
        <div class="form-group">
          <label>Nama di nota</label>
          <input type="text" class="form-control" id="alias-name" readonly>
        </div>
        <div class="form-group">
          <label>Barang di sistem</label>
          <div id="alias-good-name" style="font-weight:600;margin-bottom:6px;"></div>
          <input type="hidden" name="good_id" id="alias-good-id">
          <div class="input-group">
            <input type="text" class="form-control" id="alias-search" placeholder="Ganti barang: ketik nama lalu Enter">
            <span class="input-group-btn"><button type="button" class="btn btn-default" id="alias-search-btn"><i class="fa fa-search"></i></button></span>
          </div>
          <div id="alias-cands" style="margin-top:6px;max-height:220px;overflow:auto;"></div>
        </div>
        <div class="row">
          <div class="col-sm-6 form-group">
            <label>Satuan di loading</label>
            <select name="unit_id" id="alias-unit" class="form-control"></select>
          </div>
          <div class="col-sm-6 form-group">
            <label>Konversi</label>
            <div style="display:flex;align-items:center;gap:6px">
              <input type="text" name="nota_qty" id="alias-per" class="form-control" style="width:70px" inputmode="decimal">
              <span>nota =</span>
              <input type="text" name="unit_qty" id="alias-qty" class="form-control" style="width:70px" inputmode="decimal">
              <span>satuan loading</span>
            </div>
            <small class="alias-muted">Nota per BOX isi 10, loading per PCS → 1 = 10. Nota per PCS (sachet), toko per renteng isi 12 → 12 = 1.</small>
          </div>
        </div>
        <div class="form-group">
          <label>Kode barang distributor</label>
          <input type="text" name="alias_code" id="alias-code" class="form-control" placeholder="Opsional">
        </div>
        <div class="checkbox">
          <label><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" id="alias-active"> Aktif (dipakai saat mencocokkan nota)</label>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-warning"><i class="fa fa-save"></i> Simpan</button>
      </div>
    </form>
  </div></div>
</div>
@endif

@section('js-addon')
<script>
$(function () {
  $('.select2').select2();

  var URL_BASE  = "{{ url($role . '/loading-alias') }}/";
  var URL_MATCH = "{{ url($role . '/api/loading-match') }}";
  var URL_BYID  = "{{ url($role . '/good/searchById') }}/";
  var cur = null;

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }

  function isiSatuan(units, pilih) {
    var h = '<option value="">Satuan dasar</option>';
    $.each(units || [], function (_, u) { h += '<option value="' + u.id + '"' + (String(u.id) === String(pilih) ? ' selected' : '') + '>' + esc(u.name) + '</option>'; });
    $('#alias-unit').html(h);
  }

  $('.btn-ubah-alias').on('click', function () {
    cur = $(this).data('alias');
    $('#form-alias').attr('action', URL_BASE + cur.id);
    $('#alias-name').val(cur.alias_name);
    $('#alias-good-id').val(cur.good_id);
    $('#alias-good-name').text(cur.good_name || ('Barang #' + cur.good_id));
    $('#alias-qty').val(cur.unit_qty);
    $('#alias-per').val(cur.nota_qty || 1);
    $('#alias-code').val(cur.alias_code || '');
    $('#alias-active').prop('checked', !!cur.is_active);
    $('#alias-search').val('');
    $('#alias-cands').empty();
    isiSatuan(cur.units, cur.unit_id);
    $('#modal-alias').modal('show');
  });

  function cari() {
    var v = $.trim($('#alias-search').val());
    if (!v || !cur) return;
    $('#alias-cands').html('<div class="alias-muted"><i class="fa fa-spinner fa-spin"></i> Mencari...</div>');
    $.getJSON(URL_MATCH, { distributor_id: cur.distributor_id, names: [v] }).done(function (res) {
      var r = (res.results || [])[0] || {}, list = r.candidates || [];
      if (r.status === 'alias' && r.good) list = [r.good];
      if (!list.length) { $('#alias-cands').html('<div class="alias-muted">Tidak ada hasil.</div>'); return; }
      var h = '';
      $.each(list, function (_, c) {
        h += '<div class="alias-cand" data-id="' + c.good_id + '" data-name="' + esc(c.name) + '">'
           + '<b>' + esc(c.name) + '</b> <span class="alias-muted">' + esc(c.unit) + ' · stok ' + c.stock
           + (c.last_distributor ? ' · ' + esc(c.last_distributor) : '') + '</span></div>';
      });
      $('#alias-cands').html(h);
    }).fail(function () { $('#alias-cands').html('<div class="text-danger">Gagal mencari.</div>'); });
  }
  $('#alias-search').on('keydown', function (e) { if (e.keyCode === 13) { e.preventDefault(); cari(); } });
  $('#alias-search-btn').on('click', cari);

  $('#alias-cands').on('click', '.alias-cand', function () {
    var id = $(this).data('id'), nm = $(this).data('name');
    $('.alias-cand').removeClass('dipilih'); $(this).addClass('dipilih');
    $('#alias-good-id').val(id);
    $('#alias-good-name').text(nm);
    $.getJSON(URL_BYID + id).done(function (res) {
      isiSatuan($.map(res.units || [], function (u) { return { id: u.unit_id, name: u.unit }; }), '');
    });
  });
});
</script>
@endsection
