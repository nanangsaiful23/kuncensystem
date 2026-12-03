<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nama barang di nota distributor yang sudah pernah dicocokkan ke barang di
 * sistem (tabel distributor_good_aliases, migrasi 2026_12_03_000001).
 *
 * Alias dibuat/diperbarui hanya saat loading DISIMPAN (simpanDariLoading):
 * baris yang diisi lewat window.ntnLoading.fill() membawa nama nota-nya, dan
 * pemilik yang menekan Simpan dianggap sudah mengonfirmasi pasangannya.
 * Dipakai oleh GET /admin/api/loading-match (App\Services\PencocokanLoading).
 */
class DistributorGoodAlias extends Model
{
    protected $table = 'distributor_good_aliases';

    protected $fillable = [
        'distributor_id', 'alias_name', 'alias_code', 'good_id', 'unit_id', 'unit_qty', 'nota_qty',
        'is_active', 'inactive_reason', 'used_count', 'last_good_loading_id', 'confirmed_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'unit_qty'  => 'float',
        'nota_qty'  => 'float',
    ];

    public const NONAKTIF_DISCONTINUE = 'discontinue';
    public const NONAKTIF_MANUAL      = 'manual';

    private static ?bool $tabelAda = null;
    private static ?bool $kolomNotaQty = null;

    public function good()
    {
        return $this->belongsTo(Good::class)->withTrashed();
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function distributor()
    {
        return $this->belongsTo(Distributor::class);
    }

    /** "  Nano  nano milky\tcoklat " → "NANO NANO MILKY COKLAT" */
    public static function rapikanNama(?string $nama): string
    {
        $nama = preg_replace('/\s+/u', ' ', trim((string) $nama));

        return mb_substr(mb_strtoupper($nama, 'UTF-8'), 0, 191, 'UTF-8');
    }

    /** Kode distributor: huruf besar, hanya huruf & angka ("nn-01" = "NN 01" = "NN01"). Kosong = null. */
    public static function rapikanKode(?string $kode): ?string
    {
        $kode = mb_strtoupper(preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $kode), 'UTF-8');

        return $kode === '' ? null : mb_substr($kode, 0, 64, 'UTF-8');
    }

    public static function punyaTabel(): bool
    {
        return self::$tabelAda ??= Schema::hasTable('distributor_good_aliases');
    }

    /** Kolom nota_qty (migrasi 2026_12_03_000003) sudah ada? */
    public static function punyaNotaQty(): bool
    {
        return self::$kolomNotaQty ??= self::punyaTabel() && Schema::hasColumn('distributor_good_aliases', 'nota_qty');
    }

    /**
     * Buat tabelnya kalau belum ada. Hanya dari request GET: CREATE TABLE di
     * MySQL menutup transaksi yang dibuka AtomicRequest untuk POST.
     */
    public static function pastikanTabel(): bool
    {
        if (! self::punyaTabel()) {
            try {
                (require database_path('migrations/2026_12_03_000001_create_distributor_good_aliases_table.php'))->up();
            } catch (\Throwable $e) {
                report($e);
            }
            self::lupakanTabel();
        }
        if (self::punyaTabel() && ! self::punyaNotaQty()) {
            try {
                (require database_path('migrations/2026_12_03_000003_add_nota_qty_to_distributor_good_aliases.php'))->up();
            } catch (\Throwable $e) {
                report($e);
            }
            self::$kolomNotaQty = null;
        }

        return self::punyaTabel();
    }

    /** Lupakan hasil cek tabel (tes yang membuat tabelnya sendiri). */
    public static function lupakanTabel(): void
    {
        self::$tabelAda = null;
        self::$kolomNotaQty = null;
    }

    /**
     * Alias yang barangnya discontinue/terhapus dimatikan (bukan dihapus), dan
     * yang dimatikan karena itu dihidupkan lagi kalau barangnya aktif lagi.
     * Alias yang dimatikan manual tidak disentuh.
     */
    public static function sinkronStatusBarang(): void
    {
        if (! self::punyaTabel()) {
            return;
        }

        DB::update("UPDATE distributor_good_aliases a JOIN goods g ON g.id = a.good_id
            SET a.is_active = 0, a.inactive_reason = ?, a.updated_at = NOW()
            WHERE a.is_active = 1 AND (g.is_discontinued = 1 OR g.deleted_at IS NOT NULL)", [self::NONAKTIF_DISCONTINUE]);

        DB::update("UPDATE distributor_good_aliases a JOIN goods g ON g.id = a.good_id
            SET a.is_active = 1, a.inactive_reason = NULL, a.updated_at = NOW()
            WHERE a.is_active = 0 AND a.inactive_reason = ? AND g.is_discontinued = 0 AND g.deleted_at IS NULL", [self::NONAKTIF_DISCONTINUE]);
    }

    /**
     * Simpan alias dari baris loading yang membawa nama nota (input
     * nota_names[], nota_codes[], nota_unit_qtys[], nota_qtys[] sejajar dengan
     * names[] dan units[]): "nota_qtys satuan nota = nota_unit_qtys satuan
     * loading". Mengembalikan jumlah alias yang dibuat/diperbarui.
     */
    public static function simpanDariLoading(GoodLoading $loading, array $data, ?int $adminId): int
    {
        if (! self::punyaTabel() || ! $loading->distributor_id || empty($data['nota_names']) || ! is_array($data['nota_names'])) {
            return 0;
        }

        $jumlah = 0;
        foreach ($data['nota_names'] as $i => $namaNota) {
            $nama   = self::rapikanNama($namaNota);
            $goodId = (int) ($data['names'][$i] ?? 0);
            if ($nama === '' || $goodId <= 0) {
                continue;
            }

            $unitId  = (int) ($data['units'][$i] ?? 0) ?: null;
            $isi     = (float) parseNumber($data['nota_unit_qtys'][$i] ?? null);
            $per     = (float) parseNumber($data['nota_qtys'][$i] ?? null);
            $kode    = self::rapikanKode($data['nota_codes'][$i] ?? null);

            $alias = self::firstOrNew(['distributor_id' => $loading->distributor_id, 'alias_name' => $nama]);
            $baru  = ! $alias->exists;

            $alias->good_id         = $goodId;
            $alias->unit_id         = $unitId;
            $alias->unit_qty        = $isi > 0 ? $isi : 1;
            if (self::punyaNotaQty()) {
                $alias->nota_qty = $per > 0 ? $per : 1;
            }
            $alias->alias_code      = $kode ?? $alias->alias_code;
            $alias->is_active       = true;
            $alias->inactive_reason = null;
            $alias->confirmed_by    = $adminId;
            if ($baru || $alias->last_good_loading_id != $loading->id) {
                $alias->used_count = (int) $alias->used_count + 1;   // simpan ganda loading yang sama tidak dihitung dua kali
            }
            $alias->last_good_loading_id = $loading->id;
            $alias->save();
            $jumlah++;
        }

        return $jumlah;
    }
}
