<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Pindah laci pada satu tanggal: laci from_key dihitung bersama laci to_key
 * (lihat TutupKasir::petaLaci()). Kunci laci sama dengan kunci di
 * TutupKasir::daftarLaci(), mis. "cashier:15", "admin:1", "laci:1".
 */
class CashDrawerMove extends Model
{
    /** Milik satu toko: lewat model hanya terlihat toko aktif (multi-toko). */
    use \App\Models\Concerns\MilikToko;

    protected $fillable = ['move_date', 'from_key', 'to_key', 'created_by_id'];

    protected $casts = [
        'move_date'     => 'date',
        'created_by_id' => 'integer',
    ];

    private static ?bool $tabelAda = null;

    public static function tabelAda(): bool
    {
        return self::$tabelAda ??= Schema::hasTable('cash_drawer_moves');
    }

    /** Buat tabel kalau belum ada. Hanya dari request GET (lihat CashClosing::pastikanTabel()). */
    public static function pastikanTabel(): bool
    {
        if (self::tabelAda()) {
            return true;
        }
        try {
            (require database_path('migrations/2026_12_22_000001_create_cash_drawer_moves_table.php'))->up();
        } catch (\Throwable $e) {
            report($e);
        }
        self::$tabelAda = null;
        self::lupakanKolomToko();

        return self::tabelAda();
    }

    public function creatorName(): string
    {
        $admin = $this->created_by_id ? \App\Admin::find($this->created_by_id) : null;

        return $admin->name ?? '-';
    }
}
