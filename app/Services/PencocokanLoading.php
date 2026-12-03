<?php

namespace App\Services;

use App\Models\DistributorGoodAlias;
use Illuminate\Support\Facades\DB;

/**
 * Cocokkan nama-nama barang di nota distributor ke barang di sistem, sekali
 * panggil untuk satu nota (GET /admin/api/loading-match). Hanya membaca.
 *
 * Urutan per nama:
 *   1. alias persis (distributor + nama nota yang dirapikan)   → status "alias"
 *   2. alias_code (kode barang distributor, kalau dikirim)      → status "alias"
 *   3. pencarian nama (PencarianBarang), barang yang terakhir
 *      dibeli dari distributor yang sama didahulukan            → status "kandidat"
 *   tidak ada yang cocok                                         → "tidak_ditemukan"
 *
 * Alias yang tidak aktif, atau barangnya discontinue/terhapus, dilewati (nama
 * tetap dicari sebagai kandidat) dan disebut di "alias_nonaktif".
 */
class PencocokanLoading
{
    public const MAKS_NAMA     = 60;
    public const MAKS_KANDIDAT = 5;

    private const PERINGKAT = [PencarianBarang::TEPAT => 0, PencarianBarang::MIRIP => 1, PencarianBarang::SEBAGIAN => 2];

    public function __construct(private PencarianBarang $pencarian)
    {
    }

    /**
     * @param string[]      $names kata di nota, urut seperti di nota
     * @param (string|null)[] $codes kode distributor sejajar dengan $names (boleh kosong)
     */
    public function cocokkan(int $distributorId, array $names, array $codes = [], bool $denganHargaBeli = true): array
    {
        $names = array_slice(array_values($names), 0, self::MAKS_NAMA);
        $codes = array_values($codes);

        // ── 1 & 2: alias distributor ini, diambil sekali untuk semua nama ──
        $aliasNama = $aliasKode = [];
        if (DistributorGoodAlias::punyaTabel()) {
            $rapi  = array_values(array_unique(array_filter(array_map([DistributorGoodAlias::class, 'rapikanNama'], $names))));
            $kodes = array_values(array_unique(array_filter(array_map([DistributorGoodAlias::class, 'rapikanKode'], $codes))));
            $baris = DistributorGoodAlias::where('distributor_id', $distributorId)
                ->where(function ($q) use ($rapi, $kodes) {
                    $q->whereIn('alias_name', $rapi ?: ['']);
                    if ($kodes) {
                        $q->orWhereIn('alias_code', $kodes);
                    }
                })
                ->orderByDesc('updated_at')
                ->get();
            foreach ($baris as $a) {
                $aliasNama[$a->alias_name] ??= $a;
                if ($a->alias_code !== null) {
                    $aliasKode[$a->alias_code] ??= $a;
                }
            }
        }

        // Barang yang dipakai alias: dicek masih aktif (discontinue/terhapus = alias dilewati).
        $idAlias = array_unique(array_map(fn ($a) => (int) $a->good_id, array_merge(array_values($aliasNama), array_values($aliasKode))));
        $aktif = $idAlias
            ? DB::table('goods')->whereIntegerInRaw('id', $idAlias)->whereNull('deleted_at')->where('is_discontinued', 0)->pluck('id')->flip()->all()
            : [];

        $hasil = [];
        $perluInfo = [];   // good_id => unit_id yang diminta (null = satuan dasar)
        foreach ($names as $i => $nama) {
            $nama = (string) $nama;
            $baris = ['input' => $nama];

            $kode  = DistributorGoodAlias::rapikanKode($codes[$i] ?? null);
            $aNama = $aliasNama[DistributorGoodAlias::rapikanNama($nama)] ?? null;
            $aKode = $kode !== null ? ($aliasKode[$kode] ?? null) : null;
            [$a, $lewat] = match (true) {
                $aNama && $this->aliasDipakai($aNama, $aktif) => [$aNama, 'alias'],
                $aKode && $this->aliasDipakai($aKode, $aktif) => [$aKode, 'kode'],
                default => [null, null],
            };

            if ($a) {
                $baris += [
                    'status'   => 'alias',
                    'via'      => $lewat,
                    'good_id'  => (int) $a->good_id,
                    'unit_id'  => $a->unit_id ? (int) $a->unit_id : null,
                    'unit_qty' => (float) $a->unit_qty,
                ];
                $perluInfo[(int) $a->good_id][] = $a->unit_id ? (int) $a->unit_id : null;
                $hasil[] = $baris;
                continue;
            }

            if ($mati = $aNama ?? $aKode) {
                $baris['alias_nonaktif'] = [
                    'good_id' => (int) $mati->good_id,
                    'alasan'  => ! $mati->is_active ? ($mati->inactive_reason ?: DistributorGoodAlias::NONAKTIF_MANUAL) : DistributorGoodAlias::NONAKTIF_DISCONTINUE,
                ];
            }

            $kandidat = $this->cariKandidat($nama);
            $baris['status'] = $kandidat ? 'kandidat' : 'tidak_ditemukan';
            $baris['candidates'] = $kandidat;   // sementara: [id, cocok]; diganti info lengkap di bawah
            foreach ($kandidat as $k) {
                $perluInfo[$k['id']][] = null;
            }
            $hasil[] = $baris;
        }

        // ── Info barang untuk semua hasil, diambil sekaligus ──
        $info = $this->infoBarang($perluInfo, $denganHargaBeli);

        foreach ($hasil as &$baris) {
            if ($baris['status'] === 'alias') {
                $baris['good'] = $info[$baris['good_id']][$baris['unit_id'] ?? 0] ?? null;
                continue;
            }
            if (! isset($baris['candidates'])) {
                continue;
            }
            $kandidat = [];
            foreach ($baris['candidates'] as $k) {
                if (isset($info[$k['id']][0])) {
                    $kandidat[] = $info[$k['id']][0] + ['match' => $k['cocok']];
                }
            }
            $kandidat = $this->urutkanDistributor($kandidat, $distributorId);
            $baris['candidates'] = array_slice($kandidat, 0, self::MAKS_KANDIDAT);
            if (! $baris['candidates']) {
                $baris['status'] = 'tidak_ditemukan';
            }
        }
        unset($baris);

        return $hasil;
    }

    private function aliasDipakai(DistributorGoodAlias $a, array $aktif): bool
    {
        return $a->is_active && isset($aktif[(int) $a->good_id]);
    }

    /**
     * Kandidat dari pencarian nama. Nama di nota sering berisi kata tambahan
     * ("SACHET", "MILKY") yang tidak ada di nama barang; kalau hasil nama
     * lengkapnya tidak ada yang cocok semua kata, dua-tiga kata pertama ikut
     * dicari supaya barang intinya tetap muncul.
     */
    private function cariKandidat(string $nama): array
    {
        $nama = trim($nama);
        if ($nama === '') {
            return [];
        }

        $hasil = $this->pencarian->cari($nama, 10)['barang'];

        $adaLengkap = (bool) array_filter($hasil, fn ($b) => $b['cocok'] !== PencarianBarang::SEBAGIAN);
        $kata = PencarianBarang::pecahKata($nama);
        if (! $adaLengkap && count($kata) > 2) {
            foreach ([3, 2] as $n) {
                if (count($kata) <= $n) {
                    continue;
                }
                $pendek = $this->pencarian->cari(implode(' ', array_slice($kata, 0, $n)), 10)['barang'];
                foreach ($pendek as $b) {
                    // tetap dinilai "sebagian": hanya awal namanya yang cocok
                    $hasil[] = ['id' => $b['id'], 'cocok' => PencarianBarang::SEBAGIAN, 'skor' => $b['skor'] * 0.9];
                }
            }
        }

        $unik = [];
        foreach ($hasil as $b) {
            if (! isset($unik[$b['id']]) || self::PERINGKAT[$b['cocok']] < self::PERINGKAT[$unik[$b['id']]['cocok']]) {
                $unik[$b['id']] = $b;
            }
        }

        return array_slice(array_values($unik), 0, 10);
    }

    /**
     * Barang yang terakhir dibeli dari distributor yang sama naik setengah
     * tingkat: mengalahkan barang lain di tingkat kecocokan yang sama dan yang
     * satu tingkat di bawahnya, tapi tidak mengalahkan yang cocok tepat.
     */
    private function urutkanDistributor(array $kandidat, int $distributorId): array
    {
        foreach ($kandidat as $i => &$k) {
            $k['_urut'] = [self::PERINGKAT[$k['match']] - ($k['last_distributor_id'] === $distributorId ? 0.5 : 0), $i];
        }
        unset($k);
        usort($kandidat, fn ($a, $b) => $a['_urut'] <=> $b['_urut']);

        return array_map(function ($k) {
            unset($k['_urut']);

            return $k;
        }, $kandidat);
    }

    /**
     * Info ringkas barang: [good_id][unit_id atau 0 untuk satuan dasar] => [...].
     * Hanya kolom yang perlu untuk mencocokkan nota; tanpa kategori dsb.
     */
    private function infoBarang(array $perlu, bool $denganHargaBeli): array
    {
        $ids = array_keys($perlu);
        if (! $ids) {
            return [];
        }

        // Per 500 id: daftar IN >= 1000 di MariaDB bisa diam-diam kosong.
        $goods = collect();
        $unitRows = collect();
        foreach (array_chunk($ids, 500) as $bagian) {
            $goods = $goods->concat(DB::table('goods')
                ->leftJoin('types', 'types.id', '=', 'goods.type_id')
                ->leftJoin('distributors', 'distributors.id', '=', 'goods.last_distributor_id')
                ->whereIntegerInRaw('goods.id', $bagian)
                ->get(['goods.id', 'goods.name', 'goods.type_id', 'types.name as type_name', 'goods.base_unit_id',
                    'goods.last_stock', 'goods.last_loading', 'goods.last_distributor_id', 'distributors.name as distributor_name']));

            $unitRows = $unitRows->concat(DB::table('good_units')
                ->join('units', 'units.id', '=', 'good_units.unit_id')
                ->whereIntegerInRaw('good_units.good_id', $bagian)
                ->whereNull('good_units.deleted_at')
                ->orderBy('good_units.id')
                ->get(['good_units.id', 'good_units.good_id', 'good_units.unit_id', 'good_units.buy_price',
                    'good_units.selling_price', 'units.name as unit_name', 'units.quantity as unit_quantity']));
        }
        $goods = $goods->keyBy('id');
        $units = $unitRows->groupBy('good_id');

        $info = [];
        foreach ($perlu as $goodId => $unitIds) {
            $g = $goods[$goodId] ?? null;
            $daftar = $units[$goodId] ?? collect();
            if (! $g || $daftar->isEmpty()) {
                continue;
            }
            $dasar = $daftar->firstWhere('id', $g->base_unit_id)
                ?? $daftar->first(fn ($u) => (float) $u->unit_quantity == 1.0)
                ?? $daftar->first();

            foreach (array_unique(array_map(fn ($u) => (int) $u, $unitIds)) as $unitId) {
                $u = $unitId ? ($daftar->firstWhere('unit_id', $unitId) ?? $dasar) : $dasar;
                $baris = [
                    'good_id' => (int) $g->id,
                    'name'    => \App\Models\Good::formatName($g->type_id ? $g->type_name : null, $g->name),
                    'unit_id' => (int) $u->unit_id,
                    'unit'    => $u->unit_name,
                ];
                if ($denganHargaBeli) {
                    $baris['last_buy'] = $u->buy_price !== null ? (float) $u->buy_price : null;
                }
                $baris += [
                    'sell'                => $u->selling_price !== null ? (float) $u->selling_price : null,
                    'stock'               => (float) $g->last_stock,
                    'last_distributor'    => $g->distributor_name,
                    'last_distributor_id' => $g->last_distributor_id ? (int) $g->last_distributor_id : null,
                    'last_loading'        => $g->last_loading,
                ];
                $info[(int) $g->id][$unitId] = $baris;
            }
        }

        return $info;
    }
}
