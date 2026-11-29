@extends('layout.user', ['role' => 'admin', 'title' => 'Efisiensi Belanja', 'default' => $default])

@section('content')
@use('App\Services\EfisiensiBelanja', 'EB')
@use('App\Services\CatatanStokBulanan')
@use('Illuminate\Support\Str')
@php
    $rp = fn ($v) => EB::rupiah((float) $v);
    $rs = fn ($v) => EB::rupiahSingkat((float) $v);
    $pct = fn ($a, $b) => EB::persen((float) $a, (float) $b);
    $warnaStatus = [
        'fast' => 'ok', 'slow' => 'warn', 'dead' => 'bad', 'at_risk' => 'purple', 'kosong' => 'gray', 'baru' => 'blue',
        'musim_siap' => 'teal', 'musiman' => 'teal', 'obral' => 'pink', 'belum_ada' => 'blue', 'nonaktif' => 'gray',
    ];
    $warnaKelompok = ['tepat' => 'ok', 'pantau' => 'warn', 'boros' => 'bad'];
    $hariTeks = function ($hari) {
        if ($hari === null) return 'stok ada, tidak laku';
        if ($hari <= 0) return 'stok kosong';
        return 'cukup ±' . number_format(round($hari), 0, ',', '.') . ' hari';
    };
@endphp

<style>
.eb { padding: 16px 18px 40px; max-width: 1400px; margin: 0 auto; font-size: 15px;
      --ink:#0f172a; --ink2:#475569; --ink3:#94a3b8; --bdr:#e2e8f0; --card:#fff; --soft:#f8fafc;
      --ok:#15803d; --ok-bg:#dcfce7; --warn:#b45309; --warn-bg:#fef3c7; --bad:#b91c1c; --bad-bg:#fee2e2;
      --blue:#2563eb; --blue-bg:#dbeafe; --purple:#7c3aed; --purple-bg:#ede9fe; --teal:#0f766e; --teal-bg:#ccfbf1;
      --pink:#be185d; --pink-bg:#fce7f3; --gray:#64748b; --gray-bg:#f1f5f9; }
.eb, .eb * { box-sizing: border-box; }
.eb h1 { font-size: 24px; font-weight: 700; margin: 0 0 4px; color: var(--ink); }
.eb h2 { font-size: 18px; font-weight: 700; margin: 0 0 4px; color: var(--ink); }
.eb .sub { color: var(--ink2); margin: 0 0 14px; max-width: 920px; }
.eb .muted { color: var(--ink2); font-size: 13px; }
.eb-card { background: var(--card); border: 1px solid var(--bdr); border-radius: 12px; padding: 14px; margin-bottom: 14px; }
.eb-bar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 14px; }
.eb-bar select { min-height: 40px; padding: 6px 10px; border: 1px solid var(--bdr); border-radius: 8px; background: #fff; color: var(--ink); font-weight: 600; }
.eb-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; min-height: 40px; padding: 6px 14px;
          border-radius: 8px; border: 1px solid var(--bdr); background: #fff; color: var(--ink) !important; font-weight: 600;
          text-decoration: none !important; cursor: pointer; }
.eb-btn.prim { background: var(--blue); border-color: var(--blue); color: #fff !important; }
.eb-btn.sm { min-height: 32px; padding: 4px 10px; font-size: 13px; }
.eb-note { background: var(--warn-bg); color: #78350f; border-radius: 10px; padding: 8px 12px; margin-bottom: 14px; font-size: 14px; }
.eb-note.info { background: var(--blue-bg); color: #1e3a8a; }
.eb-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 10px; margin-bottom: 14px; }
.eb-stat { background: var(--card); border: 1px solid var(--bdr); border-radius: 12px; padding: 10px 12px; }
.eb-stat small { display: block; font-size: 12px; color: var(--ink2); }
.eb-stat b { display: block; font-size: 22px; color: var(--ink); font-variant-numeric: tabular-nums; line-height: 1.3; }
.eb-stat span { display: block; font-size: 12px; color: var(--ink2); }
.eb-stat.ok b { color: var(--ok); } .eb-stat.bad b { color: var(--bad); } .eb-stat.warn b { color: var(--warn); }
.eb-split { height: 8px; border-radius: 99px; overflow: hidden; display: flex; background: var(--gray-bg); margin: 6px 0 2px; }
.eb-split i { display: block; height: 100%; }
.eb-grid2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(420px, 100%), 1fr)); gap: 14px; }
.eb-grid2 > .eb-card { min-width: 0; }
.eb-chart { display: flex; align-items: flex-end; gap: 10px; height: 210px; padding: 18px 4px 0; border-bottom: 1px solid var(--bdr); }
.eb-col { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%; min-width: 0;
          text-decoration: none !important; color: var(--ink) !important; }
.eb-col .stk { width: 100%; max-width: 54px; display: flex; flex-direction: column-reverse; border-radius: 6px 6px 0 0; overflow: hidden; }
.eb-col .stk i { display: block; width: 100%; }
.eb-col .top { font-size: 11px; font-weight: 700; color: var(--ink2); margin-bottom: 3px; white-space: nowrap; }
.eb-col.on .stk { outline: 3px solid var(--ink); outline-offset: 1px; }
@media (max-width: 520px) {
    .eb { padding: 12px 10px 30px; }
    .eb-chart, .eb-xl { gap: 4px; }
    .eb-col .top { white-space: normal; text-align: center; font-size: 10px; line-height: 1.1; }
    .eb-xl span { font-size: 11px; }
    .eb-xl .yr { display: none; }
}
.eb-xl { display: flex; gap: 10px; padding: 4px 4px 0; }
.eb-xl span { flex: 1; text-align: center; font-size: 12px; color: var(--ink2); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.eb-xl span.on { color: var(--ink); font-weight: 700; }
.eb-xl .yr { font-style: normal; }
.eb-legend { display: flex; flex-wrap: wrap; gap: 4px 12px; font-size: 12px; color: var(--ink2); margin-top: 8px; }
.eb-legend i { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 4px; vertical-align: -1px; }
.c-tepat, .c-fast { background: #22c55e; } .c-pantau { background: #f59e0b; } .c-boros, .c-dead { background: #ef4444; }
.c-slow { background: #fb923c; } .c-at_risk { background: #a78bfa; } .c-baru { background: #60a5fa; }
.c-musim_siap { background: #2dd4bf; } .c-musiman { background: #99f6e4; } .c-obral { background: #f472b6; }
.eb-table { width: 100%; border-collapse: collapse; font-size: 14px; }
.eb-table th { text-align: left; font-size: 12px; text-transform: uppercase; letter-spacing: .04em; color: var(--ink2);
               border-bottom: 2px solid var(--bdr); padding: 8px 6px; white-space: nowrap; position: sticky; top: 0; background: #fff; z-index: 1; }
.eb-table td { border-bottom: 1px solid var(--bdr); padding: 8px 6px; vertical-align: top; }
.eb-table td.n, .eb-table th.n { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
.eb-table tr.on td { background: var(--soft); font-weight: 600; }
#ebItem td:first-child { min-width: 200px; }
#ebItem td.nilai { min-width: 210px; }
.eb-table a { color: var(--ink); }
.eb-scroll { overflow: auto; }
.eb-scroll.tall { max-height: 640px; }
.eb-scroll.mid { max-height: 420px; }
.eb-name { font-weight: 600; color: var(--ink); }
.eb-meta { font-size: 12px; color: var(--ink2); }
.eb-pill { display: inline-block; font-weight: 700; font-size: 12px; padding: 2px 8px; border-radius: 999px; white-space: nowrap; }
.eb-pill.ok { background: var(--ok-bg); color: var(--ok); } .eb-pill.warn { background: var(--warn-bg); color: var(--warn); }
.eb-pill.bad { background: var(--bad-bg); color: var(--bad); } .eb-pill.blue { background: var(--blue-bg); color: var(--blue); }
.eb-pill.purple { background: var(--purple-bg); color: var(--purple); } .eb-pill.teal { background: var(--teal-bg); color: var(--teal); }
.eb-pill.pink { background: var(--pink-bg); color: var(--pink); } .eb-pill.gray { background: var(--gray-bg); color: var(--gray); }
.eb-flows { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 10px; margin: 10px 0 14px; }
.eb-flow { border-radius: 10px; padding: 10px 12px; background: var(--soft); border: 1px solid var(--bdr); }
.eb-flow b { display: block; font-size: 18px; } .eb-flow span { font-size: 13px; color: var(--ink2); }
.eb-flow.bad b { color: var(--bad); } .eb-flow.ok b { color: var(--ok); }
.eb-tabs { display: flex; flex-wrap: wrap; gap: 6px; margin: 10px 0; align-items: center; }
.eb-tab { border: 1px solid var(--bdr); background: #fff; border-radius: 999px; padding: 6px 12px; font-weight: 600; cursor: pointer; font-size: 14px; }
.eb-tab.on { background: var(--ink); color: #fff; border-color: var(--ink); }
.eb-tabs input { min-height: 36px; padding: 4px 10px; border: 1px solid var(--bdr); border-radius: 8px; min-width: 220px; flex: 1; max-width: 360px; }
.eb-empty { text-align: center; color: var(--ink2); padding: 20px 0; }
.eb details summary { cursor: pointer; font-weight: 700; color: var(--ink); }
.eb details ul { margin: 8px 0 0 18px; padding: 0; color: var(--ink2); }
.eb details li { margin-bottom: 4px; }
.eb-prog li { margin: 4px 0; }
.eb-prog li.done { color: var(--ok); } .eb-prog li.run { font-weight: 700; } .eb-prog li.err { color: var(--bad); }
.eb-modal { position: fixed; inset: 0; background: rgba(15,23,42,.5); display: none; align-items: center; justify-content: center; z-index: 2000; padding: 16px; }
.eb-modal.open { display: flex; }
.eb-modal > div { background: #fff; border-radius: 14px; width: 100%; max-width: 620px; padding: 16px; }
.eb-modal textarea { width: 100%; height: 360px; border: 1px solid var(--bdr); border-radius: 8px; padding: 10px; font-family: inherit; font-size: 14px; }
</style>

<div class="content-wrapper">
<div class="eb">
    <h1>Efisiensi Belanja</h1>
    <p class="sub">
        Apakah uang belanja masuk ke barang yang laku? Setiap belanja (loading) dinilai dari <b>status barangnya di awal bulan</b>,
        yaitu kondisi barang saat diputuskan untuk dibeli. Tujuannya belanja yang efisien, bukan sekadar stok yang banyak.
    </p>

@if(!empty($gagalTabel))
    <div class="eb-card">
        Tabel catatan bulanan belum bisa dibuat otomatis. Jalankan file
        <code>docs/sql/2026-11-29-catatan-stok-bulanan.sql</code> sekali di phpMyAdmin (tab SQL), lalu buka menu ini lagi.
    </div>

@elseif(!empty($siapkan))
    <div class="eb-card">
        <h2>Menyiapkan catatan bulanan</h2>
        <p class="muted" style="margin:4px 0 10px">
            Kondisi stok di akhir bulan-bulan lalu dihitung ulang dari riwayat loading, penjualan, dan harga beli.
            Ini hanya sekali; setiap bulan berikutnya cukup satu bulan. Biarkan halaman ini terbuka.
        </p>
        <ol class="eb-prog" id="ebProg">
            @foreach($siapkan as $s)
                <li data-p="{{ $s['period'] }}">Akhir {{ $s['label'] }} <span></span></li>
            @endforeach
        </ol>
        <div id="ebProgErr" class="eb-note" style="display:none"></div>
        <button type="button" class="eb-btn prim" id="ebProgRetry" style="display:none" onclick="ebSiapkan()">Coba lagi</button>
    </div>

@else
    @php
        $r = $ringkas;
        $b = $r['belanja'];
        $p = $r['persediaan'];
        $d = $detail;
        $awal = $d['awalPersediaan'];
        $pindah = $d['pindah'];
        $selisihTertahan = $p['tertahan'] - $awal['tertahan'];
        $jumlahKelompok = array_count_values(array_column($d['item'], 'kelompok'));
        $maxBelanja = max(1, max(array_map(fn ($t) => $t['belanja']['nilai'], $tren)));
        $maxStok = max(1, max(array_map(fn ($t) => $t['persediaan']['total'], $tren)));
    @endphp

    @if(session('pesan'))
        <div class="eb-note info">{{ session('pesan') }}</div>
    @endif

    <form method="GET" action="{{ route('admin.reports.purchase-efficiency') }}" class="eb-bar">
        <select name="bulan" onchange="this.form.submit()" aria-label="Bulan">
            @foreach($daftar as $m)
                <option value="{{ $m }}" @selected($m === $bulan)>{{ EB::labelBulan($m) }}{{ $loop->first ? ' (berjalan)' : '' }}</option>
            @endforeach
        </select>
        <button type="button" class="eb-btn prim" onclick="ebBukaWa()">📋 Copy Teks WA</button>
        <a class="eb-btn" href="{{ route('admin.reports.purchase-efficiency', ['bulan' => $bulan, 'segar' => 1]) }}"
           title="Hitung ulang angka hari ini (tersimpan {{ \App\Http\Controllers\Admin\PurchaseEfficiencyController::CACHE_MENIT }} menit)">↻ Muat ulang</a>
        <span class="muted">Kondisi stok hari ini dihitung {{ \Carbon\Carbon::parse($dihitungPada)->format('d/m H:i') }}</span>
    </form>

    @if($berjalan)
        <div class="eb-note info">{{ $label }} belum selesai: belanja dihitung sampai hari ini dan "akhir bulan" memakai kondisi stok hari ini.</div>
    @endif
    @if($perkiraan)
        <div class="eb-note">
            Angka {{ $label }} memakai <b>perkiraan</b>: kondisi stok akhir bulan dihitung ulang dari riwayat (stok dari loading & penjualan,
            harga beli dari riwayat harga, status obral/musim dari data sekarang). Selisih kecil dengan kondisi sebenarnya saat itu bisa terjadi.
        </div>
    @endif

    {{-- ─── Ringkasan bulan terpilih ─── --}}
    <div class="eb-stats">
        <div class="eb-stat">
            <small>Belanja {{ $label }}</small>
            <b>{{ $rs($b['nilai']) }}</b>
            <div class="eb-split">
                @foreach(['tepat', 'pantau', 'boros'] as $k)
                    <i class="c-{{ $k }}" style="width: {{ $b['nilai'] > 0 ? round($b[$k] / $b['nilai'] * 100, 2) : 0 }}%"></i>
                @endforeach
            </div>
            <span>{{ number_format($b['barang'], 0, ',', '.') }} barang dibeli</span>
        </div>
        <div class="eb-stat ok">
            <small>✅ Belanja tepat</small>
            <b>{{ $pct($b['tepat'], $b['nilai']) }}%</b>
            <span>{{ $rp($b['tepat']) }}</span>
        </div>
        <div class="eb-stat warn">
            <small>⚠️ Perlu dipantau</small>
            <b>{{ $pct($b['pantau'], $b['nilai']) }}%</b>
            <span>{{ $rp($b['pantau']) }}</span>
        </div>
        <div class="eb-stat bad">
            <small>❌ Belanja boros</small>
            <b>{{ $rs($b['boros']) }}</b>
            <span>{{ $pct($b['boros'], $b['nilai']) }}% dari belanja · {{ $jumlahKelompok['boros'] ?? 0 }} barang</span>
        </div>
        <div class="eb-stat">
            <small>Belanja yang sudah laku</small>
            <b>{{ $pct($b['laku'], $b['nilai']) }}%</b>
            <span>belum laku {{ $rs($b['sisa']) }}@if($b['macet'] > 0) · <span style="display:inline;color:var(--bad)">{{ $rs($b['macet']) }} macet</span>@endif</span>
        </div>
        <div class="eb-stat {{ $selisihTertahan > 0 ? 'bad' : 'ok' }}">
            <small>Modal tertahan (Slow + Dead) {{ $berjalan ? 'hari ini' : 'akhir bulan' }}</small>
            <b>{{ $rs($p['tertahan']) }}</b>
            <span>{{ EB::desimal($p['pct']) }}% dari stok ·
                @if($awal['total'] > 0)
                    {{ $selisihTertahan > 0 ? '⬆️ naik' : '⬇️ turun' }} {{ $rs(abs($selisihTertahan)) }}
                @endif
            </span>
        </div>
        <div class="eb-stat bad">
            <small>Dead stock baru bulan ini</small>
            <b>{{ $rs($pindah['mati']['nilai']) }}</b>
            <span>{{ $pindah['mati']['n'] }} barang · {{ $rs($pindah['deadBaruDibeli']['nilai']) }} dibeli {{ EB::BULAN_DEAD_BARU }} bln terakhir</span>
        </div>
    </div>

    {{-- ─── Tren ─── --}}
    <div class="eb-grid2">
        <div class="eb-card">
            <h2>Belanja per bulan</h2>
            <div class="muted">Warna = penilaian belanja. Klik batang untuk membuka bulannya.</div>
            <div class="eb-chart">
                @foreach($tren as $t)
                    @php $tb = $t['belanja']; $h = $tb['nilai'] / $maxBelanja * 170; @endphp
                    <a class="eb-col {{ $t['bulan'] === $bulan ? 'on' : '' }}" href="{{ route('admin.reports.purchase-efficiency', ['bulan' => $t['bulan']]) }}"
                       title="{{ $t['label'] }}: {{ $rp($tb['nilai']) }} — tepat {{ $rp($tb['tepat']) }}, dipantau {{ $rp($tb['pantau']) }}, boros {{ $rp($tb['boros']) }}">
                        <span class="top">{{ $rs($tb['nilai']) }}</span>
                        <span class="stk" style="height: {{ round($h, 1) }}px">
                            @foreach(['tepat', 'pantau', 'boros'] as $k)
                                <i class="c-{{ $k }}" style="height: {{ $tb['nilai'] > 0 ? round($tb[$k] / $tb['nilai'] * 100, 2) : 0 }}%"></i>
                            @endforeach
                        </span>
                    </a>
                @endforeach
            </div>
            <div class="eb-xl">
                @foreach($tren as $t)
                    <span class="{{ $t['bulan'] === $bulan ? 'on' : '' }}">{{ Str::before($t['label'], ' ') }}<i class="yr"> {{ Str::after($t['label'], ' ') }}</i>{{ $t['berjalan'] ? '*' : '' }}</span>
                @endforeach
            </div>
            <div class="eb-legend">
                <span><i class="c-tepat"></i>Tepat</span><span><i class="c-pantau"></i>Perlu dipantau</span><span><i class="c-boros"></i>Boros</span>
                <span>* bulan berjalan</span>
            </div>
        </div>

        <div class="eb-card">
            <h2>Nilai stok di akhir bulan</h2>
            <div class="muted">Angka di atas batang = % modal tertahan di Slow + Dead. Makin kecil makin sehat.</div>
            <div class="eb-chart">
                @foreach($tren as $t)
                    @php $tp = $t['persediaan']; $h = $tp['total'] / $maxStok * 170; @endphp
                    <a class="eb-col {{ $t['bulan'] === $bulan ? 'on' : '' }}" href="{{ route('admin.reports.purchase-efficiency', ['bulan' => $t['bulan']]) }}"
                       title="{{ $t['label'] }}: stok {{ $rp($tp['total']) }}, Slow + Dead {{ $rp($tp['tertahan']) }} ({{ EB::desimal($tp['pct']) }}%)">
                        <span class="top" style="color: {{ $tp['pct'] >= 40 ? 'var(--bad)' : 'var(--ink2)' }}">{{ EB::desimal($tp['pct']) }}%</span>
                        <span class="stk" style="height: {{ round($h, 1) }}px">
                            @foreach(EB::STATUS_GRAFIK as $st)
                                @if(($tp['nilai'][$st] ?? 0) > 0)
                                    <i class="c-{{ $st }}" style="height: {{ round($tp['nilai'][$st] / $tp['total'] * 100, 2) }}%"></i>
                                @endif
                            @endforeach
                        </span>
                    </a>
                @endforeach
            </div>
            <div class="eb-xl">
                @foreach($tren as $t)
                    <span class="{{ $t['bulan'] === $bulan ? 'on' : '' }}">{{ Str::before($t['label'], ' ') }}<i class="yr"> {{ Str::after($t['label'], ' ') }}</i>{{ $t['perkiraan'] ? '~' : '' }}{{ $t['berjalan'] ? '*' : '' }}</span>
                @endforeach
            </div>
            <div class="eb-legend">
                @foreach(EB::STATUS_GRAFIK as $st)
                    <span><i class="c-{{ $st }}"></i>{{ EB::STATUS[$st] }}</span>
                @endforeach
                <span>~ perkiraan</span>
            </div>
        </div>
    </div>

    <div class="eb-card eb-scroll">
        <h2>Tren per bulan</h2>
        <table class="eb-table">
            <thead>
                <tr>
                    <th>Bulan</th><th class="n">Belanja</th><th class="n">Tepat</th><th class="n">Boros</th><th class="n">Sudah laku</th>
                    <th class="n">Nilai stok akhir</th><th class="n">Slow + Dead</th><th class="n">Dead Stock</th>
                </tr>
            </thead>
            <tbody>
                @foreach(array_reverse($tren) as $t)
                    @php $tb = $t['belanja']; $tp = $t['persediaan']; @endphp
                    <tr class="{{ $t['bulan'] === $bulan ? 'on' : '' }}">
                        <td>
                            <a href="{{ route('admin.reports.purchase-efficiency', ['bulan' => $t['bulan']]) }}">{{ EB::labelBulan($t['bulan']) }}</a>
                            @if($t['berjalan']) <span class="eb-pill blue">berjalan</span> @endif
                            @if($t['perkiraan']) <span class="eb-pill gray">perkiraan</span> @endif
                        </td>
                        <td class="n">{{ $rp($tb['nilai']) }}</td>
                        <td class="n">{{ $pct($tb['tepat'], $tb['nilai']) }}%</td>
                        <td class="n" style="color:var(--bad)">{{ $rs($tb['boros']) }} <span class="eb-meta">({{ $pct($tb['boros'], $tb['nilai']) }}%)</span></td>
                        <td class="n">{{ $pct($tb['laku'], $tb['nilai']) }}%</td>
                        <td class="n">{{ $rp($tp['total']) }}</td>
                        <td class="n">{{ $rs($tp['tertahan']) }} <span class="eb-meta">({{ EB::desimal($tp['pct']) }}%)</span></td>
                        <td class="n">{{ $rs($tp['nilai']['dead'] ?? 0) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="muted" style="margin-top:6px">
            "Sudah laku" bulan yang lebih lama wajar lebih tinggi karena waktunya lebih panjang. Bandingkan bulan yang umurnya mirip.
        </div>
    </div>

    {{-- ─── Perpindahan status ─── --}}
    <div class="eb-card">
        <h2>Pergerakan status {{ $label }}</h2>
        <div class="muted">Dibanding catatan akhir bulan sebelumnya. Nilai = nilai stok {{ $berjalan ? 'hari ini' : 'akhir bulan' }}.</div>
        <div class="eb-flows">
            <div class="eb-flow bad"><b>{{ $pindah['turun']['n'] }} barang · {{ $rs($pindah['turun']['nilai']) }}</b><span>Turun dari Fast Moving (jadi Slow / Dead / Perlu Dicek)</span></div>
            <div class="eb-flow bad"><b>{{ $pindah['mati']['n'] }} barang · {{ $rs($pindah['mati']['nilai']) }}</b><span>Jadi Dead Stock baru</span></div>
            <div class="eb-flow ok"><b>{{ $pindah['pulih']['n'] }} barang · {{ $rs($pindah['pulih']['nilai']) }}</b><span>Kembali laris (Slow / Dead / Kosong → Fast)</span></div>
            <div class="eb-flow ok"><b>{{ $pindah['keluar']['n'] }} barang · {{ $rs($pindah['keluar']['nilai']) }}</b><span>Keluar dari Dead Stock (laku, diobral, atau di-discontinue)</span></div>
        </div>

        @if($pindah['deadBaru'])
            <h2 style="font-size:16px">Dead stock baru</h2>
            <div class="muted" style="margin-bottom:6px">Yang dibeli dalam {{ EB::BULAN_DEAD_BARU }} bulan terakhir ditaruh paling atas: ini tanda salah belanja.</div>
            <div class="eb-scroll mid">
                <table class="eb-table">
                    <thead><tr><th>Barang</th><th>Sebelumnya</th><th class="n">Nilai stok</th><th class="n">Dibeli {{ EB::BULAN_DEAD_BARU }} bln terakhir</th></tr></thead>
                    <tbody>
                        @foreach($pindah['deadBaru'] as $x)
                            @php $n = $nama[$x['good_id']] ?? null; @endphp
                            <tr>
                                <td><div class="eb-name">{{ $n['nama'] ?? '#' . $x['good_id'] }}</div><div class="eb-meta">{{ $n['kode'] ?? '' }} · {{ $n['kategori'] ?? '-' }}</div></td>
                                <td><span class="eb-pill {{ $warnaStatus[$x['dari']] ?? 'gray' }}">{{ EB::STATUS[$x['dari']] ?? $x['dari'] }}</span></td>
                                <td class="n">{{ $rp($x['nilai']) }}</td>
                                <td class="n">{!! $x['dibeli'] > 0 ? '<b style="color:var(--bad)">' . e($rp($x['dibeli'])) . '</b>' : '-' !!}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- ─── Per distributor & kategori ─── --}}
    <div class="eb-grid2">
        @foreach(['distributor' => 'Belanja per distributor', 'kategori' => 'Belanja per kategori'] as $kunci => $judul)
            <div class="eb-card">
                <h2>{{ $judul }}</h2>
                <div class="eb-scroll mid">
                    @if(!$d[$kunci])
                        <div class="eb-empty">Belum ada belanja.</div>
                    @else
                        <table class="eb-table">
                            <thead><tr><th>{{ $kunci === 'distributor' ? 'Distributor' : 'Kategori' }}</th><th class="n">Belanja</th><th class="n">Tepat</th><th class="n">Boros</th></tr></thead>
                            <tbody>
                                @foreach($d[$kunci] as $x)
                                    <tr>
                                        <td>
                                            <div class="eb-name">{{ $kunci === 'distributor' ? ($namaDist[$x['id']] ?? 'Tanpa distributor') : ($namaKat[$x['id']] ?? 'Tanpa kategori') }}</div>
                                            <div class="eb-split" style="max-width:220px">
                                                @foreach(['tepat', 'pantau', 'boros'] as $k)
                                                    <i class="c-{{ $k }}" style="width: {{ $x['nilai'] > 0 ? round($x[$k] / $x['nilai'] * 100, 2) : 0 }}%"></i>
                                                @endforeach
                                            </div>
                                        </td>
                                        <td class="n">{{ $rp($x['nilai']) }}</td>
                                        <td class="n">{{ $pct($x['tepat'], $x['nilai']) }}%</td>
                                        <td class="n" style="{{ $x['boros'] > 0 ? 'color:var(--bad)' : '' }}">
                                            {{ $rs($x['boros']) }}
                                            @if($x['barang_boros'])<div class="eb-meta">{{ $x['barang_boros'] }} barang · {{ $pct($x['boros'], $x['nilai']) }}%</div>@endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    {{-- ─── Rincian belanja ─── --}}
    <div class="eb-card">
        <h2>Rincian belanja {{ $label }}</h2>
        <div class="eb-tabs" id="ebTabs">
            <button type="button" class="eb-tab on" data-k="boros">❌ Boros ({{ $jumlahKelompok['boros'] ?? 0 }})</button>
            <button type="button" class="eb-tab" data-k="pantau">⚠️ Perlu dipantau ({{ $jumlahKelompok['pantau'] ?? 0 }})</button>
            <button type="button" class="eb-tab" data-k="tepat">✅ Tepat ({{ $jumlahKelompok['tepat'] ?? 0 }})</button>
            <button type="button" class="eb-tab" data-k="">Semua ({{ count($d['item']) }})</button>
            <input type="search" id="ebCari" placeholder="Cari barang, kategori, distributor…">
        </div>
        <div class="eb-scroll tall">
            @if(!$d['item'])
                <div class="eb-empty">Tidak ada belanja di bulan ini.</div>
            @else
                <table class="eb-table" id="ebItem">
                    <thead>
                        <tr><th>Barang</th><th>Distributor</th><th>Saat dibeli (awal bulan)</th><th class="n">Dibeli</th><th>Penilaian</th><th class="n">Sudah laku</th><th>Sekarang</th></tr>
                    </thead>
                    <tbody>
                        @foreach($d['item'] as $i)
                            @php
                                $n = $nama[$i['good_id']] ?? null;
                                $dist = implode(', ', array_map(fn ($id) => $namaDist[$id] ?? '-', $i['distributor'])) ?: '-';
                            @endphp
                            <tr data-k="{{ $i['kelompok'] }}" data-cari="{{ mb_strtolower(($n['nama'] ?? '') . ' ' . ($n['kode'] ?? '') . ' ' . ($n['kategori'] ?? '') . ' ' . $dist) }}">
                                <td><div class="eb-name">{{ $n['nama'] ?? '#' . $i['good_id'] }}</div><div class="eb-meta">{{ $n['kode'] ?? '' }} · {{ $n['kategori'] ?? '-' }}</div></td>
                                <td class="eb-meta">{{ $dist }}</td>
                                <td>
                                    <span class="eb-pill {{ $warnaStatus[$i['status_awal']] ?? 'gray' }}">{{ EB::STATUS[$i['status_awal']] ?? $i['status_awal'] }}</span>
                                    @if($i['status_awal'] !== 'belum_ada')
                                        <div class="eb-meta">stok {{ number_format($i['stok_awal'], 0, ',', '.') }} {{ $n['satuan'] ?? '' }}, {{ $hariTeks($i['hari_awal']) }}</div>
                                    @endif
                                </td>
                                <td class="n">{{ $rp($i['nilai']) }}<div class="eb-meta">{{ number_format($i['qty'], 0, ',', '.') }} {{ $n['satuan'] ?? '' }}</div></td>
                                <td class="nilai"><span class="eb-pill {{ $warnaKelompok[$i['kelompok']] }}">{{ EB::KELOMPOK[$i['kelompok']] }}</span><div class="eb-meta">{{ $i['alasan'] }}</div></td>
                                <td class="n">{{ $i['laku_pct'] }}%</td>
                                <td><span class="eb-pill {{ $warnaStatus[$i['status_kini']] ?? 'gray' }}">{{ EB::STATUS[$i['status_kini']] ?? $i['status_kini'] }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="eb-empty" id="ebItemKosong" style="display:none">Tidak ada barang di kelompok ini.</div>
            @endif
        </div>
    </div>

    {{-- ─── Penjelasan ─── --}}
    <div class="eb-card">
        <details>
            <summary>Cara menilai belanja</summary>
            <ul>
                <li><b>Tepat</b>: barang Fast Moving yang stoknya di awal bulan cukup kurang dari {{ EB::STOK_CUKUP_HARI }} hari, barang berriwayat bagus yang stoknya kosong, dan persiapan musim.</li>
                <li><b>Perlu dipantau</b>: Slow Moving, barang baru, barang yang 90 hari tidak laku lalu dibeli lagi, dan Fast Moving yang stoknya sebenarnya masih cukup {{ EB::STOK_CUKUP_HARI }} hari atau lebih.</li>
                <li><b>Boros</b>: membeli barang yang sedang Dead Stock, sedang diobral, musiman di luar musimnya, atau Slow Moving yang stoknya masih cukup {{ EB::STOK_CUKUP_HARI }} hari atau lebih (dan lebih dari 1 unit).</li>
                <li><b>Status</b> memakai aturan menu Perputaran Barang dengan periode 90 hari yang berakhir di akhir bulan sebelumnya.</li>
                <li><b>Sudah laku</b>: stok lama dianggap terjual lebih dulu; penjualan sejak awal bulan sampai hari ini yang melebihi stok awal dihitung menghabiskan belanja bulan itu. <b>Macet</b> = sisa belanja yang belum laku dan barangnya sekarang Slow / Dead / Perlu Dicek / Obral.</li>
                <li><b>Belanja</b> = loading yang dibayar dari kas, bank, atau utang (termasuk dari toko lain). Loading buatan sistem (stock opname, retur, batal transaksi) tidak dihitung.</li>
                <li>Catatan akhir bulan dibuat otomatis saat menu ini dibuka di bulan berikutnya. Catatan yang dibuat lebih dari {{ CatatanStokBulanan::PERKIRAAN_SESUDAH_HARI }} hari sesudah akhir bulan ditandai <b>perkiraan</b>.</li>
            </ul>
            @if(isSuperadmin())
                <form method="POST" action="{{ route('admin.reports.purchase-efficiency.hitung-ulang') }}" style="margin-top:10px"
                      onsubmit="return confirm('Hapus semua catatan perkiraan dan hitung ulang dari riwayat? Pakai ini sesudah memperbaiki data loading/penjualan bulan lalu.')">
                    @csrf
                    <button type="submit" class="eb-btn sm">Hitung ulang catatan perkiraan</button>
                </form>
            @endif
        </details>
    </div>

    <div class="eb-modal" id="ebWa" onclick="if (event.target === this) ebTutupWa()">
        <div>
            <h2>📋 Teks WA untuk owner</h2>
            <div class="muted" style="margin-bottom:8px">Bisa diedit dulu sebelum disalin.</div>
            <textarea id="ebWaTeks">{{ $teksWa }}</textarea>
            <div style="display:flex; gap:8px; justify-content:flex-end; margin-top:10px">
                <button type="button" class="eb-btn" onclick="ebTutupWa()">Tutup</button>
                <button type="button" class="eb-btn prim" id="ebWaBtn" onclick="ebSalin()">📋 Copy Teks</button>
            </div>
        </div>
    </div>
@endif
</div>
</div>
@endsection

@section('js-addon')
<script>
(function () {
@if(!empty($siapkan))
    var antre = @json(array_column($siapkan, 'period'));
    var url = @json(route('admin.reports.purchase-efficiency.catat'));
    var token = @json(csrf_token());
    var i = 0;

    function li(p) { return document.querySelector('#ebProg li[data-p="' + p + '"]'); }

    window.ebSiapkan = function () {
        document.getElementById('ebProgErr').style.display = 'none';
        document.getElementById('ebProgRetry').style.display = 'none';
        jalan();
    };

    function jalan() {
        if (i >= antre.length) {
            document.getElementById('ebProg').insertAdjacentHTML('afterend', '<p><b>Selesai. Memuat laporan…</b></p>');
            window.location.reload();
            return;
        }
        var el = li(antre[i]);
        el.className = 'run';
        el.querySelector('span').textContent = '— menghitung…';
        fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ period: antre[i] })
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (j) {
                if (!res.ok || !j.ok) throw new Error(j.pesan || ('Gagal (' + res.status + ').'));
                return j;
            });
        }).then(function (j) {
            el.className = 'done';
            el.querySelector('span').textContent = '✓ ' + j.goods_count + ' barang (' + j.detik + ' detik)';
            i++;
            jalan();
        }).catch(function (e) {
            el.className = 'err';
            el.querySelector('span').textContent = '— gagal';
            var err = document.getElementById('ebProgErr');
            err.textContent = e.message + ' Coba lagi; kalau tetap gagal, server mungkin terlalu lama menghitung.';
            err.style.display = 'block';
            document.getElementById('ebProgRetry').style.display = 'inline-flex';
        });
    }

    jalan();
@elseif(empty($gagalTabel))
    var tabs = document.querySelectorAll('#ebTabs .eb-tab');
    var cari = document.getElementById('ebCari');
    var rows = document.querySelectorAll('#ebItem tbody tr');
    var kosong = document.getElementById('ebItemKosong');
    var aktif = 'boros';

    function saring() {
        var q = (cari.value || '').toLowerCase().trim();
        var n = 0;
        rows.forEach(function (tr) {
            var ok = (!aktif || tr.getAttribute('data-k') === aktif) && (!q || tr.getAttribute('data-cari').indexOf(q) !== -1);
            tr.style.display = ok ? '' : 'none';
            if (ok) n++;
        });
        if (kosong) kosong.style.display = n ? 'none' : 'block';
    }

    tabs.forEach(function (b) {
        b.addEventListener('click', function () {
            tabs.forEach(function (x) { x.classList.remove('on'); });
            b.classList.add('on');
            aktif = b.getAttribute('data-k');
            saring();
        });
    });
    if (cari) cari.addEventListener('input', saring);
    saring();

    window.ebBukaWa = function () { document.getElementById('ebWa').classList.add('open'); };
    window.ebTutupWa = function () { document.getElementById('ebWa').classList.remove('open'); };
    window.ebSalin = function () {
        var ta = document.getElementById('ebWaTeks');
        var btn = document.getElementById('ebWaBtn');
        function done() { var old = btn.textContent; btn.textContent = '✅ Tersalin'; setTimeout(function () { btn.textContent = old; }, 1800); }
        function fallback() {
            ta.select();
            try { document.execCommand('copy'); done(); } catch (e) { alert('Gagal menyalin. Salin manual dari kotak teks.'); }
        }
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(ta.value).then(done).catch(fallback);
        } else {
            fallback();
        }
    };
@endif
})();
</script>
@endsection
