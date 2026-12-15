<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Good;
use App\Models\GoodUnit;
use App\Models\SalesReportRepository;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Laporan Perbandingan Toko: angka semua toko berdampingan dalam satu
 * halaman, tanpa berpindah toko di header.
 *
 * Satu sumber dengan laporan yang sudah ada, supaya angkanya sama:
 *  - Penjualan (nota): SalesReportRepository (Laporan Penjualan), dihitung
 *    untuk tiap toko lewat TokoAktif::pakai.
 *  - Laba rugi dan posisi (kas, piutang, persediaan, utang dagang): jurnal
 *    toko itu, aturan yang sama dengan Ringkasan Pemilik (tanpa jurnal tutup buku).
 *  - Belanja: loading toko itu menurut tanggal loading.
 *  - Stok: good_stocks toko itu dengan harga beli toko itu.
 */
class PerbandinganToko
{
    /** Awalan kode akun untuk posisi akhir periode (sama dengan Ringkasan Pemilik). */
    private const POSISI = ['kas' => '111', 'piutang' => '113', 'persediaan' => '1141', 'utang_dagang' => '2101'];

    public function __construct(private SalesReportRepository $sales)
    {
    }

    /**
     * @return array{toko: \Illuminate\Support\Collection, dari: Carbon, sampai: Carbon, per: array, total: array, harian: array, harianPer: string, terlaris: array}
     */
    public function hitung(Carbon $dari, Carbon $sampai): array
    {
        $toko = SemuaToko::toko();
        $ids = $toko->pluck('id')->map(fn ($id) => (int) $id)->all();

        $jurnal = $this->jurnal($ids, $dari, $sampai);
        $posisi = $this->posisi($ids, $sampai);
        $belanja = $this->belanja($ids, $dari, $sampai);

        $per = [];
        $harianToko = [];
        foreach ($ids as $id) {
            [$jual, $harian, $stok] = TokoAktif::pakai($id, fn () => [
                $this->sales->getSalesSummary($dari->toDateString(), $sampai->toDateString()),
                $this->sales->getDailySalesTrend($dari->toDateString(), $sampai->toDateString()),
                $this->stok($id),
            ]);

            $per[$id] = [
                'omzet_bersih'    => (float) $jual['omzetBersih'],
                'nota'            => (int) $jual['totalTransaksi'],
                'laba_kotor'      => (float) $jual['totalLaba'],
                'diskon_retur'    => (float) $jual['totalDiskon'] + (float) $jual['totalRetur'],
            ] + $jurnal[$id] + $posisi[$id] + $belanja[$id] + $stok;
            $harianToko[$id] = $harian;
        }

        $total = [];
        foreach (array_keys(reset($per) ?: []) as $kunci) {
            $total[$kunci] = array_sum(array_column($per, $kunci));
        }
        foreach ($per as $id => $baris) {
            $per[$id] = $this->turunan($baris, $total);
        }
        $total = $this->turunan($total, $total);

        [$harian, $harianPer] = $this->harian($harianToko, $dari, $sampai);

        return [
            'toko' => $toko, 'dari' => $dari, 'sampai' => $sampai,
            'per' => $per, 'total' => $total,
            'harian' => $harian, 'harianPer' => $harianPer,
            'terlaris' => $this->terlaris($ids, $dari, $sampai, 20),
        ];
    }

    /** Angka turunan: rata-rata nota, margin, porsi penjualan. */
    private function turunan(array $b, array $total): array
    {
        $b['rata_nota'] = $b['nota'] > 0 ? $b['omzet_bersih'] / $b['nota'] : 0.0;
        $b['margin'] = $b['omzet_bersih'] > 0 ? round($b['laba_kotor'] / $b['omzet_bersih'] * 100, 1) : 0.0;
        $b['porsi'] = $total['omzet_bersih'] > 0 ? round($b['omzet_bersih'] / $total['omzet_bersih'] * 100, 1) : 0.0;

        return $b;
    }

    /**
     * Laba rugi periode dari jurnal tiap toko (aturan Ringkasan Pemilik):
     * 4xxx penjualan, 5101 HPP, 5xxx lain beban, 6xxx pendapatan lain.
     *
     * @param  list<int>  $ids
     * @return array<int, array{j_penjualan: float, j_hpp: float, j_beban: float, j_pendapatan_lain: float, j_laba_bersih: float}>
     */
    private function jurnal(array $ids, Carbon $dari, Carbon $sampai): array
    {
        $hasil = [];
        foreach ($ids as $id) {
            $hasil[$id] = ['j_penjualan' => 0.0, 'j_hpp' => 0.0, 'j_beban' => 0.0, 'j_pendapatan_lain' => 0.0];
        }

        $in = implode(',', $ids);
        $rows = DB::select("
            select x.store_id, a.code, sum(x.amount) amount from (
                select store_id, debit_account_id account_id, debit amount from journals
                 where deleted_at is null and store_id in ($in) and coalesce(type, '') <> 'closing' and journal_date between ? and ?
                union all
                select store_id, credit_account_id, -credit from journals
                 where deleted_at is null and store_id in ($in) and coalesce(type, '') <> 'closing' and journal_date between ? and ?
            ) x join accounts a on a.id = x.account_id
            group by x.store_id, a.code", [$dari->toDateString(), $sampai->toDateString(), $dari->toDateString(), $sampai->toDateString()]);

        foreach ($rows as $r) {
            $code = (string) $r->code;
            $amount = (float) $r->amount; // debit - kredit
            $h = &$hasil[(int) $r->store_id];
            if (str_starts_with($code, '4')) {
                $h['j_penjualan'] -= $amount;
            } elseif ($code === '5101') {
                $h['j_hpp'] += $amount;
            } elseif (str_starts_with($code, '5')) {
                $h['j_beban'] += $amount;
            } elseif (str_starts_with($code, '6')) {
                $h['j_pendapatan_lain'] -= $amount;
            }
            unset($h);
        }

        foreach ($hasil as $id => $h) {
            $hasil[$id]['j_laba_bersih'] = $h['j_penjualan'] - $h['j_hpp'] - $h['j_beban'] + $h['j_pendapatan_lain'];
        }

        return $hasil;
    }

    /**
     * Saldo kas, piutang, persediaan, dan utang dagang tiap toko per akhir
     * hari $sampai: saldo awal toko itu + semua jurnalnya sampai tanggal itu.
     *
     * @param  list<int>  $ids
     * @return array<int, array{kas: float, piutang: float, persediaan: float, utang_dagang: float}>
     */
    private function posisi(array $ids, Carbon $sampai): array
    {
        $akun = DB::table('accounts')->get(['id', 'code', 'type', 'balance']);
        $grupAkun = [];
        foreach ($akun as $a) {
            foreach (self::POSISI as $kunci => $awalan) {
                if (str_starts_with((string) $a->code, $awalan)) {
                    $grupAkun[(int) $a->id] = [$kunci, $a];
                }
            }
        }

        $hasil = [];
        foreach ($ids as $id) {
            $saldo = array_fill_keys(array_keys(self::POSISI), 0.0);
            foreach ($grupAkun as [$kunci, $a]) {
                $awal = Account::saldoAwal($a, $id);
                $saldo[$kunci] += str_starts_with(strtolower((string) $a->type), 'debet') ? $awal : -$awal;
            }
            $hasil[$id] = $saldo;
        }

        if ($grupAkun) {
            $in = implode(',', $ids);
            $akunIn = implode(',', array_keys($grupAkun));
            $rows = DB::select("
                select store_id, account_id, sum(amount) amount from (
                    select store_id, debit_account_id account_id, debit amount from journals
                     where deleted_at is null and store_id in ($in) and coalesce(type, '') <> 'closing' and journal_date <= ? and debit_account_id in ($akunIn)
                    union all
                    select store_id, credit_account_id, -credit from journals
                     where deleted_at is null and store_id in ($in) and coalesce(type, '') <> 'closing' and journal_date <= ? and credit_account_id in ($akunIn)
                ) x group by store_id, account_id", [$sampai->toDateString(), $sampai->toDateString()]);
            foreach ($rows as $r) {
                $hasil[(int) $r->store_id][$grupAkun[(int) $r->account_id][0]] += (float) $r->amount;
            }
        }

        foreach ($hasil as $id => $s) {
            $hasil[$id]['utang_dagang'] = -$s['utang_dagang']; // saldo kredit tampil positif
        }

        return $hasil;
    }

    /**
     * Loading periode per toko: belanja ke distributor (type normal) dan
     * loading lain (internal, terima transfer); stok awal pemindahan tidak dihitung.
     *
     * @param  list<int>  $ids
     * @return array<int, array{belanja: float, belanja_n: int, loading_lain: float, loading_lain_n: int}>
     */
    private function belanja(array $ids, Carbon $dari, Carbon $sampai): array
    {
        $hasil = [];
        foreach ($ids as $id) {
            $hasil[$id] = ['belanja' => 0.0, 'belanja_n' => 0, 'loading_lain' => 0.0, 'loading_lain_n' => 0];
        }

        $rows = DB::table('good_loadings')
            ->whereNull('deleted_at')
            ->whereIn('store_id', $ids)
            ->whereBetween('loading_date', [$dari->toDateString(), $sampai->toDateString()])
            ->whereRaw("COALESCE(type, '') <> 'stok_awal'")
            ->selectRaw("store_id, COALESCE(type, '') = 'normal' AS normal, COUNT(*) n, COALESCE(SUM(total_item_price), 0) nilai")
            ->groupBy('store_id', 'normal')
            ->get();
        foreach ($rows as $r) {
            $k = $r->normal ? 'belanja' : 'loading_lain';
            $hasil[(int) $r->store_id][$k] += (float) $r->nilai;
            $hasil[(int) $r->store_id][$k . '_n'] += (int) $r->n;
        }

        return $hasil;
    }

    /**
     * Stok toko $id sekarang (barang aktif, bukan discontinue): nilai stok
     * (stok x harga beli satuan dasar toko itu), barang berstok, stok minus.
     *
     * @return array{nilai_stok: float, berstok: int, minus: int}
     */
    private function stok(int $id): array
    {
        $r = DB::table('goods')
            ->join('good_stocks as gs', function ($j) use ($id) {
                $j->on('gs.good_id', '=', 'goods.id')->where('gs.store_id', '=', $id);
            })
            ->leftJoin('good_units as gu', 'gu.id', '=', 'goods.base_unit_id')
            ->whereNull('goods.deleted_at')
            ->where('goods.is_discontinued', 0)
            ->selectRaw('COALESCE(SUM(CASE WHEN gs.last_stock > 0 THEN gs.last_stock * COALESCE(' . GoodUnit::sqlHarga('buy_price', 'gu', $id) . ', 0) ELSE 0 END), 0) nilai,
                SUM(gs.last_stock > 0) berstok, SUM(gs.last_stock < 0) minus')
            ->first();

        return ['nilai_stok' => (float) ($r->nilai ?? 0), 'berstok' => (int) ($r->berstok ?? 0), 'minus' => (int) ($r->minus ?? 0)];
    }

    /**
     * Penjualan bersih per hari (rentang <= 62 hari) atau per bulan, per toko.
     *
     * @return array{0: array<string, array{label: string, toko: array<int, float>, total: float}>, 1: string}
     */
    private function harian(array $harianToko, Carbon $dari, Carbon $sampai): array
    {
        $perBulan = $dari->diffInDays($sampai) > 62;
        $baris = [];

        $kunciKosong = fn () => array_fill_keys(array_keys($harianToko), 0.0);
        if ($perBulan) {
            for ($m = $dari->copy()->startOfMonth(); $m->lte($sampai); $m->addMonth()) {
                $baris[$m->format('Y-m')] = ['label' => $m->locale('id')->isoFormat('MMM YYYY'), 'toko' => $kunciKosong(), 'total' => 0.0];
            }
        } else {
            for ($d = $dari->copy(); $d->lte($sampai); $d->addDay()) {
                $baris[$d->toDateString()] = ['label' => $d->locale('id')->isoFormat('ddd, D MMM'), 'toko' => $kunciKosong(), 'total' => 0.0];
            }
        }

        foreach ($harianToko as $id => $hari) {
            foreach ($hari as $h) {
                $k = $perBulan ? substr((string) $h->tanggal, 0, 7) : substr((string) $h->tanggal, 0, 10);
                if (isset($baris[$k])) {
                    $baris[$k]['toko'][$id] += (float) $h->omzet_bersih;
                    $baris[$k]['total'] += (float) $h->omzet_bersih;
                }
            }
        }

        return [$baris, $perBulan ? 'bulan' : 'hari'];
    }

    /**
     * Barang terlaris gabungan semua toko (menurut penjualan bersih baris),
     * dengan jumlah terjual (satuan dasar) dan omzet tiap toko serta stok
     * sekarang di tiap toko. Definisi penjualan = Laporan Penjualan.
     *
     * @param  list<int>  $ids
     * @return list<object>
     */
    private function terlaris(array $ids, Carbon $dari, Carbon $sampai, int $limit): array
    {
        $awal = $dari->copy()->startOfDay();
        $akhir = $sampai->copy()->endOfDay();
        $r = DB::table('transactions')->whereBetween('created_at', [$awal, $akhir])->selectRaw('MIN(id) a, MAX(id) b')->first();
        if (! $r || ! $r->a) {
            return [];
        }

        $rows = DB::table('transaction_details as td')
            ->join('transactions as t', 't.id', '=', 'td.transaction_id')
            ->join('good_units as gu', 'gu.id', '=', 'td.good_unit_id')
            ->whereIn('t.type', ['normal', 'retur'])
            ->whereNull('t.deleted_at')
            ->whereNull('td.deleted_at')
            ->whereRaw("COALESCE(td.type, '') <> 'retur'")
            ->whereIn('td.store_id', $ids)
            ->whereBetween('td.transaction_id', [(int) $r->a, (int) $r->b])
            ->whereBetween('t.created_at', [$awal, $akhir])
            ->selectRaw('td.store_id, gu.good_id, SUM(td.real_quantity) qty, SUM(td.sum_price) omzet')
            ->groupBy('td.store_id', 'gu.good_id')
            ->get();

        $perBarang = [];
        foreach ($rows as $row) {
            $g = (int) $row->good_id;
            $perBarang[$g] ??= ['qty' => [], 'omzet' => [], 'total' => 0.0];
            $perBarang[$g]['qty'][(int) $row->store_id] = (float) $row->qty;
            $perBarang[$g]['omzet'][(int) $row->store_id] = (float) $row->omzet;
            $perBarang[$g]['total'] += (float) $row->omzet;
        }
        uasort($perBarang, fn ($x, $y) => $y['total'] <=> $x['total']);
        $perBarang = array_slice($perBarang, 0, $limit, true);
        if (! $perBarang) {
            return [];
        }

        $goodIds = array_keys($perBarang);
        $barang = Good::withTrashed()->leftJoin('types', 'types.id', '=', 'goods.type_id')
            ->leftJoin('good_units as bu', 'bu.id', '=', 'goods.base_unit_id')
            ->leftJoin('units as bun', 'bun.id', '=', 'bu.unit_id')
            ->whereIn('goods.id', $goodIds)
            ->get(['goods.id', 'goods.name', 'types.name as tipe', 'bun.code as satuan_stok', 'bun.base as satuan_dasar'])->keyBy('id');
        $stok = SemuaToko::stok($goodIds);

        $hasil = [];
        foreach ($perBarang as $g => $d) {
            $b = $barang->get($g);
            $hasil[] = (object) [
                'id' => $g,
                'nama' => $b ? Good::formatName($b->tipe, $b->name) : '(dihapus)',
                'satuan' => $b->satuan_dasar ?? '',      // terjual = real_quantity (jumlah x isi satuan): pcs, kg, ...
                'satuan_stok' => $b->satuan_stok ?? '',  // stok: satuan dasar barang (goods.base_unit_id)
                'qty' => $d['qty'], 'omzet' => $d['omzet'], 'total' => $d['total'],
                'stok' => array_map(fn ($s) => (float) $s->last_stock, $stok[$g] ?? []),
            ];
        }

        return $hasil;
    }
}
