<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

use App\Models\Account;

class Journal extends Model
{    
    use \App\Models\Concerns\SerializesDatesLegacy;

    use SoftDeletes;

    /**
     * Semua baca/tulis jurnal lewat model hanya melihat jurnal toko aktif:
     * laporan, Daftar Jurnal, dan pencarian jurnal harian (penjualan tunai,
     * HPP, piutang) yang ditambah per transaksi. Operasi pada dokumen toko
     * lain dijalankan di dalam TokoAktif::pakai(toko dokumen). Query mentah
     * DB::table('journals') menyaring store_id sendiri.
     */
    use \App\Models\Concerns\MilikToko;
    
    protected $fillable = [
        'type', 'type_id', 'journal_date', 'name', 'debit_account_id', 'debit', 'credit_account_id', 'credit'
    ];

    protected $hidden = [
        'created_at', 'updated_at', 'deleted_at',
    ];


    private static ?bool $kolomPembuat = null;

    /** Kolom created_by_role/created_by_id sudah ada? (dibuat oleh migrasi Tutup Kasir) */
    public static function punyaKolomPembuat(): bool
    {
        return self::$kolomPembuat ??= \Illuminate\Support\Facades\Schema::hasColumn('journals', 'created_by_role');
    }

    /** Lupakan hasil cek kolom (setelah kolomnya baru dibuat). */
    public static function lupakanKolomPembuat(): void
    {
        self::$kolomPembuat = null;
    }

    /**
     * Jenis jurnal yang type_id-nya menunjuk dokumen bertoko: tokonya ikut
     * dokumen itu. Hanya dokumen yang store_id-nya sudah diisi kode (stok
     * opname belum: masih bawaan 1 sampai tahap 3e, jadi pakai toko aktif).
     */
    private const INDUK = [
        'good_loading'          => 'good_loadings',
        'good_loading_rounding' => 'good_loadings',
        'transaction'           => 'transactions',
        'cash_adjustment'       => 'cash_closings',
        'cash_draw'             => 'cash_closings',
    ];

    /**
     * Toko jurnal baru: toko dokumen induknya (loading, transaksi transfer,
     * tutup kasir) bila type_id menunjuk ke sana, selain itu
     * toko aktif (jurnal manual, jurnal harian penjualan tunai, biaya, dll.).
     */
    public static function tokoUntuk(?string $type, $typeId): int
    {
        static $berkolom = [];
        $tabel = self::INDUK[$type] ?? null;
        if ($tabel && $typeId && ($berkolom[$tabel] ??= \Illuminate\Support\Facades\Schema::hasColumn($tabel, 'store_id'))) {
            $toko = \Illuminate\Support\Facades\DB::table($tabel)->where('id', $typeId)->value('store_id');
            if ($toko) {
                return (int) $toko;
            }
        }

        return tokoAktif();
    }

    public function tokoBaru(): int
    {
        return self::tokoUntuk($this->type, $this->type_id);
    }

    protected static function booted(): void
    {
        // Catat akun yang menginput (admin/kasir yang login). Dipakai panduan per
        // laci di Tutup Kasir. API Kasir HP tidak punya login web: dibiarkan kosong.
        static::creating(function (Journal $journal) {
            if ($journal->created_by_role !== null || ! \Auth::hasUser() || ! self::punyaKolomPembuat()) {
                return;
            }
            $user = \Auth::user();
            if ($user instanceof \App\Cashier || $user instanceof \App\Admin) {
                $journal->created_by_role = $user instanceof \App\Cashier ? 'cashier' : 'admin';
                $journal->created_by_id   = $user->id;
            }
        });

        // Closed periods (tutup buku) may not change; see PeriodLock.
        static::saving(function (Journal $journal) {
            \App\Services\PeriodLock::assertOpen([$journal->journal_date, $journal->exists ? $journal->getOriginal('journal_date') : null]);
        });
        static::deleting(fn (Journal $journal) => \App\Services\PeriodLock::assertOpen([$journal->getOriginal('journal_date')]));
        static::restoring(fn (Journal $journal) => \App\Services\PeriodLock::assertOpen([$journal->journal_date]));
    }

    /**
     * Biaya Lain (jurnal %_payment%) pada rentang tanggal, sama persis dengan
     * daftar di menu Biaya Lain dan "Total biaya lain" di Resume Transaksi
     * Total: owner (superadmin) melihat semua biaya lain (termasuk akun lain
     * seperti 5221 Biaya Charity); admin/kasir lain hanya 5220 Biaya Operasional
     * Toko & 5225 Biaya dapur & pasar yang dibayar dari Kas di Tangan.
     */
    public static function queryBiayaLain(string $start_date, string $end_date)
    {
        if (isSuperadmin()) {
            // journal_date bertipe DATE: whereBetween memakai index (whereDate tidak).
            return self::where('type', 'like', '%_payment%')
                       ->whereBetween('journals.journal_date', [$start_date, $end_date]);
        }

        return self::join('accounts', 'accounts.id', 'journals.debit_account_id')
                   ->whereRaw('(accounts.code = "5220" OR accounts.code = "5225") AND journals.credit_account_id = 1')
                   ->where('journals.type', 'like', '%_payment%')
                   ->whereBetween('journals.journal_date', [$start_date, $end_date]);
    }

    public function debit_account()
    {
        return Account::find($this->debit_account_id);
    }

    public function credit_account()
    {
        return Account::find($this->credit_account_id);
    }
}
