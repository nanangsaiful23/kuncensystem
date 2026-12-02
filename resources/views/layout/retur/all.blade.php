@extends('layout.user', ['role' => 'admin', 'title' => 'Admin'])

@section('content')
  <style type="text/css">
    table, th, td
    {
      border: solid 2px black !important;
    }
    .retur-muted { color: #666; font-size: 12px; }
    .retur-field { margin-bottom: 12px; }
    .retur-field label { display: block; font-weight: 600; margin-bottom: 4px; }
  </style>

  @php
    $belum   = $status === 'null';
    $akunKas = \App\Models\ReturItem::AKUN_UANG;
    $kolomKas = \App\Models\ReturItem::punyaKolomKas();
    $pilihanLaci = $kolomKas ? \App\Services\TutupKasir::pilihanLaci() : [];
    $teksKas = function ($item) use ($akunKas) {
        if ($item->returned_type !== 'uang') {
            return null;
        }
        if (empty($item->cash_account)) {
            return '1111 Kas di Tangan (laci tidak dicatat)';
        }
        $teks = $item->cash_account . ' ' . ($akunKas[$item->cash_account] ?? '');
        if (! empty($item->cash_drawer)) {
            $teks .= ' — laci ' . \App\Services\TutupKasir::namaLaci($item->cash_drawer);
        }
        return $teks;
    };
  @endphp

  <div class="content-wrapper">
    <section class="content">
      <div class="row">
        <div class="col-xs-12">
          <div class="box">
            <div class="box-header">
              <h3 class="box-title">{{ $default['page_name'] }}</h3>
            </div>
            @if($errors->any())
              <div class="alert alert-danger" style="margin: 0 10px 10px;">
                @foreach($errors->all() as $error)
                  {{ $error }}<br>
                @endforeach
              </div>
            @endif
            <div class="box-body">
              {!! Form::label('show', 'Show', array('class' => 'col-sm-1 control-label')) !!}
             <div class="col-sm-1">
                {!! Form::select('show', getPaginations(), $pagination, ['class' => 'form-control', 'style'=>'width: 100%', 'id' => 'show', 'onchange' => 'advanceSearch()']) !!}
              </div>
              {!! Form::label('distributor_id', 'Distributor', array('class' => 'col-sm-1 control-label')) !!}
             <div class="col-sm-2">
                {!! Form::select('distributor_id', getDistributorLists(), $distributor_id, ['class' => 'form-control select2', 'style'=>'width: 100%', 'id' => 'distributor_id', 'onchange' => 'advanceSearch()']) !!}
              </div>
              {!! Form::label('status', 'Status', array('class' => 'col-sm-1 control-label')) !!}
             <div class="col-sm-2">
                {!! Form::select('status', ['null' => 'Belum diretur', 'sudah' => 'Sudah diretur (semua)', 'uang' => 'Sudah diretur: uang', 'barang' => 'Sudah diretur: barang'], $status, ['class' => 'form-control select2', 'style'=>'width: 100%', 'id' => 'status', 'onchange' => 'advanceSearch()']) !!}
              </div>
            </div>
            <div class="box-body" style="overflow-x:scroll; color: black !important">
              <a href="{{ url($role . '/retur/create') }}" class="btn btn-success" style="margin-bottom: 10px;">Tambah Retur Barang ke Distributor</a>
              @if($belum)
                <a href="{{ url($role . '/retur/' . $distributor_id . '/sudah/' . $pagination) }}" class="btn btn-default" style="margin-bottom: 10px;">Lihat barang yang sudah diretur</a>
              @else
                <a href="{{ url($role . '/retur/' . $distributor_id . '/null/' . $pagination) }}" class="btn btn-default" style="margin-bottom: 10px;">Lihat barang yang belum diretur</a>
              @endif

              @if($belum)
              <table id="example1" class="table table-bordered table-striped">
                <thead>
                <tr>
                  <th width="12%">Tanggal Ditambahkan</th>
                  <th width="15%">Distributor</th>
                  <th>Nama Barang</th>
                  <th width="8%">Jumlah</th>
                  <th width="12%">Nilai (harga beli)</th>
                  <th width="10%">Aksi</th>
                </tr>
                </thead>
                <tbody id="table-good">
                  @forelse($returs as $i => $item)
                    @php
                      $nama = formatGoodName($item->type_name, $item->good_name) . ' ' . $item->unit_name;
                      $kode = $item->id . '-' . $item->distributor_id;
                    @endphp
                    <tr>
                      <td>{{ $item->created_at }}</td>
                      <td>{{ $item->distributor_name }}</td>
                      <td>{{ $nama }}</td>
                      <td>{{ $item->total }}</td>
                      <td>{{ showRupiah($item->buy_price * $item->total) }}</td>
                      <td>
                        <button type="button" class="btn btn-warning" data-toggle="modal" data-target="#modal-retur-{{ $kode }}">Retur Barang</button>

                        <div class="modal fade" id="modal-retur-{{ $kode }}">
                          <div class="modal-dialog">
                            <div class="modal-content">
                              <form action="{{ url('admin/retur/' . $item->id) }}" method="POST" class="form-retur" data-harga="{{ (float) $item->buy_price }}">
                                {{ csrf_field() }}
                                {{ method_field('PUT') }}
                                <input type="hidden" name="distributor_id" value="{{ $item->distributor_id }}">
                                <div class="modal-header">
                                  <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                    <span aria-hidden="true">&times;</span></button>
                                  <h4 class="modal-title">Retur {{ $nama }} ke {{ $item->distributor_name }}</h4>
                                </div>
                                <div class="modal-body" style="color:black">
                                  <div class="retur-field">
                                    <label>Jumlah barang yang diretur (maks. {{ $item->total }})</label>
                                    <input type="number" name="qty" class="form-control retur-qty" min="1" max="{{ $item->total }}" value="{{ $item->total }}" required>
                                    <div class="retur-muted">Nilai: <b class="retur-nilai">{{ showRupiah($item->buy_price * $item->total) }}</b> ({{ showRupiah($item->buy_price) }} per {{ $item->unit_name }})</div>
                                  </div>
                                  <div class="retur-field">
                                    <label>Distributor mengembalikan dalam bentuk</label>
                                    <label style="font-weight:normal; display:inline; margin-right:16px;"><input type="radio" name="type" value="uang" class="retur-type" checked> Uang</label>
                                    <label style="font-weight:normal; display:inline;"><input type="radio" name="type" value="barang" class="retur-type"> Barang (stok bertambah lagi)</label>
                                  </div>
                                  <div class="retur-uang">
                                    <div class="retur-field">
                                      <label>Uang masuk ke</label>
                                      <select name="cash_account" class="form-control retur-akun">
                                        @foreach($akunKas as $kodeAkun => $namaAkun)
                                          <option value="{{ $kodeAkun }}">{{ $kodeAkun }} - {{ $namaAkun }}</option>
                                        @endforeach
                                      </select>
                                    </div>
                                    @if($kolomKas)
                                    <div class="retur-field retur-laci">
                                      <label>Masuk ke laci/kasir</label>
                                      <select name="cash_drawer" class="form-control">
                                        <option value="">Pilih laci/kasir...</option>
                                        @foreach($pilihanLaci as $laciKey => $laciNama)
                                          <option value="{{ $laciKey }}">{{ $laciNama }}</option>
                                        @endforeach
                                      </select>
                                      <div class="retur-muted">Perkiraan isi laci ini di Tutup Kasir ikut bertambah sebesar nilai retur.</div>
                                    </div>
                                    @endif
                                  </div>
                                </div>
                                <div class="modal-footer">
                                  <button type="button" class="btn btn-default pull-left" data-dismiss="modal">Batal</button>
                                  <button type="submit" class="btn btn-primary">Simpan Retur</button>
                                </div>
                              </form>
                            </div>
                          </div>
                        </div>
                      </td>
                    </tr>
                  @empty
                    <tr><td colspan="6" class="text-center">Tidak ada barang yang menunggu diretur.</td></tr>
                  @endforelse
                </tbody>
              </table>
              @else
              <table id="example1" class="table table-bordered table-striped">
                <thead>
                <tr>
                  <th width="10%">Tanggal Diretur</th>
                  <th width="10%">Tanggal Ditambahkan</th>
                  <th width="14%">Distributor</th>
                  <th>Nama Barang</th>
                  <th width="7%">Jumlah</th>
                  <th width="8%">Bentuk</th>
                  <th width="11%">Nilai</th>
                  <th width="20%">Uang masuk ke / Keterangan</th>
                </tr>
                </thead>
                <tbody id="table-good">
                  @forelse($returs as $item)
                    <tr>
                      <td>{{ displayDate($item->returned_date) }}</td>
                      <td>{{ $item->created_at }}</td>
                      <td>{{ $item->distributor_name }}</td>
                      <td>{{ formatGoodName($item->type_name, $item->good_name) . ' ' . $item->unit_name }}</td>
                      <td>{{ $item->total }}</td>
                      <td>{{ $item->returned_type === 'uang' ? 'Uang' : 'Barang' }}</td>
                      <td>{{ showRupiah(! empty($item->journal_amount) ? $item->journal_amount : $item->buy_price * $item->total) }}</td>
                      <td>
                        @if($item->returned_type === 'uang')
                          {{ $teksKas($item) }}
                          @if($kolomKas)
                            @php
                              $kodeUbah = 'kas-' . $item->id . '-' . $item->distributor_id . '-' . $item->returned_date . '-' . ($item->journal_id ?: 'lama');
                              $akunSekarang = $item->cash_account ?: '1111';
                              $laciRow = $pilihanLaci;
                              if (! empty($item->cash_drawer) && ! isset($laciRow[$item->cash_drawer])) {
                                  $laciRow[$item->cash_drawer] = \App\Services\TutupKasir::namaLaci($item->cash_drawer);
                              }
                            @endphp
                            <br><button type="button" class="btn btn-xs btn-{{ empty($item->cash_drawer) && $akunSekarang === '1111' ? 'warning' : 'default' }}" style="margin-top:4px" data-toggle="modal" data-target="#modal-{{ $kodeUbah }}">
                              {{ empty($item->cash_drawer) && $akunSekarang === '1111' ? 'Pilih laci/kasir' : 'Ubah kas/laci' }}
                            </button>

                            <div class="modal fade" id="modal-{{ $kodeUbah }}">
                              <div class="modal-dialog">
                                <div class="modal-content">
                                  <form action="{{ url('admin/retur/' . $item->id . '/kas') }}" method="POST" class="form-retur">
                                    {{ csrf_field() }}
                                    {{ method_field('PUT') }}
                                    <input type="hidden" name="distributor_id" value="{{ $item->distributor_id }}">
                                    <input type="hidden" name="returned_date" value="{{ $item->returned_date }}">
                                    <input type="hidden" name="journal_id" value="{{ $item->journal_id }}">
                                    <input type="radio" name="type" value="uang" class="retur-type" checked style="display:none">
                                    <div class="modal-header">
                                      <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                                      <h4 class="modal-title">Kas/laci uang retur {{ formatGoodName($item->type_name, $item->good_name) . ' ' . $item->unit_name }}</h4>
                                    </div>
                                    <div class="modal-body" style="color:black">
                                      <p>{{ $item->total }} {{ $item->unit_name }} ke {{ $item->distributor_name }}, diretur {{ displayDate($item->returned_date) }}.</p>
                                      <div class="retur-uang">
                                        <div class="retur-field">
                                          <label>Uang masuk ke</label>
                                          <select name="cash_account" class="form-control retur-akun">
                                            @foreach($akunKas as $kodeAkun => $namaAkun)
                                              <option value="{{ $kodeAkun }}" @selected($akunSekarang === (string) $kodeAkun)>{{ $kodeAkun }} - {{ $namaAkun }}</option>
                                            @endforeach
                                          </select>
                                        </div>
                                        <div class="retur-field retur-laci">
                                          <label>Masuk ke laci/kasir</label>
                                          <select name="cash_drawer" class="form-control">
                                            <option value="">Pilih laci/kasir...</option>
                                            @foreach($laciRow as $laciKey => $laciNama)
                                              <option value="{{ $laciKey }}" @selected($item->cash_drawer === $laciKey)>{{ $laciNama }}</option>
                                            @endforeach
                                          </select>
                                          <div class="retur-muted">Perkiraan isi laci ini di Tutup Kasir tanggal {{ displayDate($item->returned_date) }} ikut bertambah sebesar nilai retur.</div>
                                        </div>
                                      </div>
                                    </div>
                                    <div class="modal-footer">
                                      <button type="button" class="btn btn-default pull-left" data-dismiss="modal">Batal</button>
                                      <button type="submit" class="btn btn-primary">Simpan</button>
                                    </div>
                                  </form>
                                </div>
                              </div>
                            </div>
                          @endif
                        @elseif(! empty($item->good_loading_id))
                          <a href="{{ url('admin/good-loading/' . $item->good_loading_id . '/detail') }}">Loading barang pengganti #{{ $item->good_loading_id }}</a>
                        @else
                          Diganti barang
                        @endif
                      </td>
                    </tr>
                  @empty
                    <tr><td colspan="8" class="text-center">Belum ada barang yang diretur.</td></tr>
                  @endforelse
                </tbody>
              </table>
              @endif

              @if($returs instanceof \Illuminate\Contracts\Pagination\Paginator)
                {{ $returs->links() }}
              @endif
            </div>
          </div>
        </div>
      </div>
    </section>
  </div>

  @section('js-addon')
    <script type="text/javascript">
      $(document).ready(function(){
          $('.select2').select2();

          function rupiah(n) { return 'Rp' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

          function aturForm(form) {
            var uang = form.find('.retur-type:checked').val() === 'uang';
            form.find('.retur-uang').toggle(uang);
            var kasTangan = form.find('.retur-akun').val() === '1111';
            form.find('.retur-laci').toggle(uang && kasTangan);
            form.find('.retur-laci select').prop('required', uang && kasTangan);
            if (form.find('.retur-qty').length) {
              var qty = parseInt(form.find('.retur-qty').val(), 10) || 0;
              form.find('.retur-nilai').text(rupiah(qty * parseFloat(form.data('harga'))));
            }
          }

          $('.form-retur').each(function () { aturForm($(this)); });
          $(document).on('change input', '.form-retur .retur-type, .form-retur .retur-akun, .form-retur .retur-qty', function () {
            aturForm($(this).closest('form'));
          });
          $(document).on('submit', '.form-retur', function () {
            $(this).find('button[type=submit]').prop('disabled', true).text('Menyimpan...');
          });
      });

    function advanceSearch()
    {
      var show           = $('#show').val();
      var distributor_id = $('#distributor_id').val() || 'all';
      var status         = $('#status').val();
      window.location = window.location.origin + '/admin/retur/' + distributor_id + '/' + status + '/' + show;
    }
    </script>
  @endsection
@endsection
