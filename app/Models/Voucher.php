<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * type "cashback" = potongan rupiah (nominal = rupiah),
 * type "discount" = diskon persen (nominal = persen, max_discount = batas rupiah).
 * Kolom yang kosong (quota, max_per_member, min_purchase, max_discount) = tidak dibatasi.
 * Aturan pemakaiannya ada di App\Services\VoucherService.
 */
class Voucher extends Model
{
    use \App\Models\Concerns\SerializesDatesLegacy;

    use SoftDeletes;

    public const TYPES = [
        'cashback' => 'Potongan rupiah',
        'discount' => 'Diskon persen',
    ];

    protected $fillable = [
        'code', 'name', 'start_period', 'end_period', 'quota', 'max_per_member', 'type', 'nominal',
        'min_purchase', 'max_discount', 'is_valid', 'store_id'
    ];

    /** Kolom store_id (multi-toko): kosong = berlaku di semua toko. */
    public static function punyaKolomToko(): bool
    {
        static $ada = null;

        return $ada ??= \Illuminate\Support\Facades\Schema::hasColumn('vouchers', 'store_id');
    }

    protected $hidden = [
        'created_at', 'updated_at', 'deleted_at',
    ];

    public function isPercent(): bool
    {
        return $this->type === 'discount';
    }

    /** "Potongan Rp 5.000" / "Diskon 10% (maks Rp 20.000)" */
    public function label(): string
    {
        if ($this->isPercent()) {
            $percent = rtrim(rtrim(number_format((float) $this->nominal, 2, ',', '.'), '0'), ',');

            return 'Diskon ' . $percent . '%' . ($this->max_discount > 0 ? ' (maks ' . rupiahShort($this->max_discount) . ')' : '');
        }

        return 'Potongan ' . rupiahShort($this->nominal);
    }

    /** Syarat pemakaian dalam satu kalimat pendek, untuk daftar & kasir. */
    public function rulesText(): string
    {
        $rules = [];
        if ($this->min_purchase > 0) {
            $rules[] = 'min. belanja ' . rupiahShort($this->min_purchase);
        }
        if ($this->max_per_member > 0) {
            $rules[] = 'khusus member, ' . $this->max_per_member . 'x per member';
        }

        return implode(' · ', $rules);
    }
}
