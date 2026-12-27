@extends('layout.user', ['role' => 'admin', 'title' => 'Ubah Harga Massal'])

@section('content')
@php
    $rp = function ($v) {
        $s = number_format((float) $v, 2, ',', '.');
        return rtrim(rtrim($s, '0'), ',');
    };
@endphp
<style>
    .uhm { font-size:14.5px; color:#222; }
    .uhm .box-title { font-size:18px; font-weight:700; }
    .uhm .hint { color:#666; font-size:13.5px; margin:4px 0 10px; }
    .uhm .abu { color:#888; }
    .uhm .atas { display:flex; flex-wrap:wrap; gap:14px; align-items:flex-end; margin-bottom:10px; }
    .uhm .atas label { margin:0; font-weight:600; }
    .uhm .toko label { font-weight:normal; margin-right:12px; cursor:pointer; }
    .uhm #uhm-alasan { width:340px; max-width:100%; }
    .uhm .uhm-cari-wrap { position:relative; width:420px; max-width:100%; }
    .uhm #uhm-hasil { display:none; position:absolute; z-index:30; left:0; right:0; background:#fff; border:1px solid #d2d6de; max-height:360px; overflow:auto; box-shadow:0 4px 12px rgba(0,0,0,.12); }
    .uhm #uhm-hasil div { padding:7px 10px; cursor:pointer; border-bottom:1px solid #f0f0f0; }
    .uhm #uhm-hasil div:hover { background:#eaf3fb; }
    .uhm #uhm-hasil div.semua { font-weight:700; color:#3c8dbc; }
    .uhm #uhm-hasil div.ada { color:#999; }
    .uhm table.tabel { background:#fff; width:100%; }
    .uhm table.tabel th { background:#f4f4f4; white-space:nowrap; position:sticky; top:0; z-index:2; }
    .uhm table.tabel td.n { text-align:right; white-space:nowrap; }
    .uhm table.tabel tr.kepala td { background:#eef5fb; border-top:2px solid #c9dcec; }
    .uhm table.tabel td.kosong { text-align:center; color:#888; padding:24px; }
    .uhm input.uhm-beli, .uhm input.uhm-jual { width:105px; text-align:right; padding:3px 6px; border:1px solid #ccc; border-radius:3px; }
    .uhm input.uhm-beli.acuan { border-color:#3c8dbc; background:#f2f8fd; font-weight:700; }
    .uhm input.uhm-jual.manual { background:#fffbe6; }
    .uhm .lain { font-size:12px; color:#b45309; }
    .uhm td.peringatan span { display:block; font-size:12.5px; line-height:1.35; }
    .uhm .w-bahaya { color:#c0392b; font-weight:700; }
    .uhm .w-awas { color:#b45309; }
    .uhm .w-perkg { color:#8e44ad; }
    .uhm #uhm-ringkas { color:#b45309; font-weight:600; }
    .uhm #uhm-galat { display:none; }
    .uhm .aturan input[type=text] { width:90px; text-align:right; }
    .uhm .riwayat td { vertical-align:top; }
    .uhm .riwayat details summary { cursor:pointer; color:#3c8dbc; }
    .uhm .riwayat table { margin-top:6px; font-size:13px; }
    .uhm .batal { color:#888; text-decoration:line-through; }
</style>
<div class="content-wrapper uhm">
<section class="content">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('gagal'))<div class="alert alert-danger">{{ session('gagal') }}</div>@endif

    <div class="box box-primary">
        <div class="box-header with-border">
            <h3 class="box-title">Ubah Harga Massal &mdash; {{ \App\Services\TokoAktif::nama() }}</h3>
            <div class="hint">
                Tanpa loading: tidak ada loading Rp0 atau jurnal loading. Ketik harga beli satu satuan (biasanya bal), satuan lain ikut
                dari harga per kg/pcs. Harga jual awal = usulan (margin lama, dibatasi pengaturan di bawah, dibulatkan ke bawah); boleh diubah.
                Barang yang masih berstok mendapat jurnal selisih persediaan seperti biasa. Setiap simpan tercatat di Riwayat dan bisa dikembalikan.
            </div>
        </div>
        <form id="uhm-form" method="POST" action="{{ route('admin.ubah-harga-massal.simpan') }}">
            @csrf
            <div class="box-body">
                <div class="atas">
                    @if($toko->count() > 1)
                        <div class="toko">
                            <label style="display:block">Toko</label>
                            @foreach($toko as $t)
                                <label><input type="checkbox" name="toko_ids[]" value="{{ $t->id }}" @if((int) $t->id === tokoAktif()) checked @endif> {{ $t->name }}</label>
                            @endforeach
                            <div class="abu" style="font-size:12px">Harga lama &amp; usulan dari toko aktif; harga baru yang sama disimpan ke toko yang dicentang.</div>
                        </div>
                    @endif
                    <div>
                        <label for="uhm-alasan">Alasan / nomor nota</label><br>
                        <input type="text" class="form-control" id="uhm-alasan" name="alasan" maxlength="200" placeholder="mis. Nota Indogrosir 12345 / harga naik dari sales">
                    </div>
                </div>
                <div class="atas">
                    <div class="uhm-cari-wrap">
                        <label for="uhm-cari">Tambah barang</label>
                        <input type="text" class="form-control" id="uhm-cari" placeholder="Ketik nama / barcode, mis. plastik" autocomplete="off">
                        <div id="uhm-hasil"></div>
                    </div>
                    <button type="button" class="btn btn-default" id="uhm-semua-usulan" title="Isi ulang semua harga jual dengan usulan">Pakai semua usulan</button>
                    <span id="uhm-jumlah" class="abu"></span>
                </div>

                <div style="overflow-x:auto; max-height:70vh;">
                    <table class="table table-bordered table-condensed tabel">
                        <thead>
                            <tr>
                                <th>Satuan</th>
                                <th class="text-right">Beli lama</th>
                                <th class="text-right">Beli baru</th>
                                <th class="text-right">Jual lama</th>
                                <th class="text-right" title="Klik angkanya untuk memakai usulan">Usulan</th>
                                <th class="text-right">Jual baru</th>
                                <th class="text-right">Margin</th>
                                <th>Peringatan</th>
                            </tr>
                        </thead>
                        <tbody id="uhm-isi"></tbody>
                    </table>
                </div>
                <div class="alert alert-danger" id="uhm-galat"></div>
            </div>
            <div class="box-footer">
                <button type="submit" class="btn btn-primary btn-lg" id="uhm-simpan" disabled><i class="fa fa-save"></i> Simpan semua harga</button>
                <span id="uhm-ringkas" style="margin-left:12px"></span>
            </div>
        </form>
    </div>

    <div class="box box-default collapsed-box">
        <div class="box-header with-border">
            <h3 class="box-title" style="font-size:16px">Pengaturan usulan harga jual</h3>
            <div class="box-tools pull-right"><button type="button" class="btn btn-box-tool" data-widget="collapse"><i class="fa fa-plus"></i></button></div>
        </div>
        <div class="box-body aturan">
            <div class="hint">Batas dihitung dari harga beli baru. Usulan = harga beli baru &times; (1 + margin lama), tidak melebihi batas, lalu dibulatkan ke bawah.
                Kalau hasil bulat ke bawah tidak di atas modal, dipakai kelipatan pembulatan pertama di atas modal. Nilai batas 0 = tanpa batas.</div>
            <form method="POST" action="{{ route('admin.ubah-harga-massal.pengaturan') }}">
                @csrf
                <table class="table table-condensed table-bordered" style="width:auto; background:#fff">
                    <tr><th>Kelompok satuan</th><th>Batas margin maksimal</th><th>Bulatkan ke bawah ke kelipatan</th></tr>
                    @foreach(\App\Services\UbahHargaMassal::KELOMPOK as $k => $label)
                        <tr>
                            <td>{{ $label }}</td>
                            <td>
                                +<input type="text" name="aturan[{{ $k }}][nilai]" value="{{ $rp($aturan[$k]['nilai']) }}">
                                <select name="aturan[{{ $k }}][jenis]">
                                    <option value="persen" @selected($aturan[$k]['jenis'] === 'persen')>% dari harga beli</option>
                                    <option value="rupiah" @selected($aturan[$k]['jenis'] === 'rupiah')>rupiah di atas harga beli</option>
                                </select>
                            </td>
                            <td>Rp<input type="text" name="aturan[{{ $k }}][bulat]" value="{{ $rp($aturan[$k]['bulat']) }}"></td>
                        </tr>
                    @endforeach
                </table>
                <button type="submit" class="btn btn-default"><i class="fa fa-save"></i> Simpan pengaturan</button>
            </form>
        </div>
    </div>

    <div class="box box-default">
        <div class="box-header with-border"><h3 class="box-title" style="font-size:16px">Riwayat perubahan</h3></div>
        <div class="box-body riwayat" style="overflow-x:auto">
            @if($riwayat->isEmpty())
                <div class="abu">Belum ada perubahan.</div>
            @else
            <table class="table table-bordered table-condensed" style="background:#fff">
                <tr style="background:#f4f4f4"><th>#</th><th>Waktu</th><th>Oleh</th><th>Toko</th><th>Alasan / nomor nota &amp; rincian</th><th class="text-right">Jurnal selisih</th><th></th></tr>
                @foreach($riwayat as $c)
                    <tr>
                        <td>{{ $c->id }}</td>
                        <td style="white-space:nowrap">{{ \Carbon\Carbon::parse($c->created_at)->format('d-m-Y H:i') }}</td>
                        <td>{{ $c->oleh }}</td>
                        <td>{{ $c->toko }}</td>
                        <td>
                            <span class="{{ $c->reverted_at ? 'batal' : '' }}">{{ $c->reason }}</span>
                            @if($c->reverted_at)<br><small class="label label-default">dikembalikan {{ \Carbon\Carbon::parse($c->reverted_at)->format('d-m-Y H:i') }} (#{{ $c->reverted_by_change_id }})</small>@endif
                            <details>
                                <summary>{{ $c->barang }} barang, {{ $c->items->count() }} satuan</summary>
                                <table class="table table-condensed table-bordered">
                                    <tr><th>Barang</th><th>Satuan</th>@if($toko->count() > 1)<th>Toko</th>@endif<th class="text-right">Beli</th><th class="text-right">Jual</th><th class="text-right">Stok saat itu</th></tr>
                                    @foreach($c->items as $i)
                                        <tr>
                                            <td>{{ $i->nama }}</td>
                                            <td>{{ $i->unit_name }}</td>
                                            @if($toko->count() > 1)<td>{{ $i->toko_nama }}</td>@endif
                                            <td class="text-right" style="white-space:nowrap">{{ $rp($i->old_buy_price) }} &rarr; {{ $rp($i->new_buy_price) }}</td>
                                            <td class="text-right" style="white-space:nowrap">{{ $rp($i->old_selling_price) }} &rarr; {{ $rp($i->new_selling_price) }}</td>
                                            <td class="text-right">{{ $rp($i->stock) }}</td>
                                        </tr>
                                    @endforeach
                                </table>
                            </details>
                        </td>
                        <td class="text-right" style="white-space:nowrap">
                            @if($c->jurnal != 0)<span style="color:{{ $c->jurnal > 0 ? '#00a65a' : '#c0392b' }}">{{ $c->jurnal > 0 ? '+' : '-' }}Rp{{ $rp(abs($c->jurnal)) }}</span>@else<span class="abu">-</span>@endif
                        </td>
                        <td>
                            @if($c->boleh_kembalikan)
                                <form method="POST" action="{{ route('admin.ubah-harga-massal.kembalikan', $c->id) }}"
                                      onsubmit="return confirm('Kembalikan harga perubahan #{{ $c->id }} ke harga sebelumnya? Barang yang harganya sudah diubah lagi akan dilewati.')">
                                    @csrf
                                    <button type="submit" class="btn btn-xs btn-warning"><i class="fa fa-undo"></i> Kembalikan</button>
                                </form>
                            @elseif($c->revert_of_id)
                                <small class="abu">pengembalian #{{ $c->revert_of_id }}</small>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </table>
            {{ $riwayat->links() }}
            @endif
        </div>
    </div>
</section>
</div>
<script>
    window.UHM_CONFIG = {
        aturan: @json($aturan),
        batasPersen: {{ (float) $batasPersen }},
        urlCari: @json(route('admin.ubah-harga-massal.cari')),
        urlBarang: @json(route('admin.ubah-harga-massal.barang'))
    };
</script>
<script src="{{ asset('js/ubah-harga-massal.js') }}?v={{ @filemtime(public_path('js/ubah-harga-massal.js')) }}"></script>
@endsection
