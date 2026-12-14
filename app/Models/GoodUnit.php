<?php

namespace App\Models;

use App\Services\HargaToko;
use App\Services\TokoAktif;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Satuan jual sebuah barang (satu untuk semua toko) beserta harganya.
 *
 * Harga per toko (multi-toko tahap 3c), sama polanya dengan stok di Good:
 *   - Toko 1 (NTN): kolom good_units.buy_price / selling_price /
 *     clearance_normal_price, seperti sebelumnya. Baris good_unit_prices
 *     toko 1 ikut ditulis sebagai salinannya.
 *   - Toko lain: good_unit_prices toko itu. Baris yang belum ada (atau
 *     kolomnya kosong) = mengikuti harga toko 1. clearance_normal_price tidak
 *     pernah mengikuti toko 1 (obral milik satu toko).
 * Membaca $unit->buy_price dan mengisi $unit->buy_price = x lalu save()
 * (juga update()/create()/forceFill()) otomatis memakai toko aktif. Query
 * mentah memakai sqlHarga().
 */
class GoodUnit extends Model
{
    use \App\Models\Concerns\SerializesDatesLegacy;

    use SoftDeletes;

    /** Kolom harga yang dipisah per toko. */
    public const KOLOM_HARGA = ['buy_price', 'selling_price', 'clearance_normal_price'];

    protected $fillable = [
        'good_id', 'unit_id', 'buy_price', 'selling_price'
    ];

    protected $hidden = [
        'created_at', 'updated_at', 'deleted_at', 'harga_toko_id', 'harga_per_toko',
    ];

    /** Harga toko lain yang diisi tapi belum disimpan: [kolom => nilai]. */
    protected array $hargaBaru = [];

    /** Baris good_unit_prices yang sudah dibaca, per toko (false = tidak ada). */
    protected array $hargaCache = [];

    protected static function booted(): void
    {
        static::saved(function (self $unit) {
            if (! HargaToko::tabelAda()) {
                $unit->hargaBaru = [];

                return;
            }

            if ($unit->wasRecentlyCreated || $unit->wasChanged(self::KOLOM_HARGA)) {
                HargaToko::cerminToko1($unit);
            }

            if ($unit->hargaBaru) {
                HargaToko::simpan($unit, tokoAktif(), $unit->hargaBaru);
                $unit->hargaBaru = [];
                $unit->lupakanHarga();
            }
        });
    }

    /** Semua baris harga per toko (untuk eager load: with('hargaPerToko')). */
    public function hargaPerToko()
    {
        return $this->hasMany(GoodUnitPrice::class);
    }

    /**
     * Ekspresi SQL harga $kolom untuk satuan beralias $gu di toko $storeId
     * (bawaan toko aktif), untuk select/where/SUM di query mentah. Toko 1:
     * kolom good_units; toko lain: good_unit_prices dengan cadangan harga
     * toko 1 (kecuali clearance_normal_price).
     */
    public static function sqlHarga(string $kolom, string $gu = 'good_units', ?int $storeId = null): string
    {
        if (! in_array($kolom, self::KOLOM_HARGA, true)) {
            throw new \InvalidArgumentException("Bukan kolom harga: $kolom");
        }

        $storeId = (int) ($storeId ?? tokoAktif());
        if ($storeId === TokoAktif::BAWAAN || ! HargaToko::tabelAda()) {
            return "$gu.$kolom";
        }

        $sub = "(SELECT gup_h.$kolom FROM good_unit_prices gup_h WHERE gup_h.good_unit_id = $gu.id AND gup_h.store_id = $storeId)";

        return match ($kolom) {
            'clearance_normal_price' => $sub,
            // Mengikuti harga normal NTN, bukan harga obral NTN.
            'selling_price' => "COALESCE($sub, " . HargaToko::sqlJualToko1($gu) . ')',
            default => "COALESCE($sub, $gu.$kolom)",
        };
    }

    /**
     * Kolom harga toko (dengan nama kolom lama) untuk select model GoodUnit,
     * ditambah penanda harga_toko_id supaya accessor tidak membaca ulang.
     *
     * @return list<\Illuminate\Contracts\Database\Query\Expression>
     */
    public static function kolomHargaToko(string $gu = 'good_units', ?int $storeId = null): array
    {
        $storeId = (int) ($storeId ?? tokoAktif());
        $kolom = [];
        foreach (self::KOLOM_HARGA as $k) {
            $kolom[] = \Illuminate\Support\Facades\DB::raw(self::sqlHarga($k, $gu, $storeId) . " AS $k");
        }
        $kolom[] = \Illuminate\Support\Facades\DB::raw("$storeId AS harga_toko_id");

        return $kolom;
    }

    /** Harga toko 1 (kolom good_units), apa pun toko aktifnya. */
    public function hargaToko1(string $kolom)
    {
        return $this->attributes[$kolom] ?? null;
    }

    /** Lupakan harga toko yang sudah dibaca (sesudah harga diubah dari luar model). */
    public function lupakanHarga(): void
    {
        $this->hargaCache = [];
        $this->unsetRelation('hargaPerToko');
    }

    private function bacaHarga(string $kolom, $value)
    {
        $toko = tokoAktif();
        if ($toko === TokoAktif::BAWAAN || ! HargaToko::tabelAda()) {
            return $value;
        }
        if (array_key_exists($kolom, $this->hargaBaru)) {
            return $this->hargaBaru[$kolom];
        }
        if (array_key_exists('harga_toko_id', $this->attributes) && (int) $this->attributes['harga_toko_id'] === $toko) {
            return $value;
        }
        if (! $this->exists) {
            return $kolom === 'clearance_normal_price' ? null : $value;
        }

        if ($this->relationLoaded('hargaPerToko')) {
            $row = $this->getRelation('hargaPerToko')->firstWhere('store_id', $toko);
        } else {
            if (! array_key_exists($toko, $this->hargaCache)) {
                $this->hargaCache[$toko] = GoodUnitPrice::where('good_unit_id', $this->getKey())->where('store_id', $toko)->first() ?? false;
            }
            $row = $this->hargaCache[$toko] ?: null;
        }

        $nilai = $row?->getAttribute($kolom);

        return match ($kolom) {
            'clearance_normal_price' => $nilai,
            'selling_price' => $nilai ?? $this->attributes['clearance_normal_price'] ?? $value,
            default => $nilai ?? $value,
        };
    }

    private function isiHarga(string $kolom, $value): void
    {
        $toko = HargaToko::tabelAda() ? tokoAktif() : TokoAktif::BAWAAN;
        if ($toko !== TokoAktif::BAWAAN) {
            // Harga toko ini disimpan ke good_unit_prices saat save().
            $this->hargaBaru[$kolom] = $value;
            if ($this->exists) {
                return;
            }
            // Satuan baru: harganya juga menjadi harga awal toko 1.
            if ($kolom === 'clearance_normal_price') {
                return;
            }
        }

        $this->attributes[$kolom] = $value;
    }

    public function getBuyPriceAttribute($value)
    {
        return $this->bacaHarga('buy_price', $value);
    }

    public function getSellingPriceAttribute($value)
    {
        return $this->bacaHarga('selling_price', $value);
    }

    public function getClearanceNormalPriceAttribute($value)
    {
        return $this->bacaHarga('clearance_normal_price', $value);
    }

    public function setBuyPriceAttribute($value): void
    {
        $this->isiHarga('buy_price', $value);
    }

    public function setSellingPriceAttribute($value): void
    {
        $this->isiHarga('selling_price', $value);
    }

    public function setClearanceNormalPriceAttribute($value): void
    {
        $this->isiHarga('clearance_normal_price', $value);
    }

    public function good()
    {
        return $this->belongsTo('App\Models\Good');
    }

    public function unit()
    {
        return $this->belongsTo('App\Models\Unit');
    }
}
