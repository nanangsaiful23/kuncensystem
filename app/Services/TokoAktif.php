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
 *   3. kasir web: toko pilihan di header (session, hanya toko pegawai itu:
 *      toko utama cashiers.store_id + toko tambahan cashier_stores), selain itu toko utama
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

    /** Pilihan toko kasir web; terpisah dari admin karena keduanya bisa login di satu browser. */
    public const SESSION_KASIR = 'toko_aktif_kasir';

    public const BAWAAN = 1;

    private static ?int $paksa = null;

    /** @var list<int>|null toko yang digabung di dalam semua() */
    private static ?array $semua = null;

    /** @var array<int, Store|null> */
    private static array $cache = [];

    public static function id(): int
    {
        if (self::$paksa !== null) {
            return self::$paksa;
        }
        if (self::$semua !== null) {
            // Laporan gabungan: kode yang masih memakai satu toko harus pakai ids()/saring(),
            // atau dihitung per toko lewat pakai(). Lebih baik gagal daripada angka satu toko.
            throw new \LogicException('Laporan semua toko: toko tunggal tidak tersedia, pakai TokoAktif::ids().');
        }

        $request = app()->bound('request') ? request() : null;
        $device  = $request?->attributes->get('pos_device');
        if ($device && $device->store_id) {
            return (int) $device->store_id;
        }

        $guard = self::guard();

        if ($guard === 'cashier') {
            $kasir   = Auth::guard('cashier')->user();
            $utama   = (int) ($kasir->store_id ?: self::BAWAAN);
            $pilihan = $request && $request->hasSession() ? (int) $request->session()->get(self::SESSION_KASIR) : 0;
            if ($pilihan && $pilihan !== $utama && $kasir->bolehDiToko($pilihan) && self::toko($pilihan)?->is_active) {
                return $pilihan;
            }

            return $utama;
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

    /**
     * Admin semua toko (owner, admin barang): boleh berpindah toko DAN menyentuh
     * dokumen/laporan toko lain. Kasir dengan beberapa toko TIDAK termasuk (lihat bisaGanti()).
     */
    public static function bisaPilih(): bool
    {
        if (self::$paksa !== null || self::guard() !== 'admin') {
            return false;
        }

        return ! Auth::guard('admin')->user()->store_id;
    }

    /**
     * Toko yang bisa dipilih di header: semua toko aktif untuk admin semua toko,
     * toko aktif milik pegawai untuk kasir web. Kosong untuk akun satu toko.
     *
     * @return \Illuminate\Support\Collection<int, Store>
     */
    public static function pilihanToko(): \Illuminate\Support\Collection
    {
        if (self::$paksa !== null) {
            return collect();
        }
        if (self::bisaPilih()) {
            return Store::aktif();
        }
        if (self::guard() === 'cashier') {
            $ids  = Auth::guard('cashier')->user()->tokoIds();
            $toko = Store::aktif()->whereIn('id', $ids)->values();

            return $toko->count() > 1 ? $toko : collect();
        }

        return collect();
    }

    /** Pilihan toko di header ditampilkan? (admin semua toko, atau kasir yang bekerja di beberapa toko) */
    public static function bisaGanti(): bool
    {
        return self::pilihanToko()->count() > 1;
    }

    /** Nama route untuk menyimpan pilihan toko, sesuai akun permintaan ini. */
    public static function ruteGanti(): string
    {
        return self::guard() === 'cashier' ? 'cashier.toko-aktif' : 'admin.toko-aktif';
    }

    /**
     * Toko pilihan di session untuk akun yang bisa berganti toko, tanpa memandang pakai()
     * (halaman dokumen toko lain); null untuk akun yang terikat satu toko.
     * Dipakai penjaga "toko berganti di tab lain" di layout.
     */
    public static function idSesi(): ?int
    {
        $lama        = self::$paksa;
        self::$paksa = null;

        try {
            return self::bisaGanti() ? self::id() : null;
        } finally {
            self::$paksa = $lama;
        }
    }

    /** Simpan pilihan toko (admin semua toko, atau kasir web dengan beberapa toko) di session. */
    public static function pilih(int $id): void
    {
        $pilihan = self::pilihanToko();
        abort_unless($pilihan->count() > 1, 403, 'Akun ini terikat ke satu toko.');
        abort_unless($pilihan->contains('id', $id), 404, 'Toko tidak ditemukan atau bukan toko akun ini.');

        session([(self::guard() === 'cashier' ? self::SESSION_KASIR : self::SESSION) => $id]);
    }

    /** Jalankan $fn untuk toko $id, apa pun akun yang login. */
    public static function pakai(int $id, callable $fn)
    {
        [$lama, $lamaSemua] = [self::$paksa, self::$semua];
        self::$paksa = $id;
        self::$semua = null;

        try {
            return $fn();
        } finally {
            [self::$paksa, self::$semua] = [$lama, $lamaSemua];
        }
    }

    /**
     * Jalankan $fn sebagai laporan gabungan semua toko aktif (hanya membaca):
     * scope MilikToko dan saring() memakai semua toko, id() menolak (supaya
     * tidak ada angka satu toko yang terselip), menulis data juga menolak.
     * Bagian yang harus per toko (stok, harga toko) dihitung lewat pakai().
     */
    public static function semua(callable $fn)
    {
        [$lama, $lamaSemua] = [self::$paksa, self::$semua];
        self::$paksa = null;
        self::$semua = SemuaToko::toko()->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        try {
            return $fn();
        } finally {
            [self::$paksa, self::$semua] = [$lama, $lamaSemua];
        }
    }

    /** $semua ? semua($fn) : $fn() — untuk controller laporan dengan pilihan "Semua Toko". */
    public static function laporan(bool $semua, callable $fn)
    {
        return $semua ? self::semua($fn) : $fn();
    }

    /** Sedang di dalam semua() (dan bukan pakai() di dalamnya)? */
    public static function modeSemua(): bool
    {
        return self::$semua !== null;
    }

    /**
     * Toko yang dibaca permintaan ini: [toko aktif], atau semua toko aktif di dalam semua().
     *
     * @return list<int>
     */
    public static function ids(): array
    {
        return self::$semua ?? [self::id()];
    }

    /** Batasi query ke toko ids(): where untuk satu toko, whereIn untuk gabungan. */
    public static function saring($query, string $kolom = 'store_id')
    {
        $ids = self::ids();

        return count($ids) === 1 ? $query->where($kolom, $ids[0]) : $query->whereIn($kolom, $ids);
    }

    /** "$kolom = 1" / "$kolom IN (1,2)" untuk SQL mentah (id toko selalu angka). */
    public static function sqlSaring(string $kolom = 'store_id'): string
    {
        $ids = self::ids();

        return count($ids) === 1 ? "$kolom = " . (int) $ids[0] : "$kolom IN (" . implode(',', array_map('intval', $ids)) . ')';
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
        self::$semua = null;
        self::$cache = [];
    }
}
