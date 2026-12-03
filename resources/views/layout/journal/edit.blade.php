<div class="content-wrapper">
  @include('layout' . '.error')

  <section class="content">
    <div class="row">
      <div class="col-xs-12">
        <div class="box">
          <div class="box-header">
            <h3 class="box-title"> {{ $default['page_name'] }}</h3>
          </div>

		      {!! Form::model($journal, array('url' => route($role . '.journal.update', $journal->id), 'method' => 'POST', 'class' => 'form-horizontal')) !!}
            <div class="box-body">
              @php([$asalJenis, $asal] = \App\Services\JurnalSumber::asal($journal))
              @if($asalJenis == 'loading')
                <div class="alert alert-info" style="margin: 0 15px 10px;">
                  Jurnal ini dari <b>loading ID {{ $asal->id }}</b> ({{ $asal->distributor->name ?? '-' }}, {{ displayDate($asal->loading_date) }}, pembayaran {{ $asal->payment }}).
                  Mengganti akun pembayaran{{ $journal->type == 'good_loading' ? ' (akun kredit) atau tanggal' : '' }} ikut mengubah pembayaran loading tersebut dan jurnal pembulatannya.
                </div>
                @if(\App\Models\GoodLoading::punyaKolomLaci())
                  <div class="form-group" style="margin: 0 0 10px;">
                    <label class="col-sm-12">Diambil dari laci/kasir (hanya untuk 1111 Kas di Tangan)</label>
                    <div class="col-sm-5">
                      <select name="cash_drawer" class="form-control select2" style="width:100%;">
                        <option value="">Belum dipilih</option>
                        @foreach(\App\Services\TutupKasir::pilihanLaci($asal->cash_drawer) as $laciKey => $laciNama)
                          <option value="{{ $laciKey }}" @selected(old('cash_drawer', $asal->cash_drawer) === $laciKey)>{{ $laciNama }}</option>
                        @endforeach
                      </select>
                    </div>
                  </div>
                @endif
              @elseif($asalJenis == 'transaksi')
                <div class="alert alert-info" style="margin: 0 15px 10px;">
                  Jurnal ini dari <b>transaksi ID {{ $asal->id }}</b> (pembayaran {{ $asal->payment }}).
                  Mengganti akun debit ke 1111 Kas di Tangan menjadikan transaksinya <b>cash</b>; jurnal ini lalu digabung ke jurnal penjualan tunai harian tanggal itu.
                </div>
              @elseif($asalJenis == 'tunai_harian')
                <div class="alert alert-info" style="margin: 0 15px 10px;">
                  Jurnal ini gabungan <b>semua penjualan cash tanggal {{ displayDate($journal->journal_date) }}</b>, jadi akun debitnya tidak bisa diganti.
                  Ada transaksi yang sebenarnya transfer? Isi ID transaksinya di bawah: transaksi itu dijadikan <b>transfer</b>, nominalnya dikurangkan dari jurnal ini dan dibuatkan jurnal 1112 Kas di Bank sendiri.
                </div>
                <div class="form-group" style="margin: 0 0 10px;">
                  <label class="col-sm-12">ID transaksi yang sebenarnya transfer (boleh lebih dari satu, pisahkan koma)</label>
                  <div class="col-sm-5">
                    <input type="text" name="pindah_transfer" class="form-control" value="{{ old('pindah_transfer') }}" placeholder="mis. 12345, 12350">
                  </div>
                </div>
              @endif
              @php($jenisLainBiaya = \App\Models\Journal::punyaKolomPembuat() ? \App\Services\TutupKasir::jenisLainBiaya($journal->type) : null)
              @if($jenisLainBiaya)
                @php($laciJurnal = \App\Services\TutupKasir::laciJurnal($journal))
                <div class="form-group" style="margin: 0 0 10px;">
                  <label class="col-sm-12">{{ $jenisLainBiaya == 'lain' ? 'Uang masuk ke laci/kasir' : 'Diambil dari laci/kasir' }} (hanya untuk 1111 Kas di Tangan)</label>
                  <div class="col-sm-5">
                    <select name="cash_drawer" class="form-control select2" style="width:100%;">
                      @if($laciJurnal === null)
                        <option value="">Belum dipilih</option>
                      @endif
                      @foreach(\App\Services\TutupKasir::pilihanLaci($laciJurnal) as $laciKey => $laciNama)
                        <option value="{{ $laciKey }}" @selected(old('cash_drawer', $laciJurnal) === $laciKey)>{{ $laciNama }}</option>
                      @endforeach
                    </select>
                  </div>
                </div>
              @endif
              @include('layout' . '.journal.form', ['SubmitButtonText' => 'Edit'])
			        {{ method_field('PUT') }}
            </div>
          {!! Form::close() !!}

        </div>
      </div>
    </div>
  </section>
</div>