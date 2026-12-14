<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Distributor;
use App\Models\Good;
use App\Models\GoodLoading;
use App\Models\GoodLoadingDetail;
use App\Models\GoodPrice;
use App\Models\GoodUnit;
use App\Models\Journal;
use App\Models\StockTransfer;
use App\Models\StockTransferDetail;
use App\Models\Store;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Transfer stok antar toko (multi-toko tahap 4), dua langkah:
 *
 * 1. KIRIM (di toko asal). Stok asal langsung berkurang lewat satu transaksi
 *    internal type '2101', sama dengan transaksi internal "Hutang dagang" yang
 *    sudah biasa dipakai untuk kiriman ke toko lain:
 *      toko asal:   D 2101 Utang Dagang / K 1141 Persediaan
 *      jurnal type 'hutang dagang <distributor toko tujuan>' (terlihat di
 *      Detail Distributor > Pembayaran internal)
 *    Nilainya = jumlah x harga beli toko asal.
 *
 * 2. TERIMA (di toko tujuan). Toko tujuan mengisi jumlah yang benar-benar
 *    datang. Stok tujuan bertambah lewat satu loading kredit (payment 2101)
 *    dari distributor yang mewakili toko asal, sama dengan loading dari
 *    "Toko Kuncen" selama ini:
 *      toko tujuan: D 1141 Persediaan / K 2101 Utang Dagang
 *      (terlihat di Detail Distributor > Utang dagang)
 *    Kalau jumlah yang datang berbeda dengan yang dikirim, transaksi dan
 *    jurnal toko asal ikut disamakan dengan jumlah yang diterima: barang yang
 *    tidak datang dianggap tidak jadi dikirim (masih di toko asal). Kalau
 *    barangnya memang hilang, selisihnya muncul di stok opname toko asal.
 *    Jumlah yang dikirim semula tetap tersimpan di detail transfer.
 *
 *    Harga beli toko tujuan disamakan dengan harga beli toko asal (seperti
 *    loading). Stok lama toko tujuan dinilai ulang seperti di loading:
 *    harga naik  D 1141 / K 5215, harga turun D 5215 / K 1141. Harga jual
 *    toko tujuan tidak diubah.
 *
 * BATAL: hanya selama belum diterima, dari toko asal. Transaksi dan jurnalnya
 * dihapus sehingga stok kembali ke toko asal.
 *
 * Transaksi dan loading hasil transfer tidak bisa diubah atau dihapus dari
 * menu Transaksi / Loading (tolakTransaksi(), tolakLoading()).
 */
class TransferStok
{
    public const JENIS_LOADING = 'transfer';

    public const PESAN_TERKUNCI = ':apa ini dibuat oleh Transfer Stok #:id. Ubah atau batalkan lewat menu Transfer Stok.';

    private static ?bool $tabelAda = null;

    public static function tabelAda(): bool
    {
        return self::$tabelAda ??= Schema::hasTable('stock_transfers');
    }

    public static function lupakanTabel(): void
    {
        self::$tabelAda = null;
    }

    // ------------------------------------------------------------------
    // Kirim
    // ------------------------------------------------------------------

    /**
     * Kirim barang dari toko aktif ke toko $tujuan.
     *
     * @param  array<int, array{good_unit_id: mixed, quantity: mixed}>  $baris
     */
    public static function kirim(int $tujuan, array $baris, ?string $note, string $role, $roleId): StockTransfer
    {
        $asal = tokoAktif();

        if ($tujuan === $asal) {
            throw ValidationException::withMessages(['to_store_id' => 'Toko tujuan harus berbeda dengan toko pengirim.']);
        }
        if (! Store::where('id', $tujuan)->where('is_active', 1)->exists()) {
            throw ValidationException::withMessages(['to_store_id' => 'Toko tujuan tidak ditemukan atau sudah nonaktif.']);
        }

        $baris = self::rapikanBaris($baris);
        if ($baris === []) {
            throw ValidationException::withMessages(['barang' => 'Isi minimal satu barang dengan jumlah lebih dari 0.']);
        }

        return StockService::denganSebab(
            ['aksi' => 'transfer_kirim', 'role' => $role, 'role_id' => $roleId],
            fn () => DB::transaction(fn () => self::kirimDalamTransaksi($asal, $tujuan, $baris, $note, $role, $roleId))
        );
    }

    /** Gabungkan baris satuan yang sama, buang jumlah 0. */
    private static function rapikanBaris(array $baris): array
    {
        $hasil = [];
        foreach ($baris as $row) {
            $id  = (int) ($row['good_unit_id'] ?? 0);
            $qty = round((float) parseNumber($row['quantity'] ?? 0), 3);
            if ($id <= 0 || $qty <= 0) {
                continue;
            }
            $hasil[$id] = round(($hasil[$id] ?? 0) + $qty, 3);
        }

        return $hasil;
    }

    private static function kirimDalamTransaksi(int $asal, int $tujuan, array $baris, ?string $note, string $role, $roleId): StockTransfer
    {
        $tokoTujuan = Store::findOrFail($tujuan);
        $wakil      = self::distributorToko($tokoTujuan);

        $transfer = StockTransfer::create([
            'from_store_id' => $asal,
            'to_store_id'   => $tujuan,
            'status'        => StockTransfer::DIKIRIM,
            'sent_date'     => date('Y-m-d'),
            'note'          => $note,
            'sent_role'     => $role,
            'sent_role_id'  => $roleId,
        ]);

        $transaction = Transaction::create([
            'type'                 => '2101',
            'role'                 => $role,
            'role_id'              => $roleId,
            'member_id'            => 1,
            'total_item_price'     => 0,
            'total_discount_price' => 0,
            'total_sum_price'      => 0,
            'money_paid'           => 0,
            'money_returned'       => 0,
            'payment'              => null,
            'note'                 => self::catatanAsal($transfer, $tokoTujuan, $note),
        ]);

        $total = 0.0;
        foreach ($baris as $goodUnitId => $qty) {
            $goodUnit = GoodUnit::with('unit', 'good')->find($goodUnitId);
            if ($goodUnit === null || $goodUnit->unit === null || $goodUnit->good === null) {
                throw ValidationException::withMessages(['barang' => 'Satuan barang ID ' . $goodUnitId . ' tidak ditemukan.']);
            }

            $harga = round((float) $goodUnit->buy_price, 2);
            $nilai = round($qty * $harga, 2);

            $detail = TransactionDetail::create([
                'transaction_id' => $transaction->id,
                'good_unit_id'   => $goodUnit->id,
                'type'           => '2101',
                'quantity'       => $qty,
                'real_quantity'  => $qty * (float) $goodUnit->unit->quantity,
                'last_stock'     => self::stokDalamSatuan($goodUnit, $asal),
                'buy_price'      => $harga,
                'selling_price'  => $harga,
                'discount_price' => 0,
                'sum_price'      => $nilai,
            ]);

            StockTransferDetail::create([
                'stock_transfer_id'     => $transfer->id,
                'good_unit_id'          => $goodUnit->id,
                'quantity_sent'         => $qty,
                'buy_price'             => $harga,
                'transaction_detail_id' => $detail->id,
            ]);

            $total += $nilai;
        }

        $total = round($total, 2);
        $transaction->update(['total_item_price' => $total, 'total_sum_price' => $total, 'money_paid' => $total]);

        Journal::create([
            'type'              => self::jenisJurnalAsal($wakil),
            'type_id'           => $transaction->id,
            'journal_date'      => date('Y-m-d'),
            'name'              => self::namaJurnalAsal($transfer, $tokoTujuan, $transaction->id),
            'debit_account_id'  => self::akun('2101'),
            'debit'             => $total,
            'credit_account_id' => self::akun('1141'),
            'credit'            => $total,
        ]);

        $transfer->update(['transaction_id' => $transaction->id, 'total_sent' => $total]);

        return $transfer;
    }

    // ------------------------------------------------------------------
    // Terima
    // ------------------------------------------------------------------

    /**
     * Toko aktif (tujuan) menerima kiriman. $diterima: [stock_transfer_detail_id => jumlah datang];
     * detail yang tidak disebut dianggap datang sesuai jumlah dikirim.
     */
    public static function terima(StockTransfer $transfer, array $diterima, ?string $note, string $role, $roleId): StockTransfer
    {
        return StockService::denganSebab(
            ['aksi' => 'transfer_terima', 'role' => $role, 'role_id' => $roleId],
            fn () => DB::transaction(function () use ($transfer, $diterima, $note, $role, $roleId) {
                $transfer = StockTransfer::lockForUpdate()->findOrFail($transfer->id);

                if ($transfer->status !== StockTransfer::DIKIRIM) {
                    throw ValidationException::withMessages(['status' => 'Transfer #' . $transfer->id . ' sudah ' . $transfer->status . '.']);
                }
                if ((int) $transfer->to_store_id !== tokoAktif()) {
                    throw ValidationException::withMessages(['status' => 'Transfer #' . $transfer->id . ' hanya bisa diterima oleh toko tujuannya.']);
                }

                return self::terimaDalamTransaksi($transfer, $diterima, $note, $role, $roleId);
            })
        );
    }

    private static function terimaDalamTransaksi(StockTransfer $transfer, array $diterima, ?string $note, string $role, $roleId): StockTransfer
    {
        $asal       = (int) $transfer->from_store_id;
        $tujuan     = (int) $transfer->to_store_id;
        $tokoAsal   = Store::findOrFail($asal);
        $wakilAsal  = self::distributorToko($tokoAsal);
        $details    = $transfer->details()->get();

        // Jumlah datang per baris.
        foreach ($details as $d) {
            $qty = array_key_exists($d->id, $diterima) ? round((float) parseNumber($diterima[$d->id]), 3) : (float) $d->quantity_sent;
            if ($qty < 0) {
                throw ValidationException::withMessages(['diterima' => 'Jumlah diterima tidak boleh minus.']);
            }
            $d->quantity_received = $qty;
        }

        $totalTerima = round($details->sum(fn ($d) => $d->quantity_received * (float) $d->buy_price), 2);

        // 1. Toko asal: samakan transaksi & jurnal dengan jumlah yang datang.
        if ($details->contains(fn ($d) => abs($d->quantity_received - (float) $d->quantity_sent) >= 0.0005)) {
            TokoAktif::pakai($asal, fn () => self::samakanAsal($transfer, $details, $totalTerima));
        }

        // 2. Toko tujuan: loading kredit dari distributor toko asal.
        $loading = GoodLoading::create([
            'role'             => $role,
            'role_id'          => $roleId,
            'type'             => self::JENIS_LOADING,
            'checker'          => $role . ' ' . $roleId,
            'loading_date'     => date('Y-m-d'),
            'distributor_id'   => $wakilAsal->id,
            'total_item_price' => $totalTerima,
            'note'             => 'Transfer stok #' . $transfer->id . ' dari ' . $tokoAsal->name . ($note ? ' (' . $note . ')' : ''),
            'payment'          => '2101',
        ]);

        foreach ($details as $d) {
            $goodUnit = GoodUnit::with('unit', 'good')->withTrashed()->find($d->good_unit_id);
            if ($goodUnit === null || $goodUnit->unit === null) {
                continue;
            }

            $loadingDetailId = null;
            if ($d->quantity_received > 0) {
                $stokLama = self::stokDalamSatuan($goodUnit, $tujuan);
                self::samakanHargaBeli($goodUnit, (float) $d->buy_price, $transfer, $tokoAsal, $role, $roleId);

                $loadingDetail = GoodLoadingDetail::create([
                    'good_loading_id' => $loading->id,
                    'good_unit_id'    => $goodUnit->id,
                    'last_stock'      => $stokLama,
                    'quantity'        => $d->quantity_received,
                    'real_quantity'   => $d->quantity_received * (float) $goodUnit->unit->quantity,
                    'price'           => $d->buy_price,
                    'selling_price'   => GoodUnit::find($goodUnit->id)?->selling_price ?? 0,
                    'expiry_date'     => null,
                ]);
                $loadingDetailId = $loadingDetail->id;
            }

            $d->good_loading_detail_id = $loadingDetailId;
            $d->save();
        }

        if ($totalTerima >= 0.01) {
            Journal::create([
                'type'              => 'good_loading',
                'type_id'           => $loading->id,
                'journal_date'      => date('Y-m-d'),
                'name'              => 'Transfer stok #' . $transfer->id . ' dari ' . $tokoAsal->name
                    . ' (loading ' . $wakilAsal->name . ', ID loading ' . $loading->id . ')',
                'debit_account_id'  => self::akun('1141'),
                'debit'             => $totalTerima,
                'credit_account_id' => self::akun('2101'),
                'credit'            => $totalTerima,
            ]);
        }

        $transfer->update([
            'status'           => StockTransfer::DITERIMA,
            'received_at'      => now(),
            'good_loading_id'  => $loading->id,
            'total_received'   => $totalTerima,
            'received_note'    => $note,
            'received_role'    => $role,
            'received_role_id' => $roleId,
        ]);

        return $transfer;
    }

    /** Jumlah yang datang berbeda: transaksi dan jurnal toko asal mengikuti jumlah datang. */
    private static function samakanAsal(StockTransfer $transfer, $details, float $totalTerima): void
    {
        foreach ($details as $d) {
            $detail = TransactionDetail::find($d->transaction_detail_id);
            if ($detail === null) {
                continue;
            }
            $unitQty = (float) $detail->real_quantity / max((float) $detail->quantity, 0.000001);
            $detail->update([
                'quantity'      => $d->quantity_received,
                'real_quantity' => $d->quantity_received * $unitQty,
                'sum_price'     => round($d->quantity_received * (float) $d->buy_price, 2),
            ]);
        }

        $transaction = Transaction::find($transfer->transaction_id);
        if ($transaction !== null) {
            $transaction->update([
                'total_item_price' => $totalTerima,
                'total_sum_price'  => $totalTerima,
                'money_paid'       => $totalTerima,
                'note'             => $transaction->note . ' | disamakan dengan jumlah diterima (semula ' . StockOpnameService::rupiah((float) $transfer->total_sent) . ')',
            ]);

            $journal = Journal::where('type_id', $transaction->id)->where('type', 'like', 'hutang dagang %')->first();
            if ($journal !== null) {
                $journal->update(['debit' => $totalTerima, 'credit' => $totalTerima]);
            }
        }
    }

    /**
     * Harga beli toko aktif (tujuan) disamakan dengan harga beli toko asal.
     * Stok lama dinilai ulang dengan aturan loading (laba kenaikan harga /
     * penyusutan). Harga jual tidak diubah.
     */
    private static function samakanHargaBeli(GoodUnit $goodUnit, float $hargaAsal, StockTransfer $transfer, Store $tokoAsal, string $role, $roleId): void
    {
        $unit = GoodUnit::with('unit', 'good')->find($goodUnit->id);
        if ($unit === null) {
            return;
        }

        $lama = round((float) $unit->buy_price, 2);
        if (abs($lama - $hargaAsal) < 0.005) {
            return;
        }

        $good = $unit->good;
        $stokDasar = StockService::stock($good) * StockService::smallestQuantity($good); // real_quantity
        $selisih = round($stokDasar * ($hargaAsal - $lama) / max((float) $unit->unit->quantity, 0.000001), 2);

        if ($stokDasar > 0 && abs($selisih) >= 0.01) {
            $naik = $selisih > 0;
            Journal::create([
                'type'              => 'other_payment',
                'journal_date'      => date('Y-m-d'),
                'name'              => ($naik ? 'Laba kenaikan harga barang ' : 'Biaya Penyusutan Barang (penyusutan harga barang ')
                    . $good->getFullName() . ' id good unit ' . $unit->id . ($naik ? ' (' : ' dari ')
                    . 'transfer stok #' . $transfer->id . ' dari ' . $tokoAsal->name . ')',
                'debit_account_id'  => self::akun($naik ? '1141' : '5215'),
                'debit'             => abs($selisih),
                'credit_account_id' => self::akun($naik ? '5215' : '1141'),
                'credit'            => abs($selisih),
            ]);
        }

        GoodPrice::create([
            'role'             => $role,
            'role_id'          => $roleId,
            'good_unit_id'     => $unit->id,
            'old_buy_price'    => $lama,
            'recent_buy_price' => $hargaAsal,
            'old_price'        => $unit->selling_price,
            'recent_price'     => $unit->selling_price,
            'reason'           => 'Transfer stok #' . $transfer->id . ' dari ' . $tokoAsal->name,
        ]);

        $unit->buy_price = $hargaAsal;
        $unit->save();
    }

    // ------------------------------------------------------------------
    // Batal
    // ------------------------------------------------------------------

    /** Batalkan kiriman yang belum diterima (dari toko asal). Stok kembali ke toko asal. */
    public static function batal(StockTransfer $transfer, string $role, $roleId): StockTransfer
    {
        return StockService::denganSebab(
            ['aksi' => 'transfer_batal', 'role' => $role, 'role_id' => $roleId],
            fn () => DB::transaction(function () use ($transfer, $role, $roleId) {
                $transfer = StockTransfer::lockForUpdate()->findOrFail($transfer->id);

                if ($transfer->status !== StockTransfer::DIKIRIM) {
                    throw ValidationException::withMessages(['status' => 'Transfer #' . $transfer->id . ' sudah ' . $transfer->status . ', tidak bisa dibatalkan.']);
                }
                if ((int) $transfer->from_store_id !== tokoAktif()) {
                    throw ValidationException::withMessages(['status' => 'Transfer #' . $transfer->id . ' hanya bisa dibatalkan oleh toko pengirimnya.']);
                }

                $transaction = Transaction::find($transfer->transaction_id);
                if ($transaction !== null) {
                    Journal::where('type_id', $transaction->id)->where('type', 'like', 'hutang dagang %')->get()->each->delete();
                    $transaction->details()->get()->each->delete();
                    $transaction->delete();
                }

                $transfer->update([
                    'status'           => StockTransfer::BATAL,
                    'received_role'    => $role,
                    'received_role_id' => $roleId,
                    'received_at'      => now(),
                ]);

                return $transfer;
            })
        );
    }

    // ------------------------------------------------------------------
    // Distributor yang mewakili toko
    // ------------------------------------------------------------------

    /**
     * Distributor yang mewakili $toko di pembukuan toko lain (Utang Dagang).
     * Belum diatur: pakai distributor bernama "Toko <nama>" (dibuat bila belum ada).
     */
    public static function distributorToko(Store $toko): Distributor
    {
        if ($toko->distributor_id && ($d = Distributor::find($toko->distributor_id))) {
            return $d;
        }

        $nama = 'Toko ' . $toko->name;
        $d = Distributor::where('name', $nama)->first() ?? Distributor::create(['name' => $nama]);

        $toko->distributor_id = $d->id;
        $toko->save();

        return $d;
    }

    public static function jenisJurnalAsal(Distributor $wakilTujuan): string
    {
        return 'hutang dagang ' . $wakilTujuan->id;
    }

    // ------------------------------------------------------------------
    // Kunci transaksi & loading hasil transfer
    // ------------------------------------------------------------------

    public static function dariTransaksi($transactionId): ?int
    {
        if (! $transactionId || ! self::tabelAda()) {
            return null;
        }

        return StockTransfer::where('transaction_id', $transactionId)->value('id');
    }

    public static function dariLoading($goodLoadingId): ?int
    {
        if (! $goodLoadingId || ! self::tabelAda()) {
            return null;
        }

        return StockTransfer::where('good_loading_id', $goodLoadingId)->value('id');
    }

    public static function tolakTransaksi($transactionId): void
    {
        if ($id = self::dariTransaksi($transactionId)) {
            throw ValidationException::withMessages(['transfer' => str_replace([':apa', ':id'], ['Transaksi', $id], self::PESAN_TERKUNCI)]);
        }
    }

    public static function tolakLoading($goodLoadingId): void
    {
        if ($id = self::dariLoading($goodLoadingId)) {
            throw ValidationException::withMessages(['transfer' => str_replace([':apa', ':id'], ['Loading', $id], self::PESAN_TERKUNCI)]);
        }
    }

    // ------------------------------------------------------------------
    // Bantuan
    // ------------------------------------------------------------------

    /** Stok barang di toko $storeId dalam satuan $goodUnit. */
    public static function stokDalamSatuan(GoodUnit $goodUnit, int $storeId): float
    {
        $good = $goodUnit->good ?? Good::withTrashed()->find($goodUnit->good_id);
        if ($good === null || $goodUnit->unit === null) {
            return 0.0;
        }

        return round(StockService::stock($good, $storeId) * StockService::smallestQuantity($good)
            / max((float) $goodUnit->unit->quantity, 0.000001), 3);
    }

    private static function catatanAsal(StockTransfer $transfer, Store $tujuan, ?string $note): string
    {
        return 'Transfer stok #' . $transfer->id . ' ke ' . $tujuan->name . ($note ? ' (' . $note . ')' : '');
    }

    private static function namaJurnalAsal(StockTransfer $transfer, Store $tujuan, int $transactionId): string
    {
        return 'Transfer stok #' . $transfer->id . ' ke ' . $tujuan->name . ' (ID transaksi ' . $transactionId . ')';
    }

    private static function akun(string $code): int
    {
        return (int) Account::where('code', $code)->firstOrFail()->id;
    }
}
