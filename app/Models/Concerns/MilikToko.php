<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * Data milik satu toko (multi-toko tahap 3b): lewat model hanya terlihat
 * baris toko aktif, dan baris baru diisi toko aktif (atau tokoBaru()).
 *
 * Tabel yang dibuat belakangan dari migrasi lama (mis. lewat pastikanTabel())
 * bisa belum punya kolom store_id; selama kolomnya belum ada, trait ini diam.
 */
trait MilikToko
{
    /** @var array<string, bool> */
    private static array $punyaKolomToko = [];

    public static function bootMilikToko(): void
    {
        static::addGlobalScope('toko', function (Builder $q) {
            $model = $q->getModel();
            if ($model::punyaKolomToko()) {
                // toko aktif, atau semua toko di dalam TokoAktif::semua() (laporan gabungan)
                \App\Services\TokoAktif::saring($q, $model->qualifyColumn('store_id'));
            }
        });

        static::creating(function ($model) {
            if (! $model->store_id && $model::punyaKolomToko()) {
                $model->store_id = $model->tokoBaru();
            }
        });
    }

    public static function punyaKolomToko(): bool
    {
        $tabel = (new static())->getTable();

        return self::$punyaKolomToko[$tabel] ??= Schema::hasTable($tabel) && Schema::hasColumn($tabel, 'store_id');
    }

    /** Lupakan hasil cek kolom (sesudah tabel dibuat ulang, mis. di tes). */
    public static function lupakanKolomToko(): void
    {
        self::$punyaKolomToko = [];
    }

    /** Toko untuk baris baru; bawaannya toko aktif. */
    public function tokoBaru(): int
    {
        return tokoAktif();
    }
}
