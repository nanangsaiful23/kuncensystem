<div class="panel-body" style="color: black !important;">
    @if(!empty($semua))
        {{-- Admin semua toko: harga baru disimpan untuk toko yang dicentang (bisa semua toko sekaligus). --}}
        @include('layout.good.semua-toko-css')
        <input type="hidden" name="semua_toko" value="1">
        <div style="border:1px solid #bce8f1; background:#f4fbfd; border-radius:6px; padding:10px 14px; margin-bottom:12px;">
            <div style="font-weight:700; margin-bottom:6px;">Simpan harga baru untuk toko:</div>
            <div style="display:flex; flex-wrap:wrap; gap:14px; margin-bottom:8px;">
                @foreach(\App\Services\SemuaToko::toko() as $tokoHarga)
                    <label style="font-weight:normal; display:flex; align-items:center; gap:6px; margin:0; cursor:pointer;">
                        <input type="checkbox" name="toko_ids[]" value="{{ $tokoHarga->id }}" class="pilih-toko-harga"
                               @if((int) $tokoHarga->id === tokoAktif() || ($semua['sama'][$tokoHarga->id] ?? false)) checked @endif>
                        <span class="sst-harga" style="--sst: {{ $tokoHarga->warna() }}; font-size:14px; color:#222; margin:0;"><i></i>{{ $tokoHarga->name }}</span>
                        @if((int) $tokoHarga->id === tokoAktif()) <small style="color:#888;">(toko aktif)</small>
                        @elseif(!($semua['sama'][$tokoHarga->id] ?? false)) <small style="color:#b45309;">(harga sekarang beda)</small>
                        @endif
                    </label>
                @endforeach
            </div>
            <table class="table table-condensed table-bordered" style="background:#fff; margin-bottom:6px; width:auto;">
                <tr style="background:#f4f4f4;">
                    <th>Harga sekarang</th>
                    @foreach(\App\Services\SemuaToko::toko() as $tokoHarga)
                        <th style="text-align:right;">{{ $tokoHarga->name }}</th>
                    @endforeach
                </tr>
                @foreach($good->good_units as $unit)
                    <tr>
                        <td>{{ $unit->unit->name }}</td>
                        @foreach(\App\Services\SemuaToko::toko() as $tokoHarga)
                            @php $hNow = $semua['harga'][$unit->id][$tokoHarga->id] ?? null; @endphp
                            <td style="text-align:right; white-space:nowrap;">
                                @if($hNow)
                                    {{ showRupiah($hNow['jual']) }} <small style="color:#666;">/ beli {{ showRupiah($hNow['beli']) }}</small>
                                @else - @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </table>
            <small style="color:#555;">Toko yang harganya sekarang sama dengan <b>{{ \App\Services\TokoAktif::nama() }}</b> sudah dicentang. Hapus centang kalau toko itu memang harganya beda. "Harga Lama" di bawah = harga {{ \App\Services\TokoAktif::nama() }}.</small>
        </div>
    @else
        {{-- Harga per toko (multi-toko 3c): yang diubah hanya harga toko aktif. --}}
        <div class="alert alert-info" style="margin-bottom: 10px;">Harga yang diubah berlaku untuk toko <b>{{ \App\Services\TokoAktif::nama() }}</b>.</div>
    @endif
    <div class="row">
        @foreach($good->good_units as $unit)
            {{ Form::hidden('good_unit_ids[]', $unit->id) }}
            {{ Form::hidden('qtys[]', $unit->unit->quantity, array('id' => 'qty-' . $unit->id)) }}
            <div class="form-group">
                {!! Form::label('units[]', 'Satuan', array('class' => 'col-sm-12')) !!}
                <div class="col-sm-5">
                    {!! Form::text('units[]', $unit->unit->name, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                </div>
            </div>
            
            <div class="form-group">
                {!! Form::label('old_buy_prices[]', 'Harga Beli Lama', array('class' => 'col-sm-12')) !!}
                <div class="col-sm-5" style="background-color: yellow;">
                    {!! Form::text('old_buy_prices[]', showRupiah($unit->buy_price), array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                </div>
            </div>
            
            <div class="form-group">
                {!! Form::label('buy_prices[]', 'Harga Beli Baru', array('class' => 'col-sm-12')) !!}
                <div class="col-sm-5" style="background-color: yellow;">
                    @if($SubmitButtonText == 'View')
                        {!! Form::text('buy_prices[]', null, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                    @else
                        <input type="text" name="buy_prices[]" class="form-control" id="buy_price-{{ $unit->id}}" required="required" onkeyup="formatNumber('buy_price-{{ $unit->id}}')" oninput="checkUnitPrice('{{ $unit->id}}')" onchange="changeBuyPrice('{{ $unit->id}}')">
                    @endif
                </div>
            </div>
            
            <div class="form-group">
                {!! Form::label('old_selling_prices[]', 'Harga Jual Lama', array('class' => 'col-sm-12')) !!}
                <div class="col-sm-5">
                    {!! Form::text('old_selling_prices[]', showRupiah($unit->selling_price), array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                </div>
            </div>
            
            <div class="form-group">
                {!! Form::label('selling_prices[]', 'Harga Jual Baru', array('class' => 'col-sm-12')) !!}
                <div class="col-sm-5">
                    @if($SubmitButtonText == 'View')
                        {!! Form::text('selling_prices[]', null, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                    @else
                        <input type="text" name="selling_prices[]" class="form-control" id="selling_price-{{ $unit->id}}" required="required" onkeyup="formatNumber('selling_price-{{ $unit->id}}')" oninput="checkUnitPrice('{{ $unit->id}}')" onchange="checkUnitPrice('{{ $unit->id}}')">
                    @endif
                </div>
            </div>
        @endforeach
            <div class="form-group">
                {!! Form::label('reason', 'Alasan', array('class' => 'col-sm-12')) !!}
                <div class="col-sm-5">
                    @if($SubmitButtonText == 'View')
                        {!! Form::text('reason', null, array('class' => 'form-control', 'readonly' => 'readonly')) !!}
                    @else
                        {!! Form::text('reason', null, array('class' => 'form-control')) !!}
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
                    @endif
                </div>
            </div>
    </div>
</div>

{!! Form::close() !!}

@section('js-addon')
    @include('layout.good-loading.number-js')
    @include('layout.good.price-check-js')
    <script type="text/javascript">
        /* Harga beli & harga jual tiap satuan dicek (layout/good/price-check-js) */
        var PRICE_UNITS = [
            @foreach($good->good_units as $unit)
                { id: '{{ $unit->id }}', name: @json($unit->unit->name) },
            @endforeach
        ];

        function checkUnitPrice(unit_id)
        {
            markPriceFormGroups(document.getElementById('buy_price-' + unit_id), document.getElementById('selling_price-' + unit_id));
        }

        $(document).ready(function () {
            if (!PRICE_UNITS.length) return;
            $('#buy_price-' + PRICE_UNITS[0].id).closest('form').on('submit', function (e) {
                if ($('.pilih-toko-harga').length && !$('.pilih-toko-harga:checked').length) {
                    alert('Pilih minimal satu toko untuk harga baru.');
                    e.preventDefault();
                    return;
                }
                var checks = $.map(PRICE_UNITS, function (u) {
                    return {
                        label : 'Satuan ' + u.name,
                        buy   : $('#buy_price-' + u.id).val(),
                        sell  : $('#selling_price-' + u.id).val(),
                        buyEl : document.getElementById('buy_price-' + u.id),
                        sellEl: document.getElementById('selling_price-' + u.id)
                    };
                });
                if (!confirmPrices(checks)) e.preventDefault();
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

        function changeBuyPrice(unit_id)
        {
            price = unFormatNumber($('#buy_price-' + unit_id).val());
            unit  = $('#qty-' + unit_id).val(); 
            base_price = price / unit;
            // console.log($('#buy_price-' + unit_id).val() + " " + $('#qty-' + unit_id).val() + "  " + base_price);

            @foreach($good->good_units as $unit)
                $('#buy_price-{{ $unit->id }}').val(base_price * $('#qty-{{ $unit->id }}').val());
                formatNumber('buy_price-{{ $unit->id }}');
                checkUnitPrice('{{ $unit->id }}');
            @endforeach
        }
    </script>
@endsection