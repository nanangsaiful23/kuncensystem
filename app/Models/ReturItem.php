<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ReturItem extends Model
{    
    use \App\Models\Concerns\SerializesDatesLegacy;

    use SoftDeletes;

    // Multi-toko 3e: lewat model hanya terlihat data toko aktif; baris baru milik toko aktif.
    use \App\Models\Concerns\MilikToko;
    
    protected $fillable = [
        'good_id', 'good_unit_id', 'last_distributor_id', 'returned_date', 'returned_type',
        'cash_account', 'cash_drawer', 'journal_id', 'good_loading_id',
    ];

    protected $hidden = [
        'created_at', 'updated_at', 'deleted_at',
    ];

    
    /** Akun tempat uang retur ke distributor boleh masuk (kode => nama). */
    public const AKUN_UANG = ['1111' => 'Kas di Tangan', '1112' => 'Kas di Bank', '1113' => 'Kas di Nanang'];

    private static ?bool $kolomKas = null;

    /** Kolom cash_account dkk. sudah ada? (migrasi 2026_12_02_000001) */
    public static function punyaKolomKas(): bool
    {
        return self::$kolomKas ??= \Illuminate\Support\Facades\Schema::hasColumn('retur_items', 'cash_account');
    }

    /**
     * Buat kolomnya kalau belum ada. Hanya dari request GET: ALTER TABLE di
     * MySQL menutup transaksi yang dibuka AtomicRequest untuk POST.
     */
    public static function pastikanKolomKas(): bool
    {
        if (self::punyaKolomKas()) {
            return true;
        }
        try {
            (require database_path('migrations/2026_12_02_000001_add_cash_columns_to_retur_items.php'))->up();
        } catch (\Throwable $e) {
            report($e);
        }
        self::$kolomKas = null;

        return self::punyaKolomKas();
    }

    /** Lupakan hasil cek kolom (tes yang membuat kolomnya sendiri). */
    public static function lupakanKolomKas(): void
    {
        self::$kolomKas = null;
    }

    public function good()
    {
        return $this->belongsTo('App\Models\Good');
    }
    
    public function good_unit()
    {
        return $this->belongsTo('App\Models\GoodUnit');
    }
    
    public function last_distributor()
    {
        return $this->belongsTo('App\Models\Distributor');
    }
}
