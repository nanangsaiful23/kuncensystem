@extends('layout.user', ['role' => 'admin', 'title' => 'Biaya Tambahan'])

@section('content')
<style>
    .bta { font-size:15px; }
    .bta .hint { color:#666; font-size:13.5px; margin:2px 0 10px; }
    .bta table.table { background:#fff; font-size:15px; margin-bottom:8px; }
    .bta table.table th { background:#f4f4f4; }
    .bta input.form-control { font-size:15px; }
    .bta td.rp input { text-align:right; }
</style>
<div class="content-wrapper bta">
<section class="content">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <div class="row">
        <div class="col-md-7">
            <div class="box box-success">
                <div class="box-header with-border"><h3 class="box-title">Pilihan biaya tambahan di halaman kasir</h3></div>
                <div class="box-body">
                    <div class="hint">
                        Muncul sebagai tombol cepat di semua halaman Tambah Transaksi (toko ini). Kasir tetap bisa mengetik biaya lain sendiri.
                        Nominal dikosongkan = kasir mengisi nominalnya sendiri (mis. jasa kado yang harganya beda-beda).
                        Biaya tambahan tercetak di nota, ikut di Total Akhir, dan dijurnal ke <b>6101 Pendapatan Lain-lain</b> (bukan Penjualan).
                    </div>
                    <form method="POST" action="{{ route('admin.biaya-tambahan.simpan') }}">
                        {{ csrf_field() }}
                        <table class="table table-bordered">
                            <thead><tr><th>Nama biaya</th><th style="width:150px">Nominal (Rp)</th><th style="width:44px"></th></tr></thead>
                            <tbody id="bta-rows">
                                @foreach(($pilihan ?: [['name' => 'Kantong plastik', 'nominal' => 0], ['name' => 'Jasa bungkus kado', 'nominal' => 0]]) as $p)
                                    <tr>
                                        <td><input type="text" name="names[]" class="form-control" maxlength="40" value="{{ $p['name'] }}"></td>
                                        <td class="rp"><input type="text" name="nominals[]" class="form-control" inputmode="numeric" value="{{ $p['nominal'] ? number_format($p['nominal'], 0, '.', ',') : '' }}"></td>
                                        <td><button type="button" class="btn btn-danger btn-sm" onclick="this.closest('tr').remove()">&times;</button></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <button type="button" class="btn btn-default" onclick="btaTambah()"><i class="fa fa-plus"></i> Tambah baris</button>
                        <button type="submit" class="btn btn-success"><i class="fa fa-save"></i> Simpan</button>
                    </form>
                    @if(! $pilihan)
                        <div class="hint" style="margin-top:10px">Belum ada pilihan tersimpan. Baris di atas hanya contoh: isi nominalnya lalu Simpan.</div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</section>
</div>
<script>
function btaTambah(){
    var tr = document.createElement('tr');
    tr.innerHTML = '<td><input type="text" name="names[]" class="form-control" maxlength="40"></td>'
        + '<td class="rp"><input type="text" name="nominals[]" class="form-control" inputmode="numeric"></td>'
        + '<td><button type="button" class="btn btn-danger btn-sm" onclick="this.closest(\'tr\').remove()">&times;</button></td>';
    document.getElementById('bta-rows').appendChild(tr);
    tr.querySelector('input').focus();
}
</script>
@endsection
