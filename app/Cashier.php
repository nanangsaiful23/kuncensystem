<?php

namespace App;

use App\Notifications\CashierResetPassword;
use Illuminate\Notifications\Notifiable;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Cashier extends Authenticatable
{
    use \App\Models\Concerns\SerializesDatesLegacy;

    use Notifiable;

    /**
     * Tambahan rahasia di belakang password sebelum di-hash/dicek (sama untuk login web kasir dan
     * login Kasir HP/PC). Password di tabel cashiers = bcrypt(password . PASSWORD_SUFFIX).
     */
    public const PASSWORD_SUFFIX = 'k&4z~1e1R*';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'name', 'jenis', 'email', 'password', 'is_active', 'color'
    ];

    /**
     * Jenis pegawai (kolom cashiers.jenis). Hanya 'kasir' yang boleh login kasir web /
     * Kasir HP / Kasir PC. 'non_kasir' (gudang, sopir, ...) hanya untuk absensi; akunnya
     * tanpa email & password.
     */
    public const JENIS = [
        'kasir'     => 'Kasir',
        'non_kasir' => 'Non-kasir',
    ];

    private static ?bool $kolomJenis = null;

    /** Kolom jenis sudah ada? (dibuat otomatis saat halaman Pegawai / Kasir HP dibuka). */
    public static function kolomJenisAda(): bool
    {
        return self::$kolomJenis ??= \Illuminate\Support\Facades\Schema::hasColumn('cashiers', 'jenis');
    }

    public static function lupakanKolom(): void
    {
        self::$kolomJenis = null;
        self::$tabelToko  = null;
    }

    /**
     * Buat kolom pegawai (cashiers.jenis, pos_devices.menus/cashier_id) dan tabel
     * toko tambahan (cashier_stores) kalau belum ada.
     * Hanya dari request GET: ALTER TABLE di MySQL menutup transaksi AtomicRequest untuk POST.
     */
    public static function pastikanKolom(): bool
    {
        self::lupakanKolom();
        if (! self::tabelTokoAda()) {
            try {
                (require database_path('migrations/2026_12_21_000001_add_cashier_stores.php'))->up();
            } catch (\Throwable $e) {
                report($e);
            }
            self::$tabelToko = null;
        }
        $sudah = self::kolomJenisAda()
            && (! \Illuminate\Support\Facades\Schema::hasTable('pos_devices')
                || \Illuminate\Support\Facades\Schema::hasColumn('pos_devices', 'menus'));
        if ($sudah) {
            return true;
        }
        try {
            (require database_path('migrations/2026_12_06_000003_add_pegawai_and_device_menus.php'))->up();
        } catch (\Throwable $e) {
            report($e);
        }
        self::lupakanKolom();

        return self::kolomJenisAda();
    }

    /** Perangkat (HP pribadi) milik pegawai ini. */
    public function devices()
    {
        return $this->hasMany(\App\Models\PosDevice::class, 'cashier_id');
    }

    private static ?bool $tabelToko = null;

    /** @var array{0:int, 1:int[]}|null [store_id saat dihitung, hasil tokoIds()] */
    private ?array $tokoIdsCache = null;

    /** Lupakan hasil tokoIds() sesudah toko tambahan diubah. */
    public function lupakanToko(): void
    {
        $this->tokoIdsCache = null;
    }

    /** Tabel toko tambahan pegawai (cashier_stores) sudah ada? */
    public static function tabelTokoAda(): bool
    {
        return self::$tabelToko ??= \Illuminate\Support\Facades\Schema::hasTable('cashier_stores');
    }

    /** Toko tambahan (selain toko utama cashiers.store_id) tempat pegawai ini juga bekerja. */
    public function tokoTambahan()
    {
        return $this->belongsToMany(\App\Models\Store::class, 'cashier_stores', 'cashier_id', 'store_id');
    }

    /**
     * Semua toko pegawai ini: toko utama dulu, lalu toko tambahan (urut id).
     * Toko nonaktif ikut di sini; penyaringan toko aktif di TokoAktif.
     *
     * @return int[]
     */
    public function tokoIds(): array
    {
        if ($this->tokoIdsCache !== null && $this->tokoIdsCache[0] === (int) $this->store_id) {
            return $this->tokoIdsCache[1];
        }
        $ids = [(int) ($this->store_id ?: \App\Services\TokoAktif::BAWAAN)];
        if (self::tabelTokoAda() && $this->exists) {
            $tambahan = \Illuminate\Support\Facades\DB::table('cashier_stores')
                ->where('cashier_id', $this->id)->orderBy('store_id')->pluck('store_id')->map(fn ($id) => (int) $id);
            $ids = array_values(array_unique(array_merge($ids, $tambahan->all())));
        }
        // Disimpan sepanjang umur objek (satu permintaan): TokoAktif::id() dipanggil berkali-kali.
        $this->tokoIdsCache = [(int) $this->store_id, $ids];

        return $ids;
    }

    /** Pegawai ini boleh bekerja (berjualan) di toko $storeId? */
    public function bolehDiToko(int $storeId): bool
    {
        return in_array($storeId, $this->tokoIds(), true);
    }

    /** Hanya akun kasir (non-kasir tidak muncul di pilihan kasir/laci/user). */
    public function scopeKasir($query)
    {
        return self::kolomJenisAda() ? $query->where('jenis', 'kasir') : $query;
    }

    public function isKasir(): bool
    {
        return ($this->jenis ?? 'kasir') === 'kasir';
    }

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password', 'remember_token',
    ];

    /**
     * Send the password reset notification.
     *
     * @param  string  $token
     * @return void
     */
    public function sendPasswordResetNotification($token)
    {
        $this->notify(new CashierResetPassword($token));
    }
}
