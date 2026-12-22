<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Journal;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Biaya tambahan di nota penjualan (kantong plastik, jasa bungkus kado, ...).
 *
 * Dibayar pelanggan bersama belanjanya: sudah termasuk di total_sum_price, jadi
 * laci kasir, piutang dan uang kembali ikut benar. Di jurnal TIDAK masuk 4101
 * Penjualan, tapi 6101 Pendapatan Lain-lain (sama seperti dulu lewat Transaksi
 * Lain > Penjualan lainnya): Kas/Bank debit, 6101 kredit, type biaya_tambahan,
 * tanpa type_id, digabung per hari per akun kas/bank.
 */
class BiayaTambahan
{
    public const JURNAL = 'biaya_tambahan';
    public const AKUN   = '6101';
    public const MAKS_BARIS = 10;

    private static ?bool $siap = null;

    /**
     * Kolom & tabel dibuat kalau belum ada (server produksi tidak bisa menjalankan artisan).
     * Dipanggil saat halaman dibuka (GET). Tidak pernah di dalam transaksi database:
     * ALTER/CREATE TABLE di MySQL meng-commit transaksi yang sedang berjalan, sehingga
     * penyimpanan nota (AtomicRequest) gagal "There is no active transaction" dan hitung
     * ulang stok sesudah commit tidak jalan.
     */
    public static function siapkan(): bool
    {
        if (self::ada()) {
            return true;
        }
        if (DB::transactionLevel() > 0) {
            return false;
        }
        (require database_path('migrations/2026_12_25_000001_biaya_tambahan.php'))->up();
        self::$siap = null;

        return self::ada();
    }

    /** Untuk POST (selalu di dalam transaksi): tolak dengan pesan kalau kolomnya belum dibuat. */
    private static function wajibSiap(string $field): void
    {
        if (! self::ada()) {
            throw ValidationException::withMessages([$field => ['Fitur biaya tambahan belum disiapkan di database. Muat ulang (refresh) halaman ini lalu coba lagi. Data belum disimpan.']]);
        }
    }

    public static function lupakan(): void
    {
        self::$siap = null;
    }

    /** Sudah siap dipakai (kolomnya ada)? Tanpa membuatnya. */
    public static function ada(): bool
    {
        if (self::$siap) {
            return true;
        }

        return self::$siap = Schema::hasColumn('transactions', 'extra_charge') && Schema::hasColumn('transactions', 'extra_charges')
            && Schema::hasTable('extra_charge_options');
    }

    /** Pilihan cepat toko aktif, untuk tombol di halaman kasir. */
    public static function pilihan(): array
    {
        if (! self::ada()) {
            return [];
        }

        return DB::table('extra_charge_options')->where('store_id', tokoAktif())
            ->orderBy('sort')->orderBy('id')
            ->get(['id', 'name', 'nominal'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'name' => $r->name, 'nominal' => (float) $r->nominal])
            ->all();
    }

    /**
     * Simpan ulang daftar pilihan toko aktif.
     *
     * @param array<int, array{name:?string, nominal:mixed}> $baris
     */
    public static function simpanPilihan(array $baris): int
    {
        self::wajibSiap('options');
        $bersih = [];
        foreach ($baris as $i => $b) {
            $nama = trim((string) ($b['name'] ?? ''));
            $nominal = (float) unformatNumber((string) ($b['nominal'] ?? '0'));
            if ($nama === '' && $nominal == 0) {
                continue;
            }
            if ($nama === '') {
                throw ValidationException::withMessages(['options' => 'Baris ke-' . ($i + 1) . ': nama biaya belum diisi.']);
            }
            if ($nominal < 0) {
                throw ValidationException::withMessages(['options' => 'Baris ke-' . ($i + 1) . ' (' . $nama . '): nominal tidak boleh minus.']);
            }
            $bersih[] = ['name' => mb_substr($nama, 0, 40), 'nominal' => round($nominal, 2)];
        }

        $toko = tokoAktif();
        DB::transaction(function () use ($bersih, $toko) {
            DB::table('extra_charge_options')->where('store_id', $toko)->delete();
            foreach ($bersih as $i => $b) {
                DB::table('extra_charge_options')->insert($b + [
                    'store_id' => $toko, 'sort' => $i, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        return count($bersih);
    }

    /**
     * Rincian biaya tambahan dari form kasir: extra_names[] & extra_nominals[].
     *
     * @return array{0: array<int, array{name:string, nominal:float}>, 1: float} [rincian, jumlah]
     */
    public static function dariRequest(Request $request): array
    {
        $nama = (array) $request->input('extra_names', []);
        $nominal = (array) $request->input('extra_nominals', []);
        $baris = [];

        foreach ($nama as $i => $n) {
            $n = trim((string) $n);
            $rp = (float) checkNull(unformatNumber((string) ($nominal[$i] ?? '0')));
            if ($n === '' && $rp == 0) {
                continue;
            }
            if ($n === '') {
                throw ValidationException::withMessages(['extra_charge' => ['Ada biaya tambahan ' . rupiahShort($rp) . ' tanpa nama. Isi namanya (mis. Kantong plastik) atau hapus barisnya. Transaksi belum disimpan.']]);
            }
            if ($rp <= 0) {
                throw ValidationException::withMessages(['extra_charge' => ['Biaya tambahan "' . $n . '" nominalnya harus lebih dari 0. Transaksi belum disimpan.']]);
            }
            $baris[] = ['name' => mb_substr($n, 0, 40), 'nominal' => round($rp, 2)];
        }

        if (count($baris) > self::MAKS_BARIS) {
            throw ValidationException::withMessages(['extra_charge' => ['Biaya tambahan paling banyak ' . self::MAKS_BARIS . ' baris. Transaksi belum disimpan.']]);
        }
        if ($baris) {
            self::wajibSiap('extra_charge');
        }

        return [$baris, round(array_sum(array_column($baris, 'nominal')), 2)];
    }

    /** Rincian tersimpan sebuah nota (untuk nota/detail). */
    public static function rincian(Transaction $transaksi): array
    {
        $isi = $transaksi->getAttribute('extra_charges');
        $baris = is_array($isi) ? $isi : (json_decode((string) $isi, true) ?: []);

        return array_values(array_filter(array_map(fn ($b) => [
            'name' => (string) ($b['name'] ?? ''), 'nominal' => (float) ($b['nominal'] ?? 0),
        ], $baris), fn ($b) => $b['nominal'] != 0));
    }

    public static function jumlah(Transaction $transaksi): float
    {
        return (float) ($transaksi->getAttribute('extra_charge') ?? 0);
    }

    /** Tambah $nilai ke jurnal biaya tambahan harian akun kas/bank pembayaran itu. */
    public static function jurnal(float $nilai, string $payment, string $tanggal): void
    {
        if (abs($nilai) < 0.01) {
            return;
        }
        $akunKas = self::akunKas($payment);
        $pendapatan = self::akun(self::AKUN, 'Pendapatan Lain-lain');

        $jurnal = Journal::where('journal_date', $tanggal)->where('type', self::JURNAL)
            ->where('debit_account_id', $akunKas)->where('credit_account_id', $pendapatan)
            ->whereNull('type_id')->lockForUpdate()->first();

        if ($jurnal) {
            $sisa = (float) $jurnal->debit + $nilai;
            if ($sisa < 0.01) {
                $jurnal->delete();
            } else {
                $jurnal->update(['debit' => $sisa, 'credit' => $sisa]);
            }

            return;
        }

        if ($nilai < 0) {
            // tidak ada jurnal harian untuk dikurangi: catat kebalikannya
            Journal::create([
                'type' => self::JURNAL, 'journal_date' => $tanggal,
                'name' => 'Biaya tambahan penjualan tanggal ' . displayDate($tanggal) . ' (koreksi)',
                'debit_account_id' => $pendapatan, 'debit' => -$nilai, 'credit_account_id' => $akunKas, 'credit' => -$nilai,
            ]);

            return;
        }

        Journal::create([
            'type' => self::JURNAL, 'journal_date' => $tanggal,
            'name' => 'Biaya tambahan penjualan tanggal ' . displayDate($tanggal) . ($payment === 'transfer' ? ' (transfer)' : ''),
            'debit_account_id' => $akunKas, 'debit' => $nilai, 'credit_account_id' => $pendapatan, 'credit' => $nilai,
        ]);
    }

    /** Nota dibatalkan (double/hapus): biaya tambahannya dikembalikan dengan jurnal kebalikan hari ini. */
    public static function batal(Transaction $transaksi, string $status): void
    {
        $nilai = self::ada() ? self::jumlah($transaksi) : 0;
        if ($nilai < 0.01) {
            return;
        }

        Journal::create([
            'type' => self::JURNAL, 'journal_date' => date('Y-m-d'),
            'name' => 'Biaya tambahan ' . ($status == 'deleted' ? 'delete' : 'reverse') . ' transaction ID ' . $transaksi->id,
            'debit_account_id' => self::akun(self::AKUN, 'Pendapatan Lain-lain'), 'debit' => $nilai,
            'credit_account_id' => self::akunKas((string) $transaksi->payment), 'credit' => $nilai,
        ]);
    }

    /** Pembayaran nota diganti cash <-> transfer: biaya tambahannya pindah jurnal harian. */
    public static function pindahPembayaran(Transaction $transaksi, string $dari, string $ke): void
    {
        $nilai = self::ada() ? self::jumlah($transaksi) : 0;
        if ($nilai < 0.01 || $dari === $ke) {
            return;
        }
        $tanggal = date('Y-m-d', strtotime($transaksi->created_at));
        self::jurnal(-$nilai, $dari, $tanggal);
        self::jurnal($nilai, $ke, $tanggal);
    }

    private static function akunKas(string $payment): int
    {
        return $payment === 'transfer' ? self::akun('1112', 'Kas di Bank') : self::akun('1111', 'Kas di Tangan');
    }

    private static function akun(string $kode, string $nama): int
    {
        $id = Account::where('code', $kode)->value('id');
        if (! $id) {
            throw ValidationException::withMessages(['extra_charge' => ['Akun ' . $kode . ' ' . $nama . ' belum ada di Daftar Akun, jadi biaya tambahan belum bisa dijurnal. Transaksi belum disimpan.']]);
        }

        return (int) $id;
    }
}
