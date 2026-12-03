<div class="panel-body" style="color: black !important;">
    <div class="row">
        <div class="form-group">
            {!! Form::label('type', 'Tipe Transaksi', array('class' => 'col-sm-12')) !!}
            <div class="col-sm-5">
                @if($SubmitButtonText == 'View')
                    {!! Form::text('type', null, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                @else
                    <select class="form-control select2" style="width: 100%;" name="type" onchange="showother_payment()" id="type">
                        <!-- <div> -->
                            <option value="box_transaction">Penjualan Lainnya (Kardus/Jasa Kado/dll)</option>
                            <option value="ongkir_transaction">Biaya Ongkir</option>
                            <option value="piutang_transaction">Pembayaran Piutang</option>
                            <option value="pulsa_transaction">Penjualan Pulsa/Token Listrik</option>
                            <option value="cash_transaction">Titipan Uang Pembayaran Bu Maryati/Toko Kuncen</option>
                        <!-- </div> -->
                    </select>
                @endif
            </div>
        </div>

        <div class="form-group" id='ongkir'>
            {!! Form::label('ongkir', 'Daerah', array('class' => 'col-sm-12')) !!}
            <div class="col-sm-5">
                @if($SubmitButtonText == 'View')
                    {!! Form::text('ongkir', null, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                @else
                    <select class="form-control select2" style="width: 100%;" name="ongkir" id="ongkir-fee" onchange="changePrice()">
                        <!-- <div> -->
                            <option value="null">Pilih Daerah</option>
                            @foreach(getOngkir() as $ongkir)
                            <option value="{{ $ongkir->fee }}">{{ $ongkir->location }}</option>
                            @endforeach
                        <!-- </div> -->
                    </select>
                @endif
            </div>
        </div>

        <div class="form-group" id='member'>
            {!! Form::label('member_id', 'Member', array('class' => 'col-sm-12')) !!}
            <div class="col-sm-5">
                @if($SubmitButtonText == 'View')
                    {!! Form::text('member', null, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                @else
                    <select class="form-control select2" style="width: 100%;" name="member_id" id="all_member">
                        <!-- <div> -->
                            <option value="null">Non Member</option>
                            @foreach(getMembers() as $member)
                            <option value="{{ $member->id }}">
                                {{ $member->name . ' (' . $member->address . ')'}}</option>
                            @endforeach
                        <!-- </div> -->
                    </select>
                @endif
            </div>
        </div>

        <div class="form-group" id='payment'>
            {!! Form::label('payment', 'Jenis Pembayaran', array('class' => 'col-sm-12')) !!}
            <div class="col-sm-5">
                @if($SubmitButtonText == 'View')
                    {!! Form::text('payment', null, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                @else
                    <select class="form-control select2" style="width: 100%;" name="payment" id="payment-type" onchange="toggleLaci()">
                        <!-- <div> -->
                            <option value="cash">Tunai/Cash</option>
                            <option value="transfer">Transfer</option>
                        <!-- </div> -->
                    </select>
                @endif
            </div>
        </div>

        @if($SubmitButtonText != 'View' && ($role ?? null) == 'admin' && \App\Models\Journal::punyaKolomPembuat())
            @php($laciSaya = 'admin:' . \Auth::id())
            <div class="form-group" id="laci_div">
                {!! Form::label('cash_drawer', 'Uang tunai masuk ke laci/kasir (1111 Kas di Tangan)', array('class' => 'col-sm-12')) !!}
                <div class="col-sm-5">
                    <select class="form-control select2" style="width: 100%;" name="cash_drawer" id="cash_drawer">
                        @foreach(\App\Services\TutupKasir::pilihanLaci() as $laciKey => $laciNama)
                            <option value="{{ $laciKey }}" @selected(old('cash_drawer', $laciSaya) === $laciKey)>{{ $laciNama }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        @endif

        <div class="form-group" id="buy_price_div">
            {!! Form::label('buy_price', 'Harga Beli Pulsa/Token', array('class' => 'col-sm-12')) !!}
            <div class="col-sm-5">
                @if($SubmitButtonText == 'View')
                    {!! Form::text('buy_price', null, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                @else
                    {!! Form::text('buy_price', null, array('class' => 'form-control', 'onkeyup' => 'formatNumber("buy_price")')) !!}
                @endif
            </div>
        </div>

        <div class="form-group">
            {!! Form::label('money', 'Harga Jual/Nominal', array('class' => 'col-sm-12')) !!}
            <div class="col-sm-5">
                @if($SubmitButtonText == 'View')
                    {!! Form::text('money', null, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                @else
                    {!! Form::text('money', null, array('class' => 'form-control', 'onkeyup' => 'formatNumber("money")', 'id' => 'money')) !!}
                @endif
            </div>
        </div>

        <div class="form-group" id="no_token">
            {!! Form::label('no_token', 'No Token Listrik/Nomor HP', array('class' => 'col-sm-12')) !!}
            <div class="col-sm-5">
                @if($SubmitButtonText == 'View')
                    {!! Form::text('no_token', null, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                @else
                    {!! Form::text('no_token', null, array('class' => 'form-control')) !!}
                @endif
            </div>
        </div>

        <div class="form-group">
            {!! Form::label('note', 'Keterangan', array('class' => 'col-sm-12')) !!}
            <div class="col-sm-5">
                @if($SubmitButtonText == 'View')
                    {!! Form::text('note', null, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                @else
                    {!! Form::text('note', null, array('class' => 'form-control')) !!}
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
                    <a href="{{ url($role . '/other-transaction/' . $other_transaction->id . '/edit') }}" class="btn form-control">Ubah Data Transaksi Lain</a>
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
            @if($SubmitButtonText != 'View')
                $("#member").hide();
                $("#payment").hide();
                $("#buy_price_div").hide();
                $("#no_token").hide();
                $("#ongkir").hide();
            @endif
            toggleLaci();
        });

        // Pilihan laci hanya untuk uang yang masuk 1111 Kas di Tangan:
        // piutang & pulsa hanya kalau dibayar tunai, jenis lain selalu tunai.
        function toggleLaci()
        {
            var type = $("#type").val();
            var pakaiPembayaran = type == 'piutang_transaction' || type == 'pulsa_transaction';
            $("#laci_div").toggle(!pakaiPembayaran || $("#payment-type").val() == 'cash');
        }

        function showother_payment()
        {
            selectBox = document.getElementById("type");
            if(selectBox.options[selectBox.selectedIndex].value == 'piutang_transaction')
            {
                $("#member").show();
                $("#payment").show();
                $("#buy_price_div").hide();
                $("#no_token").hide();
                $("#ongkir").hide();
            }
            else if(selectBox.options[selectBox.selectedIndex].value == 'pulsa_transaction')
            {
                $("#member").hide();
                $("#payment").show();
                $("#buy_price_div").show();
                $("#no_token").show();
                $("#ongkir").hide();
            }
            else if(selectBox.options[selectBox.selectedIndex].value == 'ongkir_transaction')
            {
                $("#member").hide();
                $("#payment").show();
                $("#buy_price_div").hide();
                $("#no_token").hide();
                $("#ongkir").show();
            }
            else
            {
                $("#member").hide();
                $("#payment").hide();
                $("#buy_price_div").hide();
                $("#no_token").hide();
                $("#ongkir").hide();
            }
            toggleLaci();
        }


        function formatNumber(name)
        {
            num = document.getElementById(name).value;
            num = num.toString().replace(/,/g,'');
            document.getElementById(name).value = num.toString().replace(/(\d)(?=(\d{3})+(?!\d))/g, '$1,');
        }

        function changePrice()
        {
            $('#money').val($('#ongkir-fee').val());
        }
    </script>
@endsection