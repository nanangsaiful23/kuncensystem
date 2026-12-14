<div class="panel-body" style="color: black !important;">
    <div class="row">
        <div class="col-sm-6">
            <div class="form-group">
                {!! Form::label('code', 'Kode voucher', array('class' => 'col-sm-12')) !!}
                <div class="col-sm-8">
                    {!! Form::text('code', null, array('class' => 'form-control', 'id' => 'code', 'maxlength' => 40, 'autocomplete' => 'off', 'style' => 'text-transform: uppercase', 'placeholder' => 'Contoh: HEMAT5RB')) !!}
                    <small class="text-muted">Yang diketik kasir. Huruf, angka, - dan _ saja, tanpa spasi.</small>
                </div>
            </div>

            <div class="form-group">
                {!! Form::label('name', 'Nama / keterangan', array('class' => 'col-sm-12')) !!}
                <div class="col-sm-12">
                    {!! Form::text('name', null, array('class' => 'form-control', 'placeholder' => 'Contoh: Promo akhir tahun')) !!}
                </div>
            </div>

            <div class="form-group">
                {!! Form::label('type', 'Jenis voucher', array('class' => 'col-sm-12')) !!}
                <div class="col-sm-8">
                    {!! Form::select('type', \App\Models\Voucher::TYPES, null, array('class' => 'form-control', 'id' => 'type', 'onchange' => 'voucherType()')) !!}
                </div>
            </div>

            <div class="form-group">
                <label for="nominal" class="col-sm-12" id="nominal-label">Nominal</label>
                <div class="col-sm-6">
                    {!! Form::text('nominal', null, array('class' => 'form-control', 'id' => 'nominal', 'inputmode' => 'decimal', 'autocomplete' => 'off')) !!}
                    <small class="text-muted" id="nominal-help"></small>
                </div>
            </div>

            <div class="form-group" id="max-discount-row">
                {!! Form::label('max_discount', 'Maksimal potongan (Rp)', array('class' => 'col-sm-12')) !!}
                <div class="col-sm-6">
                    {!! Form::text('max_discount', null, array('class' => 'form-control', 'inputmode' => 'decimal', 'autocomplete' => 'off', 'placeholder' => 'Kosong = tanpa batas')) !!}
                    <small class="text-muted">Supaya diskon persen tidak terlalu besar di belanja banyak.</small>
                </div>
            </div>

            <div class="form-group">
                {!! Form::label('min_purchase', 'Minimal belanja (Rp)', array('class' => 'col-sm-12')) !!}
                <div class="col-sm-6">
                    {!! Form::text('min_purchase', null, array('class' => 'form-control', 'inputmode' => 'decimal', 'autocomplete' => 'off', 'placeholder' => 'Kosong = tanpa minimal')) !!}
                    <small class="text-muted">Dihitung dari belanja setelah potongan, tanpa barang retur.</small>
                </div>
            </div>
        </div>

        <div class="col-sm-6">
            <div class="form-group">
                {!! Form::label('start_period', 'Berlaku mulai', array('class' => 'col-sm-12')) !!}
                <div class="col-sm-6">
                    {!! Form::text('start_period', null, array('class' => 'form-control', 'id' => 'start_period', 'autocomplete' => 'off', 'placeholder' => 'tahun-bulan-tanggal')) !!}
                </div>
            </div>

            <div class="form-group">
                {!! Form::label('end_period', 'Berlaku sampai (tanggal ini masih berlaku)', array('class' => 'col-sm-12')) !!}
                <div class="col-sm-6">
                    {!! Form::text('end_period', null, array('class' => 'form-control', 'id' => 'end_period', 'autocomplete' => 'off', 'placeholder' => 'tahun-bulan-tanggal')) !!}
                </div>
            </div>

            <div class="form-group">
                {!! Form::label('quota', 'Kuota total (berapa kali bisa dipakai)', array('class' => 'col-sm-12')) !!}
                <div class="col-sm-4">
                    {!! Form::text('quota', null, array('class' => 'form-control', 'inputmode' => 'numeric', 'autocomplete' => 'off', 'placeholder' => 'Kosong = tanpa batas')) !!}
                </div>
            </div>

            <div class="form-group">
                {!! Form::label('max_per_member', 'Batas pakai per member', array('class' => 'col-sm-12')) !!}
                <div class="col-sm-4">
                    {!! Form::text('max_per_member', null, array('class' => 'form-control', 'inputmode' => 'numeric', 'autocomplete' => 'off', 'placeholder' => 'Kosong = tanpa batas')) !!}
                </div>
                <div class="col-sm-12">
                    <small class="text-muted">Kalau diisi, voucher <b>hanya bisa dipakai transaksi ber-member</b> (bukan pembeli Umum).</small>
                </div>
            </div>

            @php($tokoVoucher = \App\Models\Voucher::punyaKolomToko() ? \App\Models\Store::aktif() : collect())
            @if($tokoVoucher->count() > 1)
            <div class="form-group">
                {!! Form::label('store_id', 'Berlaku di toko', array('class' => 'col-sm-12')) !!}
                <div class="col-sm-6">
                    {!! Form::select('store_id', ['' => 'Semua toko'] + $tokoVoucher->pluck('name', 'id')->all(), null, array('class' => 'form-control')) !!}
                </div>
                <div class="col-sm-12">
                    <small class="text-muted">Kuota dan batas per member dihitung dari pemakaian di semua toko.</small>
                </div>
            </div>
            @endif

            <div class="form-group">
                {!! Form::label('is_valid', 'Status', array('class' => 'col-sm-12')) !!}
                <div class="col-sm-4">
                    {!! Form::select('is_valid', [1 => 'Aktif', 0 => 'Nonaktif'], null, array('class' => 'form-control')) !!}
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-sm-12">
            <div class="alert" style="background:#F1F5F9; color:#334155; border:1px solid #CBD5E1; margin-top:10px">
                <i class="fa fa-info-circle"></i>
                Kasir mengetik kode voucher di halaman Tambah Transaksi. Sistem mengecek tanggal, kuota, minimal belanja
                dan batas per member, lalu menghitung potongannya. Diskon persen dibulatkan ke bawah ke rupiah penuh,
                dan potongan tidak pernah melebihi belanja.
            </div>
        </div>
    </div>

    <div class="form-group">
        {{ csrf_field() }}

        <div class="col-sm-5">
            <hr>
            {!! Form::submit($SubmitButtonText == 'Edit' ? 'Simpan Perubahan' : 'Tambah Voucher', ['class' => 'btn form-control'])  !!}
        </div>
    </div>
</div>

@section('js-addon')
<script type="text/javascript">
    function voucherType() {
        var percent = $('#type').val() === 'discount';
        $('#nominal-label').text(percent ? 'Diskon (%)' : 'Potongan (Rp)');
        $('#nominal-help').text(percent ? 'Contoh: 10 untuk diskon 10%.' : 'Contoh: 5000 untuk potongan Rp 5.000.');
        $('#max-discount-row').toggle(percent);
    }

    $(document).ready(function () {
        voucherType();
        $('#code').on('input', function () {
            var pos = this.selectionStart;
            this.value = this.value.toUpperCase().replace(/\s+/g, '');
            this.setSelectionRange(pos, pos);
        });
        $('#start_period, #end_period').datepicker({
            autoclose: true,
            format: 'yyyy-mm-dd',
            todayHighlight: true
        });
    });
</script>
@endsection
