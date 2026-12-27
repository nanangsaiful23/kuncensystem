<?php

namespace App\Services;

use App\Models\Good;
use App\Models\GoodPrice;
use App\Models\GoodUnit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Barang > Ubah Harga Massal: ubah harga beli (dan jual) banyak barang
 * sekaligus tanpa membuat loading.
 *
 * Harga beli satu satuan per barang diketik (biasanya bal), satuan lain
 * dihitung dari harga beli dasar (HargaBeliDasar: harga per kg/pcs x isi).
 * Tiap toko yang dipilih dijalankan sebagai toko aktif (TokoAktif::pakai),
 * sama seperti Ubah Harga beberapa toko: riwayat harga (good_prices), harga,
 * dan jurnal selisih persediaan (dari stok toko itu, hanya kalau berstok)
 * milik toko itu. Tidak ada loading Rp0 atau jurnal loading.
 *
 * Setiap simpan tercatat di price_changes + price_change_items dan bisa
 * dikembalikan ke harga sebelumnya (kembalikan()).
 */
class UbahHargaMassal
{
    public const KUNCI_ATURAN = 'ubah_harga_massal.margin';

    public const KELOMPOK = [
        'besar' => 'Kiloan satuan besar (isi lebih dari 1 kg, bal)',
        'kilo'  => 'Kiloan 1 kg',
        'gram'  => 'Kiloan di bawah 1 kg (100 gram)',
        'lain'  => 'Barang pcs, meter, dll.',
    ];

    public static function siapkan(): void
    {
        if (! Schema::hasTable('price_changes') || ! Schema::hasTable('price_change_items') || ! Schema::hasTable('app_settings')) {
            (require database_path('migrations/2026_12_27_000001_ubah_harga_massal.php'))->up();
        }
    }

    /* ------------------------------------------------------------------
     * Aturan usulan harga jual
     * ------------------------------------------------------------------ */

    /**
     * Batas margin & pembulatan per kelompok: nilai awal dari config/harga.php,
     * ditimpa pengaturan yang disimpan di halaman.
     *
     * @return array<string, array{jenis: string, nilai: float, bulat: float}>
     */
    public static function aturan(): array
    {
        $bawaan    = (array) config('harga.usulan_jual', []);
        $tersimpan = json_decode((string) DB::table('app_settings')->where('key', self::KUNCI_ATURAN)->value('value'), true) ?: [];

        $hasil = [];
        foreach (array_keys(self::KELOMPOK) as $k) {
            $hasil[$k] = self::rapikanAturan(($tersimpan[$k] ?? []) + ($bawaan[$k] ?? []));
        }

        return $hasil;
    }

    /** @param array<string, array<string, mixed>> $input kelompok => {jenis, nilai, bulat} */
    public static function simpanAturan(array $input): array
    {
        $sekarang = self::aturan();
        $aturan   = [];
        foreach (array_keys(self::KELOMPOK) as $k) {
            $aturan[$k] = self::rapikanAturan((array) ($input[$k] ?? []) + $sekarang[$k]);
        }

        DB::table('app_settings')->updateOrInsert(['key' => self::KUNCI_ATURAN],
            ['value' => json_encode($aturan), 'updated_at' => now(), 'created_at' => now()]);

        return $aturan;
    }

    private static function rapikanAturan(array $a): array
    {
        $angka = fn ($v) => max(0.0, (float) (is_string($v) ? (parseNumber($v) ?? 0) : $v));

        return [
            'jenis' => ($a['jenis'] ?? 'persen') === 'rupiah' ? 'rupiah' : 'persen',
            'nilai' => $angka($a['nilai'] ?? 0),
            'bulat' => max(1.0, $angka($a['bulat'] ?? 1)),
        ];
    }

    /** Kelompok aturan satuan: kiloan (satuan berbasis kg) dibagi menurut isi, selain itu "lain". */
    public static function kelompok(?string $base, float $isi): string
    {
        if (strtolower(trim((string) $base)) !== 'kg') {
            return 'lain';
        }
        if (abs($isi - 1) < 1e-9) {
            return 'kilo';
        }

        return $isi > 1 ? 'besar' : 'gram';
    }

    /**
     * Usulan harga jual (sama dengan usulan() di public/js/ubah-harga-massal.js):
     * harga beli baru x (1 + margin lama), dibatasi aturan, dibulatkan ke bawah.
     * Kalau hasil bulat ke bawah tidak di atas modal, dipakai kelipatan
     * pembulatan pertama di atas modal (supaya usulan tidak rugi).
     */
    public static function usulan(array $aturan, float $beliBaru, float $beliLama, float $jualLama): float
    {
        if ($beliBaru <= 0) {
            return 0.0;
        }
        $batas  = self::batasJual($aturan, $beliBaru);
        $mentah = ($beliLama > 0 && $jualLama > 0) ? $beliBaru * $jualLama / $beliLama : ($batas ?? $beliBaru);
        $usul   = $batas === null ? $mentah : min($mentah, $batas);
        $bulat  = max(1.0, (float) $aturan['bulat']);
        $hasil  = floor(($usul + 1e-6) / $bulat) * $bulat;
        if ($hasil <= $beliBaru + 1e-9) {
            $hasil = (floor($beliBaru / $bulat) + 1) * $bulat;
        }

        return (float) $hasil;
    }

    /** Harga jual tertinggi menurut aturan, null = tanpa batas. */
    public static function batasJual(array $aturan, float $beli): ?float
    {
        if ((float) $aturan['nilai'] <= 0) {
            return null;
        }

        return $aturan['jenis'] === 'rupiah' ? $beli + (float) $aturan['nilai'] : $beli * (1 + (float) $aturan['nilai'] / 100);
    }

    /* ------------------------------------------------------------------
     * Data barang untuk halaman
     * ------------------------------------------------------------------ */

    /** Barang + satuannya (harga toko aktif, satuan terbesar dulu) untuk tabel halaman. */
    public static function barang(int $goodId): ?array
    {
        $good = Good::with('type')->find($goodId);
        if (! $good) {
            return null;
        }
        $units = GoodUnit::with('unit')->where('good_id', $goodId)->get()
            ->filter(fn ($u) => (float) optional($u->unit)->quantity > 0)
            ->sortByDesc(fn ($u) => (float) $u->unit->quantity)->values();
        if ($units->isEmpty()) {
            return null;
        }

        $tokoLain = SemuaToko::tampil() ? SemuaToko::harga([$goodId]) : [];
        $aktif    = tokoAktif();
        $dasarId  = (int) optional($good->base_unit())->id;

        return [
            'id'     => $good->id,
            'nama'   => $good->getFullName(),
            'kode'   => $good->code,
            'per'    => HargaBeliDasar::namaDasar($good),
            'stok'   => self::stokDasar($good),
            'acuan'  => $units->first()->id,
            'satuan' => $units->map(fn ($u) => [
                'id'       => $u->id,
                'nama'     => $u->unit->name,
                'isi'      => (float) $u->unit->quantity,
                'kelompok' => self::kelompok($u->unit->base, (float) $u->unit->quantity),
                'beli'     => (float) $u->buy_price,
                'jual'     => (float) $u->selling_price,
                'dasar'    => $u->id === $dasarId,
                'toko_lain' => collect(SemuaToko::bedaDari($tokoLain[$u->id] ?? [], $aktif))
                    ->map(fn ($b) => ['nama' => $b['toko']->code ?: $b['toko']->name, 'beli' => $b['beli'], 'jual' => $b['jual']])
                    ->values()->all(),
            ])->all(),
        ];
    }

    /** Stok toko aktif dalam satuan dasar (kg/pcs, isi 1): satuan yang sama dengan harga beli dasar. */
    public static function stokDasar(Good $good): float
    {
        [$masuk, $keluar] = StockService::history($good->id);

        return round($masuk - $keluar, 3);
    }

    /* ------------------------------------------------------------------
     * Simpan
     * ------------------------------------------------------------------ */

    /**
     * @param  list<array{good_id:int, acuan:int, beli:float|string, jual: array<int|string, float|string>}>  $baris
     *         acuan = good_unit_id yang harga belinya diketik; jual = good_unit_id => harga jual baru
     * @param  list<int>  $tokoIds
     * @return array{id:int, barang:int, satuan:int, jurnal:int}
     */
    public static function simpan(array $baris, array $tokoIds, string $alasan, string $role, int $roleId, bool $konfirmasi = false): array
    {
        $alasan = trim($alasan);
        if ($alasan === '') {
            throw ValidationException::withMessages(['alasan' => 'Isi alasan atau nomor nota perubahan harga.']);
        }
        $rencana = self::rencana($baris);
        $tokoIds = self::urutToko(array_values(array_unique(array_map('intval', $tokoIds))) ?: [tokoAktif()]);

        return DB::transaction(function () use ($rencana, $tokoIds, $alasan, $role, $roleId, $konfirmasi) {
            $id = DB::table('price_changes')->insertGetId([
                'role' => $role, 'role_id' => $roleId, 'reason' => Str::limit($alasan, 250, ''),
                'store_ids' => implode(',', $tokoIds), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $sumber = 'ubah harga massal #' . $id . ': ' . Str::limit($alasan, 40);
            $hasil  = ['id' => $id, 'barang' => 0, 'barang_id' => [], 'satuan' => 0, 'jurnal' => 0];
            $besar  = [];

            foreach ($tokoIds as $toko) {
                TokoAktif::pakai($toko, function () use ($rencana, $id, $sumber, $toko, $role, $roleId, $alasan, &$hasil, &$besar) {
                    foreach ($rencana as $r) {
                        $good = Good::find($r['good_id']);
                        $lama = HargaBeliDasar::dariBarang($good);
                        if (HargaBeliDasar::melewatiBatas($lama, $r['dasar'])) {
                            $persen  = HargaBeliDasar::persenBerubah($lama, $r['dasar']);
                            $besar[] = $good->getFullName() . (count(SemuaToko::toko()) > 1 ? ' (' . TokoAktif::nama() . ')' : '')
                                . ': per ' . $r['per'] . ' ' . showRupiah($lama) . ' → ' . showRupiah($r['dasar'])
                                . ' (' . ($persen > 0 ? 'naik ' : 'turun ') . round(abs($persen)) . '%)';
                        }

                        $stok  = self::stokDasar($good);
                        $ubah  = self::terapkanHarga($good, $r['dasar'], $r['jual'], $id, $toko, $stok, $role, $roleId,
                            'Ubah harga massal #' . $id . ': ' . $alasan);
                        if (! $ubah) {
                            continue;
                        }
                        $hasil['barang_id'][$good->id] = true;
                        $hasil['satuan'] += count($ubah);

                        $jurnal = HargaBeliDasar::jurnalSelisih($good, $lama, $r['dasar'], $stok, $sumber);
                        if ($jurnal) {
                            DB::table('price_change_items')->where('id', $ubah[0])->update(['journal_id' => $jurnal->id]);
                            $hasil['jurnal']++;
                        }
                    }
                });
            }

            if ($besar && ! $konfirmasi) {
                throw ValidationException::withMessages(['konfirmasi_harga' => array_merge(
                    ['Harga beli dasar berubah lebih dari ' . HargaBeliDasar::batasPersen() . '%. Periksa satuan dan harganya; kalau sudah benar, simpan lagi dan setujui peringatannya:'], $besar)]);
            }
            if ($hasil['satuan'] === 0) {
                throw ValidationException::withMessages(['rows' => 'Tidak ada harga yang berubah.']);
            }
            $hasil['barang'] = count($hasil['barang_id']);
            unset($hasil['barang_id']);

            return $hasil;
        });
    }

    /**
     * Toko 1 (NTN) paling akhir: toko lain yang belum punya harga sendiri
     * mengikuti harga NTN, jadi harus mendapat harga & jurnal dari harga
     * lamanya sebelum harga NTN berubah.
     *
     * @param  list<int>  $tokoIds
     * @return list<int>
     */
    private static function urutToko(array $tokoIds): array
    {
        usort($tokoIds, fn ($a, $b) => [(int) ($a === TokoAktif::BAWAAN), $a] <=> [(int) ($b === TokoAktif::BAWAAN), $b]);

        return $tokoIds;
    }

    /**
     * Periksa baris form: barang & satuan acuan ada, harga dasar dari harga
     * acuan, harga jual tiap satuan tidak kosong dan tidak di bawah harga beli.
     *
     * @return list<array{good_id:int, dasar:float, per:string, jual: array<int, float>}>
     */
    private static function rencana(array $baris): array
    {
        $rencana = [];
        $cek     = [];
        foreach ($baris as $b) {
            $good = Good::find((int) ($b['good_id'] ?? 0));
            if (! $good || isset($rencana[$good->id])) {
                continue;
            }
            $units = GoodUnit::with('unit')->where('good_id', $good->id)->get()->keyBy('id');
            $acuan = $units[(int) ($b['acuan'] ?? 0)] ?? null;
            $isi   = (float) optional(optional($acuan)->unit)->quantity;
            $beli  = (float) (parseNumber($b['beli'] ?? null) ?? 0);
            if (! $acuan || $isi <= 0) {
                throw ValidationException::withMessages(['rows' => $good->getFullName() . ': satuan acuan harga beli tidak ditemukan.']);
            }
            $dasar = $beli / $isi;

            $jual = [];
            foreach ((array) ($b['jual'] ?? []) as $guId => $harga) {
                $unit = $units[(int) $guId] ?? null;
                if (! $unit) {
                    continue;
                }
                $jual[$unit->id] = (float) (parseNumber($harga) ?? 0);
                $cek[] = [
                    'label' => $good->getFullName() . ' (' . $unit->unit->name . ')',
                    'buy'   => HargaBeliDasar::hargaSatuan($dasar, (float) $unit->unit->quantity),
                    'sell'  => $jual[$unit->id],
                ];
            }
            if ($beli <= 0) {
                $cek[] = ['label' => $good->getFullName() . ' (' . $acuan->unit->name . ')', 'buy' => 0, 'sell' => 1];
            }

            $rencana[$good->id] = ['good_id' => $good->id, 'dasar' => $dasar, 'per' => HargaBeliDasar::namaDasar($good), 'jual' => $jual];
        }
        if (! $rencana) {
            throw ValidationException::withMessages(['rows' => 'Belum ada barang yang diubah harganya.']);
        }
        abortOnBadPrices($cek);

        return array_values($rencana);
    }

    /**
     * Terapkan harga dasar baru (+ harga jual baru) ke semua satuan barang di
     * toko aktif: riwayat harga + baris price_change_items untuk satuan yang
     * berubah. Satuan tanpa harga jual baru tetap harga jualnya sendiri.
     *
     * @param  array<int, float>  $jual
     * @return list<int> id price_change_items yang dibuat
     */
    private static function terapkanHarga(Good $good, float $dasar, array $jual, int $changeId, int $toko, float $stok, string $role, int $roleId, string $alasan): array
    {
        $items = [];
        foreach (GoodUnit::with('unit')->where('good_id', $good->id)->get() as $unit) {
            $isi     = (float) optional($unit->unit)->quantity;
            $beliLama = (float) $unit->buy_price;
            $jualLama = (float) $unit->selling_price;
            $beliBaru = $isi > 0 ? HargaBeliDasar::hargaSatuan($dasar, $isi) : $beliLama;
            $jualBaru = $jual[$unit->id] ?? $jualLama;
            if (abs($beliBaru - $beliLama) < 0.005 && abs($jualBaru - $jualLama) < 0.005) {
                continue;
            }

            GoodPrice::create([
                'role' => $role, 'role_id' => $roleId, 'good_unit_id' => $unit->id,
                'old_buy_price' => $beliLama, 'recent_buy_price' => $beliBaru,
                'old_price' => $jualLama, 'recent_price' => $jualBaru,
                'reason' => Str::limit($alasan, 250, ''),
            ]);
            $unit->update(['buy_price' => $beliBaru, 'selling_price' => $jualBaru]);

            $items[] = DB::table('price_change_items')->insertGetId([
                'price_change_id' => $changeId, 'store_id' => $toko, 'good_id' => $good->id, 'good_unit_id' => $unit->id,
                'old_buy_price' => $beliLama, 'new_buy_price' => $beliBaru,
                'old_selling_price' => $jualLama, 'new_selling_price' => $jualBaru,
                'stock' => $stok, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $items;
    }

    /* ------------------------------------------------------------------
     * Kembalikan
     * ------------------------------------------------------------------ */

    /**
     * Kembalikan harga perubahan $changeId ke harga sebelumnya, sebagai
     * perubahan baru (riwayat harga + jurnal selisih dari stok sekarang).
     * Barang yang harganya sudah diubah lagi sesudah perubahan itu dilewati.
     *
     * @return array{id:int, barang:int, dilewati: list<string>}
     */
    public static function kembalikan(int $changeId, string $role, int $roleId): array
    {
        $change = DB::table('price_changes')->where('id', $changeId)->first();
        abort_unless($change, 404);
        if ($change->reverted_at) {
            throw ValidationException::withMessages(['kembalikan' => 'Perubahan #' . $changeId . ' sudah dikembalikan.']);
        }
        if ($change->revert_of_id) {
            throw ValidationException::withMessages(['kembalikan' => 'Perubahan #' . $changeId . ' adalah pengembalian; ubah harganya lewat perubahan baru.']);
        }

        return DB::transaction(function () use ($change, $role, $roleId) {
            $items = DB::table('price_change_items')->where('price_change_id', $change->id)->orderBy('id')->get();
            $id = DB::table('price_changes')->insertGetId([
                'role' => $role, 'role_id' => $roleId,
                'reason' => Str::limit('Kembalikan perubahan #' . $change->id . ' (' . $change->reason . ')', 250, ''),
                'store_ids' => $change->store_ids, 'revert_of_id' => $change->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $sumber   = 'pengembalian ubah harga massal #' . $change->id;
            $hasil    = ['id' => $id, 'barang' => 0, 'dilewati' => []];

            $perTokoSemua = $items->groupBy('store_id');
            foreach (self::urutToko($perTokoSemua->keys()->map(fn ($t) => (int) $t)->all()) as $toko) {
                $perToko = $perTokoSemua[$toko];
                TokoAktif::pakai((int) $toko, function () use ($perToko, $id, $toko, $sumber, $role, $roleId, &$hasil) {
                    foreach ($perToko->groupBy('good_id') as $goodId => $baris) {
                        $good = Good::find($goodId);
                        if (! $good) {
                            continue;
                        }
                        $units = GoodUnit::with('unit')->whereIn('id', $baris->pluck('good_unit_id'))->get()->keyBy('id');
                        $masih = $baris->every(fn ($b) => isset($units[$b->good_unit_id])
                            && abs((float) $units[$b->good_unit_id]->buy_price - (float) $b->new_buy_price) < 0.005
                            && abs((float) $units[$b->good_unit_id]->selling_price - (float) $b->new_selling_price) < 0.005);
                        if (! $masih) {
                            $hasil['dilewati'][] = $good->getFullName() . (count(SemuaToko::toko()) > 1 ? ' (' . TokoAktif::nama() . ')' : '');
                            continue;
                        }

                        $lama = HargaBeliDasar::dariBarang($good);
                        $stok = self::stokDasar($good);
                        $ubah = [];
                        foreach ($baris as $b) {
                            $unit = $units[$b->good_unit_id];
                            GoodPrice::create([
                                'role' => $role, 'role_id' => $roleId, 'good_unit_id' => $unit->id,
                                'old_buy_price' => (float) $unit->buy_price, 'recent_buy_price' => (float) $b->old_buy_price,
                                'old_price' => (float) $unit->selling_price, 'recent_price' => (float) $b->old_selling_price,
                                'reason' => 'Kembalikan ubah harga massal #' . $b->price_change_id,
                            ]);
                            $unit->update(['buy_price' => (float) $b->old_buy_price, 'selling_price' => (float) $b->old_selling_price]);
                            $ubah[] = DB::table('price_change_items')->insertGetId([
                                'price_change_id' => $id, 'store_id' => $toko, 'good_id' => $good->id, 'good_unit_id' => $unit->id,
                                'old_buy_price' => $b->new_buy_price, 'new_buy_price' => $b->old_buy_price,
                                'old_selling_price' => $b->new_selling_price, 'new_selling_price' => $b->old_selling_price,
                                'stock' => $stok, 'created_at' => now(), 'updated_at' => now(),
                            ]);
                        }

                        // Satuan yang ditambahkan sesudah perubahan itu ikut harga dasar yang dikembalikan.
                        $good = Good::find($goodId);
                        $baru = HargaBeliDasar::dariBarang($good);
                        $ubah = array_merge($ubah, self::terapkanHarga($good, $baru, [], $id, (int) $toko, $stok, $role, $roleId,
                            'Kembalikan ubah harga massal #' . $baris->first()->price_change_id));

                        $jurnal = HargaBeliDasar::jurnalSelisih($good, $lama, $baru, $stok, $sumber);
                        if ($jurnal) {
                            DB::table('price_change_items')->where('id', $ubah[0])->update(['journal_id' => $jurnal->id]);
                        }
                        $hasil['barang']++;
                    }
                });
            }

            if ($hasil['barang'] === 0) {
                throw ValidationException::withMessages(['kembalikan' =>
                    'Tidak ada yang bisa dikembalikan: harga semua barangnya sudah diubah lagi sesudah perubahan #' . $change->id . '.']);
            }
            DB::table('price_changes')->where('id', $change->id)->update(['reverted_at' => now(), 'reverted_by_change_id' => $id, 'updated_at' => now()]);

            return $hasil;
        });
    }

    /* ------------------------------------------------------------------
     * Riwayat
     * ------------------------------------------------------------------ */

    /** Perubahan yang terlihat: admin semua toko semuanya, selain itu yang menyentuh toko aktif. */
    public static function riwayat(int $perHalaman = 20)
    {
        $q = DB::table('price_changes')->orderByDesc('id');
        if (! SemuaToko::tampil()) {
            $toko = tokoAktif();
            $q->whereExists(fn ($e) => $e->from('price_change_items as i')->whereColumn('i.price_change_id', 'price_changes.id')->where('i.store_id', $toko));
        }
        $halaman = $q->paginate($perHalaman);

        $ids   = $halaman->pluck('id')->all();
        $items = DB::table('price_change_items as i')
            ->join('good_units as gu', 'gu.id', '=', 'i.good_unit_id')
            ->join('units as u', 'u.id', '=', 'gu.unit_id')
            ->join('goods as g', 'g.id', '=', 'i.good_id')
            ->leftJoin('types as t', 't.id', '=', 'g.type_id')
            ->leftJoin('journals as j', 'j.id', '=', 'i.journal_id')
            ->whereIn('i.price_change_id', $ids ?: [0])
            ->when(! SemuaToko::tampil(), fn ($q) => $q->where('i.store_id', tokoAktif()))
            ->orderBy('i.id')
            ->get(['i.*', 'u.name as unit_name', 'u.quantity', 'g.name as good_name', 't.name as type_name', 'j.debit as journal_amount', 'j.debit_account_id']);
        $persediaan = (int) DB::table('accounts')->where('code', '1141')->value('id');
        $admins     = DB::table('admins')->whereIn('id', $halaman->where('role', 'admin')->pluck('role_id')->unique())->pluck('name', 'id');
        $tokoNama   = SemuaToko::toko()->mapWithKeys(fn ($t) => [(int) $t->id => $t->code ?: $t->name]);

        $halaman->getCollection()->transform(function ($c) use ($items, $admins, $tokoNama, $persediaan) {
            $milik = $items->where('price_change_id', $c->id);
            $c->oleh   = $c->role === 'admin' ? ($admins[$c->role_id] ?? 'Admin #' . $c->role_id) : ucfirst((string) $c->role);
            $c->toko   = collect(explode(',', (string) $c->store_ids))->filter()->map(fn ($t) => $tokoNama[(int) $t] ?? ('Toko ' . $t))->implode(', ');
            $c->barang = $milik->pluck('good_id')->unique()->count();
            $c->jurnal = $milik->whereNotNull('journal_id')->sum(fn ($i) => ((int) $i->debit_account_id === $persediaan ? 1 : -1) * (float) $i->journal_amount);
            $c->items  = $milik->map(function ($i) use ($tokoNama) {
                $i->nama      = Good::formatName($i->type_name, $i->good_name);
                $i->toko_nama = $tokoNama[(int) $i->store_id] ?? ('Toko ' . $i->store_id);

                return $i;
            })->values();
            $c->boleh_kembalikan = ! $c->reverted_at && ! $c->revert_of_id && self::bolehKembalikan($c);

            return $c;
        });

        return $halaman;
    }

    /** Admin semua toko boleh mengembalikan semua; admin satu toko hanya perubahan yang seluruhnya di tokonya. */
    public static function bolehKembalikan(object $change): bool
    {
        if (SemuaToko::tampil() || TokoAktif::bisaPilih()) {
            return true;
        }
        $toko = collect(explode(',', (string) $change->store_ids))->filter()->map(fn ($t) => (int) $t)->unique();

        return $toko->count() === 1 && $toko->first() === tokoAktif();
    }
}
