@extends('layout.user', ['role' => 'admin', 'title' => 'Admin'])

@section('content')
<div class="content-wrapper">
  <section class="content">
    @include('layout.menu-halaman', ['menu' => 'kasir'])
    <div class="row">
      <div class="col-xs-12">
        <div class="box">
          <div class="box-header">
            <h3 class="box-title"> {{ $default['page_name'] }}</h3>
          </div>
          <div class="box-body">
            {!! Form::label('show', 'Show', array('class' => 'col-sm-1 control-label')) !!}
           <div class="col-sm-1">
              {!! Form::select('show', getPaginations(), $pagination, ['class' => 'form-control', 'style'=>'width: 100%', 'id' => 'show', 'onchange' => 'advanceSearch()']) !!}
            </div>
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
          <div class="box-body" style="overflow-x:scroll; color: black !important">
            <table id="example1" class="table table-bordered table-striped">
              <thead>
              <tr>
                <th width="15%">Tanggal</th>
                <th>Pengambilan</th>
              </tr>
              </thead>
              <tbody id="table-good">
                @foreach($journals as $journal)
                  <tr>
                    <td>{{ displayDate($journal->journal_date) }}</td>
                    <td>{{ showRupiah($journal->debit) }}</td>
                  </tr>
                @endforeach
              </tbody>
              <div id="renderField">
                @if($pagination != 'all')
                  {{ $journals->render() }}
                @endif
              </div>
            </table>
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
        $('#datepicker').datepicker({
          autoclose: true,
          format: 'yyyy-mm-dd'
        })

        $('#datepicker2').datepicker({
          autoclose: true,
          format: 'yyyy-mm-dd'
        })
        

      });

      function changeDate()
      {
        window.location = window.location.origin + '/admin/cashFlow/' + $("#datepicker").val() + '/' + $("#datepicker2").val() + '/{{ $pagination }}';
      }

      function advanceSearch()
      {
        var show        = $('#show').val();

        window.location = window.location.origin + '/admin/cashFlow/{{ $start_date }}/{{ $end_date }}/' + show;
      }
    </script>
  @endsection
@endsection