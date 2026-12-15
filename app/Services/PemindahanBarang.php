<?php

namespace App\Services;

use App\Models\Account;
use App\Models\ActionLog;
use App\Models\Distributor;
use App\Models\GoodLoading;
use App\Models\GoodLoadingDetail;
use App\Models\GoodUnit;
use App\Models\Journal;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Multi-toko tahap 6: pemindahan stok toko lama (Jadigrosir) ke toko tujuan
 * (toko 2) dari hasil Pencocokan Barang.
 *
 * JALANKAN menulis SATU loading "Stok awal dari Jadigrosir" di toko tujuan:
 *  - baris pencocokan berstatus otomatis/setuju, stok = COALESCE(stok_manual, stok),
 *    ke barang NTN good_id / satuan good_unit_id (satuan dasar NTN);
 *  - harga beli = harga beli toko tujuan (salinan / mengikuti NTN, keputusan
 *    user 15 Des). Harga toko tujuan tidak diubah; harga lama Jadigrosir hanya
 *    dicatat di log sebagai pembanding (nilai_lama);
 *  - jurnal 'good_loading': D 1141 Persediaan / K 3001 Modal Pemilik (keputusan
 *    user 15 Des), milik toko tujuan;
 *  - distributor loading "Stok awal <toko>", type loading 'stok_awal', bayar 3001.
 * Setiap barang dicatat di pemindahan_barang (yang dilewati juga, dengan alasan).
 *
 * PENGAMAN: satu pemindahan per toko. Untuk mengulang, HAPUS dulu: loading,
 * detail, jurnal, dan log-nya dihapus sekaligus. Loading pemindahan tidak bisa
 * diubah/dihapus dari menu Loading (tolakLoading()).
 *
 * PERIKSA: laporan hijau/merah (lihat periksa()).
 */
class PemindahanBarang
{
    public const JENIS_LOADING = 'stok_awal';

    public const AKUN_LAWAN = '3001';

    public const PESAN_TERKUNCI = 'Loading ini dibuat oleh Pemindahan Toko #:id. Hapus lewat Pengaturan > Pemindahan Toko.';

    private static ?bool $tabel = null;

    public static function tabelAda(): bool
    {
        return self::$tabel ??= Schema::hasTable('pemindahan_toko') && Schema::hasTable('pemindahan_barang');
    }

    public static function lupakanTabel(): void
    {
        self::$tabel = null;
    }

    /** Pemindahan yang berlaku untuk toko $storeId, null kalau belum ada. */
    public static function aktif(int $storeId): ?object
    {
        if (! self::tabelAda()) {
            return null;
        }

        return DB::table('pemindahan_toko')->where('store_id', $storeId)->orderByDesc('id')->first();
    }

    // ------------------------------------------------------------------
    // Jalankan
    // ------------------------------------------------------------------

    /**
     * @return object baris pemindahan_toko
     */
    public static function jalankan(int $storeId, string $role, $roleId): object
    {
        if ($storeId === TokoAktif::BAWAAN) {
            throw ValidationException::withMessages(['store_id' => 'Toko 1 (NTN) adalah sumber daftar barang, bukan tujuan pemindahan.']);
        }
        if (! self::tabelAda() || ! PencocokanBarang::tabelAda()) {
            throw ValidationException::withMessages(['tabel' => 'Tabel pemindahan/pencocokan belum ada. Jalankan migrasinya dulu.']);
        }

        $mulai = microtime(true);

        return StockService::denganSebab(
            ['aksi' => 'pemindahan_toko', 'role' => $role, 'role_id' => $roleId],
            fn () => DB::transaction(function () use ($storeId, $role, $roleId, $mulai) {
                // Kunci baris toko: dua klik bersamaan tidak membuat dua loading.
                $toko = Store::whereKey($storeId)->lockForUpdate()->first();
                if ($toko === null || ! $toko->is_active) {
                    throw ValidationException::withMessages(['store_id' => 'Toko tidak ditemukan atau sudah nonaktif.']);
                }
                if ($ada = self::aktif($storeId)) {
                    throw ValidationException::withMessages(['pemindahan' => 'Pemindahan untuk ' . $toko->name . ' sudah dijalankan (#' . $ada->id
                        . ', loading ID ' . $ada->good_loading_id . '). Hapus dulu pemindahan itu kalau mau mengulang.']);
                }
                $ringkasan = PencocokanBarang::ringkasan($storeId);
                if ($ringkasan['total'] === 0) {
                    throw ValidationException::withMessages(['pencocokan' => 'Belum ada hasil pencocokan untuk ' . $toko->name . '. Jalankan Pencocokan Barang dulu.']);
                }

                // Dibaca dalam transaksi yang sama: penjualan NTN yang terjadi
                // bersamaan tidak terlihat, jadi selisih berarti ulah pemindahan.
                $ntnSebelum = self::cekNtn();

                $hasil = TokoAktif::pakai($storeId, fn () => self::tulis($toko, $ringkasan, $role, $roleId));

                $ntnSesudah = self::cekNtn();
                DB::table('pemindahan_toko')->where('id', $hasil->id)->update([
                    'cek_ntn' => json_encode(['sebelum' => $ntnSebelum, 'sesudah' => $ntnSesudah]),
                    'detik'   => round(microtime(true) - $mulai, 1),
                ]);

                return DB::table('pemindahan_toko')->find($hasil->id);
            })
        );
    }

    /** Isi loading, jurnal, dan log. Berjalan di toko tujuan (TokoAktif::pakai). */
    private static function tulis(Store $toko, array $ringkasan, string $role, $roleId): object
    {
        $now = now();
        $sumber = null;
        try {
            $sumber = PencocokanBarang::cekSumber() === null ? PencocokanBarang::infoSumber() : null;
        } catch (\Throwable $e) {
            $sumber = null;
        }

        $id = DB::table('pemindahan_toko')->insertGetId([
            'store_id'   => $toko->id,
            'ringkasan'  => json_encode($ringkasan),
            'sumber'     => $sumber ? json_encode($sumber) : null,
            'role'       => $role,
            'role_id'    => $roleId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $distributor = Distributor::where('name', 'Stok awal ' . $toko->name)->first()
            ?? Distributor::create(['name' => 'Stok awal ' . $toko->name]);

        $loading = GoodLoading::create([
            'role'             => $role,
            'role_id'          => $roleId,
            'type'             => self::JENIS_LOADING,
            'checker'          => $role . ' ' . $roleId,
            'loading_date'     => date('Y-m-d'),
            'distributor_id'   => $distributor->id,
            'total_item_price' => 0,
            'note'             => 'Stok awal dari Jadigrosir (Pemindahan Toko #' . $id . ($sumber ? ', database ' . $sumber['database'] : '') . ')',
            'payment'          => self::AKUN_LAWAN,
        ]);

        $baris = DB::table('pencocokan_barang')->where('store_id', $toko->id)
            ->whereIn('status', PencocokanBarang::TERBAWA)->orderBy('id')->get();

        $log = [];
        $total = $totalLama = 0.0;
        $ditulis = $dilewati = 0;
        foreach ($baris as $r) {
            $stok = $r->stok_manual !== null ? (float) $r->stok_manual : ($r->stok !== null ? (float) $r->stok : null);
            $nilaiLama = round((float) $r->sumber_stock * (float) $r->sumber_buy_price, 2);
            $goodUnit = $r->good_unit_id ? GoodUnit::with('unit', 'good')->find($r->good_unit_id) : null;

            $alasan = match (true) {
                $stok === null                                         => 'Stok belum diisi (satuan tidak bisa dikonversi).',
                $stok <= 0                                             => 'Stok hasil konversi 0.',
                $goodUnit === null || $goodUnit->good === null         => 'Barang/satuan NTN tujuan sudah dihapus atau tidak ada.',
                $goodUnit->unit === null                               => 'Satuan NTN tujuan tidak ada.',
                (int) $goodUnit->good_id !== (int) $r->good_id         => 'Satuan NTN tujuan bukan milik barang tujuan.',
                default                                                => null,
            };

            $harga = $nilai = 0.0;
            $detailId = null;
            if ($alasan === null) {
                $harga = round((float) $goodUnit->buy_price, 2);
                $nilai = round($stok * $harga, 2);
                $detail = GoodLoadingDetail::create([
                    'good_loading_id' => $loading->id,
                    'good_unit_id'    => $goodUnit->id,
                    'last_stock'      => TransferStok::stokDalamSatuan($goodUnit, (int) $toko->id),
                    'quantity'        => $stok,
                    'real_quantity'   => round($stok * (float) $goodUnit->unit->quantity, 2),
                    'price'           => $harga,
                    'selling_price'   => $goodUnit->selling_price ?? 0,
                    'expiry_date'     => null,
                ]);
                $detailId = $detail->id;
                $total += $nilai;
                $totalLama += $nilaiLama;
                $ditulis++;
            } else {
                $dilewati++;
            }

            $log[] = [
                'pemindahan_id'          => $id,
                'store_id'               => $toko->id,
                'pencocokan_id'          => $r->id,
                'sumber_good_id'         => $r->sumber_good_id,
                'sumber_code'            => $r->sumber_code,
                'sumber_name'            => $r->sumber_name,
                'sumber_unit'            => $r->sumber_unit,
                'sumber_stock'           => $r->sumber_stock,
                'sumber_buy_price'       => $r->sumber_buy_price,
                'good_id'                => $r->good_id,
                'good_unit_id'           => $r->good_unit_id,
                'konversi'               => $r->konversi,
                'stok'                   => $alasan === null ? $stok : 0,
                'harga_beli'             => $harga,
                'nilai'                  => $nilai,
                'nilai_lama'             => $nilaiLama,
                'ditulis'                => $alasan === null ? 1 : 0,
                'catatan'                => $alasan ?? ($r->stok_manual !== null ? 'Stok diisi admin.' : null),
                'good_loading_detail_id' => $detailId,
                'cara'                   => $r->cara,
                'status'                 => $r->status,
                'diputuskan_oleh'        => $r->diputuskan_oleh,
                'diputuskan_at'          => $r->diputuskan_at,
                'created_at'             => now(),
                'updated_at'             => now(),
            ];
        }
        foreach (array_chunk($log, 200) as $chunk) {
            DB::table('pemindahan_barang')->insert($chunk);
        }

        $total = round($total, 2);
        $loading->update(['total_item_price' => $total]);

        if ($total >= 0.01) {
            Journal::create([
                'type'              => 'good_loading',
                'type_id'           => $loading->id,
                'journal_date'      => date('Y-m-d'),
                'name'              => 'Stok awal dari Jadigrosir (Pemindahan Toko #' . $id . ', ID loading ' . $loading->id . ')',
                'debit_account_id'  => self::akun('1141'),
                'debit'             => $total,
                'credit_account_id' => self::akun(self::AKUN_LAWAN),
                'credit'            => $total,
            ]);
        }

        DB::table('pemindahan_toko')->where('id', $id)->update([
            'good_loading_id' => $loading->id,
            'jumlah_ditulis'  => $ditulis,
            'jumlah_dilewati' => $dilewati,
            'nilai'           => $total,
            'nilai_lama'      => round($totalLama, 2),
        ]);

        ActionLog::catat('pemindahan_toko', ['good_loading_id' => $loading->id],
            'Pemindahan Toko #' . $id . ' ke ' . $toko->name . ': ' . $ditulis . ' barang ditulis, ' . $dilewati . ' dilewati, nilai '
            . StockOpnameService::rupiah($total), $role, $roleId);

        return DB::table('pemindahan_toko')->find($id);
    }

    // ------------------------------------------------------------------
    // Hapus
    // ------------------------------------------------------------------

    /** Hapus pemindahan toko $storeId: loading, detail, jurnal, dan log-nya. */
    public static function hapus(int $storeId, string $role, $roleId): array
    {
        return StockService::denganSebab(
            ['aksi' => 'hapus_pemindahan_toko', 'role' => $role, 'role_id' => $roleId],
            fn () => DB::transaction(function () use ($storeId, $role, $roleId) {
                Store::whereKey($storeId)->lockForUpdate()->first();
                $p = self::aktif($storeId);
                if ($p === null) {
                    throw ValidationException::withMessages(['pemindahan' => 'Belum ada pemindahan untuk toko ini.']);
                }

                $detail = 0;
                TokoAktif::pakai($storeId, function () use ($p, &$detail) {
                    $loading = $p->good_loading_id ? GoodLoading::withTrashed()->find($p->good_loading_id) : null;
                    if ($loading === null) {
                        return;
                    }
                    Journal::whereIn('type', ['good_loading', 'good_loading_rounding'])->where('type_id', $loading->id)
                        ->get()->each->delete();
                    $rows = GoodLoadingDetail::where('good_loading_id', $loading->id)->get();
                    $detail = $rows->count();
                    $rows->each->delete();
                    if (! $loading->trashed()) {
                        $loading->delete();
                    }
                });

                $log = DB::table('pemindahan_barang')->where('pemindahan_id', $p->id)->delete();
                DB::table('pemindahan_toko')->where('id', $p->id)->delete();

                ActionLog::catat('hapus_pemindahan_toko', ['good_loading_id' => $p->good_loading_id],
                    'Pemindahan Toko #' . $p->id . ' dihapus: loading ID ' . $p->good_loading_id . ', ' . $detail . ' baris barang, nilai '
                    . StockOpnameService::rupiah((float) $p->nilai), $role, $roleId);

                return ['id' => (int) $p->id, 'loading' => (int) $p->good_loading_id, 'detail' => $detail, 'log' => $log];
            })
        );
    }

    // ------------------------------------------------------------------
    // Kunci loading
    // ------------------------------------------------------------------

    public static function dariLoading($goodLoadingId): ?int
    {
        if (! $goodLoadingId || ! self::tabelAda()) {
            return null;
        }

        return DB::table('pemindahan_toko')->where('good_loading_id', $goodLoadingId)->value('id');
    }

    public static function tolakLoading($goodLoadingId): void
    {
        if ($id = self::dariLoading($goodLoadingId)) {
            throw ValidationException::withMessages(['pemindahan' => str_replace(':id', $id, self::PESAN_TERKUNCI)]);
        }
    }

    // ------------------------------------------------------------------
    // Laporan pemeriksaan
    // ------------------------------------------------------------------

    /**
     * Laporan pemeriksaan toko $storeId. Setiap cek: judul, ok (true = hijau,
     * false = merah, null = kuning/info), rincian. 'selisih' = daftar barang
     * yang stoknya tidak sama.
     *
     * @return array{cek: list<array{judul:string, ok:?bool, rincian:string}>, selisih: list<array>, pemindahan: ?object}
     */
    public static function periksa(int $storeId): array
    {
        $cek = [];
        $selisih = [];
        $p = self::aktif($storeId);
        $rp = fn ($n) => StockOpnameService::rupiah((float) $n);
        $n = fn ($x) => number_format((int) $x, 0, ',', '.');

        // 1. Database lama = hasil pencocokan.
        $cocok = DB::table('pencocokan_barang')->where('store_id', $storeId)
            ->selectRaw('COUNT(*) AS jumlah, COALESCE(SUM(ROUND(sumber_stock * sumber_buy_price, 2)), 0) AS nilai')->first();
        $sumberError = PencocokanBarang::cekSumber();
        if ($sumberError !== null) {
            $cek[] = ['judul' => 'Database lama Jadigrosir = hasil pencocokan', 'ok' => null, 'rincian' => $sumberError];
        } else {
            $src = PencocokanBarang::barangSumber();
            $jumlahSrc = count($src);
            $nilaiSrc = array_sum(array_map(fn ($b) => round($b['stock'] * round($b['buy_price'], 2), 2), $src));
            $sama = $jumlahSrc === (int) $cocok->jumlah && abs($nilaiSrc - (float) $cocok->nilai) < 1;
            $cek[] = ['judul' => 'Database lama Jadigrosir = hasil pencocokan', 'ok' => $sama,
                'rincian' => 'Barang berstok di database lama: ' . $n($jumlahSrc) . ' (' . $rp($nilaiSrc) . '); di pencocokan: '
                    . $n($cocok->jumlah) . ' (' . $rp($cocok->nilai) . ').'
                    . ($sama ? '' : ' Database lama berubah sesudah pencocokan: jalankan Pencocokan Barang lagi (lalu hapus dan ulangi pemindahan kalau sudah dijalankan).')];
        }

        if ($p === null) {
            $cek[] = ['judul' => 'Pemindahan', 'ok' => null, 'rincian' => 'Belum dijalankan.'];

            return ['cek' => $cek, 'selisih' => [], 'pemindahan' => null];
        }

        $log = DB::table('pemindahan_barang')->where('pemindahan_id', $p->id)->get();
        $ditulis = $log->where('ditulis', 1);
        $dilewati = $log->where('ditulis', 0);
        $tidak = DB::table('pencocokan_barang')->where('store_id', $storeId)->whereNotIn('status', PencocokanBarang::TERBAWA)
            ->selectRaw('COUNT(*) AS jumlah, COALESCE(SUM(ROUND(sumber_stock * sumber_buy_price, 2)), 0) AS nilai')->first();

        // 2. Pencocokan tidak berubah sesudah pemindahan.
        $kunci = fn ($sumber, $unit, $stok) => $sumber . '|' . (int) $unit . '|' . number_format((float) $stok, 2, '.', '');
        $dariLog = $log->map(fn ($r) => $kunci($r->sumber_good_id, $r->good_unit_id, $r->ditulis ? $r->stok : -1))->sort()->values()->all();
        $logPerCocok = $log->keyBy('pencocokan_id');
        $sekarang = DB::table('pencocokan_barang')->where('store_id', $storeId)->whereIn('status', PencocokanBarang::TERBAWA)->get()
            ->map(function ($r) use ($kunci, $logPerCocok) {
                $stok = $r->stok_manual ?? $r->stok;
                $l = $logPerCocok[$r->id] ?? null;
                // Baris yang dilewati (stok kosong/0, barang dihapus) dibandingkan lewat penanda -1.
                return $kunci($r->sumber_good_id, $r->good_unit_id, $l && ! $l->ditulis ? -1 : $stok);
            })->sort()->values()->all();
        $beda = count(array_diff($dariLog, $sekarang)) + count(array_diff($sekarang, $dariLog));
        $cek[] = ['judul' => 'Hasil pencocokan tidak berubah sesudah pemindahan', 'ok' => $beda === 0,
            'rincian' => $beda === 0 ? 'Log pemindahan sama dengan baris Otomatis + Disetujui di Pencocokan Barang.'
                : $n($beda) . ' baris berbeda. Pencocokan diubah/dijalankan lagi sesudah pemindahan: hapus pemindahan lalu jalankan ulang.'];

        // 3. Jumlah barang.
        $jumlahKanan = $ditulis->count() + $dilewati->count() + (int) $tidak->jumlah;
        $cek[] = ['judul' => 'Jumlah barang: berstok lama = terbawa + tidak terbawa', 'ok' => $jumlahKanan === (int) $cocok->jumlah,
            'rincian' => $n($cocok->jumlah) . ' = ' . $n($ditulis->count()) . ' terbawa + ' . $n($dilewati->count()) . ' dilewati + '
                . $n($tidak->jumlah) . ' tidak cocok/usulan/ditolak (stok 0, isi lewat stok opname).'];

        // 4. Nilai stok lama.
        $nilaiTerbawa = (float) $ditulis->sum('nilai_lama');
        $nilaiTidak = (float) $dilewati->sum('nilai_lama') + (float) $tidak->nilai;
        $cek[] = ['judul' => 'Nilai stok lama: nilai lama = terbawa + tidak terbawa', 'ok' => abs($nilaiTerbawa + $nilaiTidak - (float) $cocok->nilai) < 1,
            'rincian' => $rp($cocok->nilai) . ' = ' . $rp($nilaiTerbawa) . ' terbawa + ' . $rp($nilaiTidak) . ' tidak terbawa (harga beli lama Jadigrosir). '
                . 'Nilai terbawa dengan harga beli ' . (Store::find($storeId)->name ?? 'toko') . ' (= NTN): ' . $rp($p->nilai) . '.'];

        // 5. Loading dan jurnal.
        $loading = $p->good_loading_id ? DB::table('good_loadings')->where('id', $p->good_loading_id)->first() : null;
        $detail = $loading ? DB::table('good_loading_details')->where('good_loading_id', $loading->id)->whereNull('deleted_at')->get() : collect();
        $nilaiDetail = round($detail->sum(fn ($d) => round((float) $d->quantity * (float) $d->price, 2)), 2);
        $jurnal = $loading ? DB::table('journals')->where('type', 'good_loading')->where('type_id', $loading->id)->whereNull('deleted_at')->get() : collect();
        $okLoading = $loading !== null && $loading->deleted_at === null && (int) $loading->store_id === $storeId
            && $detail->count() === $ditulis->count() && $detail->every(fn ($d) => (int) $d->store_id === $storeId)
            && abs($nilaiDetail - (float) $p->nilai) < 0.05 && abs((float) $loading->total_item_price - (float) $p->nilai) < 0.05;
        $cek[] = ['judul' => 'Loading "Stok awal dari Jadigrosir"', 'ok' => $okLoading,
            'rincian' => $loading === null ? 'Loading ID ' . $p->good_loading_id . ' tidak ditemukan.'
                : 'Loading ID ' . $loading->id . ($loading->deleted_at ? ' (DIHAPUS)' : '') . ': ' . $n($detail->count()) . ' baris (log: '
                    . $n($ditulis->count()) . '), nilai ' . $rp($nilaiDetail) . ' (log: ' . $rp($p->nilai) . ').'];

        $j = $jurnal->first();
        $okJurnal = $p->nilai < 0.01 ? $jurnal->isEmpty() : ($jurnal->count() === 1 && (int) $j->store_id === $storeId
            && (int) $j->debit_account_id === self::akun('1141') && (int) $j->credit_account_id === self::akun(self::AKUN_LAWAN)
            && abs((float) $j->debit - (float) $p->nilai) < 0.05 && abs((float) $j->credit - (float) $p->nilai) < 0.05);
        $cek[] = ['judul' => 'Jurnal D 1141 Persediaan / K 3001 Modal Pemilik', 'ok' => $okJurnal,
            'rincian' => $j ? 'Jurnal ID ' . $j->id . ': ' . $rp($j->debit) . ($jurnal->count() > 1 ? ' (ada ' . $jurnal->count() . ' jurnal!)' : '') : 'Tidak ada jurnal.'];

        // 6. Per barang: isi loading (dihitung dari detail) = log; stok toko = hitungan ulang riwayat.
        $logPerBarang = [];
        foreach ($ditulis as $r) {
            $logPerBarang[(int) $r->good_id] = ($logPerBarang[(int) $r->good_id] ?? 0) + (float) $r->stok * self::isiSatuan((int) $r->good_unit_id);
        }
        $detailPerBarang = [];
        // Per 500 id: MariaDB mengubah IN (...) berisi 1000 nilai atau lebih menjadi subquery yang hasilnya bisa kosong.
        $unitGood = [];
        foreach (array_chunk($detail->pluck('good_unit_id')->unique()->values()->all(), 500) as $ids) {
            $unitGood += DB::table('good_units')->whereIn('id', $ids)->pluck('good_id', 'id')->all();
        }
        foreach ($detail as $d) {
            $g = (int) ($unitGood[$d->good_unit_id] ?? 0);
            $detailPerBarang[$g] = ($detailPerBarang[$g] ?? 0) + (float) $d->real_quantity;
        }
        $bedaLoading = 0;
        foreach (array_unique(array_merge(array_keys($logPerBarang), array_keys($detailPerBarang))) as $g) {
            if (abs(($logPerBarang[$g] ?? 0) - ($detailPerBarang[$g] ?? 0)) >= 0.05) {
                $bedaLoading++;
                $selisih[] = ['good_id' => $g, 'jenis' => 'loading', 'log' => $logPerBarang[$g] ?? 0, 'nyata' => $detailPerBarang[$g] ?? 0];
            }
        }
        $cek[] = ['judul' => 'Per barang: isi loading = log pemindahan', 'ok' => $bedaLoading === 0,
            'rincian' => $bedaLoading === 0 ? $n(count($logPerBarang)) . ' barang NTN, semua sama (dalam satuan terkecil).' : $n($bedaLoading) . ' barang berbeda (lihat daftar selisih).'];

        $goodIds = array_keys($logPerBarang);
        $hitung = StockService::countersMany($goodIds, $storeId);
        $cache = [];
        foreach (array_chunk($goodIds, 500) as $ids) {
            $cache += DB::table('good_stocks')->where('store_id', $storeId)->whereIn('good_id', $ids)->pluck('last_stock', 'good_id')->all();
        }
        $bedaCache = $bedaLog = 0;
        $berubah = self::barangBeraktivitasLain($storeId, (int) $p->good_loading_id, $goodIds);
        foreach ($goodIds as $g) {
            $hitungan = (float) ($hitung[$g]['last_stock'] ?? 0);
            if (! array_key_exists($g, $cache) || abs((float) $cache[$g] - $hitungan) >= 0.01) {
                $bedaCache++;
                $selisih[] = ['good_id' => $g, 'jenis' => 'cache', 'log' => $hitungan, 'nyata' => $cache[$g] ?? null];
            }
            $dasar = self::isiDasar($g);
            $logDasar = round($logPerBarang[$g] / $dasar, 2);
            if (abs($hitungan - $logDasar) >= 0.01 && ! isset($berubah[$g])) {
                $bedaLog++;
                $selisih[] = ['good_id' => $g, 'jenis' => 'stok', 'log' => $logDasar, 'nyata' => $hitungan];
            }
        }
        $cek[] = ['judul' => 'Stok toko tersimpan = hitungan ulang dari riwayat', 'ok' => $bedaCache === 0,
            'rincian' => $bedaCache === 0 ? 'Semua ' . $n(count($goodIds)) . ' barang sama.' : $n($bedaCache) . ' barang berbeda. Jalankan "Isi stok awal" atau stock:sync --toko=' . $storeId . '.'];
        $cek[] = ['judul' => 'Stok toko sekarang = stok di log pemindahan', 'ok' => $bedaLog === 0 ? (count($berubah) ? null : true) : false,
            'rincian' => ($bedaLog === 0 ? 'Sama untuk semua barang tanpa transaksi/loading lain.' : $n($bedaLog) . ' barang berbeda padahal tidak ada transaksi/loading lain.')
                . (count($berubah) ? ' ' . $n(count($berubah)) . ' barang sudah punya transaksi/loading lain di toko ini (wajar sesudah toko berjualan), tidak dibandingkan.' : '')];

        // Nilai per barang wajar (harga toko vs harga lama): bukan selisih pemindahan, tetapi tanda satuan beda arti.
        $tak = $ditulis->filter(fn ($r) => (float) $r->harga_beli <= 0
            || ((float) $r->nilai_lama > 0 && ((float) $r->nilai / (float) $r->nilai_lama > self::RASIO_NAIK || (float) $r->nilai / (float) $r->nilai_lama < self::RASIO_TURUN)));
        $cek[] = ['judul' => 'Nilai per barang wajar (harga toko dibanding harga lama)', 'ok' => $tak->isEmpty() ? true : null,
            'rincian' => $tak->isEmpty() ? 'Tidak ada barang dengan nilai jauh beda.'
                : $n($tak->count()) . ' barang nilainya lebih dari ' . self::RASIO_NAIK . 'x atau kurang dari ' . self::RASIO_TURUN . 'x nilai lama (selisih '
                    . $rp($tak->sum(fn ($r) => (float) $r->nilai - (float) $r->nilai_lama)) . '). Cek di toko; kalau stoknya salah, betulkan lewat stok opname.'];

        // 7. NTN tidak berubah (dibaca sebelum & sesudah, di transaksi yang sama).
        $ntn = json_decode((string) $p->cek_ntn, true) ?: [];
        $bedaNtn = array_values(array_filter(array_keys($ntn['sebelum'] ?? []), fn ($k) => ($ntn['sebelum'][$k] ?? null) !== ($ntn['sesudah'][$k] ?? null)));
        $ke1 = DB::table('good_loading_details')->where('good_loading_id', $p->good_loading_id)->where('store_id', '<>', $storeId)->count()
            + DB::table('journals')->where('type', 'good_loading')->where('type_id', $p->good_loading_id)->where('store_id', '<>', $storeId)->count();
        $cek[] = ['judul' => 'NTN (toko 1) tidak berubah: stok, harga, jurnal, loading, transaksi', 'ok' => $ntn !== [] && $bedaNtn === [] && $ke1 === 0,
            'rincian' => $ntn === [] ? 'Cek NTN tidak tersimpan.' : ($bedaNtn === [] ? 'Sama persis sebelum dan sesudah pemindahan.' : 'Berubah: ' . implode(', ', $bedaNtn) . '.')
                . ($ke1 ? ' ' . $ke1 . ' baris loading/jurnal pemindahan tercatat di toko lain!' : '')];

        return ['cek' => $cek, 'selisih' => $selisih, 'pemindahan' => $p];
    }

    /**
     * Sidik NTN (toko 1): jumlah dan checksum stok, harga, jurnal, loading, dan
     * transaksi. Dibaca sebelum dan sesudah pemindahan dalam transaksi yang sama.
     */
    public static function cekNtn(): array
    {
        $satu = TokoAktif::BAWAAN;
        $baris = fn (string $sql, array $b = []) => (array) DB::selectOne($sql, $b);
        $teks = fn (array $r) => implode('/', array_map(fn ($v) => (string) $v, $r));

        return [
            'stok'      => $teks($baris('SELECT COUNT(*) n, COALESCE(SUM(CRC32(CONCAT_WS("|", good_id, last_stock, total_loading, total_transaction))), 0) c FROM good_stocks WHERE store_id = ?', [$satu])),
            'harga'     => $teks($baris('SELECT COUNT(*) n, COALESCE(SUM(CRC32(CONCAT_WS("|", id, buy_price, selling_price))), 0) c FROM good_units')),
            'harga_toko' => $teks($baris('SELECT COUNT(*) n, COALESCE(SUM(CRC32(CONCAT_WS("|", good_unit_id, buy_price, selling_price))), 0) c FROM good_unit_prices WHERE store_id = ?', [$satu])),
            'jurnal'    => $teks($baris('SELECT COUNT(*) n, COALESCE(SUM(debit), 0) d, COALESCE(SUM(credit), 0) c FROM journals WHERE store_id = ? AND deleted_at IS NULL', [$satu])),
            'loading'   => $teks($baris('SELECT COUNT(*) n, COALESCE(SUM(real_quantity), 0) q FROM good_loading_details WHERE store_id = ? AND deleted_at IS NULL', [$satu])),
            'transaksi' => $teks($baris('SELECT COUNT(*) n, COALESCE(SUM(real_quantity), 0) q FROM transaction_details WHERE store_id = ? AND deleted_at IS NULL', [$satu])),
        ];
    }

    /** Batas rasio nilai (harga beli toko tujuan) : nilai lama (harga beli Jadigrosir) yang dianggap wajar. */
    public const RASIO_NAIK = 1.5;

    public const RASIO_TURUN = 0.67;

    /**
     * Baris pencocokan terbawa yang nilainya dengan harga beli toko tujuan jauh
     * berbeda dari nilai lama (stok lama x harga beli Jadigrosir), atau harga
     * belinya 0. Biasanya tanda satuan yang artinya beda di kedua toko (mis.
     * "PCS" NTN ternyata satu pak isi 10), sehingga stok hasil konversi salah.
     * Perbaiki di Pencocokan Barang: "Pilih barang lain / isi stok".
     *
     * @return list<object>
     */
    public static function hargaTakWajar(int $storeId): array
    {
        $rows = DB::table('pencocokan_barang as pb')
            ->join('good_units as gu', 'gu.id', '=', 'pb.good_unit_id')
            ->leftJoin('good_unit_prices as gp', function ($j) use ($storeId) {
                $j->on('gp.good_unit_id', '=', 'gu.id')->where('gp.store_id', '=', $storeId);
            })
            ->leftJoin('units as u', 'u.id', '=', 'gu.unit_id')
            ->leftJoin('goods as g', 'g.id', '=', 'pb.good_id')
            ->leftJoin('types as t', 't.id', '=', 'g.type_id')
            ->where('pb.store_id', $storeId)->whereIn('pb.status', PencocokanBarang::TERBAWA)
            ->selectRaw('pb.id, pb.sumber_good_id, pb.sumber_name, pb.sumber_unit, pb.sumber_stock, pb.sumber_buy_price, pb.good_id,
                pb.cara, pb.status, pb.konversi, COALESCE(pb.stok_manual, pb.stok) AS stok, pb.stok_manual,
                COALESCE(gp.buy_price, gu.buy_price) AS harga, u.code AS ntn_unit, g.name AS ntn_name, t.name AS ntn_jenis')
            ->get();

        $hasil = [];
        foreach ($rows as $r) {
            if ($r->stok === null || (float) $r->stok <= 0) {
                continue;
            }
            $r->nilai = round((float) $r->stok * (float) $r->harga, 2);
            $r->nilai_lama = round((float) $r->sumber_stock * (float) $r->sumber_buy_price, 2);
            $r->rasio = $r->nilai_lama > 0 ? $r->nilai / $r->nilai_lama : null;
            if ((float) $r->harga <= 0 || ($r->rasio !== null && ($r->rasio > self::RASIO_NAIK || $r->rasio < self::RASIO_TURUN))) {
                $hasil[] = $r;
            }
        }
        usort($hasil, fn ($a, $b) => abs($b->nilai - $b->nilai_lama) <=> abs($a->nilai - $a->nilai_lama));

        return $hasil;
    }

    /**
     * Pemeriksaan sebelum menjalankan (peringatan, tidak menghalangi).
     *
     * @return list<string>
     */
    public static function peringatan(int $storeId): array
    {
        $pesan = [];
        $r = PencocokanBarang::ringkasan($storeId);
        if ($r['total'] === 0) {
            $pesan[] = 'Belum ada hasil pencocokan. Jalankan Pencocokan Barang dulu.';
        }
        if ($r['status'][PencocokanBarang::USULAN]['jumlah'] > 0) {
            $pesan[] = $r['status'][PencocokanBarang::USULAN]['jumlah'] . ' usulan belum diputuskan (' . StockOpnameService::rupiah($r['status'][PencocokanBarang::USULAN]['nilai'])
                . ' harga lama). Usulan TIDAK ikut terbawa; stoknya diisi lewat stok opname.';
        }
        if (PencocokanBarang::cekSumber() === null) {
            $info = PencocokanBarang::infoSumber();
            if ($r['terakhir'] && $info['transaksi_terakhir'] && $info['transaksi_terakhir'] > $r['terakhir']) {
                $pesan[] = 'Database lama punya transaksi (' . $info['transaksi_terakhir'] . ') sesudah pencocokan terakhir (' . $r['terakhir'] . '). Jalankan Pencocokan Barang lagi.';
            }
            if ($info['berstok'] !== $r['total']) {
                $pesan[] = 'Barang berstok di database lama (' . $info['berstok'] . ') beda dengan hasil pencocokan (' . $r['total'] . '). Jalankan Pencocokan Barang lagi.';
            }
        }
        if ($tak = self::hargaTakWajar($storeId)) {
            $pesan[] = count($tak) . ' barang terbawa nilainya jauh beda dengan nilai lama (lihat "Periksa satuan" di bawah). Biasanya satuannya beda arti; '
                . 'betulkan stoknya di Pencocokan Barang ("Pilih barang lain / isi stok") sebelum menjalankan.';
        }
        $stok = collect(StokToko::ringkasan())->firstWhere('id', $storeId);
        if ($stok && $stok['kurang'] > 0) {
            $pesan[] = $stok['kurang'] . ' barang belum punya baris stok di toko ini. Disarankan Pengaturan > Stok Toko > "Isi stok awal" dulu.';
        }
        if (HargaToko::tabelAda()) {
            $harga = collect(HargaToko::ringkasan())->firstWhere('id', $storeId);
            if ($harga && $harga['ikut'] > 0) {
                $pesan[] = $harga['ikut'] . ' satuan masih "mengikuti NTN". Disarankan Pengaturan > Harga Toko > "Salin harga NTN" dulu (nilai stok awal tetap memakai harga NTN).';
            }
        }

        return $pesan;
    }

    // ------------------------------------------------------------------
    // Bantuan
    // ------------------------------------------------------------------

    /** Barang yang punya transaksi atau loading lain (selain loading pemindahan) di toko ini: [good_id => true]. */
    private static function barangBeraktivitasLain(int $storeId, int $loadingId, array $goodIds): array
    {
        $hasil = [];
        foreach (array_chunk($goodIds, 500) as $ids) {
            foreach (DB::table('transaction_details')->join('good_units', 'good_units.id', '=', 'transaction_details.good_unit_id')
                ->where('transaction_details.store_id', $storeId)->whereIn('good_units.good_id', $ids)
                ->distinct()->pluck('good_units.good_id') as $g) {
                $hasil[(int) $g] = true;
            }
            foreach (DB::table('good_loading_details')->join('good_units', 'good_units.id', '=', 'good_loading_details.good_unit_id')
                ->where('good_loading_details.store_id', $storeId)->where('good_loading_details.good_loading_id', '<>', $loadingId)
                ->whereIn('good_units.good_id', $ids)->distinct()->pluck('good_units.good_id') as $g) {
                $hasil[(int) $g] = true;
            }
        }

        return $hasil;
    }

    private static array $isi = [];

    /** units.quantity satuan $goodUnitId. */
    private static function isiSatuan(int $goodUnitId): float
    {
        return self::$isi['u' . $goodUnitId] ??= (float) (DB::table('good_units')->join('units', 'units.id', '=', 'good_units.unit_id')
            ->where('good_units.id', $goodUnitId)->value('units.quantity') ?? 1);
    }

    /** Isi satuan dasar barang (satuan good_stocks.last_stock), sama dengan StockService::baseQuantity(). */
    private static function isiDasar(int $goodId): float
    {
        return self::$isi['g' . $goodId] ??= (function () use ($goodId) {
            $good = \App\Models\Good::withTrashed()->find($goodId);

            return $good ? StockService::baseQuantity($good) : 1.0;
        })();
    }

    private static function akun(string $code): int
    {
        return (int) Account::where('code', $code)->firstOrFail()->id;
    }
}
