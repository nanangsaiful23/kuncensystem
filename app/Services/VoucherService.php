<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\Voucher;

/**
 * Aturan voucher. Dipakai saat kasir mengecek voucher, dan sekali lagi saat
 * transaksi disimpan, supaya potongan yang tersimpan selalu hitungan server,
 * bukan angka kiriman halaman kasir.
 *
 * Dasar voucher = belanja barang (setelah potongan per barang) dikurangi
 * potongan harga akhir. Barang retur tidak ikut dihitung.
 *
 * Pemakaian = transaksi yang menyimpan kode voucher ini dan belum dihapus
 * atau dibatalkan. Transaksi yang dibatalkan mengembalikan kuotanya.
 */
class VoucherService
{
    /** Member "Umum" = pembeli tanpa member. */
    public const MEMBER_UMUM = 1;

    /** Transaksi berstatus ini tidak dihitung sebagai pemakaian. */
    private const NOT_USED = ['not valid', 'deleted'];

    public static function normalize(?string $code): string
    {
        return strtoupper(trim((string) $code));
    }

    /**
     * $lock: kunci baris voucher sampai transaksi database selesai, supaya dua
     * kasir yang memakai kuota terakhir bersamaan tidak sama-sama lolos.
     *
     * @return array{ok: bool, message: string, voucher: ?Voucher, nominal: float}
     */
    public function check(?string $code, float $base, $memberId = null, bool $lock = false): array
    {
        $code = self::normalize($code);
        if ($code === '') {
            return $this->fail('Isi kode voucher dulu.');
        }

        $query = Voucher::where('code', $code);
        if ($lock) {
            $query->lockForUpdate();
        }
        $voucher = $query->first();

        if ($voucher === null) {
            return $this->fail('Voucher ' . $code . ' tidak ditemukan.');
        }
        if (! $voucher->is_valid) {
            return $this->fail('Voucher ' . $voucher->code . ' sedang tidak aktif.', $voucher);
        }
        // Multi-toko: store_id kosong = berlaku di semua toko; terisi = hanya di toko itu.
        if ($voucher->store_id && (int) $voucher->store_id !== tokoAktif()) {
            $toko = \App\Models\Store::find($voucher->store_id)?->name ?? 'toko lain';

            return $this->fail('Voucher ' . $voucher->code . ' hanya berlaku di ' . $toko . '.', $voucher);
        }

        $today = date('Y-m-d');
        if ($voucher->start_period && $today < substr($voucher->start_period, 0, 10)) {
            return $this->fail('Voucher ' . $voucher->code . ' baru berlaku mulai ' . displayDate($voucher->start_period) . '.', $voucher);
        }
        if ($voucher->end_period && $today > substr($voucher->end_period, 0, 10)) {
            return $this->fail('Voucher ' . $voucher->code . ' sudah berakhir pada ' . displayDate($voucher->end_period) . '.', $voucher);
        }

        $base = round($base, 2);
        if ($base <= 0) {
            return $this->fail('Belum ada belanja yang bisa dipotong voucher.', $voucher);
        }
        if ($voucher->min_purchase > 0 && $base < (float) $voucher->min_purchase) {
            return $this->fail('Voucher ' . $voucher->code . ' butuh belanja minimal ' . rupiahShort($voucher->min_purchase)
                . ' (belanja sekarang ' . rupiahShort($base) . ').', $voucher);
        }

        $memberId = (int) $memberId;
        if ($voucher->max_per_member > 0) {
            if ($memberId <= 0 || $memberId === self::MEMBER_UMUM) {
                return $this->fail('Voucher ' . $voucher->code . ' khusus member: pilih member dulu.', $voucher);
            }
            $byMember = $this->usedCount($voucher, $memberId);
            if ($byMember >= (int) $voucher->max_per_member) {
                return $this->fail('Member ini sudah memakai voucher ' . $voucher->code . ' ' . $byMember
                    . ' kali (batas ' . (int) $voucher->max_per_member . ' kali per member).', $voucher);
            }
        }

        if ($voucher->quota > 0) {
            $used = $this->usedCount($voucher);
            if ($used >= (int) $voucher->quota) {
                return $this->fail('Kuota voucher ' . $voucher->code . ' habis (' . $used . ' dari ' . (int) $voucher->quota . ' sudah terpakai).', $voucher);
            }
        }

        $nominal = $this->amount($voucher, $base);
        if ($nominal <= 0) {
            return $this->fail('Nominal voucher ' . $voucher->code . ' belum diisi.', $voucher);
        }

        return [
            'ok'      => true,
            'message' => 'Voucher ' . $voucher->code . ' dipakai: potongan ' . rupiahShort($nominal)
                . ($voucher->isPercent() ? ' (' . $voucher->label() . ')' : ''),
            'voucher' => $voucher,
            'nominal' => $nominal,
        ];
    }

    /**
     * Potongan untuk belanja $base. Diskon persen dibulatkan ke bawah ke rupiah
     * penuh, lalu dibatasi max_discount. Potongan tidak pernah melebihi belanja.
     * Rumus yang sama ada di halaman kasir (layout/transaction/form.blade.php).
     */
    public function amount(Voucher $voucher, float $base): float
    {
        if ($voucher->isPercent()) {
            $cut = floor(round($base * (float) $voucher->nominal / 100, 4));
            if ($voucher->max_discount > 0) {
                $cut = min($cut, (float) $voucher->max_discount);
            }
        } else {
            $cut = (float) $voucher->nominal;
        }

        return round(max(0, min($cut, $base)), 2);
    }

    /** Berapa kali voucher dipakai (oleh satu member, bila $memberId diisi). */
    public function usedCount(Voucher $voucher, $memberId = null): int
    {
        return $this->usedQuery()
            ->where('voucher', $voucher->code)
            ->when($memberId, fn ($q) => $q->where('member_id', $memberId))
            ->count();
    }

    /** Pemakaian beberapa voucher sekaligus: [kode => jumlah]. */
    public function usedCounts(array $codes): array
    {
        $counts = [];
        foreach (array_chunk(array_values(array_filter($codes)), 500) as $chunk) {
            $counts += $this->usedQuery()
                ->whereIn('voucher', $chunk)
                ->selectRaw('UPPER(voucher) code, COUNT(*) total')
                ->groupByRaw('UPPER(voucher)')
                ->pluck('total', 'code')
                ->map(fn ($n) => (int) $n)
                ->all();
        }

        return $counts;
    }

    /**
     * Transaksi yang dihitung sebagai pemakaian voucher. Kuota dan batas per
     * member berlaku untuk semua toko, jadi tanpa saringan toko aktif.
     */
    public function usedQuery()
    {
        return Transaction::withoutGlobalScope('toko')->where(fn ($q) => $q->whereNull('type')->orWhereNotIn('type', self::NOT_USED));
    }

    private function fail(string $message, ?Voucher $voucher = null): array
    {
        return ['ok' => false, 'message' => $message, 'voucher' => $voucher, 'nominal' => 0.0];
    }
}
