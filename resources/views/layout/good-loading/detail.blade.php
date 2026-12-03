<div class="content-wrapper">
  @include('layout' . '.error')

  <section class="content">
    <div class="row">
      <div class="col-xs-12">
        <div class="box">
          <div class="box-header">
            <h3 class="box-title"> {{ $default['page_name'] }}</h3>
            @if(canMenu('barang.print_barcode'))
              <a href="{{ url($role . '/good/printBarcode?loading=' . $good_loading->id) }}" target="_blank" class="btn btn-primary btn-flat pull-right">
                <i class="fa fa-barcode"></i> Cetak Barcode Barang
              </a>
            @endif
          </div>

          {!! Form::model($good_loading, array('class' => 'form-horizontal')) !!}
            <div class="box-body">
                <div class="panel-body">
                    <div class="row">
                        <div class="form-group">
                            {!! Form::label('system', 'PIC', array('class' => 'col-sm-2 control-label')) !!}
                            <div class="col-sm-4">
                                {!! Form::text('system', $good_loading->created_at . ' ' . $good_loading->actor()->name, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                            </div>
                        </div>
                        <div class="form-group">
                            {!! Form::label('distributor_id', 'Distributor', array('class' => 'col-sm-2 control-label')) !!}
                            <div class="col-sm-4">
                                {!! Form::text('distributor', $good_loading->distributor->name, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                            </div>
                        </div>
                        <div class="form-group">
                            {!! Form::label('loading_date', 'Tanggal Pembelian', array('class' => 'col-sm-2 control-label')) !!}
                            <div class="col-sm-4">
                                {!! Form::text('loading_date', displayDate($good_loading->loading_date), array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                            </div>
                        </div>
                        <div class="form-group">
                            {!! Form::label('type', 'Type', array('class' => 'col-sm-2 left control-label')) !!}
                            <div class="col-sm-4">
                                {!! Form::text('type', null, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                            </div>
                        </div>
                        <div class="form-group">
                            {!! Form::label('payment', 'Jenis Pembayaran', array('class' => 'col-sm-2 left control-label')) !!}
                            <div class="col-sm-4">
                                @if($good_loading->payment == 'cash')
                                    {!! Form::text('payment', null, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                                    ini
                                @else
                                    @if($good_loading->getPayment() == null)
                                        {!! Form::text('payment', '-', array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                                    @else
                                        {!! Form::text('payment', $good_loading->getPayment()->code . ' - ' . $good_loading->getPayment()->name, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                                    @endif
                                @endif
                            </div>
                        </div>
                        @if($good_loading->payment == '1111' && \App\Models\GoodLoading::punyaKolomLaci())
                        <div class="form-group">
                            {!! Form::label('cash_drawer', 'Diambil dari laci/kasir', array('class' => 'col-sm-2 left control-label')) !!}
                            <div class="col-sm-4">
                                {!! Form::text('cash_drawer', $good_loading->cash_drawer ? \App\Services\TutupKasir::namaLaci($good_loading->cash_drawer) : 'Belum dipilih (ubah loading untuk memilih)', array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                            </div>
                        </div>
                        @endif
                        <div class="form-group">
                            {!! Form::label('note', 'Catatan', array('class' => 'col-sm-2 left control-label')) !!}
                            <div class="col-sm-4">
                                {!! Form::text('note', null, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                            </div>
                        </div>
                        <div class="form-group">
                            {!! Form::label('checker', 'PIC Check Barang', array('class' => 'col-sm-2 control-label')) !!}
                            <div class="col-sm-4">
                                {!! Form::text('checker', null, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                            </div>
                        </div>
                        @if($good_loading->potonganNota() > 0)
                        <div class="form-group">
                            {!! Form::label('discount', 'Potongan Nota', array('class' => 'col-sm-2 control-label')) !!}
                            <div class="col-sm-4">
                                {!! Form::text('discount', showRupiah($good_loading->potonganNota()), array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                            </div>
                        </div>
                        @endif
                        <div class="form-group">
                            {!! Form::label('total_item_price', 'Total Harga', array('class' => 'col-sm-2 control-label')) !!}
                            <div class="col-sm-4">
                                {!! Form::text('total_item_price', showRupiah($good_loading->total_item_price), array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                            </div>
                        </div>
                    </div>

                    <div class="form-group col-sm-12" style="overflow-x:scroll">
                        <table class="table table-bordered table-striped">
                            <thead>
                                <th>No</th>
                                <th>Barcode</th>
                                <th>Nama</th>
                                <th>Expired</th>
                                <th>Jumlah Input</th>
                                <th>Jumlah Real</th>
                                @if(canMenu('info.harga_beli'))
                                    <th>Harga Beli</th>
                                    <th>Total Harga</th>
                                @endif
                                <th>Stock Sebelumnya</th>
                                <th>Harga Jual</th>
                            </thead>
                            <tbody>
                                <?php $i = 1 ?>
                                @foreach($good_loading->detailsWithDeleted() as $detail)
                                    <tr @if($detail->good->deleted_at != null) style="background-color: red" @endif>
                                        <td>{{ $i++ }}</td>
                                        <td>
                                            <a href="{{ url($role . '/good/' . $detail->good->id . '/loading/2023-01-01/' . date('Y-m-d') . '/10') }}" class="btn" target="_blank()">
                                            {{ $detail->good->code }}</a>
                                        </td>
                                        <td>
                                            {{ $detail->good->getFullName() }}
                                        </td>
                                        <td>
                                            {{ $detail->expiry_date }}
                                        </td>
                                        <td>
                                            {{ $detail->quantity . ' @' . $detail->good_unit->unit->name . ' (' . $detail->good_unit->unit->code . ')' }}
                                        </td>
                                        <td>
                                            {{ $detail->real_quantity . ' ' . $detail->good_unit->unit->base }}
                                        </td>
                                        @if(canMenu('info.harga_beli'))
                                            <td style="text-align: right;">
                                                {{ showRupiah($detail->price) }}
                                            </td>
                                            <td style="text-align: right;">
                                                {{ showRupiah($detail->quantity * $detail->price) }}
                                            </td>
                                        @endif
                                        <td>
                                            {{ checkNull($detail->last_stock) }}
                                        </td>
                                        <td style="text-align: right;">
                                            {{ showRupiah($detail->selling_price) }}
                                            @if(canMenu('info.laba'))
                                              <br>Untung: {{ showRupiah(roundMoney($detail->selling_price) - $detail->price) . ' (' . calculateProfit($detail->price, roundMoney($detail->selling_price)) }}%)<br>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    {!! Form::close() !!}
                    Total item = {{ $i-1 }}<br>
                    Total qty = {{ $good_loading->detailsWithDeleted()->sum('quantity') }}

                    @include('layout.action-log', ['logs' => \App\Models\ActionLog::untuk('good_loading_id', $good_loading->id)])
                </div>
            </div>
        </div>
    </div>
</div>
    </section>
</div>

<style type="text/css">
    .select2-container--default .select2-selection--multiple .select2-selection__choice {
        background-color: rgb(60, 141, 188) !important;
    }
</style>
@section('js-addon')
@endsection
