<?php

namespace App\Services;

use App\Models\GoodUnit;
use App\Models\Store;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pesan harga harian untuk grup WA: daftar barang pilihan per toko + harga jual
 * toko itu saat ini. Dipakai halaman Barang > Broadcast Harga WA, halaman publik
 * /harga-wa, dan widget (/api/widget/harga-wa).
 *
 * Isinya hanya harga jual barang yang dipilih (memang untuk disebar), tanpa harga beli.
 */
class BroadcastHarga
{
    public const HEADER_BAWAAN = "*Harga Hari Ini - {toko}*\n{hari}, {tanggal}";
    public const FOOTER_BAWAAN = "Harga bisa berubah sewaktu-waktu.\nTerima kasih 🙏";

    /** Penanda yang bisa dipakai di kalimat pembuka/penutup. */
    public const PENANDA = ['{toko}', '{hari}', '{tanggal}'];

    private const SIMPAN_DETIK = 60;

    public static function siapkan(): void
    {
        if (! Schema::hasTable('price_broadcasts') || ! Schema::hasTable('price_broadcast_items')) {
            (require database_path('migrations/2026_12_24_000001_broadcast_harga.php'))->up();
        }
    }

    public static function pengaturan(int $toko): array
    {
        $row = DB::table('price_broadcasts')->where('store_id', $toko)->first();

        return [
            'header' => $row ? (string) $row->header : self::HEADER_BAWAAN,
            'footer' => $row ? (string) $row->footer : self::FOOTER_BAWAAN,
        ];
    }

    /**
     * Baris daftar beserta nama & harga terkini (harga toko $toko).
     * Barang/satuan yang sudah dihapus dilewati.
     *
     * @return array<int, array{id:int|null, good_unit_id:int|null, label:string, nama:string, harga:float|null, judul:bool}>
     */
    public static function daftar(int $toko): array
    {
        return TokoAktif::pakai($toko, function () use ($toko) {
            $rows = DB::table('price_broadcast_items')->where('store_id', $toko)->orderBy('sort')->orderBy('id')->get();
            $units = GoodUnit::with(['good.type', 'unit'])
                ->whereIn('id', $rows->pluck('good_unit_id')->filter()->unique()->values())
                ->get()->keyBy('id');

            $hasil = [];
            foreach ($rows as $r) {
                if (! $r->good_unit_id) {
                    if (trim((string) $r->label) !== '') {
                        $hasil[] = ['id' => $r->id, 'good_unit_id' => null, 'label' => trim($r->label), 'nama' => trim($r->label), 'harga' => null, 'judul' => true];
                    }
                    continue;
                }
                $unit = $units->get($r->good_unit_id);
                if (! $unit || ! $unit->good || $unit->good->deleted_at) {
                    continue;
                }
                $label = trim((string) $r->label);
                $hasil[] = [
                    'id'           => $r->id,
                    'good_unit_id' => (int) $r->good_unit_id,
                    'label'        => $label,
                    'nama'         => $label !== '' ? $label : self::namaBawaan($unit),
                    'harga'        => (float) $unit->selling_price,
                    'judul'        => false,
                ];
            }

            return $hasil;
        });
    }

    public static function namaBawaan(GoodUnit $unit): string
    {
        return trim($unit->good->getFullName() . ' ' . ($unit->unit->name ?? ''));
    }

    public static function rupiah(float $v): string
    {
        return 'Rp ' . number_format($v, 0, ',', '.');
    }

    /** Teks siap tempel ke WA + daftar barangnya. */
    public static function pesan(int $toko, ?Carbon $tanggal = null): array
    {
        $tanggal ??= Carbon::now('Asia/Jakarta');
        $set = self::pengaturan($toko);
        $daftar = self::daftar($toko);
        $namaToko = (string) (Store::find($toko)->name ?? '');

        $ganti = [
            '{toko}'    => $namaToko,
            '{hari}'    => $tanggal->copy()->locale('id')->translatedFormat('l'),
            '{tanggal}' => $tanggal->copy()->locale('id')->translatedFormat('j F Y'),
        ];

        $baris = [];
        $header = trim(strtr($set['header'], $ganti));
        if ($header !== '') {
            $baris[] = $header;
            $baris[] = '';
        }
        foreach ($daftar as $i => $d) {
            if ($d['judul']) {
                if ($i > 0 && end($baris) !== '') {
                    $baris[] = '';
                }
                $baris[] = '*' . $d['nama'] . '*';
            } else {
                $baris[] = '▪️ ' . $d['nama'] . ' : ' . self::rupiah($d['harga']);
            }
        }
        $footer = trim(strtr($set['footer'], $ganti));
        if ($footer !== '') {
            $baris[] = '';
            $baris[] = $footer;
        }

        return [
            'tanggal' => $tanggal->toDateString(),
            'toko'    => $namaToko,
            'teks'    => implode("\n", $baris),
            'barang'  => array_values(array_map(fn ($d) => ['nama' => $d['nama'], 'harga' => $d['harga']],
                array_filter($daftar, fn ($d) => ! $d['judul']))),
        ];
    }

    /** Untuk halaman publik & widget: disimpan sebentar. */
    public static function pesanTersimpan(int $toko): array
    {
        self::siapkan();
        $hari = Carbon::now('Asia/Jakarta');

        return Cache::remember(self::kunciCache($toko, $hari), self::SIMPAN_DETIK, fn () => self::pesan($toko, $hari));
    }

    /**
     * Ganti seluruh daftar toko ini.
     *
     * @param array<int, array{good_unit_id?:mixed, label?:mixed}> $items
     */
    public static function simpan(int $toko, string $header, string $footer, array $items): void
    {
        DB::transaction(function () use ($toko, $header, $footer, $items) {
            $now = now();
            DB::table('price_broadcasts')->updateOrInsert(['store_id' => $toko],
                ['header' => $header, 'footer' => $footer, 'updated_at' => $now, 'created_at' => $now]);

            DB::table('price_broadcast_items')->where('store_id', $toko)->delete();
            $sort = 0;
            $sah = GoodUnit::whereIn('id', collect($items)->pluck('good_unit_id')->filter()->map(fn ($v) => (int) $v)->unique()->values())
                ->pluck('id')->flip();
            foreach ($items as $it) {
                $gu = (int) ($it['good_unit_id'] ?? 0);
                $label = mb_substr(trim((string) ($it['label'] ?? '')), 0, 150);
                if ($gu ? ! $sah->has($gu) : $label === '') {
                    continue;
                }
                DB::table('price_broadcast_items')->insert([
                    'store_id' => $toko, 'good_unit_id' => $gu ?: null, 'label' => $label !== '' ? $label : null,
                    'sort' => ++$sort, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        });

        Cache::forget(self::kunciCache($toko, Carbon::now('Asia/Jakarta')));
    }

    private static function kunciCache(int $toko, Carbon $hari): string
    {
        return "broadcast-harga:$toko:" . $hari->toDateString();
    }
}
