<div class="content-wrapper">

  @include('layout' . '.alert-message', ['type' => $default['type'], 'data' => $default['data'], 'color' => $default['color']])

  <section class="content">
    @include('layout.menu-halaman', ['menu' => 'kasir'])
    <div class="row">
      <div class="col-xs-12">
        <div class="box">
          <div class="box-header">
            <h3 class="box-title">{{ $default['page_name'] }}</h3>
          </div>
          <div class="box-body">
            {!! Form::label('start_date', 'Tanggal Awal', array('class' => 'col-sm-1 control-label')) !!}
            <div class="col-sm-2">
              <div class="input-group date">
                <input type="text" class="form-control pull-right" id="datepicker" name="start_date" value="{{ $start_date }}" onchange="changeDate()">
              </div>
            </div>
            {!! Form::label('end_date', 'Tanggal Akhir', array('class' => 'col-sm-1 control-label')) !!}
            <div class="col-sm-2">
              <div class="input-group date">
                <input type="text" class="form-control pull-right" id="datepicker2" name="end_date" value="{{ $end_date }}" onchange="changeDate()">
              </div>
            </div>
          </div>
          <div class="box-body" style="overflow-x:scroll;">
            <h2>Total transaksi akhir: {{ showRupiah($transactions['normal_cash'] + $transactions['normal_transfer'] + $transactions['retur_cash'] + $transactions['retur_transfer'] + $transactions['not_valid'] + $transactions['internal'] + $transactions['credit'] + $transactions['piutang'] + $transactions['modal'] + $transactions['stock_opname']) }}</h2>

            <table style="font-size: 16px;">
              <tr>
                <td>Total transaksi cash (normal + retur)</td>
                <td>:</td>
                <td style="text-align: right;">{{ showRupiah($transactions['normal_cash'] + $transactions['retur_cash']) }}</td>
              </tr>
              <tr>
                <td>Total transaksi transfer (normal + retur)</td>
                <td>:</td>
                <td style="text-align: right;">{{ showRupiah($transactions['normal_transfer'] + $transactions['retur_transfer']) }}</td>
              </tr>
              <tr>
                <td>Total transaksi double/tidak valid</td>
                <td>:</td>
                <td style="text-align: right;">{{ showRupiah($transactions['not_valid']) }}</td>
              </tr>
              <tr>
                <td>Total transaksi internal (utang dagang)</td>
                <td>:</td>
                <td style="text-align: right;">{{ showRupiah($transactions['credit']) }}</td>
              </tr>
              <tr>
                <td>Total transaksi internal (piutang dagang)</td>
                <td>:</td>
                <td style="text-align: right;">{{ showRupiah($transactions['piutang']) }}</td>
              </tr>
              <tr>
                <td>Total transaksi internal (modal pemilik)</td>
                <td>:</td>
                <td style="text-align: right;">{{ showRupiah($transactions['modal']) }}</td>
              </tr>
              <tr>
                <td>Total transaksi internal (stock opname)</td>
                <td>:</td>
                <td style="text-align: right;">{{ showRupiah($transactions['stock_opname']) }}</td>
              </tr>
              <tr>
                <td>Total transaksi internal lainnya</td>
                <td>:</td>
                <td style="text-align: right;">{{ showRupiah($transactions['internal']) }}</td>
              </tr>
              <tr>
                <td>Total transaksi lain</td>
                <td>:</td>
                <td style="text-align: right;">{{ showRupiah($transactions['other_transaction']->sum('debit')) }}</td>
              </tr>
              <tr>
                <td>Total biaya lain <span style="color:#888; font-size:12px">(sama dengan daftar Biaya Lain)</span></td>
                <td>:</td>
                <td style="text-align: right;">{{ showRupiah($transactions['other_payment']->sum('debit')) }}</td>
              </tr>
              @if(abs($transactions['other_payment']->sum('debit') - $transactions['other_payment_cash']->sum('debit')) >= 0.01)
                <tr>
                  <td style="padding-left: 16px; color:#666">dibayar dari Kas di Tangan (dipotong dari laci di Tutup Kasir)</td>
                  <td>:</td>
                  <td style="text-align: right; color:#666">{{ showRupiah($transactions['other_payment_cash']->sum('debit')) }}</td>
                </tr>
              @endif
            </table>
          </div>
        </div>

        {{-- Tutup kasir (penarikan uang) untuk tanggal halaman ini. --}}
        @include('layout.cash-closing.box')
      </div>
    </div>
  </section>
</div>

@section('js-addon')
  <script type="text/javascript">
    $(document).ready(function(){
      $('.select2').select2();
      $('#datepicker').datepicker({
        autoclose: true,
        format: 'yyyy-mm-dd'
      })

      $('#datepicker2').datepicker({
        autoclose: true,
        format: 'yyyy-mm-dd'
      })

      $("#search-input").keyup( function(e){
        if(e.keyCode == 13)
        {
          ajaxFunction();
        }
      });

      $("#search-btn").click(function(){
          ajaxFunction();
      });
    });

    function formatNumber(name)
    {
        num = document.getElementById(name).value;
        num = num.toString().replace(/,/g,'');
        document.getElementById(name).value = num.toString().replace(/(\d)(?=(\d{3})+(?!\d))/g, '$1,');
    }

    function unFormatNumber(num)
    {
        return num.replace(/,/g,'');
    }

    function changeDate()
    {
      window.location = window.location.origin + '/{{ $role }}/transaction/resumeTotal/' + $("#datepicker").val() + '/' + $("#datepicker2").val();
    }
  </script>
@endsection
