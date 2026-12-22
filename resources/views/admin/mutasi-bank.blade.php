@extends('layout.user', ['role' => 'admin', 'title' => 'Mutasi Bank'])

@section('content')
@php
    $rp = fn ($v) => number_format((float) $v, 0, ',', '.');
    $label = ['baru' => 'Belum diurus', 'selisih' => 'Cocok, ada selisih', 'cocok' => 'Cocok dgn jurnal', 'jurnal' => 'Dijurnal dari mutasi', 'abaikan' => 'Diabaikan', 'semua' => 'Semua'];
    $opsiAkun = '';
    foreach ($akunLawan as $a) {
        $opsiAkun .= '<option value="' . $a->id . '">' . e($a->code . ' ' . $a->name) . '</option>';
    }
    $tautan = fn (array $ubah) => route('admin.mutasi-bank', array_merge(['akun' => $akun->id, 'status' => $status, 'dari' => $dari, 'sampai' => $sampai], $ubah));
@endphp
<style>
    .mb { font-size:15px; }
    .mb .box-title { font-size:18px; font-weight:700; }
    .mb .hint { color:#666; font-size:13.5px; margin:4px 0 8px; }
    .mb .baris-atas { display:flex; gap:10px; align-items:center; flex-wrap:wrap; }
    .mb .tab a { display:inline-block; padding:6px 12px; margin:0 4px 6px 0; border:1px solid #d2d6de; border-radius:4px; background:#fff; color:#333; }
    .mb .tab a.aktif { background:#3c8dbc; color:#fff; border-color:#3c8dbc; }
    .mb .tab .n { font-weight:700; margin-left:4px; }
    .mb table.table { background:#fff; font-size:14px; }
    .mb table.table th { background:#f4f4f4; white-space:nowrap; }
    .mb td.n, .mb th.n { text-align:right; white-space:nowrap; }
    .mb .masuk { color:#00a65a; font-weight:700; }
    .mb .keluar { color:#dd4b39; font-weight:700; }
    .mb .ket { min-width:200px; max-width:360px; word-break:break-word; }
    .mb .sub { display:block; font-size:12px; color:#777; }
    .mb select.akun { max-width:220px; font-size:13px; }
    .mb input.nama { width:180px; font-size:13px; }
    .mb input.kunci { width:110px; font-size:13px; }
    .mb tr.ada-saran td { background:#f3fbf5; }
    .mb .aksi-bawah { position:sticky; bottom:0; background:#fff; padding:10px 0; border-top:1px solid #ddd; display:flex; gap:8px; flex-wrap:wrap; align-items:center; }
    .mb .pesan { white-space:pre-line; }
</style>

<div class="content-wrapper"><section class="content mb">
    <div class="box box-primary">
        <div class="box-header with-border">
            <h3 class="box-title">Mutasi Bank <small>· {{ $namaToko }}</small></h3>
            <p class="hint">Unggah mutasi rekening, sistem mencocokkan dengan jurnal yang sudah ada (penjualan transfer, loading, biaya yang sudah diketik). Sisanya tinggal dipilih akunnya lalu dijurnal sekaligus.</p>
            <form method="GET" action="{{ route('admin.mutasi-bank') }}" class="baris-atas">
                <label style="margin:0">Rekening:</label>
                <select name="akun" class="form-control" style="width:auto" onchange="this.form.submit()">
                    @foreach($akunBank as $a)
                        <option value="{{ $a->id }}" @selected($a->id == $akun->id)>{{ $a->code }} {{ $a->name }}</option>
                    @endforeach
                </select>
                @if($rentang && $rentang->dari)
                    <span class="hint" style="margin:0">Mutasi tersimpan: {{ \Carbon\Carbon::parse($rentang->dari)->format('d/m/Y') }} – {{ \Carbon\Carbon::parse($rentang->sampai)->format('d/m/Y') }}</span>
                @endif
            </form>
        </div>
        <div class="box-body">
            @if(session('mutasi_pesan'))<div class="alert alert-success pesan">{{ session('mutasi_pesan') }}</div>@endif
            @if(session('mutasi_galat'))<div class="alert alert-danger pesan">{{ session('mutasi_galat') }}</div>@endif
            @if($errors->any())<div class="alert alert-danger pesan">{{ implode("\n", $errors->all()) }}</div>@endif

            <form method="POST" action="{{ route('admin.mutasi-bank.baca') }}" enctype="multipart/form-data" class="baris-atas" id="form-unggah">
                @csrf
                <input type="hidden" name="akun" value="{{ $akun->id }}">
                <input type="file" name="berkas[]" multiple required accept=".csv,.txt,.xlsx,.xls,.pdf,.jpg,.jpeg,.png,.webp">
                <button type="submit" class="btn btn-primary"><i class="fa fa-upload"></i> Baca file mutasi</button>
                <span class="hint" style="margin:0" id="sedang-baca" hidden><i class="fa fa-spinner fa-spin"></i> Membaca... PDF/foto bisa sampai 1–2 menit.</span>
            </form>
            <p class="hint">Bank Jago: buka Kantong &rarr; titik tiga &rarr; unduh riwayat transaksi atau e-Statement (PDF). CSV/Excel dibaca langsung; PDF/foto dibaca AI lalu dicek hitungan saldonya. Hasil bacaan ditampilkan dulu sebelum disimpan. File yang sama boleh diunggah ulang: baris yang sudah ada dilewati.</p>
        </div>
    </div>

    <div class="box">
        <div class="box-body">
            <div class="tab">
                @foreach($label as $k => $l)
                    <a href="{{ $tautan(['status' => $k]) }}" class="{{ $status === $k ? 'aktif' : '' }}">{{ $l }}<span class="n">{{ $k === 'semua' ? $hitung->sum() : ($hitung[$k] ?? 0) }}</span></a>
                @endforeach
                <a href="{{ $tautan(['status' => 'tanpa-mutasi']) }}" class="{{ $status === 'tanpa-mutasi' ? 'aktif' : '' }}" title="Jurnal rekening ini yang tidak ada di mutasi bank">Jurnal tanpa mutasi</a>
            </div>
            <form method="GET" action="{{ route('admin.mutasi-bank') }}" class="baris-atas" style="margin-bottom:10px">
                <input type="hidden" name="akun" value="{{ $akun->id }}">
                <input type="hidden" name="status" value="{{ $status }}">
                <label style="margin:0">Tanggal</label>
                <input type="date" name="dari" value="{{ $dari }}" class="form-control" style="width:auto">
                <span>s/d</span>
                <input type="date" name="sampai" value="{{ $sampai }}" class="form-control" style="width:auto">
                <button class="btn btn-default">Tampilkan</button>
                @if($dari || $sampai)<a href="{{ $tautan(['dari' => null, 'sampai' => null]) }}">hapus filter</a>@endif
            </form>

            @if($status === 'tanpa-mutasi')
                <p class="hint">Jurnal {{ $akun->code }} {{ $akun->name }} di rentang mutasi yang sudah diunggah, tetapi tidak ada di mutasi bank. Bisa jadi penjualan yang ditandai transfer padahal tunai, transfer yang belum masuk, atau salah ketik.</p>
                @if($tanpaMutasi->isEmpty())
                    <p>Tidak ada. Semua jurnal rekening ini sudah ada di mutasi.</p>
                @else
                <table class="table table-bordered table-condensed">
                    <tr><th>Tanggal</th><th>Jurnal</th><th>Jenis</th><th class="n">Masuk</th><th class="n">Keluar</th><th></th></tr>
                    @foreach($tanpaMutasi as $j)
                        <tr>
                            <td>{{ \Carbon\Carbon::parse($j->journal_date)->format('d/m/Y') }}</td>
                            <td class="ket">{{ $j->name }}</td>
                            <td>{{ $j->type }}</td>
                            <td class="n masuk">{{ (int) $j->debit_account_id === $akun->id ? $rp($j->debit) : '' }}</td>
                            <td class="n keluar">{{ (int) $j->credit_account_id === $akun->id ? $rp($j->debit) : '' }}</td>
                            <td>@if(canMenu('laporan.jurnal'))<a href="{{ url('/admin/journal/' . $j->id . '/edit') }}" target="_blank">ubah</a>@endif</td>
                        </tr>
                    @endforeach
                </table>
                @endif
            @elseif($mutasi->isEmpty())
                <p>Tidak ada mutasi {{ strtolower($label[$status]) }}.</p>
            @elseif($status === 'baru')
                @if(($hitung['selisih'] ?? 0) > 0)
                    <div class="alert alert-warning pesan">{{ $hitung['selisih'] }} mutasi cocok dengan selisih kecil dan menunggu konfirmasi. <a href="{{ $tautan(['status' => 'selisih']) }}"><b>Periksa di tab "Cocok, ada selisih"</b></a> dulu supaya tidak dijurnal dobel.</div>
                @endif
                <div class="baris-atas" style="margin-bottom:8px">
                    <form method="POST" action="{{ route('admin.mutasi-bank.cocokkan') }}">@csrf<input type="hidden" name="akun" value="{{ $akun->id }}"><button class="btn btn-default btn-sm" title="Cari lagi jurnal yang cocok (mis. sesudah jurnal diketik manual)"><i class="fa fa-refresh"></i> Cocokkan ulang</button>
                        <label style="margin:0 0 0 6px;font-weight:normal" title="Nominal beda paling banyak segini diusulkan sebagai Cocok, ada selisih (0 = tidak dipakai)">selisih maks Rp <input type="number" name="batas" value="{{ (int) $batas }}" min="0" max="{{ \App\Services\MutasiBank::BATAS_SELISIH_MAKS }}" step="500" style="width:80px"></label></form>
                    <button type="button" class="btn btn-default btn-sm" id="centang-saran">Centang yang sudah ada sarannya</button>
                    <span class="hint" style="margin:0">Baris hijau = akun disarankan dari aturan. Isi "Ingat kata" supaya mutasi berikutnya yang keterangannya memuat kata itu langsung disarankan.</span>
                </div>
                <form method="POST" action="{{ route('admin.mutasi-bank.proses') }}" id="form-proses">
                    @csrf
                    <table class="table table-bordered table-condensed">
                        <tr>
                            <th><input type="checkbox" id="centang-semua"></th>
                            <th>Tanggal</th><th>Keterangan</th><th class="n">Masuk</th><th class="n">Keluar</th><th class="n">Saldo</th>
                            <th>Akun lawan</th><th>Nama jurnal</th><th>Ingat kata</th>
                        </tr>
                        @foreach($mutasi as $m)
                            @php $s = $saran[$m->id] ?? null; @endphp
                            <tr class="{{ $s ? 'ada-saran' : '' }}" data-saran="{{ $s ? 1 : 0 }}">
                                <td><input type="checkbox" name="pilih[{{ $m->id }}]" value="1" class="pilih"></td>
                                <td style="white-space:nowrap">{{ \Carbon\Carbon::parse($m->mutation_date)->format('d/m/Y') }}<span class="sub">{{ $m->mutation_time }}</span></td>
                                <td class="ket">{{ $m->description }}</td>
                                <td class="n masuk">{{ $m->direction === 'masuk' ? $rp($m->amount) : '' }}</td>
                                <td class="n keluar">{{ $m->direction === 'keluar' ? $rp($m->amount) : '' }}</td>
                                <td class="n">{{ $m->balance !== null ? $rp($m->balance) : '' }}</td>
                                <td>
                                    <select name="akun_lawan[{{ $m->id }}]" class="akun">
                                        <option value="">— pilih —</option>
                                        {!! $s ? str_replace('value="' . $s->account_id . '"', 'value="' . $s->account_id . '" selected', $opsiAkun) : $opsiAkun !!}
                                    </select>
                                </td>
                                <td><input type="text" name="nama[{{ $m->id }}]" class="nama" value="{{ $s?->name }}" placeholder="{{ \App\Services\MutasiBank::namaBawaan($m) }}" maxlength="185"></td>
                                <td><input type="text" name="kunci[{{ $m->id }}]" class="kunci" value="{{ $s?->keyword }}" maxlength="100" placeholder="mis. biaya admin"></td>
                            </tr>
                        @endforeach
                    </table>
                    <div class="aksi-bawah">
                        <button type="submit" name="aksi" value="jurnal" class="btn btn-success"><i class="fa fa-check"></i> Jurnalkan yang dicentang</button>
                        <button type="submit" name="aksi" value="abaikan" class="btn btn-default" onclick="return confirm('Abaikan mutasi yang dicentang? (tidak dibuat jurnal, misalnya karena sudah dijurnal dengan cara lain)')">Abaikan yang dicentang</button>
                        <span class="hint" style="margin:0" id="jumlah-centang"></span>
                    </div>
                </form>
            @elseif($status === 'selisih')
                <p class="hint">Nominal mutasi beda tipis dengan jurnal yang sudah ada (mis. pembeli menambah ongkos kantong plastik / bungkus kado, atau uangnya terpotong biaya admin). Periksa pasangannya. <b>Konfirmasi</b>: mutasi dianggap cocok dan hanya selisihnya yang dijurnal. <b>Tolak</b>: pasangan salah, mutasi kembali ke "Belum diurus" dan jurnal itu tidak diusulkan lagi untuknya.</p>
                <form method="POST" action="{{ route('admin.mutasi-bank.selisih') }}" id="form-proses">
                    @csrf
                    <table class="table table-bordered table-condensed">
                        <tr>
                            <th><input type="checkbox" id="centang-semua"></th>
                            <th>Tanggal</th><th>Keterangan mutasi</th><th class="n">Mutasi</th><th>Jurnal pasangan</th><th class="n">Jurnal</th><th class="n">Selisih</th>
                            <th>Akun selisih</th><th>Nama jurnal selisih</th>
                        </tr>
                        @foreach($mutasi as $m)
                            @php
                                $sel = $m->selisih();
                                $bankLebih = ($m->direction === 'masuk') === ($sel > 0);
                                $bawaan = $bankLebih ? $akunSelisih['lebih'] : $akunSelisih['kurang'];
                            @endphp
                            <tr>
                                <td><input type="checkbox" name="pilih[{{ $m->id }}]" value="1" class="pilih"></td>
                                <td style="white-space:nowrap">{{ \Carbon\Carbon::parse($m->mutation_date)->format('d/m/Y') }}<span class="sub">{{ $m->mutation_time }}</span></td>
                                <td class="ket">{{ $m->description }}</td>
                                <td class="n {{ $m->direction }}">{{ $m->direction === 'masuk' ? '+' : '−' }}{{ $rp($m->amount) }}</td>
                                <td class="ket">
                                    @if($m->journal)
                                        @if(canMenu('laporan.jurnal'))<a href="{{ url('/admin/journal/' . $m->journal->id . '/edit') }}" target="_blank">{{ $m->journal->name }}</a>@else{{ $m->journal->name }}@endif
                                        <span class="sub">{{ \Carbon\Carbon::parse($m->journal->journal_date)->format('d/m/Y') }}</span>
                                    @endif
                                </td>
                                <td class="n">{{ $m->journal ? $rp($m->journal->debit) : '' }}</td>
                                <td class="n"><b>{{ $sel > 0 ? '+' : '−' }}{{ $rp(abs($sel)) }}</b><span class="sub">{{ $bankLebih ? 'di bank lebih' : 'di bank kurang' }}</span></td>
                                <td>
                                    <select name="akun_selisih[{{ $m->id }}]" class="akun">
                                        <option value="">— pilih —</option>
                                        {!! $bawaan ? str_replace('value="' . $bawaan . '"', 'value="' . $bawaan . '" selected', $opsiAkun) : $opsiAkun !!}
                                    </select>
                                </td>
                                <td><input type="text" name="nama[{{ $m->id }}]" class="nama" placeholder="{{ \App\Services\MutasiBank::namaSelisih($m) }}" maxlength="185"></td>
                            </tr>
                        @endforeach
                    </table>
                    <div class="aksi-bawah">
                        <button type="submit" name="aksi" value="konfirmasi" class="btn btn-success"><i class="fa fa-check"></i> Konfirmasi yang dicentang</button>
                        <button type="submit" name="aksi" value="tolak" class="btn btn-default" onclick="return confirm('Tolak pasangan yang dicentang? Mutasinya kembali ke Belum diurus.')">Tolak yang dicentang</button>
                        <span class="hint" style="margin:0" id="jumlah-centang"></span>
                    </div>
                </form>
            @else
                <table class="table table-bordered table-condensed">
                    <tr><th>Tanggal</th><th>Keterangan</th><th class="n">Masuk</th><th class="n">Keluar</th><th class="n">Saldo</th><th>Status / jurnal</th><th></th></tr>
                    @foreach($mutasi as $m)
                        @php $sel = in_array($m->status, ['cocok', 'selisih'], true) ? $m->selisih() : 0; @endphp
                        <tr>
                            <td style="white-space:nowrap">{{ \Carbon\Carbon::parse($m->mutation_date)->format('d/m/Y') }}<span class="sub">{{ $m->mutation_time }}</span></td>
                            <td class="ket">{{ $m->description }}</td>
                            <td class="n masuk">{{ $m->direction === 'masuk' ? $rp($m->amount) : '' }}</td>
                            <td class="n keluar">{{ $m->direction === 'keluar' ? $rp($m->amount) : '' }}</td>
                            <td class="n">{{ $m->balance !== null ? $rp($m->balance) : '' }}</td>
                            <td class="ket">
                                {{ $label[$m->status] ?? $m->status }}
                                @if($m->journal)
                                    <span class="sub">
                                        @if(canMenu('laporan.jurnal'))<a href="{{ url('/admin/journal/' . $m->journal->id . '/edit') }}" target="_blank">{{ $m->journal->name }}</a>@else{{ $m->journal->name }}@endif
                                        ({{ \Carbon\Carbon::parse($m->journal->journal_date)->format('d/m/Y') }})
                                    </span>
                                    @if(abs($sel) >= 0.01)
                                        <span class="sub">selisih {{ $sel > 0 ? '+' : '−' }}Rp {{ $rp(abs($sel)) }}{{ $m->status === 'cocok' ? ' (dijurnal terpisah)' : ' (menunggu konfirmasi)' }}</span>
                                    @endif
                                @endif
                            </td>
                            <td>
                                @if($m->status !== 'baru')
                                    <form method="POST" action="{{ route('admin.mutasi-bank.batal', $m->id) }}" onsubmit="return confirm('{{ $m->status === 'jurnal' ? 'Hapus jurnal dari mutasi ini dan kembalikan ke Belum diurus?' : (abs($sel) >= 0.01 && $m->status === 'cocok' ? 'Lepas pasangan dan hapus jurnal selisihnya?' : 'Kembalikan mutasi ini ke Belum diurus?') }}')">
                                        @csrf
                                        <button class="btn btn-xs btn-default">{{ $m->status === 'jurnal' ? 'Hapus jurnal' : ($m->status === 'cocok' ? 'Lepas' : 'Kembalikan') }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </table>
            @endif

            @if($mutasi instanceof \Illuminate\Pagination\LengthAwarePaginator)
                {{ $mutasi->links() }}
            @endif
        </div>
    </div>

    <div class="box box-default collapsed-box">
        <div class="box-header with-border">
            <h3 class="box-title" style="font-size:16px">Aturan kata kunci ({{ $aturan->count() }})</h3>
            <div class="box-tools pull-right"><button type="button" class="btn btn-box-tool" data-widget="collapse"><i class="fa fa-plus"></i></button></div>
        </div>
        <div class="box-body">
            @if($aturan->isEmpty())
                <p class="hint">Belum ada. Aturan dibuat dari kolom "Ingat kata" saat menjurnal.</p>
            @else
                <table class="table table-bordered table-condensed">
                    <tr><th>Kata di keterangan</th><th>Arah</th><th>Akun lawan</th><th>Nama jurnal</th><th></th></tr>
                    @foreach($aturan as $a)
                        @php $ak = $akunLawan->firstWhere('id', $a->account_id); @endphp
                        <tr>
                            <td>{{ $a->keyword }}</td>
                            <td>{{ $a->direction ?? 'keduanya' }}</td>
                            <td>{{ $ak ? $ak->code . ' ' . $ak->name : '#' . $a->account_id }}</td>
                            <td>{{ $a->name }}</td>
                            <td>
                                <form method="POST" action="{{ route('admin.mutasi-bank.aturan.hapus', $a->id) }}" onsubmit="return confirm('Hapus aturan ini?')">@csrf<button class="btn btn-xs btn-default">hapus</button></form>
                            </td>
                        </tr>
                    @endforeach
                </table>
            @endif
        </div>
    </div>
</section></div>

<script>
(function () {
    var unggah = document.getElementById('form-unggah');
    unggah && unggah.addEventListener('submit', function () {
        document.getElementById('sedang-baca').hidden = false;
        unggah.querySelector('button[type=submit]').disabled = true;
    });

    var pilih = Array.prototype.slice.call(document.querySelectorAll('input.pilih'));
    var info = document.getElementById('jumlah-centang');
    function hitung() {
        if (!info) return;
        var n = pilih.filter(function (c) { return c.checked; }).length;
        info.textContent = n ? n + ' dicentang' : '';
    }
    pilih.forEach(function (c) { c.addEventListener('change', hitung); });

    var semua = document.getElementById('centang-semua');
    semua && semua.addEventListener('change', function () {
        pilih.forEach(function (c) { c.checked = semua.checked; });
        hitung();
    });

    var saran = document.getElementById('centang-saran');
    saran && saran.addEventListener('click', function () {
        pilih.forEach(function (c) { if (c.closest('tr').dataset.saran === '1') c.checked = true; });
        hitung();
    });

    // Memilih akun lawan otomatis mencentang barisnya.
    document.querySelectorAll('select.akun').forEach(function (s) {
        s.addEventListener('change', function () {
            var c = s.closest('tr').querySelector('input.pilih');
            if (c && s.value) { c.checked = true; hitung(); }
        });
    });
})();
</script>
@endsection
