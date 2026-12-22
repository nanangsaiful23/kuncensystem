<?php

namespace App\Services;

use App\Models\Account;
use App\Models\GoodLoading;
use App\Models\Journal;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edit jurnal di menu Daftar Jurnal ikut mengubah data asalnya.
 *
 * Jurnal loading (type good_loading / good_loading_rounding, type_id = ID
 * loading) dan jurnal penjualan transfer (type transaction, type_id = ID
 * transaksi) menyimpan akun pembayaran yang juga tercatat di loading
 * (good_loadings.payment = kode akun) dan transaksi (transactions.payment =
 * cash/transfer). Dulu hanya jurnalnya yang berubah, sehingga loading dan
 * transaksi tetap memakai pembayaran lama (Tutup Kasir, laporan, Cek
 * Kecocokan ikut salah).
 *
 * Penjualan tunai dijurnal per hari (satu jurnal tanpa type_id untuk semua
 * transaksi cash tanggal itu), jadi akunnya tidak bisa diubah langsung:
 * transaksi yang sebenarnya transfer dipindah satu per satu lewat ID transaksi.
 */
class JurnalSumber
{
    public const KAS = '1111';
    public const BANK = '1112';
    public const PERSEDIAAN = '1141';
    public const PENJUALAN = '4101';
    public const BIAYA_LAIN = '5223';
    public const PENDAPATAN_LAIN = '6101';

    /** Kolom jurnal sebelum diubah, untuk dibandingkan sesudahnya. */
    public static function sebelum(Journal $journal): array
    {
        return $journal->only(['type', 'type_id', 'journal_date', 'debit_account_id', 'credit_account_id', 'debit', 'credit']);
    }

    /**
     * Data asal jurnal ini (untuk keterangan di halaman Ubah Jurnal):
     * ['loading', GoodLoading] | ['transaksi', Transaction] | ['tunai_harian', null] | [null, null].
     */
    public static function asal(Journal $journal): array
    {
        if (in_array($journal->type, ['good_loading', 'good_loading_rounding'], true) && $journal->type_id) {
            $loading = GoodLoading::find($journal->type_id);

            return $loading ? ['loading', $loading] : [null, null];
        }
        if ($journal->type === 'transaction') {
            if ($journal->type_id) {
                $transaksi = Transaction::find($journal->type_id);

                return $transaksi ? ['transaksi', $transaksi] : [null, null];
            }
            if (self::jurnalTunaiHarian($journal)) {
                return ['tunai_harian', null];
            }
        }

        return [null, null];
    }

    /**
     * Setelah jurnal disimpan: bawa perubahan akun pembayaran ke data asalnya.
     * $pindahTransfer: ID transaksi cash yang sebenarnya transfer (hanya untuk
     * jurnal penjualan tunai harian). Mengembalikan keterangan apa saja yang
     * ikut diubah.
     *
     * @return list<string>
     */
    public static function sinkron(Journal $journal, array $sebelum, array $pindahTransfer = [], ?string $laci = null): array
    {
        $type   = $sebelum['type'] ?? null;
        $typeId = $sebelum['type_id'] ?? null;

        if (in_array($type, ['good_loading', 'good_loading_rounding'], true) && $typeId) {
            $loading = GoodLoading::find($typeId);

            return $loading ? self::sinkronLoading($journal, $sebelum, $loading, $laci) : [];
        }

        if ($type === 'transaction' && $typeId) {
            $transaksi = Transaction::find($typeId);

            return $transaksi ? self::sinkronTransaksi($journal, $sebelum, $transaksi) : [];
        }

        if ($type === 'transaction' && self::jurnalTunaiHarian(new Journal($sebelum))) {
            if ((int) $journal->debit_account_id !== (int) $sebelum['debit_account_id']) {
                throw ValidationException::withMessages(['debit_account_id' =>
                    'Jurnal ini gabungan semua penjualan tunai tanggal ' . displayDate($sebelum['journal_date'])
                    . '. Akun debitnya tidak bisa diganti; isi "ID transaksi yang sebenarnya transfer" untuk memindahkan transaksi tertentu ke 1112 Kas di Bank.']);
            }

            if ($pindahTransfer !== [] && abs((float) $journal->debit - (float) $sebelum['debit']) >= 0.01) {
                throw ValidationException::withMessages(['pindah_transfer' =>
                    'Saat memindahkan transaksi ke transfer, jangan ubah nominalnya: nominal transaksi itu dikurangkan otomatis.']);
            }

            $hasil = [];
            foreach ($pindahTransfer as $id) {
                $transaksi = Transaction::find($id);
                if ($transaksi === null) {
                    throw ValidationException::withMessages(['pindah_transfer' => 'Transaksi ID ' . $id . ' tidak ditemukan.']);
                }
                if (date('Y-m-d', strtotime($transaksi->created_at)) !== date('Y-m-d', strtotime($journal->journal_date))) {
                    throw ValidationException::withMessages(['pindah_transfer' =>
                        'Transaksi ID ' . $id . ' bukan penjualan tanggal ' . displayDate($journal->journal_date) . '; ubah lewat jurnal penjualan tanggal transaksinya.']);
                }
                $hasil = array_merge($hasil, self::ubahPembayaranTransaksi($transaksi, 'transfer'));
            }

            return $hasil;
        }

        return [];
    }

    // ---------------------------------------------------------------- loading

    private static function sinkronLoading(Journal $journal, array $sebelum, GoodLoading $loading, ?string $laci): array
    {
        $hasil = [];
        $persediaan = self::akun(self::PERSEDIAAN);
        $selisih = [self::akun(self::BIAYA_LAIN), self::akun(self::PENDAPATAN_LAIN)];

        // Akun pembayaran: jurnal utama di kredit (debit Persediaan); jurnal
        // pembulatan di sisi yang bukan Biaya/Pendapatan Lain-lain.
        if ($sebelum['type'] === 'good_loading') {
            $akunBaru = (int) $journal->credit_account_id;
            $akunLama = (int) $sebelum['credit_account_id'];
        } else {
            $sisiDebit = ! in_array((int) $sebelum['debit_account_id'], $selisih, true);
            $akunBaru = (int) ($sisiDebit ? $journal->debit_account_id : $journal->credit_account_id);
            $akunLama = (int) ($sisiDebit ? $sebelum['debit_account_id'] : $sebelum['credit_account_id']);
        }

        $data = [];
        if ($akunBaru !== $akunLama) {
            $kode = self::kodeAkun($akunBaru);
            if ($kode === null || $akunBaru === $persediaan || in_array($akunBaru, $selisih, true)) {
                throw ValidationException::withMessages(['credit_account_id' =>
                    'Akun ' . (Account::find($akunBaru)->name ?? $akunBaru) . ' tidak bisa dipakai sebagai pembayaran loading.']);
            }
            $data['payment'] = $kode;
            $hasil[] = 'pembayaran loading ID ' . $loading->id . ' jadi ' . self::namaAkun($akunBaru);
        }

        // Tanggal jurnal utama = tanggal loading (sama seperti saat edit loading).
        if ($sebelum['type'] === 'good_loading' && $journal->journal_date != $sebelum['journal_date']) {
            $data['loading_date'] = $journal->journal_date;
            $hasil[] = 'tanggal loading ID ' . $loading->id . ' jadi ' . displayDate($journal->journal_date);
        }

        // Laci hanya untuk 1111 Kas di Tangan.
        if (GoodLoading::punyaKolomLaci()) {
            $kodeBaru = $data['payment'] ?? (string) $loading->payment;
            if ($kodeBaru !== TutupKasir::KAS_DI_TANGAN) {
                if ($loading->cash_drawer !== null) {
                    $data['cash_drawer'] = null;
                }
            } elseif ($laci !== null && $laci !== (string) $loading->cash_drawer) {
                if ($laci !== '' && ! array_key_exists($laci, TutupKasir::pilihanLaci($loading->cash_drawer))) {
                    throw ValidationException::withMessages(['cash_drawer' => 'Laci/kasir yang dipilih tidak dikenal. Pilih ulang dari daftar.']);
                }
                $data['cash_drawer'] = $laci === '' ? null : $laci;
                if ($laci !== '') {
                    $hasil[] = 'laci loading ID ' . $loading->id . ' jadi ' . TutupKasir::namaLaci($laci);
                }
            }
        }

        if ($data !== []) {
            $loading->update($data);
        }

        // Jurnal pasangannya (utama <-> pembulatan) ikut memakai akun & tanggal baru.
        if (isset($data['payment']) || isset($data['loading_date'])) {
            foreach (Journal::whereIn('type', ['good_loading', 'good_loading_rounding'])->where('type_id', $loading->id)
                            ->where('id', '<>', $journal->id)->get() as $lain) {
                $ubah = [];
                if (isset($data['loading_date'])) {
                    $ubah['journal_date'] = $data['loading_date'];
                }
                if (isset($data['payment'])) {
                    $sisi = $lain->type === 'good_loading' || in_array((int) $lain->debit_account_id, $selisih, true)
                          ? 'credit_account_id' : 'debit_account_id';
                    $ubah[$sisi] = $akunBaru;
                }
                $lain->update($ubah);
            }
        }

        return $hasil;
    }

    // -------------------------------------------------------------- transaksi

    private static function sinkronTransaksi(Journal $journal, array $sebelum, Transaction $transaksi): array
    {
        if ((int) $journal->debit_account_id === (int) $sebelum['debit_account_id']) {
            return [];
        }

        $kode = self::kodeAkun((int) $journal->debit_account_id);
        $bayar = ['1111' => 'cash', '1112' => 'transfer'][$kode] ?? null;
        if ($bayar === null) {
            throw ValidationException::withMessages(['debit_account_id' =>
                'Jurnal penjualan transaksi ID ' . $transaksi->id . ': akun debit hanya bisa 1111 Kas di Tangan (cash) atau 1112 Kas di Bank (transfer).']);
        }

        return self::ubahPembayaranTransaksi($transaksi, $bayar, $journal);
    }

    /**
     * Ganti pembayaran transaksi (cash <-> transfer) beserta jurnalnya, dengan
     * pola yang sama seperti saat jual: cash masuk jurnal tunai harian (tanpa
     * type_id), transfer punya jurnal sendiri (type_id = ID transaksi).
     */
    public static function ubahPembayaranTransaksi(Transaction $transaksi, string $bayar, ?Journal $jurnalTransfer = null): array
    {
        $dari = (string) $transaksi->payment;
        $sudah = $dari === $bayar;
        // Jurnal transfer yang akunnya diganti ke 1111 pada transaksi yang
        // sudah cash tetap digabung ke jurnal tunai harian.
        if ($sudah && ! ($bayar === 'cash' && $jurnalTransfer)) {
            return [];
        }
        if (! $sudah && ! in_array($transaksi->type, ['normal', 'retur'], true)) {
            throw ValidationException::withMessages(['debit_account_id' =>
                'Transaksi ID ' . $transaksi->id . ' berstatus ' . $transaksi->type . '; pembayarannya tidak bisa diubah.']);
        }
        if (! $sudah && (float) $transaksi->money_paid < (float) $transaksi->total_sum_price) {
            throw ValidationException::withMessages(['debit_account_id' =>
                'Transaksi ID ' . $transaksi->id . ' memakai piutang member; jurnal piutangnya digabung per member, jadi ubah pembayarannya secara manual.']);
        }

        $tanggal = date('Y-m-d', strtotime($transaksi->created_at));
        $kas  = self::akun(self::KAS);
        $bank = self::akun(self::BANK);
        $penjualan = self::akun(self::PENJUALAN);
        $tunai = Journal::where('journal_date', $tanggal)->where('type', 'transaction')
                        ->where('debit_account_id', $kas)->where('credit_account_id', $penjualan)
                        ->whereNull('type_id')->lockForUpdate()->first();

        if ($bayar === 'cash') {
            // transfer -> cash: jurnal transaksinya digabung ke jurnal tunai harian.
            $jurnal = $jurnalTransfer ?? Journal::where('type', 'transaction')->where('type_id', $transaksi->id)->first();
            $nilai = $jurnal ? (float) $jurnal->debit : self::nilaiPenjualan($transaksi);
            if ($tunai) {
                $tunai->update(['debit' => (float) $tunai->debit + $nilai, 'credit' => (float) $tunai->credit + $nilai]);
            } else {
                Journal::create([
                    'type' => 'transaction', 'journal_date' => $tanggal, 'name' => 'Penjualan tanggal ' . displayDate($tanggal),
                    'debit_account_id' => $kas, 'debit' => $nilai, 'credit_account_id' => $penjualan, 'credit' => $nilai,
                ]);
            }
            Journal::where('type', 'transaction')->where('type_id', $transaksi->id)->get()->each->delete();
        } elseif ($jurnalTransfer === null) {
            // cash -> transfer: keluarkan dari jurnal tunai harian, buat jurnal transfer sendiri.
            // (Dari jurnal per transaksi yang diganti ke 1112, jurnalnya sudah ada: cukup tandai transaksinya.)
            $nilai = self::nilaiPenjualan($transaksi);
            if ($tunai === null || (float) $tunai->debit + 0.01 < $nilai) {
                throw ValidationException::withMessages(['pindah_transfer' =>
                    'Jurnal penjualan tunai tanggal ' . displayDate($tanggal) . ' tidak cukup untuk memindahkan transaksi ID ' . $transaksi->id . ' (' . showRupiah($nilai) . ').']);
            }
            $tunai->update(['debit' => (float) $tunai->debit - $nilai, 'credit' => (float) $tunai->credit - $nilai]);
            Journal::create([
                'type' => 'transaction', 'type_id' => $transaksi->id, 'journal_date' => $tanggal,
                'name' => 'Penjualan tanggal ' . displayDate($tanggal) . ' ID ' . $transaksi->id,
                'debit_account_id' => $bank, 'debit' => $nilai, 'credit_account_id' => $penjualan, 'credit' => $nilai,
            ]);
        }

        if ($sudah) {
            return [];
        }

        // Biaya tambahan nota ini pindah ke jurnal harian akun yang baru.
        BiayaTambahan::pindahPembayaran($transaksi, $dari, $bayar);

        // Loading barang retur dari transaksi ini dibayar dengan cara yang sama.
        $lama = $bayar === 'cash' ? $bank : $kas;
        $baru = $bayar === 'cash' ? $kas : $bank;
        Journal::where('type', 'good_loading')->whereNull('type_id')
               ->where('name', 'like', 'Loading barang retur (ID transaksi ' . $transaksi->id . ')%')
               ->where('credit_account_id', $lama)->get()
               ->each(fn (Journal $j) => $j->update(['credit_account_id' => $baru]));
        GoodLoading::where('note', 'Loading barang retur (ID transaksi ' . $transaksi->id . ')')
                   ->where('payment', $dari)
                   ->update(['payment' => $bayar]);

        $transaksi->forceFill(['payment' => $bayar])->save();

        return ['pembayaran transaksi ID ' . $transaksi->id . ' jadi ' . $bayar];
    }

    /** Uang penjualan yang dijurnal saat jual: barang terjual - diskon - voucher (lihat CekKecocokan). */
    public static function nilaiPenjualan(Transaction $transaksi): float
    {
        $jual = (float) DB::table('transaction_details')->where('transaction_id', $transaksi->id)->whereNull('deleted_at')
                          ->whereRaw("COALESCE(type, '') <> 'retur'")->sum('sum_price');

        return $jual - (float) ($transaksi->total_discount_price ?? 0) - (float) ($transaksi->voucher_nominal ?? 0);
    }

    // ------------------------------------------------------------------ bantu

    private static function jurnalTunaiHarian(Journal $journal): bool
    {
        return $journal->type === 'transaction' && ! $journal->type_id
            && (int) $journal->debit_account_id === self::akun(self::KAS)
            && (int) $journal->credit_account_id === self::akun(self::PENJUALAN);
    }

    private static function akun(string $kode): ?int
    {
        $id = Account::where('code', $kode)->value('id');

        return $id === null ? null : (int) $id;
    }

    private static function kodeAkun(int $id): ?string
    {
        $kode = Account::where('id', $id)->value('code');

        return $kode === null ? null : (string) $kode;
    }

    private static function namaAkun(int $id): string
    {
        $a = Account::find($id);

        return $a ? $a->code . ' ' . $a->name : (string) $id;
    }

    /** "12, 15 16" -> [12, 15, 16] */
    public static function daftarId(?string $teks): array
    {
        preg_match_all('/\d+/', (string) $teks, $m);

        return array_values(array_unique(array_map('intval', $m[0])));
    }
}
