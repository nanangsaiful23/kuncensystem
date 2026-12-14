<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * HP kasir yang boleh memakai API /api/pos/v1 (lihat docs/rancangan-kasir-hp-tahap1.md).
 * Token asli hanya disimpan di HP; di sini hanya hash SHA-256-nya.
 */
class PosDevice extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'code', 'is_active', 'menus', 'cashier_id', 'created_by',
    ];

    /**
     * Menu yang bisa ditampilkan di aplikasi (kolom menus, dipisah koma). Perangkat yang
     * sudah ada sebelum kolom ini dibuat = 'kasir'. HP baru bawaannya hanya Absen.
     */
    public const MENU = [
        'kasir' => 'Kasir',
        'absen' => 'Absen',
    ];

    public const MENU_BAWAAN_HP = ['absen'];
    public const MENU_BAWAAN_PC = ['kasir'];

    /** Daftar menu perangkat ini, mis. ['kasir', 'absen']. */
    public function daftarMenu(): array
    {
        $menus = $this->menus ?? 'kasir'; // kolom belum ada = perangkat kasir lama

        return array_values(array_intersect(array_keys(self::MENU), array_map('trim', explode(',', $menus))));
    }

    public function punyaMenu(string $menu): bool
    {
        return in_array($menu, $this->daftarMenu(), true);
    }

    /** Simpan daftar menu (urutan mengikuti MENU, yang tidak dikenal dibuang). */
    public function aturMenu(array $menus): void
    {
        $this->menus = implode(',', array_values(array_intersect(array_keys(self::MENU), $menus)));
    }

    public function isPc(): bool
    {
        return str_starts_with((string) $this->code, 'PC');
    }

    /** Pegawai pemilik HP pribadi (untuk absen). */
    public function owner()
    {
        return $this->belongsTo(\App\Cashier::class, 'cashier_id');
    }

    protected $hidden = [
        'token_hash', 'pair_code',
    ];

    protected $casts = [
        'is_active'        => 'boolean',
        'pair_expires_at'  => 'datetime',
        'last_seen_at'     => 'datetime',
        'last_sync_at'     => 'datetime',
        'store_changed_at' => 'datetime',
    ];

    private static ?bool $kolomGantiToko = null;

    protected static function booted(): void
    {
        // Toko perangkat diganti: catat waktunya, supaya tarikan katalog berikutnya
        // dijawab penuh (lihat tokoDigantiSejak()).
        static::updating(function (PosDevice $device) {
            if ($device->isDirty('store_id') && self::kolomGantiTokoAda()) {
                $device->store_changed_at = now();
            }
        });
    }

    /** Kolom store_changed_at sudah ada? (migrasi 2026_12_14_000001) */
    public static function kolomGantiTokoAda(): bool
    {
        return self::$kolomGantiToko ??= Schema::hasColumn('pos_devices', 'store_changed_at');
    }

    /** Toko pemilik perangkat: katalog dan transaksinya mengikuti toko ini (App\Services\TokoAktif). */
    public function toko()
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    /**
     * Toko perangkat diganti sesudah $since (Y-m-d H:i:s, zona aplikasi, dari ?since=)?
     * Kalau ya, data barang di perangkat masih berisi harga dan stok toko lama.
     */
    public function tokoDigantiSejak(?string $since): bool
    {
        return $since !== null && $this->store_changed_at !== null
            && $this->store_changed_at->format('Y-m-d H:i:s') > $since;
    }

    /** Data toko untuk aplikasi Kasir HP/PC (respons pasang & ping). */
    public function dataToko(): ?array
    {
        $toko = $this->store_id ? \App\Services\TokoAktif::toko((int) $this->store_id) : null;

        return $toko ? [
            'id'             => (int) $toko->id,
            'code'           => $toko->code,
            'name'           => $toko->name,
            'address'        => $toko->address,
            'phone'          => $toko->phone,
            'receipt_footer' => $toko->receipt_footer,
        ] : null;
    }

    public const PAIR_MINUTES = 15;

    public static function tabelAda(): bool
    {
        return Schema::hasTable('pos_devices') && Schema::hasTable('pos_sync_rejects')
            && Schema::hasColumn('transactions', 'client_uuid');
    }

    /**
     * Buat tabel kalau belum ada. Hanya dari request GET: CREATE/ALTER TABLE
     * di MySQL menutup transaksi yang dibuka AtomicRequest untuk POST.
     */
    public static function pastikanTabel(): bool
    {
        if (! self::tabelAda()) {
            try {
                (require database_path('migrations/2026_11_23_000001_create_kasir_hp_tables.php'))->up();
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return self::tabelAda();
    }

    /** Kolom menu & pemilik sudah ada? Dibuat lewat \App\Cashier::pastikanKolom(). */
    public static function kolomMenuAda(): bool
    {
        return Schema::hasColumn('pos_devices', 'menus');
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Kode nota berikutnya: HP1, HP2, ... untuk HP Android, PC1, PC2, ... untuk aplikasi Kasir PC
     * (termasuk yang sudah dihapus, supaya tidak dipakai ulang).
     */
    public static function nextCode(string $prefix = 'HP'): string
    {
        $prefix = $prefix === 'PC' ? 'PC' : 'HP';
        $n = 1;
        foreach (self::withTrashed()->pluck('code') as $code) {
            if (preg_match('/^' . $prefix . '(\d+)$/', $code, $m)) {
                $n = max($n, (int) $m[1] + 1);
            }
        }

        return $prefix . $n;
    }

    /** Kode pasang baru (6 angka), berlaku PAIR_MINUTES menit. Token lama tetap berlaku sampai HP memasang ulang. */
    public function newPairCode(): string
    {
        do {
            $code = (string) random_int(100000, 999999);
        } while (self::where('pair_code', $code)->where('id', '!=', $this->id)->exists());

        $this->pair_code       = $code;
        $this->pair_expires_at = now()->addMinutes(self::PAIR_MINUTES);
        $this->save();

        return $code;
    }

    /** Tukar kode pasang dengan token baru. Mengembalikan token asli (hanya sekali). */
    public function issueToken(): string
    {
        $token = Str::random(48);

        $this->token_hash      = self::hashToken($token);
        $this->pair_code       = null;
        $this->pair_expires_at = null;
        $this->last_seen_at    = now();
        $this->save();

        return $token;
    }

    public function rejects()
    {
        return $this->hasMany(PosSyncReject::class);
    }
}
