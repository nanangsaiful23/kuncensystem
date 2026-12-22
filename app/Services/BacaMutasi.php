<?php

namespace App\Services;

use App\Models\AiSetting;
use App\Services\Ai\Ai;
use App\Services\Ai\AiGagal;
use Illuminate\Http\UploadedFile;

/**
 * Baca file mutasi rekening bank menjadi baris seragam:
 * ['tanggal' => Y-m-d, 'waktu' => H:i|null, 'keterangan' => string,
 *  'arah' => masuk|keluar, 'jumlah' => float > 0, 'saldo' => float|null].
 *
 * - CSV / Excel: dibaca langsung; kolom dikenali dari judulnya (Tanggal,
 *   Keterangan, Debit/Kredit atau Jumlah, Saldo, ...).
 * - PDF / foto (mis. e-Statement Bank Jago): dibaca AI (Pengaturan AI), lalu
 *   hitungan saldonya diperiksa baris per baris supaya salah baca ketahuan.
 */
class BacaMutasi
{
    public const MAKS_BERKAS = 6;

    /** Selisih rupiah yang masih dianggap pas. */
    private const TOLERANSI = 1;

    private const BULAN = [
        'jan' => 1, 'januari' => 1, 'january' => 1,
        'feb' => 2, 'februari' => 2, 'pebruari' => 2, 'february' => 2,
        'mar' => 3, 'maret' => 3, 'march' => 3,
        'apr' => 4, 'april' => 4,
        'mei' => 5, 'may' => 5,
        'jun' => 6, 'juni' => 6, 'june' => 6,
        'jul' => 7, 'juli' => 7, 'july' => 7,
        'agu' => 8, 'agt' => 8, 'ags' => 8, 'agustus' => 8, 'aug' => 8, 'august' => 8,
        'sep' => 9, 'sept' => 9, 'september' => 9,
        'okt' => 10, 'oktober' => 10, 'oct' => 10, 'october' => 10,
        'nov' => 11, 'nopember' => 11, 'november' => 11,
        'des' => 12, 'desember' => 12, 'dec' => 12, 'december' => 12,
    ];

    /**
     * @param UploadedFile[] $berkas  satu file tabel/PDF, atau beberapa foto
     *
     * @throws AiGagal|\InvalidArgumentException
     */
    public function baca(array $berkas): array
    {
        $tabel = $gambar = [];
        foreach ($berkas as $f) {
            $ext = strtolower($f->getClientOriginalExtension());
            if (in_array($ext, ['csv', 'txt', 'xlsx', 'xls'], true)) {
                $tabel[] = $f;
            } else {
                $gambar[] = ['mime' => $ext === 'pdf' ? 'application/pdf' : ($f->getMimeType() ?: 'image/jpeg'), 'data' => (string) file_get_contents($f->getRealPath())];
            }
        }
        if ($tabel && $gambar) {
            throw new \InvalidArgumentException('Unggah file CSV/Excel saja, atau PDF/foto saja, jangan dicampur.');
        }

        if ($tabel) {
            $baris = [];
            foreach ($tabel as $f) {
                $baris = array_merge($baris, self::dariTabel(self::isiTabel($f)));
            }
            $hasil = ['baris' => $baris, 'saldo_awal' => null, 'saldo_akhir' => null, 'catatan' => '', 'ai' => null];
        } else {
            $hasil = $this->dariAi($gambar);
        }

        if (! $hasil['baris']) {
            throw new \InvalidArgumentException('Tidak ada baris mutasi yang terbaca dari file ini.'
                . ($hasil['catatan'] ? ' Catatan: ' . $hasil['catatan'] : ''));
        }

        $hasil['cek'] = self::cekSaldo($hasil['baris'], $hasil['saldo_awal'], $hasil['saldo_akhir']);
        $hasil['baris'] = $hasil['cek']['baris'];
        unset($hasil['cek']['baris']);

        return $hasil;
    }

    // ------------------------------------------------------------ CSV / Excel

    /** Isi file tabel sebagai daftar baris (array sel). */
    public static function isiTabel(UploadedFile $f): array
    {
        $ext = strtolower($f->getClientOriginalExtension());
        if ($ext === 'csv' || $ext === 'txt') {
            return self::bacaCsv((string) file_get_contents($f->getRealPath()));
        }

        $jenis = $ext === 'xls' ? \Maatwebsite\Excel\Excel::XLS : \Maatwebsite\Excel\Excel::XLSX;
        $lembar = \Maatwebsite\Excel\Facades\Excel::toArray(new class {}, $f->getRealPath(), null, $jenis);

        return $lembar[0] ?? [];
    }

    /** CSV dengan pemisah koma, titik koma, atau tab (ditebak dari isinya). */
    public static function bacaCsv(string $teks): array
    {
        $teks = preg_replace('/^\xEF\xBB\xBF/', '', $teks);
        $contoh = implode("\n", array_slice(preg_split('/\r\n|\r|\n/', $teks), 0, 30));
        $pemisah = ',';
        $terbanyak = -1;
        foreach ([',', ';', "\t", '|'] as $p) {
            $n = substr_count($contoh, $p);
            if ($n > $terbanyak) {
                [$pemisah, $terbanyak] = [$p, $n];
            }
        }

        $h = fopen('php://memory', 'r+');
        fwrite($h, $teks);
        rewind($h);
        $baris = [];
        while (($r = fgetcsv($h, 0, $pemisah, '"', '')) !== false) {
            $baris[] = $r;
        }
        fclose($h);

        return $baris;
    }

    /**
     * Baris tabel mentah -> baris mutasi. Judul kolom dicari di 40 baris
     * pertama (ekspor bank biasanya diawali info rekening).
     */
    public static function dariTabel(array $rows): array
    {
        $kolom = null;
        $mulai = 0;
        foreach (array_slice($rows, 0, 40, true) as $i => $r) {
            $k = self::kenaliJudul((array) $r);
            if ($k) {
                [$kolom, $mulai] = [$k, $i + 1];
                break;
            }
        }
        if (! $kolom) {
            throw new \InvalidArgumentException('Judul kolom tidak dikenali. File perlu punya kolom Tanggal, Keterangan, dan Debit/Kredit (atau Jumlah).');
        }

        $hasil = [];
        foreach (array_slice($rows, $mulai) as $r) {
            $r = array_values((array) $r);
            $sel = fn (?int $i) => $i === null ? null : ($r[$i] ?? null);

            $ket = trim(implode(' - ', array_filter(array_map(fn ($i) => trim((string) ($r[$i] ?? '')), $kolom['keterangan']), 'strlen')));
            [$tgl, $jam] = self::tanggal($sel($kolom['tanggal']));
            if ($kolom['waktu'] !== null && $jam === null) {
                [, $jam] = self::tanggal('2000-01-01 ' . trim((string) $sel($kolom['waktu'])));
            }

            [$arah, $jumlah] = self::arahJumlah($kolom, $sel);

            if (! $tgl) {
                // Keterangan yang bersambung ke baris berikutnya (tanpa tanggal & angka).
                if ($ket !== '' && $jumlah === null && $hasil) {
                    $hasil[count($hasil) - 1]['keterangan'] .= ' ' . $ket;
                }
                continue;
            }
            if ($jumlah === null || $jumlah <= 0) {
                continue; // baris saldo awal, total, dsb.
            }

            $hasil[] = [
                'tanggal'    => $tgl,
                'waktu'      => $jam,
                'keterangan' => $ket,
                'arah'       => $arah,
                'jumlah'     => $jumlah,
                'saldo'      => $kolom['saldo'] !== null ? self::angka($sel($kolom['saldo'])) : null,
            ];
        }

        return $hasil;
    }

    /** Indeks kolom dari baris judul, atau null kalau baris ini bukan judul. */
    public static function kenaliJudul(array $r): ?array
    {
        $k = ['tanggal' => null, 'waktu' => null, 'saldo' => null, 'masuk' => null, 'keluar' => null, 'jenis' => null, 'jumlah' => null, 'keterangan' => []];
        $ada = fn (array $kata, array $token, string $teks) => (bool) array_filter($kata, fn ($w) => strlen($w) <= 3 ? in_array($w, $token, true) : str_contains($teks, $w));

        foreach (array_values($r) as $i => $sel) {
            $teks = strtolower(trim((string) $sel));
            if ($teks === '' || is_numeric($teks)) {
                continue;
            }
            $token = preg_split('/[^a-z]+/', $teks, -1, PREG_SPLIT_NO_EMPTY);
            $debit = $ada(['debit', 'debet', 'db', 'keluar', 'pengeluaran', 'withdrawal', 'outgoing'], $token, $teks);
            $kredit = $ada(['kredit', 'credit', 'cr', 'masuk', 'pemasukan', 'deposit', 'incoming'], $token, $teks);

            if ($k['tanggal'] === null && $ada(['tanggal', 'tgl', 'date'], $token, $teks)) {
                $k['tanggal'] = $i;
            } elseif ($k['waktu'] === null && $ada(['jam', 'waktu', 'time'], $token, $teks)) {
                $k['waktu'] = $i;
            } elseif ($k['saldo'] === null && $ada(['saldo', 'balance'], $token, $teks)) {
                $k['saldo'] = $i;
            } elseif ($debit && $kredit) {
                $k['jenis'] ??= $i;
            } elseif ($debit && $k['keluar'] === null) {
                $k['keluar'] = $i;
            } elseif ($kredit && $k['masuk'] === null) {
                $k['masuk'] = $i;
            } elseif ($k['jenis'] === null && $ada(['tipe', 'type', 'jenis'], $token, $teks) && ! $ada(['transaksi', 'transaction'], $token, $teks)) {
                $k['jenis'] = $i;
            } elseif ($k['jumlah'] === null && $ada(['jumlah', 'amount', 'nominal', 'mutasi', 'nilai'], $token, $teks)) {
                $k['jumlah'] = $i;
            } elseif ($ada(['keterangan', 'deskripsi', 'description', 'rincian', 'detail', 'uraian', 'catatan', 'remark', 'berita', 'sumber', 'tujuan', 'nama', 'transaksi', 'transaction', 'note', 'notes'], $token, $teks)) {
                $k['keterangan'][] = $i;
            }
        }

        // Waktu tanpa kolom tanggal terpisah: kolom "Waktu" itulah tanggalnya.
        if ($k['tanggal'] === null && $k['waktu'] !== null) {
            [$k['tanggal'], $k['waktu']] = [$k['waktu'], null];
        }

        $adaAngka = ($k['masuk'] !== null && $k['keluar'] !== null) || $k['jumlah'] !== null;

        return $k['tanggal'] !== null && $adaAngka && $k['keterangan'] ? $k : null;
    }

    /** @return array{0: string|null, 1: float|null} arah & jumlah satu baris tabel */
    private static function arahJumlah(array $kolom, callable $sel): array
    {
        if ($kolom['masuk'] !== null && $kolom['keluar'] !== null) {
            $masuk = abs((float) self::angka($sel($kolom['masuk'])));
            $keluar = abs((float) self::angka($sel($kolom['keluar'])));
            if ($masuk > 0 && $keluar == 0) {
                return ['masuk', $masuk];
            }
            if ($keluar > 0 && $masuk == 0) {
                return ['keluar', $keluar];
            }

            return [null, null];
        }

        $mentah = (string) $sel($kolom['jumlah']);
        $nilai = self::angka($mentah);
        if ($nilai === null || $nilai == 0) {
            return [null, null];
        }

        $arah = $nilai < 0 ? 'keluar' : null;
        $penanda = strtolower($mentah . ' ' . ($kolom['jenis'] !== null ? (string) $sel($kolom['jenis']) : ''));
        if (preg_match('/\b(cr|kredit|credit|masuk|k|c)\b/', $penanda)) {
            $arah = 'masuk';
        } elseif (preg_match('/\b(db|dr|debit|debet|keluar|d)\b/', $penanda)) {
            $arah = 'keluar';
        } elseif (str_starts_with(ltrim($mentah), '+')) {
            $arah = 'masuk';
        }

        return [$arah ?? 'masuk', abs($nilai)];
    }

    // ------------------------------------------------------------ PDF / foto (AI)

    /** @throws AiGagal */
    private function dariAi(array $gambar): array
    {
        $setting = AiSetting::aktif();
        if (! $setting) {
            throw new AiGagal('Pengaturan AI belum lengkap. Minta superadmin mengisi Pengaturan AI (penyedia, model, API key) untuk membaca PDF/foto mutasi.');
        }

        $hasil = Ai::jsonDariGambar('baca_mutasi', $setting, $gambar, self::instruksi(count($gambar)), self::skema());
        $json = $hasil['json'] ?? [];

        $baris = [];
        foreach ((array) ($json['baris'] ?? []) as $b) {
            [$tgl, $jam] = self::tanggal(trim(($b['tanggal'] ?? '') . ' ' . ($b['waktu'] ?? '')));
            $masuk = abs((float) ($b['masuk'] ?? 0));
            $keluar = abs((float) ($b['keluar'] ?? 0));
            if (! $tgl || ($masuk > 0) === ($keluar > 0)) {
                continue;
            }
            $saldo = $b['saldo'] ?? null;
            $baris[] = [
                'tanggal'    => $tgl,
                'waktu'      => $jam,
                'keterangan' => trim((string) ($b['keterangan'] ?? '')),
                'arah'       => $masuk > 0 ? 'masuk' : 'keluar',
                'jumlah'     => $masuk > 0 ? $masuk : $keluar,
                'saldo'      => is_numeric($saldo) && (float) $saldo != 0 ? (float) $saldo : null,
            ];
        }

        $angka = fn ($v) => is_numeric($v) && (float) $v != 0 ? (float) $v : null;

        return [
            'baris'       => $baris,
            'saldo_awal'  => $angka($json['saldo_awal'] ?? null),
            'saldo_akhir' => $angka($json['saldo_akhir'] ?? null),
            'catatan'     => trim((string) ($json['catatan'] ?? '')),
            'ai'          => [
                'model'        => $hasil['model'] ?? $setting->model,
                'duration_ms'  => $hasil['duration_ms'] ?? null,
                'total_tokens' => $hasil['total_tokens'] ?? null,
            ],
        ];
    }

    public static function instruksi(int $jumlah): string
    {
        $bagian = $jumlah > 1
            ? "Ada {$jumlah} berkas/foto: semuanya bagian dari SATU mutasi rekening, urut. Gabungkan barisnya; baris yang terlihat di dua foto ditulis sekali saja.\n"
            : '';

        return <<<TXT
Kamu membaca mutasi rekening / e-Statement / riwayat transaksi bank di Indonesia (misalnya Bank Jago, BCA, BRI, Mandiri).
{$bagian}Salin SETIAP transaksi APA ADANYA ke JSON sesuai skema. Jangan mengarang, jangan melewatkan baris.

Aturan:
- Angka sebagai angka JSON tanpa pemisah ribuan. Format Indonesia: "12.500" = 12500, "1.234,50" = 1234.5. Dalam rupiah.
- baris: satu transaksi = satu baris, urut seperti di dokumen (jangan diurutkan ulang).
  - tanggal: format YYYY-MM-DD. Tahun dari periode dokumen kalau di baris hanya tertulis tanggal & bulan.
  - waktu: jam transaksi HH:MM kalau tertulis, selain itu "".
  - keterangan: gabungan rincian transaksi, nama pengirim/penerima (sumber/tujuan), dan catatan/berita transfer di baris itu, dipisah " - ". Termasuk teks yang terpotong ke baris di bawahnya.
  - masuk: uang MASUK ke rekening (kredit, tanda +, "Uang Masuk", CR). 0 kalau bukan.
  - keluar: uang KELUAR dari rekening (debit, tanda -, "Uang Keluar", DB, biaya, pembayaran). 0 kalau bukan.
  - Satu baris hanya boleh punya masuk ATAU keluar, tidak keduanya.
  - saldo: saldo SESUDAH transaksi itu kalau ada kolom saldo, selain itu 0.
  - Periksa: saldo baris sebelumnya + masuk − keluar = saldo baris ini (atau kebalikannya kalau dokumen urut dari yang terbaru). Kalau tidak cocok, baca ulang baris itu.
- Bukan baris transaksi: judul kolom yang terulang, "Saldo Awal", "Saldo Akhir", total/ringkasan, nomor halaman, info rekening.
- saldo_awal: saldo awal periode kalau tertulis, selain itu 0. saldo_akhir: saldo akhir periode kalau tertulis, selain itu 0.
- catatan: hal penting (bagian tidak terbaca, halaman terpotong), "" kalau tidak ada. Kalau dokumen bukan mutasi bank, baris kosong dan jelaskan di catatan.
Jawab hanya JSON.
TXT;
    }

    public static function skema(): array
    {
        $teks = ['type' => 'string'];
        $angka = ['type' => 'number'];

        return [
            'type'       => 'object',
            'properties' => [
                'saldo_awal'  => $angka,
                'saldo_akhir' => $angka,
                'baris'       => [
                    'type'  => 'array',
                    'items' => [
                        'type'       => 'object',
                        'properties' => [
                            'tanggal'    => $teks + ['description' => 'YYYY-MM-DD'],
                            'waktu'      => $teks,
                            'keterangan' => $teks,
                            'masuk'      => $angka,
                            'keluar'     => $angka,
                            'saldo'      => $angka,
                        ],
                        'required'   => ['tanggal', 'keterangan', 'masuk', 'keluar', 'saldo'],
                    ],
                ],
                'catatan'     => $teks,
            ],
            'required'   => ['baris', 'saldo_awal', 'saldo_akhir', 'catatan'],
        ];
    }

    // ------------------------------------------------------------ pemeriksaan

    /**
     * Cek berantai: saldo sebelumnya + masuk − keluar = saldo baris ini. Dokumen
     * yang urut dari terbaru dibalik dulu (dipilih urutan yang paling cocok).
     * Baris yang hitungannya tidak pas diberi 'periksa' => true.
     */
    public static function cekSaldo(array $baris, ?float $saldoAwal, ?float $saldoAkhir): array
    {
        $bersaldo = count(array_filter($baris, fn ($b) => $b['saldo'] !== null));
        $hasil = ['berantai' => false, 'salah' => 0, 'total_cocok' => null, 'dibalik' => false];

        if ($bersaldo >= 2 && $bersaldo === count($baris)) {
            $naik = self::salahBerantai($baris, $saldoAwal);
            $turun = self::salahBerantai(array_reverse($baris), $saldoAwal);
            if (count($turun) < count($naik)) {
                $baris = array_reverse($baris);
                $naik = $turun;
                $hasil['dibalik'] = true;
            }
            foreach ($naik as $i) {
                $baris[$i]['periksa'] = true;
            }
            $hasil['berantai'] = true;
            $hasil['salah'] = count($naik);
            $saldoAwal ??= $baris[0]['saldo'] - self::bertanda($baris[0]);
            $saldoAkhir ??= $baris[count($baris) - 1]['saldo'];
        }

        if ($saldoAwal !== null && $saldoAkhir !== null) {
            $hitung = $saldoAwal + array_sum(array_map([self::class, 'bertanda'], $baris));
            $hasil['total_cocok'] = abs($hitung - $saldoAkhir) <= self::TOLERANSI;
            $hasil['saldo_hitung'] = $hitung;
        }

        $hasil['saldo_awal'] = $saldoAwal;
        $hasil['saldo_akhir'] = $saldoAkhir;
        $hasil['total_masuk'] = array_sum(array_map(fn ($b) => $b['arah'] === 'masuk' ? $b['jumlah'] : 0, $baris));
        $hasil['total_keluar'] = array_sum(array_map(fn ($b) => $b['arah'] === 'keluar' ? $b['jumlah'] : 0, $baris));
        $hasil['baris'] = $baris;

        return $hasil;
    }

    /** Indeks baris yang saldonya tidak cocok dengan baris sebelumnya. */
    private static function salahBerantai(array $baris, ?float $saldoAwal): array
    {
        $salah = [];
        foreach ($baris as $i => $b) {
            $sebelum = $i === 0 ? $saldoAwal : $baris[$i - 1]['saldo'];
            if ($sebelum !== null && abs($sebelum + self::bertanda($b) - $b['saldo']) > self::TOLERANSI) {
                $salah[] = $i;
            }
        }

        return $salah;
    }

    public static function bertanda(array $b): float
    {
        return $b['arah'] === 'masuk' ? $b['jumlah'] : -$b['jumlah'];
    }

    // ------------------------------------------------------------ angka & tanggal

    /** "1.234.567,00" / "1,234,567.00" / "-50.000" / "Rp 50.000 CR" / "(50.000)" -> float */
    public static function angka($v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        $s = trim((string) $v);
        $negatif = str_starts_with($s, '-') || (str_starts_with($s, '(') && str_ends_with($s, ')'));
        $s = preg_replace('/[^0-9.,]/', '', $s);
        if ($s === '' || ! preg_match('/\d/', $s)) {
            return null;
        }

        $titik = strrpos($s, '.');
        $koma = strrpos($s, ',');
        if ($titik !== false && $koma !== false) {
            $desimal = $titik > $koma ? '.' : ',';
            $ribuan = $desimal === '.' ? ',' : '.';
            $s = str_replace([$ribuan, $desimal], ['', '.'], $s);
        } elseif ($titik !== false || $koma !== false) {
            $p = $titik !== false ? '.' : ',';
            // 12.500 / 1.250.000 = ribuan; 12.5 / 12,50 = desimal.
            $s = preg_match('/^\d{1,3}(\\' . $p . '\d{3})+$/', $s) ? str_replace($p, '', $s) : str_replace($p, '.', $s);
        }

        return $negatif ? -(float) $s : (float) $s;
    }

    /**
     * Tanggal & jam dari teks/angka Excel. Urutan hari-bulan (Indonesia);
     * bulan boleh nama (Des, Desember, Dec).
     *
     * @return array{0: string|null, 1: string|null}
     */
    public static function tanggal($v): array
    {
        if ($v === null || $v === '') {
            return [null, null];
        }
        if (is_numeric($v) && (float) $v > 20000 && (float) $v < 80000) {
            $d = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $v);
            $jam = $d->format('H:i');

            return [$d->format('Y-m-d'), $jam === '00:00' ? null : $jam];
        }
        if ($v instanceof \DateTimeInterface) {
            return [$v->format('Y-m-d'), null];
        }

        $s = strtolower(trim((string) $v));

        $y = $mo = $d = null;
        if (preg_match('/\b(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})\b/', $s, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/\b(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2,4})\b/', $s, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            if ($mo > 12 && $d <= 12) {
                [$d, $mo] = [$mo, $d];
            }
        } elseif (preg_match('/\b(\d{1,2})[\s\-\/.]*([a-z]{3,9})[\s\-\/.,]*(\d{2,4})\b/', $s, $m) && isset(self::BULAN[$m[2]])) {
            [$d, $mo, $y] = [(int) $m[1], self::BULAN[$m[2]], (int) $m[3]];
        }
        if ($y === null) {
            return [null, null];
        }
        if ($y < 100) {
            $y += 2000;
        }

        // Jam dicari di sisa teks sesudah tanggalnya dibuang.
        $sisa = str_replace($m[0], ' ', $s);
        $jam = null;
        if (preg_match('/\b(\d{1,2})[:.](\d{2})\b/', $sisa, $j) && (int) $j[1] <= 23 && (int) $j[2] <= 59) {
            $jam = sprintf('%02d:%02d', $j[1], $j[2]);
        }

        return checkdate($mo, $d, $y) ? [sprintf('%04d-%02d-%02d', $y, $mo, $d), $jam] : [null, null];
    }
}
