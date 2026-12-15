<?php

namespace App\Services;

use App\Models\Store;
use Illuminate\Support\Facades\Auth;

/**
 * Toko yang sedang dipakai oleh permintaan ini. Semua data kejadian
 * (transaksi, loading, jurnal, stok, harga) dibaca dan ditulis untuk toko ini.
 *
 * Urutan penentuan:
 *   1. pakai($id, fn): dipaksa untuk satu blok (perintah artisan, alat pemindahan, tes)
 *   2. API Kasir HP/PC: toko milik perangkat (pos_devices.store_id)
 *   3. kasir web: toko milik akun kasir (cashiers.store_id)
 *   4. admin yang terikat toko (admins.store_id diisi, mis. supervisor): toko itu
 *   5. admin semua toko (admins.store_id kosong): pilihan di header, disimpan di session
 *   6. selain itu: toko 1 (NTN)
 *
 * Akun kasir dan admin bisa login bersamaan di satu browser. Akun yang dipakai
 * mengikuti alamat permintaan (lihat guard()): /admin/* hanya akun admin,
 * /cashier/* hanya akun kasir, alamat bersama (/search, /image) kasir lalu admin.
 */
class TokoAktif
{
    public const SESSION = 'toko_aktif';

    public const BAWAAN = 1;

    private static ?int $paksa = null;

    /** @var array<int, Store|null> */
    private static array $cache = [];

    public static function id(): int
    {
        if (self::$paksa !== null) {
            return self::$paksa;
        }

        $request = app()->bound('request') ? request() : null;
        $device  = $request?->attributes->get('pos_device');
        if ($device && $device->store_id) {
            return (int) $device->store_id;
        }

        $guard = self::guard();

        if ($guard === 'cashier') {
            return (int) (Auth::guard('cashier')->user()->store_id ?: self::BAWAAN);
        }

        if ($guard === 'admin') {
            $admin = Auth::guard('admin')->user();
            if ($admin->store_id) {
                return (int) $admin->store_id;
            }

            $pilihan = $request && $request->hasSession() ? (int) $request->session()->get(self::SESSION) : 0;
            if ($pilihan && self::toko($pilihan)?->is_active) {
                return $pilihan;
            }
        }

        return self::BAWAAN;
    }

    /**
     * Akun yang dipakai permintaan ini: 'admin', 'cashier', atau null (tamu).
     * Halaman admin tidak pernah memakai akun kasir dan sebaliknya, supaya
     * owner yang juga login kasir toko lain di browser yang sama tetap
     * bekerja di toko pilihannya di halaman admin.
     */
    public static function guard(): ?string
    {
        $request = app()->bound('request') ? request() : null;

        $urutan = match (true) {
            (bool) $request?->is('admin', 'admin/*')     => ['admin'],
            (bool) $request?->is('cashier', 'cashier/*') => ['cashier'],
            default                                      => ['cashier', 'admin'],
        };

        foreach ($urutan as $guard) {
            if (Auth::guard($guard)->check()) {
                return $guard;
            }
        }

        return null;
    }

    public static function toko(?int $id = null): ?Store
    {
        $id ??= self::id();

        if (! array_key_exists($id, self::$cache)) {
            self::$cache[$id] = Store::find($id);
        }

        return self::$cache[$id];
    }

    public static function nama(): string
    {
        return self::toko()?->name ?? 'Toko ' . self::id();
    }

    /** Admin tanpa toko tetap (owner, admin barang) boleh berpindah toko. */
    public static function bisaPilih(): bool
    {
        if (self::$paksa !== null || self::guard() !== 'admin') {
            return false;
        }

        return ! Auth::guard('admin')->user()->store_id;
    }

    /**
     * Toko pilihan di session untuk admin semua toko, tanpa memandang pakai()
     * (halaman dokumen toko lain); null untuk akun yang terikat satu toko.
     * Dipakai penjaga "toko berganti di tab lain" di layout.
     */
    public static function idSesi(): ?int
    {
        $lama        = self::$paksa;
        self::$paksa = null;

        try {
            return self::bisaPilih() ? self::id() : null;
        } finally {
            self::$paksa = $lama;
        }
    }

    /** Simpan pilihan toko admin di session. */
    public static function pilih(int $id): void
    {
        abort_unless(self::bisaPilih(), 403, 'Akun ini terikat ke satu toko.');
        abort_unless(self::toko($id)?->is_active, 404, 'Toko tidak ditemukan.');

        session([self::SESSION => $id]);
    }

    /** Jalankan $fn untuk toko $id, apa pun akun yang login. */
    public static function pakai(int $id, callable $fn)
    {
        $lama        = self::$paksa;
        self::$paksa = $id;

        try {
            return $fn();
        } finally {
            self::$paksa = $lama;
        }
    }

    /**
     * Toko pemilik dokumen ($tabel berkolom store_id, termasuk yang sudah
     * dihapus) bila berbeda dengan toko aktif; selain itu null. Dipakai untuk
     * mengubah/membatalkan transaksi atau loading toko lain: jalankan ulang
     * di dalam pakai(toko dokumen) supaya jurnal, stok, dan kunci periode
     * yang tersentuh milik toko dokumen itu. Hanya admin semua toko yang
     * boleh menyentuh dokumen toko lain; akun lain mendapat 404 (tahap 3e).
     * Halaman dokumen per id sudah berjalan di toko dokumen lewat middleware
     * toko.dokumen (App\Http\Middleware\TokoDokumen).
     */
    public static function tokoLain(string $tabel, $id): ?int
    {
        $toko = (int) \Illuminate\Support\Facades\DB::table($tabel)->where('id', $id)->value('store_id');
        if (! $toko || $toko === self::id()) {
            return null;
        }

        abort_unless(self::$paksa !== null || self::bisaPilih(), 404, 'Data ini milik toko lain.');

        return $toko;
    }

    /** Untuk tes: lupakan cache nama toko. */
    public static function reset(): void
    {
        self::$paksa = null;
        self::$cache = [];
    }
}
