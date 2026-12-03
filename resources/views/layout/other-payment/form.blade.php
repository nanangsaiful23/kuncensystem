<div class="panel-body" style="color: black !important;">
    <div class="row">
        <div class="form-group">
            {!! Form::label('debit_account_id', 'Jenis Biaya', array('class' => 'col-sm-12')) !!}
            <div class="col-sm-5">
                @if($SubmitButtonText == 'View')
                    {!! Form::text('debit_account_id', null, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                @else
                    @if(isSuperadmin())
                        {!! Form::select('debit_account_id', getOtherPayment(), null, ['class' => 'form-control select2', 'style'=>'width: 100%']) !!}
                    @else
                        <select class="form-control select2" style="width: 100%;" name="debit_account_id">
                            <!-- <div> -->
                                <option value="5220">Biaya Operasional Toko</option>
                                <option value="5225">Biaya dapur & pasar</option>
                            <!-- </div> -->
                        </select>
                    @endif
                @endif
            </div>
        </div>

        <div class="form-group">
            {!! Form::label('payment', 'Jenis Pembayaran', array('class' => 'col-sm-12')) !!}
            <div class="col-sm-5">
                @if($SubmitButtonText == 'View')
                    {!! Form::text('payment', null, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                @else
                    <select class="form-control select2" style="width: 100%;" name="payment" required="required" id="payment-type" onchange="toggleLaci()">
                        <!-- <div> -->
                            <option value="cash">Tunai/Cash</option>
                            <option value="transfer">Transfer</option>
                        <!-- </div> -->
                    </select>
                @endif
            </div>
        </div>

        @if($SubmitButtonText != 'View' && ($role ?? null) == 'admin' && \App\Models\Journal::punyaKolomPembuat())
            @php($laciSaya = 'admin:' . \Auth::user()->id)
            <div class="form-group" id="laci_div">
                {!! Form::label('cash_drawer', 'Uang tunai diambil dari laci/kasir (1111 Kas di Tangan)', array('class' => 'col-sm-12')) !!}
                <div class="col-sm-5">
                    <select class="form-control select2" style="width: 100%;" name="cash_drawer" id="cash_drawer">
                        @foreach(\App\Services\TutupKasir::pilihanLaci() as $laciKey => $laciNama)
                            <option value="{{ $laciKey }}" @selected(old('cash_drawer', $laciSaya) === $laciKey)>{{ $laciNama }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        @endif

        <div class="form-group">
            {!! Form::label('notes', 'Keterangan', array('class' => 'col-sm-12')) !!}
            <div class="col-sm-5">
                @if($SubmitButtonText == 'View')
                    {!! Form::text('notes', null, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                @else
                    {!! Form::text('notes', null, array('class' => 'form-control')) !!}
                @endif
            </div>
        </div>

        <div class="form-group">
            {!! Form::label('money', 'Jumlah Uang', array('class' => 'col-sm-12')) !!}
            <div class="col-sm-5">
                @if($SubmitButtonText == 'View')
                    {!! Form::text('money', null, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                @else
                    {!! Form::text('money', null, array('class' => 'form-control', 'onkeyup' => 'formatNumber("money")', 'required' => 'required')) !!}
                @endif
            </div>
        </div>
        
        <div class="form-group">
            {{ csrf_field() }}

            <div class="col-sm-5">
                <hr>
                @if($SubmitButtonText == 'Edit')
                    {!! Form::submit($SubmitButtonText, ['class' => 'btn form-control'])  !!}
                @elseif($SubmitButtonText == 'Tambah')
                    {!! Form::submit($SubmitButtonText, ['class' => 'btn form-control'])  !!}
                @elseif($SubmitButtonText == 'View')
                    <a href="{{ url($role . '/other-payment/' . $other_payment->id . '/edit') }}" class="btn form-control">Ubah Data Transaksi Lain</a>
                @endif
            </div>
        </div>
    </div>
</div>

{!! Form::close() !!}

@section('js-addon')
    <script type="text/javascript">
        $(document).ready (function (){
            $('.select2').select2();
            toggleLaci();
        });

        // Pilihan laci hanya untuk biaya yang dibayar tunai (1111 Kas di Tangan).
        function toggleLaci()
        {
            $("#laci_div").toggle($("#payment-type").val() == 'cash');
        }

        function formatNumber(name)
        {
            num = document.getElementById(name).value;
            num = num.toString().replace(/,/g,'');
            document.getElementById(name).value = num.toString().replace(/(\d)(?=(\d{3})+(?!\d))/g, '$1,');
        }
    </script>
@endsection