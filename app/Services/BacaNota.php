<?php

namespace App\Services;

use App\Models\AiSetting;
use App\Services\Ai\Ai;
use App\Services\Ai\AiGagal;
use Illuminate\Support\Facades\DB;

/**
 * Baca foto nota distributor dengan AI (POST /admin/api/loading-read-nota).
 *
 * AI HANYA membaca isi nota (header + baris apa adanya). Mencocokkan nama di
 * nota ke barang tetap di sistem (PencocokanLoading / alias distributor),
 * dan form loading diisi lewat window.ntnLoading.fill() sesudah dicek user.
 * Foto tidak disimpan: hanya dikirim ke AI lalu dibuang bersama request.
 */
class BacaNota
{
    public const MAKS_FOTO = 4;

    /** Selisih yang masih dianggap pas (pembulatan di nota). */
    private const TOLERANSI = 2;

    /**
     * @param array<int, array{mime: string, data: string}> $foto
     *
     * @throws AiGagal
     */
    public function baca(array $foto): array
    {
        $setting = AiSetting::aktif();
        if (! $setting) {
            throw new AiGagal('Pengaturan AI belum lengkap. Minta superadmin mengisi Pengaturan AI (penyedia, model, API key).');
        }

        $hasil = Ai::jsonDariGambar('baca_nota', $setting, $foto, self::instruksi(count($foto)), self::skema());
        $nota  = self::rapikan($hasil['json']);

        return [
            'nota'        => $nota,
            'distributor' => self::tebakDistributor($nota['distributor']),
            'cek'         => self::cekHitungan($nota),
            'ai'          => [
                'provider'     => $setting->provider,
                'model'        => $hasil['model'] ?? $setting->model,
                'duration_ms'  => $hasil['duration_ms'] ?? null,
                'total_tokens' => $hasil['total_tokens'],
            ],
        ];
    }

    /**
     * Paling lama satu pembacaan (detik): tiap model (utama, lalu cadangan)
     * menunggu paling lama batas waktunya, ditambah jeda coba ulang saat ramai.
     */
    public static function batasDetik(?AiSetting $setting = null): int
    {
        $setting ??= AiSetting::aktif();
        $perModel = ($setting?->timeout ?: AiSetting::TIMEOUT_BAWAAN) + 15;

        return $perModel * ($setting?->fallback_model ? 2 : 1);
    }

    public static function instruksi(int $jumlahFoto): string
    {
        $halaman = $jumlahFoto > 1
            ? "Ada {$jumlahFoto} foto: semuanya halaman/bagian dari SATU nota yang sama, urut. Gabungkan barisnya; kalau ada baris yang terlihat di dua foto (tumpang tindih), tulis sekali saja.\n"
            : '';

        return <<<TXT
Kamu membaca foto nota/faktur pembelian dari distributor untuk toko di Indonesia.
{$halaman}Salin isi nota APA ADANYA ke JSON sesuai skema. Jangan menebak barang yang tidak tertulis, jangan mengarang angka.

Aturan:
- Angka ditulis sebagai angka JSON tanpa pemisah ribuan. Format Indonesia: "12.500" = 12500, "1.234,5" = 1234.5. Harga dalam rupiah.
- items: satu baris barang di nota = satu item, urut seperti di nota. Baca per baris secara mendatar: semua angka satu item diambil dari baris yang SAMA dengan nama barangnya, jangan bergeser ke baris atas/bawah.
  - Nama yang terpotong ke baris berikutnya (tanpa angka sendiri) tetap satu item.
  - Bukan item: baris "Subtotal dari halaman sebelumnya", subtotal/TOTAL per halaman, "BERSAMBUNG", judul kolom yang terulang di halaman berikutnya.
  - no: nomor urut baris seperti tertulis di kolom NO nota (nota beberapa halaman biasanya bersambung: 1–9, 10–18, ...). 0 kalau nota tidak punya kolom nomor. Jangan mengarang nomor.
  - nama: nama barang persis seperti tertulis (boleh singkatan), tanpa jumlah/harga.
  - kode: kode/SKU barang distributor kalau ada kolomnya, selain itu "".
  - qty: angka jumlah barang di baris itu, yaitu angka yang kalau dikalikan harga_satuan = kolom jumlah/bruto. Rincian kuantum dalam kurung seperti "(0/ 2/ 0)" atau kolom C/B/U hanya keterangan: JANGAN dipakai untuk qty.
  - satuan: nama satuan yang tertulis di baris itu, persis (DUS, KRT, PAK, PCS, BOX, BKS, RTG, LSN, dll.), biasanya menempel pada angka jumlah ("72 PCS", "1 BOX"). Baca per baris: satu nota bisa berisi PCS dan BOX bercampur, jangan disamakan dengan baris lain. "" kalau nota tidak menulis nama satuan. Satuan selalu huruf, tidak pernah angka.
  - harga_satuan: harga per satuan itu sebelum diskon baris.
  - diskon: total potongan rupiah untuk baris itu, dari kolom diskon (bisa berlabel Disc, Pot, TD, CD, SD, Potongan, Discount Customer, Discount Product). Kalau ada beberapa kolom diskon, JUMLAHKAN semuanya. Kalau tertulis rupiah dan persen sekaligus, pakai rupiahnya; kalau hanya persen, hitung rupiahnya dari jumlah baris. 0 kalau tidak ada.
  - Periksa tiap baris: qty × harga_satuan − diskon harus sama dengan subtotal (atau subtotal sebelum PPN). Kalau tidak sama, baca ulang baris itu.
  - subtotal: jumlah rupiah AKHIR baris itu yang benar-benar dibayar, sesudah diskon baris dan sudah termasuk PPN kalau notanya punya kolom seperti "Rp + PPN", "Netto", "Jumlah Akhir". Pakai kolom paling akhir yang kalau semua barisnya dijumlah sama dengan total nota. Kalau hanya ada satu kolom jumlah, pakai itu.
  - expired: tanggal kedaluwarsa barang kalau tertulis di baris itu (ED, Exp, "10-2027"): format YYYY-MM-DD, atau YYYY-MM kalau hanya bulan & tahun. "" kalau tidak ada. Jangan tertukar dengan nomor batch/lot.
  - Barang bonus/gratis (tanpa harga) tetap ditulis dengan harga_satuan, diskon, dan subtotal 0. Jangan mengambil angka baris lain untuk mengisinya.
  - Baris retur/potongan yang bukan barang dibeli: jangan dimasukkan ke items, sebutkan di catatan.
- distributor: nama toko/perusahaan PENERBIT nota (bukan nama pembeli). "" kalau tidak terbaca.
- no_nota: nomor nota/faktur, "" kalau tidak ada.
- tanggal: tanggal nota format YYYY-MM-DD, "" kalau tidak terbaca. Tahun 2 digit "25" = 2025.
- total_nota: total akhir yang harus dibayar seperti tertulis (nota beberapa halaman: total di halaman TERAKHIR, misalnya "Total yang dibayar"), 0 kalau tidak ada.
- diskon_nota: potongan di bawah (untuk seluruh nota) dalam rupiah, 0 kalau tidak ada. ppn: PPN/pajak yang ditambahkan di bawah untuk seluruh nota dalam rupiah, 0 kalau tidak ada atau sudah termasuk (misalnya tertulis "harga sudah termasuk PPN", atau DPP/PPN hanya keterangan).
- catatan: hal penting yang tidak masuk kolom lain (bagian tidak terbaca, retur, coretan), "" kalau tidak ada.
- Kalau suatu angka tidak terbaca jelas, isi 0 dan sebutkan di catatan. Kalau foto bukan nota, kembalikan items kosong dan jelaskan di catatan.
Jawab hanya JSON.
TXT;
    }

    public static function skema(): array
    {
        $teks  = ['type' => 'string'];
        $angka = ['type' => 'number'];

        return [
            'type'       => 'object',
            'properties' => [
                'distributor' => $teks,
                'no_nota'     => $teks,
                'tanggal'     => $teks + ['description' => 'YYYY-MM-DD atau ""'],
                'items'       => [
                    'type'  => 'array',
                    'items' => [
                        'type'       => 'object',
                        'properties' => [
                            'no'           => $angka,
                            'nama'         => $teks,
                            'kode'         => $teks,
                            'qty'          => $angka,
                            'satuan'       => $teks,
                            'harga_satuan' => $angka,
                            'diskon'       => $angka,
                            'subtotal'     => $angka,
                            'expired'      => $teks,
                        ],
                        'required' => ['no', 'nama', 'kode', 'qty', 'satuan', 'harga_satuan', 'diskon', 'subtotal', 'expired'],
                    ],
                ],
                'total_nota'  => $angka,
                'diskon_nota' => $angka,
                'ppn'         => $angka,
                'catatan'     => $teks,
            ],
            'required' => ['distributor', 'no_nota', 'tanggal', 'items', 'total_nota', 'diskon_nota', 'ppn', 'catatan'],
        ];
    }

    /** Jawaban AI → bentuk tetap: semua kunci ada, angka float, teks dirapikan. */
    public static function rapikan(array $j): array
    {
        $teks  = fn ($v, $maks = 191) => mb_substr(trim(preg_replace('/\s+/u', ' ', is_scalar($v) ? (string) $v : '')), 0, $maks);
        $angka = function ($v) {
            if (is_int($v) || is_float($v)) {
                return (float) $v;
            }

            return is_string($v) && trim($v) !== '' ? (float) (parseNumber($v) ?? 0) : 0.0;
        };

        $items = [];
        foreach (array_values(is_array($j['items'] ?? null) ? $j['items'] : []) as $it) {
            if (! is_array($it)) {
                continue;
            }
            $nama = $teks($it['nama'] ?? '');
            if ($nama === '') {
                continue;
            }
            $no = $angka($it['no'] ?? 0);
            $items[] = [
                'no'           => $no > 0 && $no < 10000 ? (int) $no : 0,
                'nama'         => $nama,
                'kode'         => $teks($it['kode'] ?? '', 64),
                'qty'          => $angka($it['qty'] ?? 0),
                'satuan'       => mb_strtoupper($teks($it['satuan'] ?? '', 30), 'UTF-8'),
                'harga_satuan' => $angka($it['harga_satuan'] ?? 0),
                'diskon'       => abs($angka($it['diskon'] ?? 0)),
                'subtotal'     => $angka($it['subtotal'] ?? 0),
                'expired'      => self::rapikanTanggal($it['expired'] ?? '', true),
            ];
            if (count($items) >= PencocokanLoading::MAKS_NAMA) {
                break;
            }
        }

        $tanggal = self::rapikanTanggal($j['tanggal'] ?? '');

        return [
            'distributor' => $teks($j['distributor'] ?? ''),
            'no_nota'     => $teks($j['no_nota'] ?? '', 64),
            'tanggal'     => $tanggal,
            'items'       => $items,
            'total_nota'  => $angka($j['total_nota'] ?? 0),
            'diskon_nota' => abs($angka($j['diskon_nota'] ?? 0)),
            'ppn'         => abs($angka($j['ppn'] ?? 0)),
            'catatan'     => $teks($j['catatan'] ?? '', 1000),
        ];
    }

    /**
     * "2026-12-01" tetap; "2027-10" (hanya bulan) → akhir bulan "2027-10-31"
     * kalau $bolehBulan (tanggal kedaluwarsa); selain itu / tidak valid → "".
     */
    public static function rapikanTanggal($v, bool $bolehBulan = false): string
    {
        $v = trim(is_scalar($v) ? (string) $v : '');
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $v : '';
        }
        if ($bolehBulan && preg_match('/^(\d{4})-(\d{2})$/', $v, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            return sprintf('%s-%s-%s', $m[1], $m[2], date('t', mktime(0, 0, 0, (int) $m[2], 1, (int) $m[1])));
        }

        return '';
    }

    /**
     * Cek hitungan nota: tiap baris qty × harga − diskon = subtotal, dan jumlah
     * baris − diskon nota + PPN = total nota. Hanya penanda untuk dicek user.
     */
    public static function cekHitungan(array $nota): array
    {
        $baris = [];
        $rasio = [];
        $jumlah = 0.0;
        foreach ($nota['items'] as $i => $it) {
            $hitung = round($it['qty'] * $it['harga_satuan'] - $it['diskon'], 2);
            $sub = $it['subtotal'] ?: $hitung;
            $jumlah += $sub;
            if ($it['subtotal'] && abs($hitung - $it['subtotal']) > max(self::TOLERANSI, abs($it['subtotal']) * 0.001)) {
                $baris[$i] = 'qty × harga − diskon = ' . number_format($hitung, 0, ',', '.') . ', di nota ' . number_format($it['subtotal'], 0, ',', '.');
                $rasio[$i] = $hitung > 0 ? $it['subtotal'] / $hitung : 0;
            }
        }

        // Semua selisih karena pajak yang sama di tiap baris (kolom "Rp + PPN"):
        // bukan salah baca, cukup diberi tahu sekali.
        $ppnBaris = null;
        if ($rasio && count($rasio) === count(array_filter($nota['items'], fn ($it) => $it['subtotal'] > 0 && $it['harga_satuan'] > 0))) {
            $min = min($rasio);
            $max = max($rasio);
            if ($min > 1.005 && $max < 1.2 && $max - $min < 0.006) {
                $ppnBaris = round((array_sum($rasio) / count($rasio) - 1) * 100, 1);
                $baris = [];
            }
        }
        $harusnya = round($jumlah - $nota['diskon_nota'] + $nota['ppn'], 2);

        return [
            'baris'        => (object) $baris,
            'jumlah_baris' => round($jumlah, 2),
            'hitung_total' => $harusnya,
            'ppn_baris'    => $ppnBaris,
            'total_cocok'  => $nota['total_nota'] <= 0 || abs($harusnya - $nota['total_nota']) <= max(self::TOLERANSI * max(1, count($nota['items'])), $nota['total_nota'] * 0.001),
        ];
    }

    /**
     * Distributor di sistem yang namanya paling mirip dengan nama di nota.
     * "PT. Sumber Rejeki Abadi" cocok dengan "SUMBER REJEKI". Null kalau ragu.
     */
    public static function tebakDistributor(string $nama): ?array
    {
        $kunci = self::rapikanNamaDistributor($nama);
        if (mb_strlen($kunci) < 3) {
            return null;
        }
        $kataNota = array_values(array_filter(explode(' ', $kunci), fn ($k) => mb_strlen($k) >= 2));

        $terbaik = null;
        $skorTerbaik = 0.0;
        foreach (DB::table('distributors')->whereNull('deleted_at')->get(['id', 'name']) as $d) {
            $k = self::rapikanNamaDistributor($d->name);
            if ($k === '') {
                continue;
            }
            if ($k === $kunci) {
                return ['id' => (int) $d->id, 'name' => $d->name, 'yakin' => true];
            }
            $skor = 0.0;
            if (mb_strlen($k) >= 4 && (str_contains($kunci, $k) || str_contains($k, $kunci))) {
                $skor = 0.9;
            } else {
                $kataD = array_values(array_filter(explode(' ', $k), fn ($x) => mb_strlen($x) >= 2));
                if ($kataD && $kataNota) {
                    $sama = count(array_intersect($kataD, $kataNota));
                    $skor = $sama / max(count($kataD), count($kataNota));
                }
            }
            if ($skor > $skorTerbaik) {
                $skorTerbaik = $skor;
                $terbaik = $d;
            }
        }

        return $terbaik && $skorTerbaik >= 0.5
            ? ['id' => (int) $terbaik->id, 'name' => $terbaik->name, 'yakin' => $skorTerbaik >= 0.9]
            : null;
    }

    public static function rapikanNamaDistributor(?string $nama): string
    {
        $n = mb_strtoupper((string) $nama, 'UTF-8');
        $n = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $n);
        $n = preg_replace('/\b(PT|CV|UD|TB|TK|TOKO|PD|KOPERASI|DISTRIBUTOR|AGEN|GROSIR)\b/u', ' ', $n);

        return trim(preg_replace('/\s+/u', ' ', $n));
    }
}
