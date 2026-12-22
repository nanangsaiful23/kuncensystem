<?php

namespace App\Services;

use App\Models\Account;
use App\Models\BankMutation;
use App\Models\BankMutationRule;
use App\Models\Journal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Mutasi bank -> jurnal Kas di Bank, untuk toko aktif.
 *
 * 1. simpan()    : baris hasil BacaMutasi masuk ke bank_mutations (yang pernah
 *                  diunggah dilewati lewat hash).
 * 2. cocokkan()  : mutasi yang sudah punya jurnal (penjualan transfer, loading
 *                  dibayar bank, biaya yang sudah diketik, ...) ditandai "cocok":
 *                  akun bank sama, arah sama, nominal sama, tanggal selisih
 *                  paling lama JENDELA_HARI. Jurnal itu tidak dibuat lagi.
 * 2b. cocokkanSelisih(): nominal beda tipis (ongkos plastik/bungkus kado, biaya
 *                  admin) diusulkan berpasangan; dikonfirmasi = hanya selisihnya
 *                  yang dijurnal.
 * 3. jurnalkan() : sisanya dijurnal dengan akun lawan pilihan (disarankan dari
 *                  aturan kata kunci), type bank_mutation, type_id = id mutasi.
 */
class MutasiBank
{
    public const JENDELA_HARI = 3;

    public const TYPE_JURNAL = 'bank_mutation';

    /** Batas bawaan selisih nominal untuk usulan "cocok, ada selisih" (rupiah). */
    public const BATAS_SELISIH = 5000;
    public const BATAS_SELISIH_MAKS = 50000;

    /** Akun kas yang bisa dipilih sebagai rekening bank (111x selain Kas di Tangan). */
    public static function akunBank()
    {
        return Account::where('code', 'like', '111%')->where('code', '<>', JurnalSumber::KAS)->orderBy('code')->get(['id', 'code', 'name']);
    }

    /** Sidik baris: saldo membuat baris unik; tanpa saldo pakai jam & keterangan. */
    public static function hash(array $b, int $ke): string
    {
        $kunci = $b['saldo'] !== null
            ? [$b['tanggal'], $b['arah'], number_format($b['jumlah'], 2, '.', ''), number_format($b['saldo'], 2, '.', '')]
            : [$b['tanggal'], $b['waktu'], preg_replace('/[^a-z0-9]+/', '', strtolower($b['keterangan'])), $b['arah'], number_format($b['jumlah'], 2, '.', '')];

        return sha1(implode('|', $kunci) . '|' . $ke);
    }

    /** Beri tiap baris hash (baris kembar dalam satu file dibedakan urutannya). */
    public static function beriHash(array $baris): array
    {
        $kembar = [];
        foreach ($baris as &$b) {
            $dasar = self::hash($b, 0);
            $ke = $kembar[$dasar] = ($kembar[$dasar] ?? -1) + 1;
            $b['hash'] = $ke === 0 ? $dasar : self::hash($b, $ke);
        }
        unset($b);

        return $baris;
    }

    /** Hash yang sudah tersimpan untuk akun ini (toko aktif). */
    public static function sudahAda(int $akun, array $hash): array
    {
        $ada = [];
        foreach (array_chunk(array_values(array_unique($hash)), 500) as $potong) {
            $ada = array_merge($ada, BankMutation::where('account_id', $akun)->whereIn('hash', $potong)->pluck('hash')->all());
        }

        return array_flip($ada);
    }

    /** @return array{baru: int, dobel: int} */
    public static function simpan(int $akun, array $baris, ?string $sumber): array
    {
        $baris = self::beriHash($baris);
        $ada = self::sudahAda($akun, array_column($baris, 'hash'));
        $now = now();
        $baru = 0;

        foreach ($baris as $b) {
            if (isset($ada[$b['hash']])) {
                continue;
            }
            $baru += DB::table('bank_mutations')->insertOrIgnore([
                'store_id'      => tokoAktif(),
                'account_id'    => $akun,
                'mutation_date' => $b['tanggal'],
                'mutation_time' => $b['waktu'],
                'description'   => Str::limit($b['keterangan'], 495, ''),
                'direction'     => $b['arah'],
                'amount'        => round($b['jumlah'], 2),
                'balance'       => $b['saldo'],
                'hash'          => $b['hash'],
                'status'        => BankMutation::BARU,
                'source_file'   => $sumber ? Str::limit($sumber, 185, '') : null,
                'admin_id'      => optional(\Auth::guard('admin')->user())->id,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
            $ada[$b['hash']] = true;
        }

        return ['baru' => $baru, 'dobel' => count($baris) - $baru];
    }

    /**
     * Tahap 1: tandai mutasi "baru" yang jurnalnya sudah ada (nominal sama
     * persis) sebagai "cocok". Satu jurnal hanya untuk satu mutasi; bila ada
     * beberapa calon, dipilih tanggal terdekat (jurnal pada/sebelum tanggal
     * mutasi didahulukan).
     */
    public static function cocokkan(int $akun): int
    {
        $mutasi = self::mutasiBaru($akun);
        if ($mutasi->isEmpty()) {
            return 0;
        }

        // Kelompokkan calon per arah + nominal supaya pencarian cepat.
        $calon = [];
        foreach (self::calon($akun, $mutasi) as $j) {
            $calon[self::arahJurnal($j, $akun) . '|' . number_format((float) $j->debit, 2, '.', '')][] = $j;
        }

        $cocok = 0;
        foreach ($mutasi as $m) {
            $kunci = $m->direction . '|' . number_format($m->amount, 2, '.', '');
            $pilih = null;
            $skor = null;
            foreach ($calon[$kunci] ?? [] as $i => $j) {
                $selisih = self::selisihHari($j, $m);
                if (abs($selisih) > self::JENDELA_HARI) {
                    continue;
                }
                $s = abs($selisih) * 2 + ($selisih > 0 ? 1 : 0);
                if ($skor === null || $s < $skor) {
                    [$pilih, $skor] = [$i, $s];
                }
            }
            if ($pilih === null) {
                continue;
            }
            $m->update(['status' => BankMutation::COCOK, 'journal_id' => $calon[$kunci][$pilih]->id]);
            unset($calon[$kunci][$pilih]);
            $cocok++;
        }

        return $cocok;
    }

    /**
     * Tahap 2: mutasi "baru" yang nominalnya beda tipis (paling banyak $batas
     * rupiah, dan tidak lebih dari separuh nominal jurnal) dari jurnal yang
     * belum berpasangan, mis. pembeli menambah ongkos kantong plastik / bungkus
     * kado, atau uangnya terpotong biaya admin. Hanya diusulkan (status
     * "selisih"); jurnal selisihnya dibuat saat dikonfirmasi. Pasangan dipilih
     * dari selisih nominal terkecil, lalu tanggal terdekat. Pasangan yang pernah
     * ditolak tidak diusulkan lagi.
     */
    public static function cocokkanSelisih(int $akun, float $batas = self::BATAS_SELISIH): int
    {
        if ($batas < 1) {
            return 0;
        }
        $mutasi = self::mutasiBaru($akun);
        if ($mutasi->isEmpty()) {
            return 0;
        }

        $perHari = [];
        foreach (self::calon($akun, $mutasi) as $j) {
            $perHari[self::arahJurnal($j, $akun) . '|' . substr((string) $j->journal_date, 0, 10)][] = $j;
        }

        $pasangan = [];
        foreach ($mutasi as $m) {
            $ditolak = array_flip($m->ditolak());
            for ($h = -self::JENDELA_HARI; $h <= self::JENDELA_HARI; $h++) {
                $tgl = date('Y-m-d', strtotime($m->mutation_date . ' ' . ($h >= 0 ? '+' : '') . $h . ' days'));
                foreach ($perHari[$m->direction . '|' . $tgl] ?? [] as $j) {
                    $beda = round(abs($m->amount - (float) $j->debit), 2);
                    if ($beda < 0.01 || $beda > $batas || $beda * 2 > (float) $j->debit || isset($ditolak[$j->id])) {
                        continue;
                    }
                    $pasangan[] = [$beda, abs($h) * 2 + ($h > 0 ? 1 : 0), $m, $j];
                }
            }
        }
        usort($pasangan, fn ($a, $b) => [$a[0], $a[1], $a[2]->id, $a[3]->id] <=> [$b[0], $b[1], $b[2]->id, $b[3]->id]);

        $mDipakai = [];
        $jDipakai = [];
        foreach ($pasangan as [, , $m, $j]) {
            if (isset($mDipakai[$m->id]) || isset($jDipakai[$j->id])) {
                continue;
            }
            $m->update(['status' => BankMutation::SELISIH, 'journal_id' => $j->id]);
            $mDipakai[$m->id] = $jDipakai[$j->id] = true;
        }

        return count($mDipakai);
    }

    private static function mutasiBaru(int $akun)
    {
        return BankMutation::where('account_id', $akun)->where('status', BankMutation::BARU)
            ->orderBy('mutation_date')->orderBy('id')->get();
    }

    /**
     * Jurnal akun bank di sekitar tanggal $mutasi (± JENDELA_HARI) yang belum
     * berpasangan dengan mutasi mana pun. Jurnal yang dibuat dari mutasi
     * (type bank_mutation, termasuk jurnal selisih) bukan calon.
     */
    private static function calon(int $akun, $mutasi)
    {
        $dari = \Carbon\Carbon::parse($mutasi->min('mutation_date'))->subDays(self::JENDELA_HARI)->toDateString();
        $sampai = \Carbon\Carbon::parse($mutasi->max('mutation_date'))->addDays(self::JENDELA_HARI)->toDateString();

        $terpakai = array_flip(BankMutation::where('account_id', $akun)->whereNotNull('journal_id')
            ->whereBetween('mutation_date', [
                \Carbon\Carbon::parse($dari)->subDays(self::JENDELA_HARI)->toDateString(),
                \Carbon\Carbon::parse($sampai)->addDays(self::JENDELA_HARI)->toDateString(),
            ])->pluck('journal_id')->all());

        return self::bukanDariMutasi(Journal::whereBetween('journal_date', [$dari, $sampai]))
            ->where(fn ($q) => $q->where('debit_account_id', $akun)->orWhere('credit_account_id', $akun))
            ->whereColumn('debit_account_id', '<>', 'credit_account_id')
            ->orderBy('id')
            ->get(['id', 'journal_date', 'debit', 'debit_account_id', 'credit_account_id'])
            ->reject(fn ($j) => isset($terpakai[$j->id]))
            ->values();
    }

    private static function bukanDariMutasi($query)
    {
        return $query->where(fn ($q) => $q->whereNull('type')->orWhere('type', '<>', self::TYPE_JURNAL));
    }

    private static function arahJurnal($j, int $akun): string
    {
        return (int) $j->debit_account_id === $akun ? 'masuk' : 'keluar';
    }

    /** Tanggal jurnal − tanggal mutasi, dalam hari. */
    private static function selisihHari($j, BankMutation $m): int
    {
        return (int) round((strtotime(substr((string) $j->journal_date, 0, 10)) - strtotime($m->mutation_date)) / 86400);
    }

    public static function namaSelisih(BankMutation $m): string
    {
        return Str::limit('Selisih mutasi bank: ' . ($m->description !== '' ? $m->description : ($m->journal->name ?? '')), 185);
    }

    /**
     * Terima pasangan "selisih": mutasi jadi "cocok" dengan jurnal pasangannya
     * dan hanya selisihnya yang dijurnal ke $akunLawan (type bank_mutation,
     * type_id = id mutasi). Di bank lebih banyak dari jurnal (uang masuk lebih /
     * uang keluar kurang): D bank / K lawan; sebaliknya D lawan / K bank.
     */
    public static function konfirmasiSelisih(BankMutation $m, int $akunLawan, ?string $nama = null): ?Journal
    {
        if ($m->status !== BankMutation::SELISIH || ! $m->journal) {
            throw new \InvalidArgumentException('Mutasi ' . $m->mutation_date . ' tidak sedang menunggu konfirmasi selisih.');
        }
        $selisih = $m->selisih();
        if (abs($selisih) >= 0.01 && ($akunLawan === (int) $m->account_id || ! Account::whereKey($akunLawan)->exists())) {
            throw new \InvalidArgumentException('Mutasi ' . $m->mutation_date . ' Rp ' . number_format($m->amount, 0, ',', '.') . ': akun selisih belum dipilih / tidak valid.');
        }

        return DB::transaction(function () use ($m, $selisih, $akunLawan, $nama) {
            $journal = null;
            if (abs($selisih) >= 0.01) {
                $bankBertambah = ($m->direction === 'masuk') === ($selisih > 0);
                $journal = Journal::create([
                    'type'              => self::TYPE_JURNAL,
                    'type_id'           => $m->id,
                    'journal_date'      => $m->mutation_date,
                    'name'              => trim((string) $nama) !== '' ? Str::limit(trim($nama), 185) : self::namaSelisih($m),
                    'debit_account_id'  => $bankBertambah ? $m->account_id : $akunLawan,
                    'credit_account_id' => $bankBertambah ? $akunLawan : $m->account_id,
                    'debit'             => abs($selisih),
                    'credit'            => abs($selisih),
                ]);
            }
            $m->update(['status' => BankMutation::COCOK]);

            return $journal;
        });
    }

    /** Pasangan "selisih" salah: mutasi kembali "baru", jurnal itu tidak diusulkan lagi untuknya. */
    public static function tolakSelisih(BankMutation $m): void
    {
        if ($m->status !== BankMutation::SELISIH) {
            throw new \InvalidArgumentException('Mutasi ' . $m->mutation_date . ' tidak sedang menunggu konfirmasi selisih.');
        }
        $ditolak = array_slice(array_values(array_unique(array_merge($m->ditolak(), [(int) $m->journal_id]))), -40);
        $m->update(['status' => BankMutation::BARU, 'journal_id' => null, 'rejected_journal_ids' => implode(',', $ditolak)]);
    }

    /**
     * Saran akun lawan per mutasi dari aturan kata kunci (kata kunci terpanjang
     * yang ada di keterangan menang).
     *
     * @return array<int, BankMutationRule>  id mutasi => aturan
     */
    public static function saran($mutasi): array
    {
        $aturan = BankMutationRule::all()->sortByDesc(fn ($a) => mb_strlen($a->keyword));
        $hasil = [];
        foreach ($mutasi as $m) {
            foreach ($aturan as $a) {
                if (($a->direction === null || $a->direction === $m->direction) && mb_stripos($m->description, $a->keyword) !== false) {
                    $hasil[$m->id] = $a;
                    break;
                }
            }
        }

        return $hasil;
    }

    public static function namaBawaan(BankMutation $m): string
    {
        return Str::limit('Mutasi bank: ' . ($m->description !== '' ? $m->description : ($m->direction === 'masuk' ? 'uang masuk' : 'uang keluar')), 185);
    }

    /**
     * Buat jurnal untuk mutasi "baru". Masuk: D bank / K akun lawan; keluar:
     * D akun lawan / K bank. $kunci terisi = simpan aturan untuk mutasi berikutnya.
     */
    public static function jurnalkan(BankMutation $m, int $akunLawan, ?string $nama, ?string $kunci): Journal
    {
        if ($m->status !== BankMutation::BARU) {
            throw new \InvalidArgumentException('Mutasi ' . $m->mutation_date . ' sudah diurus (status ' . $m->status . ').');
        }
        if ($akunLawan === (int) $m->account_id || ! Account::whereKey($akunLawan)->exists()) {
            throw new \InvalidArgumentException('Akun lawan mutasi ' . $m->mutation_date . ' tidak valid.');
        }

        $nama = trim((string) $nama) !== '' ? Str::limit(trim($nama), 185) : self::namaBawaan($m);
        $masuk = $m->direction === 'masuk';

        $journal = Journal::create([
            'type'              => self::TYPE_JURNAL,
            'type_id'           => $m->id,
            'journal_date'      => $m->mutation_date,
            'name'              => $nama,
            'debit_account_id'  => $masuk ? $m->account_id : $akunLawan,
            'credit_account_id' => $masuk ? $akunLawan : $m->account_id,
            'debit'             => $m->amount,
            'credit'            => $m->amount,
        ]);
        $m->update(['status' => BankMutation::JURNAL, 'journal_id' => $journal->id]);

        $kunci = trim(mb_strtolower((string) $kunci));
        if ($kunci !== '') {
            BankMutationRule::updateOrCreate(
                ['keyword' => mb_substr($kunci, 0, 100), 'direction' => $m->direction],
                ['account_id' => $akunLawan, 'name' => $nama !== self::namaBawaan($m) ? $nama : null]
            );
        }

        return $journal;
    }

    /**
     * Kembalikan mutasi ke "baru"; jurnal yang dibuat dari mutasi ini (jurnal
     * penuh atau jurnal selisih) ikut dihapus. Jurnal pasangan "cocok" tetap.
     */
    public static function batal(BankMutation $m): void
    {
        DB::transaction(function () use ($m) {
            Journal::where('type', self::TYPE_JURNAL)->where('type_id', $m->id)->get()->each->delete();
            $m->update(['status' => BankMutation::BARU, 'journal_id' => null]);
        });
    }

    /**
     * Jurnal akun bank di rentang tanggal yang tidak tercatat di mutasi mana pun
     * (mis. penjualan yang ditandai transfer padahal tunai, atau salah ketik).
     */
    public static function jurnalTanpaMutasi(int $akun, string $dari, string $sampai)
    {
        $terpakai = BankMutation::where('account_id', $akun)->whereNotNull('journal_id')
            ->whereBetween('mutation_date', [
                \Carbon\Carbon::parse($dari)->subDays(self::JENDELA_HARI)->toDateString(),
                \Carbon\Carbon::parse($sampai)->addDays(self::JENDELA_HARI)->toDateString(),
            ])->pluck('journal_id')->flip();

        return self::bukanDariMutasi(Journal::whereBetween('journal_date', [$dari, $sampai]))
            ->where(fn ($q) => $q->where('debit_account_id', $akun)->orWhere('credit_account_id', $akun))
            ->whereColumn('debit_account_id', '<>', 'credit_account_id')
            ->orderBy('journal_date')->orderBy('id')
            ->get()
            ->reject(fn ($j) => isset($terpakai[$j->id]))
            ->values();
    }
}
