<style type="text/css">
  th
  {
    text-align: center;
  }
</style>

<div class="content-wrapper">

  @include('layout' . '.alert-message', ['type' => $default['type'], 'data' => $default['data'], 'color' => $default['color']])

  <section class="content">
    @include('layout.menu-halaman', ['menu' => 'stok'])
    <div class="row">
      <div class="col-xs-12">
        <div class="box">
          <div class="box-header">
            <h3 class="box-title">{{ $default['page_name'] }}</h3>
          </div>
          @if($stock >= 0)
            <div class="box-body" style="overflow-x:scroll">
              <div class="form-group col-sm-12" style="margin-top: 10px;">
                {!! Form::label('location', 'Lokasi', array('class' => 'col-sm-1 control-label')) !!}
                <div class="col-sm-2">
                  {!! Form::select('location', getDistributorLocations(), $location, ['class' => 'form-control select2', 'style'=>'width: 100%', 'id' => 'location', 'onchange' => 'advanceSearch()']) !!}
                </div>
                {!! Form::label('distributor', 'Distributor', array('class' => 'col-sm-1 control-label')) !!}
                <div class="col-sm-4">
                  {!! Form::select('distributor_id', getDistributorLists(), $distributor_id, ['class' => 'form-control select2', 'style'=>'width: 100%', 'id' => 'distributor_id', 'onchange' => 'advanceSearch()']) !!}
                </div>
                {!! Form::label('stock', 'Stock', array('class' => 'col-sm-1 control-label')) !!}
                <div class="col-sm-1">
                  {!! Form::select('stock', ['0' => '0', '3' => '3', '5' => '5', '10' => '10'], $stock, ['class' => 'form-control select2', 'style'=>'width: 100%', 'id' => 'stock', 'onchange' => 'advanceSearch()']) !!}
                </div>
              </div>
              <div class="form-group col-sm-12" style="margin-top: 10px;">
                {!! Form::label('main_category_id', 'Kategori Utama', array('class' => 'col-sm-2 control-label')) !!}
                <div class="col-sm-4">
                  {!! Form::select('main_category_id', getMainCategories(), $main_category_id, ['class' => 'form-control select2', 'style'=>'width: 100%', 'id' => 'main_category_id', 'onchange' => 'advanceSearch()']) !!}
                </div>
                {!! Form::label('category_id', 'Kategori', array('class' => 'col-sm-1 control-label')) !!}
                <div class="col-sm-4">
                  {!! Form::select('category_id', getCategories(), $category_id, ['class' => 'form-control select2', 'style'=>'width: 100%', 'id' => 'category_id', 'onchange' => 'advanceSearch()']) !!}
                </div>
              </div>
            </div>
          @endif
          <div class="box-body" style="overflow-x:scroll; color: black !important">
            @if(isSuperadmin())
              {!! Form::model(old(),array('url' => route($role . '.zeroStock.export'), 'enctype'=>'multipart/form-data', 'method' => 'POST', 'class' => 'form-horizontal', 'id' => 'export-form')) !!}
              <input type="hidden" name="type" value="delete" id="type">
              <button type="button" class="btn form-control" onclick="changeType()"> EXPORT BARANG</button>
              <button type="button" class="btn form-control" data-toggle="modal" data-target="#modal-danger-zero" style="background-color:red !important"> HAPUS BARANG</button>

              @include('layout.delete-modal', ['id' => 'zero', 'data' => 'barang', 'formName' => 'export-form'])
            @endif
            @if($goods instanceof \Illuminate\Pagination\LengthAwarePaginator && $goods->hasPages())
              <p style="margin:10px 0 0">Ada {{ number_format($goods->total(), 0, ",", ".") }} barang, tampil {{ $goods->perPage() }} per halaman. @if(isSuperadmin()) Export dan hapus hanya untuk barang di halaman ini. @endif Pilih distributor atau kategori untuk menampilkan semuanya sekaligus.</p>
              {{ $goods->render() }}
            @endif
            <table id="example1" class="table table-bordered table-striped">
              <thead>
              <tr>
                @if(isSuperadmin())
                  <th>Distributor Terakhir</th>
                @endif
                <th>Nama</th>
                <th>Stock</th>
                
                @if(isSuperadmin())
                  <th>Loading Terakhir</th>
                  <th>Harga Beli Terakhir</th>
                @endif
                @if(isSuperadmin())
                  <th>Export</th>
                  <th>Hapus Barang</th>
                @endif
              </tr>
              </thead>
              <tbody id="table-good">
                @foreach($goods as $good)
                  <tr>
                    @if(isSuperadmin())
                      <td>{!! Form::select('distributors[]', getDistributorLists(), $good->getDistributor()->id, ['class' => 'form-control select2', 'style'=>'width: 100%', 'id' => 'distributor-' . $good->id, 'onchange' => 'changeDist(' . $good->id . ')']) !!}</td>
                    @endif
                    <td><a href="{{ url($role . '/good/' . $good->id . '/detail') }}" target="_blank()">{{ $good->getFullName() }}</a></td>
                    <td style="text-align: center;">{{ $good->last_stock . ' ' . $good->base_unit()->unit->code }}</td>
                  
                    @if(isSuperadmin())
                      <td style="text-align: center;">{{ $good->getLastBuy() == null ? "" : displayDate($good->getLastBuy()->good_loading->loading_date) }}</td>
                      <td style="text-align: right;">{{ showRupiah($good->getPcsSellingPrice()->buy_price) }}</td>
                    @endif
                    @if(isSuperadmin())
                      <td style="text-align: center;">
                        <input type="checkbox" name="exports[]" value="{{ $good->id }}" checked="checked">
                      </td>
                      <td style="text-align: center;">
                        @if($good->getStock() == 0)
                          <input type="checkbox" name="deletes[]" value="{{ $good->id }}">
                        @endif
                      </td>
                    @endif
                  </tr>
                @endforeach
              </tbody>
            </table>
          </form>
            @if(isSuperadmin())  
              {!! Form::close() !!}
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

    function advanceSearch()
    {
      window.location = window.location.origin + '/{{ $role }}/good/zeroStock/' + $('#main_category_id').val() + '/' + $('#category_id').val() + '/' + $('#location').val() + '/' + $('#distributor_id').val() + '/' + $('#stock').val();
    }

    function changeType()
    {
      $('#type').val('export');
      submitForm();
    }

    function submitForm()
    {     
      $('#export-form').submit();
    }

    function changeDist(good_id)
    {
      $.ajax({
        url: "{!! url($role . '/good/" + good_id + "/changeDist') !!}",
        type: 'POST',
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        },
        data: {
            last_distributor_id: $("#distributor-" + good_id).val(),
        },
        success: function(result){
        },
        error: function(){
        }
      });
    }
  </script>
@endsection