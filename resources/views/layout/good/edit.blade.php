<div class="content-wrapper">
  @include('layout' . '.error')

  <section class="content">
    <div class="row">
      <div class="col-xs-12">
        <div class="box">
          <div class="box-header">
            <h3 class="box-title">{{ $default['page_name'] }}</h3>
          </div>
          @if(\App\Services\SemuaToko::toko()->count() > 1)
            <div class="alert alert-info" style="margin: 0 10px 10px;">
              Data barang (kategori, jenis, merek, nama, barcode, satuan) <b>satu untuk semua toko</b>: perubahan di sini langsung berlaku di
              {{ \App\Services\SemuaToko::toko()->pluck('name')->implode(', ') }}. Harga dan stok milik masing-masing toko; harga diubah lewat
              <a href="{{ url($role . '/good/' . $good->id . '/editPrice') }}">Ubah Harga</a>@if(\App\Services\SemuaToko::tampil()) (bisa sekaligus semua toko)@endif.
            </div>
          @endif

		      {!! Form::model($good, array('url' => route($role . '.good.update', $good->id), 'method' => 'POST', 'class' => 'form-horizontal')) !!}
            <div class="box-body">
              @include('layout' . '.good.form', ['SubmitButtonText' => 'Edit'])
			        {{ method_field('PUT') }}
            </div>
          {!! Form::close() !!}

        </div>
      </div>
    </div>
  </section>
</div>