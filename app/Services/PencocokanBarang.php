<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Multi-toko tahap 5: cocokkan barang toko lama (Jadigrosir, database terpisah
 * lewat koneksi `jadigrosir`) dengan daftar barang NTN, supaya stoknya bisa
 * dibawa ke toko 2 oleh alat pemindahan (tahap 6). Tidak mengubah data barang,
 * stok, atau harga; hasilnya hanya ditulis ke tabel pencocokan_barang.
 *
 * Yang dicocokkan: barang toko lama yang belum dihapus dan stoknya > 0.
 * Urutan (docs/rencana-multi-toko.md, "Pencocokan barang jadigrosir ke NTN"):
 *   1. Barcode sama -> otomatis. Barcode < 5 karakter TIDAK dipakai (itu id
 *      buatan sistem, pasti beda antara dua toko), begitu juga barcode yang sama
 *      dengan id barangnya sendiri dan barcode yang muncul lebih dari sekali di
 *      salah satu toko. Barang seperti itu lanjut ke langkah 2.
 *   2. Nama + satuan sama setelah dinormalisasi -> otomatis. Nama sama tapi
 *      satuan beda, atau ada beberapa barang NTN bernama sama -> usulan.
 *   3. Nama mirip -> usulan (admin setuju/tolak).
 *   4. Selain itu -> tidak cocok (stok 0, nanti stok opname).
 *
 * Stok dikonversi lewat isi satuan dasar (units.quantity + units.base; gram
 * dihitung sebagai kg / 1000). Satuan yang dasarnya beda (pcs vs kg) atau tidak
 * jelas tidak dicocokkan otomatis: barcode/nama yang cocok menjadi usulan dan
 * admin mengisi stoknya sendiri saat menyetujui.
 *
 * Keputusan admin (setuju/tolak) dipertahankan saat pencocokan dijalankan ulang
 * dengan data baru, kecuali diminta mengulang dari awal.
 */
class PencocokanBarang
{
    public const KONEKSI = 'jadigrosir';

    public const CARA_BARCODE = 'barcode';
    public const CARA_NAMA = 'nama';
    public const CARA_MIRIP = 'mirip';
    public const CARA_MANUAL = 'manual';
    public const CARA_TIDAK = 'tidak';

    public const OTOMATIS = 'otomatis';
    public const USULAN = 'usulan';
    public const SETUJU = 'setuju';
    public const TOLAK = 'tolak';
    public const TIDAK = 'tidak';

    /** Status yang stoknya akan dibawa oleh alat pemindahan. */
    public const TERBAWA = [self::OTOMATIS, self::SETUJU];

    /** Barcode lebih pendek dari ini = id buatan sistem, tidak dipakai. */
    public const MIN_BARCODE = 5;

    /** Skor nama minimal untuk usulan "nama mirip". */
    public const SKOR_USULAN = 0.6;

    /** Calon di bawah SKOR_USULAN tapi di atas ini ditampilkan sebagai pilihan untuk baris tidak cocok. */
    public const SKOR_CALON = 0.35;

    /** Barcode sama tapi skor nama di bawah ini: diberi penanda "nama". */
    public const SKOR_NAMA_BEDA = 0.35;

    public const STOK_BESAR = 100;

    public const NILAI_BESAR = 1000000;

    public const MAKS_KANDIDAT = 3;

    public const PENANDA = [
        'satuan'   => 'Satuan beda (stok dikonversi)',
        'dobel'    => 'Beberapa barang lama ke satu barang NTN',
        'stok'     => 'Stok besar',
        'nilai'    => 'Nilai besar',
        'nama'     => 'Barcode sama, nama jauh berbeda',
        'berhenti' => 'Barang NTN sudah discontinue',
    ];

    private static ?bool $tabel = null;

    public static function tabelAda(): bool
    {
        return self::$tabel ??= Schema::hasTable('pencocokan_barang');
    }

    public static function lupakanTabel(): void
    {
        self::$tabel = null;
    }

    // ------------------------------------------------------------------
    // Database sumber
    // ------------------------------------------------------------------

    /** Pesan kesalahan kalau database toko lama belum bisa dibaca, null kalau siap. */
    public static function cekSumber(): ?string
    {
        $nama = config('database.connections.' . self::KONEKSI . '.database');
        try {
            $schema = Schema::connection(self::KONEKSI);
            foreach (['goods', 'good_units', 'units'] as $t) {
                if (! $schema->hasTable($t)) {
                    return "Database toko lama ($nama) tidak berisi tabel $t. Impor ekspor database Jadigrosir ke database itu.";
                }
            }
            if (! $schema->hasColumn('goods', 'last_stock')) {
                return "Tabel goods di database toko lama ($nama) tidak punya kolom last_stock.";
            }
        } catch (\Throwable $e) {
            return "Database toko lama ($nama) tidak bisa dibuka: " . $e->getMessage();
        }

        return null;
    }

    /** Keterangan singkat database sumber untuk halaman admin. */
    public static function infoSumber(): array
    {
        $src = DB::connection(self::KONEKSI);
        $info = [
            'database' => config('database.connections.' . self::KONEKSI . '.database'),
            'barang'   => (int) $src->table('goods')->whereNull('deleted_at')->count(),
            'berstok'  => (int) $src->table('goods')->whereNull('deleted_at')->where('last_stock', '>', 0)->count(),
            'minus'    => (int) $src->table('goods')->whereNull('deleted_at')->where('last_stock', '<', 0)->count(),
            'transaksi_terakhir' => null,
        ];
        if (Schema::connection(self::KONEKSI)->hasTable('transactions')) {
            $info['transaksi_terakhir'] = $src->table('transactions')->max('created_at');
        }

        return $info;
    }

    // ------------------------------------------------------------------
    // Menjalankan pencocokan
    // ------------------------------------------------------------------

    /**
     * Cocokkan semua barang berstok di database lama untuk toko $storeId dan
     * simpan hasilnya. $ulang = buang keputusan admin sebelumnya.
     *
     * @return array{jumlah:int, dipertahankan:int, dibuang:int}
     */
    public static function jalankan(int $storeId, bool $ulang = false): array
    {
        if ($storeId === TokoAktif::BAWAAN) {
            throw ValidationException::withMessages(['store_id' => 'Toko 1 adalah sumber daftar barang.']);
        }
        if (($pesan = self::cekSumber()) !== null) {
            throw ValidationException::withMessages(['sumber' => $pesan]);
        }

        $ntn = self::katalogNtn();

        // Barcode dan nama sama lebih dulu. Barang NTN yang sudah dipakai hasil
        // otomatis tidak diusulkan lagi untuk nama mirip (biasanya usulan keliru:
        // "Hanger mahkota isi 6" ke "Hanger sendy isi 6" yang sudah cocok).
        $baris = $sisa = [];
        foreach (self::barangSumber() as $b) {
            $r = self::cocokkanPasti($b, $ntn, $storeId);
            if ($r === null) {
                $sisa[] = $b;
            } else {
                $baris[$b['id']] = $r;
            }
        }
        $terpakai = [];
        foreach ($baris as $r) {
            if ($r['status'] === self::OTOMATIS) {
                $terpakai[(int) $r['good_id']] = true;
            }
        }
        foreach ($sisa as $b) {
            $baris[$b['id']] = self::cocokkanMirip($b, $ntn, $storeId, $terpakai);
        }

        $lama = $ulang ? collect() : DB::table('pencocokan_barang')->where('store_id', $storeId)
            ->whereIn('status', [self::SETUJU, self::TOLAK])->get()->keyBy('sumber_good_id');

        $dipertahankan = 0;
        foreach ($lama as $sumberId => $old) {
            if (! isset($baris[$sumberId])) {
                continue;
            }
            $baru = self::pertahankan($baris[$sumberId], $old, $ntn);
            if ($baru !== null) {
                $baris[$sumberId] = $baru;
                if (in_array($baru['status'], [self::SETUJU, self::TOLAK], true)) {
                    $dipertahankan++;
                }
            }
        }

        $now = now();
        DB::transaction(function () use ($storeId, $baris, $now) {
            DB::table('pencocokan_barang')->where('store_id', $storeId)->delete();
            foreach (array_chunk(array_values($baris), 200) as $chunk) {
                DB::table('pencocokan_barang')->insert(array_map(fn ($r) => $r + ['created_at' => $now, 'updated_at' => $now], $chunk));
            }
        });
        self::tandaiDobel($storeId);

        return [
            'jumlah'        => count($baris),
            'dipertahankan' => $dipertahankan,
            'dibuang'       => count($lama) - $dipertahankan,
        ];
    }

    /**
     * Barang berstok di database lama, lengkap dengan satuan dasar dan harga
     * satuan dasar.
     *
     * @return list<array>
     */
    public static function barangSumber(): array
    {
        $src = DB::connection(self::KONEKSI);
        $units = $src->table('units')->get()->keyBy('id');

        $semua = $src->table('goods')->whereNull('deleted_at')->get(['id', 'code', 'name', 'type_id', 'base_unit_id', 'last_stock']);
        $kodeDobel = self::kodeDobel($semua);
        $jenis = Schema::connection(self::KONEKSI)->hasTable('types') ? $src->table('types')->pluck('name', 'id')->all() : [];

        $gu = $src->table('good_units')->whereNull('deleted_at')->orderBy('id')
            ->get(['id', 'good_id', 'unit_id', 'buy_price', 'selling_price'])->groupBy('good_id');

        $hasil = [];
        foreach ($semua as $g) {
            if ((float) $g->last_stock <= 0) {
                continue;
            }
            $dasar = self::pilihSatuanDasar($g->base_unit_id, $gu[$g->id] ?? collect(), $units);
            $unit = $dasar ? ($units[$dasar->unit_id] ?? null) : null;
            $ukuran = self::ukuran($unit);
            $kode = self::kode($g->code);
            $nama = self::namaLengkap($jenis[$g->type_id] ?? null, $g->name);

            $hasil[] = [
                'id'         => (int) $g->id,
                'code'       => $g->code,
                'barcode'    => self::barcodeTerpakai($kode, (int) $g->id) && ! isset($kodeDobel[$kode]) ? $kode : null,
                'barcode_dobel' => $kode !== '' && isset($kodeDobel[$kode]),
                'name'       => $nama,
                'nama'       => self::normalNama($nama),
                'stock'      => round((float) $g->last_stock, 2),
                'unit'       => $unit->code ?? null,
                'ukuran'     => $ukuran,
                'buy_price'  => $dasar ? (float) $dasar->buy_price : 0.0,
                'selling_price' => $dasar ? (float) $dasar->selling_price : 0.0,
            ];
        }

        return $hasil;
    }

    /**
     * Daftar barang NTN (toko 1 = master barang) dan indeks pencarian:
     * barcode, nama normal, token nama.
     */
    public static function katalogNtn(): array
    {
        $units = DB::table('units')->get()->keyBy('id');
        $adaDiscontinue = Schema::hasColumn('goods', 'is_discontinued');
        $goods = DB::table('goods')->whereNull('deleted_at')
            ->get(array_merge(['id', 'code', 'name', 'type_id', 'base_unit_id'], $adaDiscontinue ? ['is_discontinued'] : []));
        $jenis = DB::table('types')->pluck('name', 'id')->all();
        $gu = DB::table('good_units')->whereNull('deleted_at')->orderBy('id')->get(['id', 'good_id', 'unit_id'])->groupBy('good_id');
        $kodeDobel = self::kodeDobel($goods);

        $barang = $perBarcode = $perNama = $perNamaPolos = $df = [];
        foreach ($goods as $g) {
            $dasar = self::pilihSatuanDasar($g->base_unit_id, $gu[$g->id] ?? collect(), $units);
            $unit = $dasar ? ($units[$dasar->unit_id] ?? null) : null;
            $lengkap = self::namaLengkap($jenis[$g->type_id] ?? null, $g->name);
            $nama = self::normalNama($lengkap);
            $token = self::token($nama);
            $id = (int) $g->id;

            $barang[$id] = [
                'id'        => $id,
                'code'      => $g->code,
                'name'      => $lengkap,
                'nama'      => $nama,
                'token'     => $token,
                'token_nama' => self::tokenTanpaJenis($g->name, $nama),
                'unit'      => $unit->code ?? null,
                'good_unit_id' => $dasar->id ?? null,
                'ukuran'    => self::ukuran($unit),
                'berhenti'  => $adaDiscontinue && (int) $g->is_discontinued === 1,
            ];

            $kode = self::kode($g->code);
            if (self::barcodeTerpakai($kode, $id) && ! isset($kodeDobel[$kode])) {
                $perBarcode[$kode] = $id;
            }
            if ($nama !== '') {
                $perNama[$nama][] = $id;
            }
            if ($barang[$id]['token_nama']) {
                $perNamaPolos[implode(' ', $barang[$id]['token_nama'])][] = $id;
            }
            foreach (array_unique($token) as $t) {
                $df[$t] = ($df[$t] ?? 0) + 1;
            }
        }

        // Indeks token -> barang (token yang terlalu umum tidak dipakai untuk mencari calon).
        $indeks = $awalan = [];
        foreach ($barang as $id => $b) {
            foreach (array_unique($b['token']) as $t) {
                if (! self::angka($t) && mb_strlen($t) >= 2) {
                    $indeks[$t][] = $id;
                    if (mb_strlen($t) >= 5) {
                        $awalan[mb_substr($t, 0, 4)][$t] = true;
                    }
                }
            }
        }

        return [
            'barang'  => $barang,
            'barcode' => $perBarcode,
            'nama'    => $perNama,
            'nama_polos' => $perNamaPolos,
            'df'      => $df,
            'n'       => max(count($barang), 1),
            'indeks'  => $indeks,
            'awalan'  => array_map('array_keys', $awalan),
        ];
    }

    /**
     * Hasil pencocokan satu barang lama (baris tabel pencocokan_barang).
     * $terpakai = [good_id => true] barang NTN yang sudah dipakai hasil otomatis.
     */
    public static function cocokkan(array $b, array $ntn, int $storeId, array $terpakai = []): array
    {
        return self::cocokkanPasti($b, $ntn, $storeId) ?? self::cocokkanMirip($b, $ntn, $storeId, $terpakai);
    }

    private static function catatanAwal(array $b): array
    {
        return $b['barcode_dobel'] ? ['Barcode dipakai lebih dari satu barang di toko lama.'] : [];
    }

    /** Langkah 1 (barcode) dan 2 (nama sama); null kalau tidak ada yang cocok. */
    private static function cocokkanPasti(array $b, array $ntn, int $storeId): ?array
    {
        $catatan = self::catatanAwal($b);

        // 1. Barcode
        if ($b['barcode'] !== null && isset($ntn['barcode'][$b['barcode']])) {
            $g = $ntn['barang'][$ntn['barcode'][$b['barcode']]];
            $skorNama = self::skorBarang(self::token($b['nama']), $g, $ntn);

            return self::baris($b, $g, self::CARA_BARCODE, $skorNama, [], $storeId, $catatan, $skorNama < self::SKOR_NAMA_BEDA);
        }

        // 2. Nama sama: dengan nama lengkap NTN (jenis + nama), atau dengan nama
        // NTN yang tersimpan tanpa jenisnya ("Masako ayam" berjenis "Bumbu Dapur").
        $lengkap = $b['nama'] !== '' ? ($ntn['nama'][$b['nama']] ?? []) : [];
        $polos = $b['nama'] !== '' ? ($ntn['nama_polos'][$b['nama']] ?? []) : [];
        $samaNama = array_values(array_unique(array_merge($lengkap, $polos)));
        if (count($samaNama) === 1) {
            $g = $ntn['barang'][$samaNama[0]];
            $lewatPolos = ! in_array($g['id'], $lengkap, true);
            // Nama satu kata ("Espana") yang hanya sama tanpa jenisnya terlalu umum untuk otomatis.
            $paksa = $lewatPolos && count(self::token($b['nama'])) < 2;
            if ($lewatPolos) {
                $catatan[] = 'Nama sama dengan nama NTN tanpa jenisnya.';
            }

            return self::baris($b, $g, self::CARA_NAMA, 1.0, [], $storeId, $catatan, false, $paksa);
        }
        if (count($samaNama) > 1) {
            $kandidat = array_map(fn ($id) => self::kandidat($ntn['barang'][$id], 1.0), array_slice($samaNama, 0, self::MAKS_KANDIDAT));
            $catatan[] = count($samaNama) . ' barang NTN bernama sama; pilih yang benar.';

            return self::baris($b, $ntn['barang'][$samaNama[0]], self::CARA_NAMA, 1.0, $kandidat, $storeId, $catatan, false, true);
        }

        return null;
    }

    /** Langkah 3 (nama mirip) dan 4 (tidak cocok). */
    private static function cocokkanMirip(array $b, array $ntn, int $storeId, array $terpakai): array
    {
        $catatan = self::catatanAwal($b);

        // 3. Nama mirip, kecuali barang NTN yang sudah dipakai hasil otomatis.
        $calon = self::calonMirip($b, $ntn);
        if ($calon && isset($terpakai[$calon[0][0]]) && $calon[0][1] >= self::SKOR_USULAN) {
            $catatan[] = 'Calon terdekat "' . $ntn['barang'][$calon[0][0]]['name'] . '" sudah cocok otomatis dengan barang lama lain.';
        }
        // Pilihan calon tetap memuat barang yang sudah terpakai (bisa saja barang
        // dobel di toko lama yang stoknya memang digabung), dengan tanda.
        $kandidat = array_map(fn ($c) => self::kandidat($ntn['barang'][$c[0]], $c[1]) + (isset($terpakai[$c[0]]) ? ['terpakai' => true] : []),
            array_slice($calon, 0, self::MAKS_KANDIDAT));
        $bebas = array_values(array_filter($calon, fn ($c) => ! isset($terpakai[$c[0]])));
        if ($bebas && $bebas[0][1] >= self::SKOR_USULAN) {
            return self::baris($b, $ntn['barang'][$bebas[0][0]], self::CARA_MIRIP, $bebas[0][1], $kandidat, $storeId, $catatan, false, true);
        }

        // 4. Tidak cocok (calon lemah tetap ditampilkan sebagai pilihan)
        return self::baris($b, null, self::CARA_TIDAK, $bebas[0][1] ?? null, $kandidat, $storeId, $catatan);
    }

    /**
     * Susun baris tabel. $g = barang NTN tujuan (null = tidak cocok).
     * $paksaUsulan: hasil yang butuh keputusan admin walau satuannya sama.
     */
    private static function baris(array $b, ?array $g, string $cara, ?float $skor, array $kandidat, int $storeId,
                                  array $catatan, bool $namaBeda = false, bool $paksaUsulan = false): array
    {
        $penanda = [];
        $konversi = $stok = null;
        $status = $g === null ? self::TIDAK : self::OTOMATIS;

        if ($g !== null) {
            $konversi = self::konversi($b['ukuran'], $g['ukuran']);
            if ($konversi === null) {
                $status = self::USULAN;
                $catatan[] = 'Satuan tidak bisa dikonversi (' . ($b['unit'] ?? '?') . ' ke ' . ($g['unit'] ?? '?') . '); isi stoknya saat menyetujui.';
            } else {
                $stok = round($b['stock'] * $konversi, 2);
                if (! self::satuanSama($b['ukuran'], $g['ukuran'])) {
                    $penanda[] = 'satuan';
                    // Nama sama tapi satuan beda: bukan "nama + satuan sama" -> usulan.
                    if ($cara === self::CARA_NAMA) {
                        $status = self::USULAN;
                        $catatan[] = 'Nama sama, satuan beda (' . ($b['unit'] ?? '?') . ' ke ' . ($g['unit'] ?? '?') . '); periksa stok hasil konversi.';
                    }
                }
            }
            if ($paksaUsulan || in_array($cara, [self::CARA_MIRIP], true)) {
                $status = self::USULAN;
            }
            if ($namaBeda) {
                $penanda[] = 'nama';
            }
            if ($g['berhenti']) {
                $penanda[] = 'berhenti';
            }
        }

        if ($b['stock'] >= self::STOK_BESAR) {
            $penanda[] = 'stok';
        }
        if ($b['stock'] * $b['buy_price'] >= self::NILAI_BESAR) {
            $penanda[] = 'nilai';
        }

        $row = [
            'store_id'             => $storeId,
            'sumber_good_id'       => $b['id'],
            'sumber_code'          => self::potong($b['code'], 255),
            'sumber_name'          => self::potong($b['name'], 255),
            'sumber_unit'          => self::potong($b['unit'], 50),
            'sumber_unit_qty'      => $b['ukuran'][1] ?? null,
            'sumber_unit_base'     => self::potong($b['ukuran'][0] ?? null, 20),
            'sumber_stock'         => $b['stock'],
            'sumber_buy_price'     => round($b['buy_price'], 2),
            'sumber_selling_price' => round($b['selling_price'], 2),
            'good_id'              => $g['id'] ?? null,
            'good_unit_id'         => $g['good_unit_id'] ?? null,
            'konversi'             => $konversi,
            'stok'                 => $stok,
            'stok_manual'          => null,
            'cara'                 => $cara,
            'status'               => $status,
            'skor'                 => $skor === null ? null : round($skor, 3),
            'kandidat'             => $kandidat ? json_encode($kandidat, JSON_UNESCAPED_UNICODE) : null,
            'penanda'              => $penanda ? implode(',', $penanda) : null,
            'catatan'              => $catatan ? self::potong(implode(' ', $catatan), 255) : null,
            'diputuskan_oleh'      => null,
            'diputuskan_at'        => null,
        ];
        $row['hasil_awal'] = json_encode(array_intersect_key($row, array_flip(self::KOLOM_HASIL)), JSON_UNESCAPED_UNICODE);

        return $row;
    }

    /** Kolom yang disimpan di hasil_awal (dikembalikan oleh "batalkan keputusan"). */
    private const KOLOM_HASIL = ['good_id', 'good_unit_id', 'konversi', 'stok', 'cara', 'status', 'skor', 'penanda', 'catatan'];

    /**
     * Pertahankan keputusan admin lama ($old) di hasil baru ($baru).
     * Null = keputusan tidak berlaku lagi (pakai hasil baru).
     */
    private static function pertahankan(array $baru, object $old, array $ntn): ?array
    {
        $diputuskan = ['diputuskan_oleh' => $old->diputuskan_oleh, 'diputuskan_at' => $old->diputuskan_at];

        if ($old->status === self::TOLAK) {
            // Tolakan berlaku untuk barang NTN yang sama saja.
            if ((int) $baru['good_id'] !== (int) $old->good_id || $baru['good_id'] === null) {
                return null;
            }

            return array_merge($baru, ['status' => self::TOLAK], $diputuskan);
        }

        // Disetujui: tetap ke barang NTN yang dipilih, stok dihitung dari data baru.
        $g = $ntn['barang'][(int) $old->good_id] ?? null;
        if ($g === null) {
            $baru['catatan'] = self::potong(trim('Barang NTN pilihan sebelumnya sudah dihapus. ' . $baru['catatan']), 255);

            return $baru;
        }
        $hasil = self::pilihBarang($baru, $g, $old->cara);
        $stokSama = abs((float) $old->sumber_stock - (float) $baru['sumber_stock']) < 0.005;
        if ($old->stok_manual !== null) {
            if ($stokSama) {
                $hasil['stok_manual'] = $old->stok_manual;
                $hasil['catatan'] = null;
            } else {
                $hasil['status'] = self::USULAN;
                $hasil['catatan'] = self::potong(trim('Stok di toko lama berubah sejak disetujui; periksa lagi. ' . $hasil['catatan']), 255);

                return $hasil;
            }
        }
        if ($hasil['stok'] === null && $hasil['stok_manual'] === null) {
            return $hasil; // satuan tidak bisa dikonversi: tetap usulan
        }

        return array_merge($hasil, ['status' => self::SETUJU], $diputuskan);
    }

    /**
     * Baris $row diarahkan ke barang NTN $g (pilihan admin): satuan, konversi,
     * stok, penanda satuan/berhenti dihitung ulang. Status belum diubah.
     */
    private static function pilihBarang(array $row, array $g, string $cara): array
    {
        $ukuranLama = $row['sumber_unit_base'] !== null && $row['sumber_unit_qty'] !== null
            ? [$row['sumber_unit_base'], (float) $row['sumber_unit_qty']] : null;
        $konversi = self::konversi($ukuranLama, $g['ukuran']);

        $penanda = array_values(array_diff(explode(',', (string) $row['penanda']), ['', 'satuan', 'berhenti', 'dobel', 'nama']));
        if ($konversi !== null && ! self::satuanSama($ukuranLama, $g['ukuran'])) {
            $penanda[] = 'satuan';
        }
        if ($cara === self::CARA_BARCODE && (int) $row['good_id'] === $g['id'] && str_contains((string) $row['penanda'], 'nama')) {
            $penanda[] = 'nama';
        }
        if ($g['berhenti']) {
            $penanda[] = 'berhenti';
        }

        $catatan = $konversi === null
            ? 'Satuan tidak bisa dikonversi (' . ($row['sumber_unit'] ?? '?') . ' ke ' . ($g['unit'] ?? '?') . '); isi stoknya saat menyetujui.'
            : null;

        return array_merge($row, [
            'good_id'      => $g['id'],
            'good_unit_id' => $g['good_unit_id'],
            'konversi'     => $konversi,
            'stok'         => $konversi === null ? null : round((float) $row['sumber_stock'] * $konversi, 2),
            'stok_manual'  => null,
            'cara'         => $cara,
            'status'       => self::USULAN,
            'penanda'      => $penanda ? implode(',', array_unique($penanda)) : null,
            'catatan'      => $catatan,
        ]);
    }

    // ------------------------------------------------------------------
    // Keputusan admin
    // ------------------------------------------------------------------

    /**
     * Setujui baris $id. $goodId kosong = barang NTN yang diusulkan; diisi =
     * pilihan lain (calon atau barang lain, cara "manual"). $stok diisi = stok
     * yang ditulis ke toko tujuan (wajib kalau satuan tidak bisa dikonversi).
     */
    public static function setujui(int $id, ?int $goodId, $stok, ?int $adminId, bool $tandaiDobel = true): object
    {
        $row = DB::table('pencocokan_barang')->find($id) ?? abort(404);
        $goodId ??= $row->good_id ? (int) $row->good_id : null;
        if ($goodId === null) {
            throw ValidationException::withMessages(['good_id' => 'Pilih barang NTN lebih dulu.']);
        }

        $g = self::barangNtn($goodId);
        if ($g === null) {
            throw ValidationException::withMessages(['good_id' => 'Barang NTN tidak ditemukan atau sudah dihapus.']);
        }

        $calon = collect(json_decode((string) $row->kandidat, true) ?: [])->pluck('good_id')->map(fn ($v) => (int) $v)->all();
        // Cara cocok tetap kalau admin memilih barang yang diusulkan (atau calon
        // lain dari usulan nama/mirip); pilihan di luar itu = "manual".
        if ((int) $row->good_id === $goodId && $row->cara !== self::CARA_TIDAK) {
            $cara = $row->cara;
        } elseif (in_array($goodId, $calon, true) && in_array($row->cara, [self::CARA_NAMA, self::CARA_MIRIP], true)) {
            $cara = $row->cara;
        } else {
            $cara = self::CARA_MANUAL;
        }

        $baru = self::pilihBarang((array) $row, $g, $cara);
        if ($stok !== null && $stok !== '') {
            if (! is_numeric($stok) || (float) $stok < 0) {
                throw ValidationException::withMessages(['stok' => 'Stok harus angka 0 atau lebih.']);
            }
            $baru['stok_manual'] = round((float) $stok, 2);
        } elseif ($baru['stok'] === null) {
            throw ValidationException::withMessages(['stok' => 'Satuan tidak bisa dikonversi: isi stok di toko tujuan (dalam satuan ' . ($g['unit'] ?? 'dasar NTN') . ').']);
        }

        $baru['status'] = self::SETUJU;
        $baru['diputuskan_oleh'] = $adminId;
        $baru['diputuskan_at'] = now();
        $baru['updated_at'] = now();
        if ($baru['stok_manual'] !== null) {
            $baru['catatan'] = null;
        }

        DB::table('pencocokan_barang')->where('id', $id)->update(array_intersect_key($baru, array_flip([
            'good_id', 'good_unit_id', 'konversi', 'stok', 'stok_manual', 'cara', 'status', 'penanda', 'catatan',
            'diputuskan_oleh', 'diputuskan_at', 'updated_at',
        ])));
        if ($tandaiDobel) {
            self::tandaiDobel((int) $row->store_id);
        }

        return DB::table('pencocokan_barang')->find($id);
    }

    /** Tolak baris $id: stoknya tidak dibawa (nanti lewat stok opname). */
    public static function tolak(int $id, ?int $adminId, bool $tandaiDobel = true): object
    {
        $row = DB::table('pencocokan_barang')->find($id) ?? abort(404);
        if ($row->good_id === null) {
            throw ValidationException::withMessages(['id' => 'Barang ini memang tidak cocok dengan barang NTN mana pun.']);
        }
        DB::table('pencocokan_barang')->where('id', $id)->update([
            'status' => self::TOLAK, 'stok_manual' => null,
            'diputuskan_oleh' => $adminId, 'diputuskan_at' => now(), 'updated_at' => now(),
        ]);
        if ($tandaiDobel) {
            self::tandaiDobel((int) $row->store_id);
        }

        return DB::table('pencocokan_barang')->find($id);
    }

    /** Kembalikan baris $id ke hasil hitungan (buang keputusan admin). */
    public static function batalkan(int $id): object
    {
        $row = DB::table('pencocokan_barang')->find($id) ?? abort(404);
        $awal = json_decode((string) $row->hasil_awal, true) ?: [];
        DB::table('pencocokan_barang')->where('id', $id)->update(array_merge(
            array_intersect_key($awal, array_flip(self::KOLOM_HASIL)),
            ['stok_manual' => null, 'diputuskan_oleh' => null, 'diputuskan_at' => null, 'updated_at' => now()],
        ));
        self::tandaiDobel((int) $row->store_id);

        return DB::table('pencocokan_barang')->find($id);
    }

    /**
     * Penanda "dobel": beberapa barang lama yang (akan) masuk ke satu barang NTN.
     * Baris yang ditolak / tidak cocok tidak dihitung.
     */
    public static function tandaiDobel(int $storeId): void
    {
        $aktif = [self::OTOMATIS, self::USULAN, self::SETUJU];
        $dobel = DB::table('pencocokan_barang')->where('store_id', $storeId)->whereIn('status', $aktif)
            ->whereNotNull('good_id')->groupBy('good_id')->havingRaw('COUNT(*) > 1')->pluck('good_id')->all();

        $rows = DB::table('pencocokan_barang')->where('store_id', $storeId)
            ->where(fn ($q) => $q->where('penanda', 'like', '%dobel%')->orWhereIn('status', $aktif))
            ->get(['id', 'good_id', 'status', 'penanda']);
        $dobel = array_flip(array_map('intval', $dobel));
        foreach ($rows as $r) {
            $p = array_values(array_diff(explode(',', (string) $r->penanda), ['', 'dobel']));
            if ($r->good_id !== null && isset($dobel[(int) $r->good_id]) && in_array($r->status, $aktif, true)) {
                $p[] = 'dobel';
            }
            $baru = $p ? implode(',', $p) : null;
            if ($baru !== $r->penanda) {
                DB::table('pencocokan_barang')->where('id', $r->id)->update(['penanda' => $baru]);
            }
        }
    }

    // ------------------------------------------------------------------
    // Daftar dan ringkasan
    // ------------------------------------------------------------------

    /**
     * Baris pencocokan toko $storeId dengan barang NTN tujuannya (ntn_code,
     * ntn_name, ntn_jenis, ntn_unit), disaring $filter: status, cara, penanda,
     * cari (nama/barcode lama atau NTN), skor_maks.
     */
    public static function daftar(int $storeId, array $filter = [])
    {
        $q = DB::table('pencocokan_barang as p')
            ->leftJoin('goods as g', 'g.id', '=', 'p.good_id')
            ->leftJoin('types as t', 't.id', '=', 'g.type_id')
            ->leftJoin('good_units as gu', 'gu.id', '=', 'p.good_unit_id')
            ->leftJoin('units as u', 'u.id', '=', 'gu.unit_id')
            ->where('p.store_id', $storeId)
            ->select('p.*', 'g.code as ntn_code', 'g.name as ntn_name', 't.name as ntn_jenis', 'u.code as ntn_unit');

        if (! empty($filter['status'])) {
            $filter['status'] === 'terbawa'
                ? $q->whereIn('p.status', self::TERBAWA)
                : $q->where('p.status', $filter['status']);
        }
        if (! empty($filter['cara'])) {
            $q->where('p.cara', $filter['cara']);
        }
        if (! empty($filter['penanda'])) {
            $q->whereRaw('FIND_IN_SET(?, p.penanda)', [$filter['penanda']]);
        }
        if (isset($filter['skor_maks']) && $filter['skor_maks'] !== '' && $filter['skor_maks'] !== null) {
            $q->where('p.skor', '<=', (float) $filter['skor_maks']);
        }
        if (! empty($filter['cari'])) {
            $kata = '%' . str_replace(['%', '_'], ['\\%', '\\_'], trim($filter['cari'])) . '%';
            $q->where(fn ($w) => $w->where('p.sumber_name', 'like', $kata)->orWhere('p.sumber_code', 'like', $kata)
                ->orWhere('g.name', 'like', $kata)->orWhere('g.code', 'like', $kata)->orWhere('t.name', 'like', $kata));
        }

        $urut = $filter['urut'] ?? 'nilai';
        if ($urut === 'skor') {
            $q->orderByRaw('p.skor IS NULL, p.skor ASC');
        } elseif ($urut === 'nama') {
            $q->orderBy('p.sumber_name');
        } else {
            $q->orderByRaw('p.sumber_stock * p.sumber_buy_price DESC');
        }

        return $q->orderBy('p.id');
    }

    /**
     * Ringkasan angka untuk toko $storeId: jumlah dan nilai stok lama per
     * status, per cara cocok, dan total yang terbawa / tidak terbawa.
     */
    public static function ringkasan(int $storeId): array
    {
        $rows = DB::table('pencocokan_barang')->where('store_id', $storeId)
            ->selectRaw('status, cara, COUNT(*) AS jumlah, SUM(sumber_stock * sumber_buy_price) AS nilai,
                         SUM(CASE WHEN COALESCE(stok_manual, stok) IS NULL THEN 1 ELSE 0 END) AS tanpa_stok')
            ->groupBy('status', 'cara')->get();

        $hasil = [
            'total' => 0, 'nilai' => 0.0,
            'status' => array_fill_keys([self::OTOMATIS, self::SETUJU, self::USULAN, self::TOLAK, self::TIDAK], ['jumlah' => 0, 'nilai' => 0.0]),
            'otomatis_cara' => [self::CARA_BARCODE => 0, self::CARA_NAMA => 0],
            'terbawa' => ['jumlah' => 0, 'nilai' => 0.0],
            'tidak_terbawa' => ['jumlah' => 0, 'nilai' => 0.0],
            'terakhir' => DB::table('pencocokan_barang')->where('store_id', $storeId)->max('created_at'),
            'penanda' => [],
        ];
        foreach ($rows as $r) {
            $hasil['total'] += (int) $r->jumlah;
            $hasil['nilai'] += (float) $r->nilai;
            $hasil['status'][$r->status]['jumlah'] = ($hasil['status'][$r->status]['jumlah'] ?? 0) + (int) $r->jumlah;
            $hasil['status'][$r->status]['nilai'] = ($hasil['status'][$r->status]['nilai'] ?? 0) + (float) $r->nilai;
            if ($r->status === self::OTOMATIS) {
                $hasil['otomatis_cara'][$r->cara] = ($hasil['otomatis_cara'][$r->cara] ?? 0) + (int) $r->jumlah;
            }
            $bawa = in_array($r->status, self::TERBAWA, true) && (int) $r->tanpa_stok === 0;
            $kunci = $bawa ? 'terbawa' : 'tidak_terbawa';
            $hasil[$kunci]['jumlah'] += (int) $r->jumlah;
            $hasil[$kunci]['nilai'] += (float) $r->nilai;
        }

        foreach (array_keys(self::PENANDA) as $p) {
            $hasil['penanda'][$p] = (int) DB::table('pencocokan_barang')->where('store_id', $storeId)
                ->whereRaw('FIND_IN_SET(?, penanda)', [$p])->count();
        }

        return $hasil;
    }

    // ------------------------------------------------------------------
    // Pembantu
    // ------------------------------------------------------------------

    /** Satu barang NTN (format katalogNtn()['barang']), null kalau tidak ada/dihapus. */
    public static function barangNtn(int $goodId): ?array
    {
        $g = DB::table('goods')->whereNull('deleted_at')->find($goodId);
        if ($g === null) {
            return null;
        }
        $units = DB::table('units')->get()->keyBy('id');
        $gu = DB::table('good_units')->where('good_id', $goodId)->whereNull('deleted_at')->orderBy('id')->get(['id', 'good_id', 'unit_id']);
        $dasar = self::pilihSatuanDasar($g->base_unit_id, $gu, $units);
        $unit = $dasar ? ($units[$dasar->unit_id] ?? null) : null;
        $lengkap = self::namaLengkap($g->type_id ? DB::table('types')->where('id', $g->type_id)->value('name') : null, $g->name);
        $nama = self::normalNama($lengkap);

        return [
            'id' => (int) $g->id, 'code' => $g->code, 'name' => $lengkap, 'nama' => $nama, 'token' => self::token($nama),
            'token_nama' => self::tokenTanpaJenis($g->name, $nama),
            'unit' => $unit->code ?? null, 'good_unit_id' => $dasar->id ?? null, 'ukuran' => self::ukuran($unit),
            'berhenti' => (int) ($g->is_discontinued ?? 0) === 1,
        ];
    }

    /**
     * Satuan dasar seperti StockService::baseQuantities(): satuan di
     * goods.base_unit_id, kalau tidak ada satuan berisi 1, kalau tidak ada
     * satuan terkecil.
     */
    private static function pilihSatuanDasar($baseUnitId, $list, $units): ?object
    {
        $list = collect($list);
        $pilih = $baseUnitId ? $list->firstWhere('id', $baseUnitId) : null;
        $pilih ??= $list->first(fn ($u) => isset($units[$u->unit_id]) && abs((float) $units[$u->unit_id]->quantity - 1) < 1e-9);
        $pilih ??= $list->sortBy(fn ($u) => isset($units[$u->unit_id]) ? (float) $units[$u->unit_id]->quantity : PHP_FLOAT_MAX)->first();

        return $pilih;
    }

    /**
     * Nama lengkap seperti yang tampil di aplikasi (Good::formatName): jenis +
     * nama. Nama barang NTN banyak yang disimpan tanpa jenisnya (jenis "Sapu",
     * nama "nagata 341" = "sapu nagata 341").
     */
    public static function namaLengkap($jenis, $nama): string
    {
        return \App\Models\Good::formatName($jenis, $nama);
    }

    /** [dasar, isi] satuan: gram dihitung kg / 1000. Null = satuan tidak jelas. */
    public static function ukuran(?object $unit): ?array
    {
        if ($unit === null || ! empty($unit->deleted_at)) {
            return null;
        }
        $base = strtolower(trim((string) $unit->base));
        $qty = (float) $unit->quantity;
        if ($base === '' || $qty <= 0) {
            return null;
        }
        if (in_array($base, ['gr', 'gram', 'g', 'grm'], true)) {
            return ['kg', $qty / 1000];
        }
        if (in_array($base, ['pc', 'piece', 'pieces'], true)) {
            $base = 'pcs';
        }

        return [$base, $qty];
    }

    /** Pengali stok dari satuan lama ke satuan NTN, null kalau dasarnya beda/tidak jelas. */
    public static function konversi(?array $lama, ?array $ntn): ?float
    {
        if ($lama === null || $ntn === null || $lama[0] !== $ntn[0] || $ntn[1] <= 0) {
            return null;
        }

        return round($lama[1] / $ntn[1], 8);
    }

    private static function satuanSama(?array $a, ?array $b): bool
    {
        return $a !== null && $b !== null && $a[0] === $b[0] && abs($a[1] - $b[1]) < 1e-9;
    }

    private static function kode($code): string
    {
        return strtolower(trim((string) $code));
    }

    /**
     * Barcode yang boleh dipakai mencocokkan: minimal MIN_BARCODE karakter dan
     * bukan id barangnya sendiri (barcode pendek/id = buatan sistem, pasti beda
     * antara dua toko).
     */
    public static function barcodeTerpakai(string $kode, int $goodId): bool
    {
        return mb_strlen($kode) >= self::MIN_BARCODE && $kode !== (string) $goodId;
    }

    /** Barcode yang muncul lebih dari sekali (barang belum dihapus). */
    private static function kodeDobel($goods): array
    {
        $hitung = [];
        foreach ($goods as $g) {
            $k = self::kode($g->code);
            if ($k !== '') {
                $hitung[$k] = ($hitung[$k] ?? 0) + 1;
            }
        }

        return array_filter($hitung, fn ($n) => $n > 1);
    }

    private const SINONIM = [
        'gram' => 'g', 'gr' => 'g', 'grm' => 'g', 'grams' => 'g',
        'liter' => 'l', 'litre' => 'l', 'ltr' => 'l', 'lt' => 'l',
        'kilo' => 'kg', 'kilogram' => 'kg',
        'mililiter' => 'ml', 'mili' => 'ml',
        'pc' => 'pcs',
    ];

    /**
     * Nama untuk dibandingkan: huruf kecil, tanda baca jadi spasi, angka dan
     * huruf yang menempel dipisah ("350ml" = "350 ml"), satuan disamakan
     * ("gram"/"gr" = "g"), spasi dirapatkan.
     */
    public static function normalNama(?string $nama): string
    {
        $s = mb_strtolower(trim((string) $nama));
        $s = preg_replace('/(\d),(\d)/u', '$1.$2', $s);
        $s = preg_replace('/[^\p{L}\p{N}.]+/u', ' ', $s);
        $s = preg_replace('/(?<!\d)\.|\.(?!\d)/u', ' ', $s);
        $s = preg_replace('/(\d)(\p{L})/u', '$1 $2', $s);
        $s = preg_replace('/(\p{L})(\d)/u', '$1 $2', $s);

        $token = [];
        foreach (preg_split('/\s+/u', $s, -1, PREG_SPLIT_NO_EMPTY) as $t) {
            if (preg_match('/^\d{1,3}(\.\d{3})+$/', $t)) {
                $t = str_replace('.', '', $t); // 6.000 = 6000
            } elseif (preg_match('/^\d+\.\d+$/', $t)) {
                $t = rtrim(rtrim($t, '0'), '.'); // 1.50 = 1.5
            }
            $token[] = self::SINONIM[$t] ?? $t;
        }

        return implode(' ', $token);
    }

    /** @return list<string> */
    public static function token(string $normal): array
    {
        return $normal === '' ? [] : explode(' ', $normal);
    }

    private static function angka(string $t): bool
    {
        return (bool) preg_match('/^\d+(\.\d+)?$/', $t);
    }

    private static function bobot(string $t, array $ntn): float
    {
        return log(1 + $ntn['n'] / max($ntn['df'][$t] ?? 0, 1));
    }

    /**
     * Kemiripan dua nama (token hasil normalNama), 0..1: Dice berbobot (kata
     * jarang lebih berbobot), kata yang beda 1 huruf (salah ketik) dihitung
     * 0,8. Ukuran/angka yang tidak sama sama sekali (105 g vs 250 g) membuat
     * skornya jatuh.
     */
    public static function skor(array $a, array $b, array $ntn): float
    {
        if (! $a || ! $b) {
            return 0.0;
        }
        $wa = $wb = 0.0;
        foreach ($a as $t) {
            $wa += self::bobot($t, $ntn);
        }
        foreach ($b as $t) {
            $wb += self::bobot($t, $ntn);
        }

        $sisa = $b;
        $cocok = 0.0;
        foreach ($a as $t) {
            $k = array_search($t, $sisa, true);
            if ($k !== false) {
                $cocok += self::bobot($t, $ntn);
                unset($sisa[$k]);
                continue;
            }
            if (self::angka($t) || mb_strlen($t) < 4) {
                continue;
            }
            foreach ($sisa as $k => $u) {
                if (self::angka($u) || abs(mb_strlen($u) - mb_strlen($t)) > 1 || mb_strlen($u) < 4) {
                    continue;
                }
                if (levenshtein($t, $u) <= 1) {
                    $cocok += 0.8 * (self::bobot($t, $ntn) + self::bobot($u, $ntn)) / 2;
                    unset($sisa[$k]);
                    break;
                }
            }
        }
        $skor = 2 * $cocok / ($wa + $wb);

        $angkaA = array_filter($a, [self::class, 'angka']);
        $angkaB = array_filter($b, [self::class, 'angka']);
        if ($angkaA && $angkaB && ! array_intersect($angkaA, $angkaB)) {
            $skor *= 0.4;
        }

        return min($skor, 1.0);
    }

    /**
     * Token nama barang NTN tanpa jenisnya, kalau berbeda dari nama lengkap.
     * Jenis NTN kadang berupa kelompok umum ("Aksesori Rambut" + "Ikat rambut
     * isi 3"), padahal nama di toko lama tanpa jenis.
     *
     * @return list<string>|null
     */
    private static function tokenTanpaJenis($nama, string $lengkap): ?array
    {
        $polos = self::normalNama($nama);

        return $polos !== '' && $polos !== $lengkap ? self::token($polos) : null;
    }

    /** Skor nama lama ($token) terhadap barang NTN: nilai tertinggi dari nama lengkap dan nama tanpa jenis. */
    public static function skorBarang(array $token, array $g, array $ntn): float
    {
        $skor = self::skor($token, $g['token'], $ntn);
        if (! empty($g['token_nama'])) {
            $skor = max($skor, self::skor($token, $g['token_nama'], $ntn));
        }

        return $skor;
    }

    /**
     * Calon barang NTN untuk nama mirip, urut skor tertinggi.
     *
     * @return list<array{0:int, 1:float}>  [good_id, skor]
     */
    private static function calonMirip(array $b, array $ntn): array
    {
        $token = self::token($b['nama']);
        if (! $token) {
            return [];
        }

        // Kumpulkan calon lewat kata yang sama (dan awalan 4 huruf untuk salah ketik),
        // urut jumlah bobot kata yang sama; hanya 60 teratas yang dihitung penuh.
        $kasar = [];
        foreach (array_unique($token) as $t) {
            if (self::angka($t) || mb_strlen($t) < 2) {
                continue;
            }
            $w = self::bobot($t, $ntn);
            $kata = [$t];
            if (mb_strlen($t) >= 5) {
                foreach ($ntn['awalan'][mb_substr($t, 0, 4)] ?? [] as $u) {
                    if ($u !== $t && abs(mb_strlen($u) - mb_strlen($t)) <= 1 && levenshtein($t, $u) <= 1) {
                        $kata[] = $u;
                    }
                }
            }
            foreach ($kata as $u) {
                $ids = $ntn['indeks'][$u] ?? [];
                if (count($ids) > 1500) {
                    continue; // kata terlalu umum
                }
                foreach ($ids as $id) {
                    $kasar[$id] = ($kasar[$id] ?? 0) + $w;
                }
            }
        }
        arsort($kasar);

        $hasil = [];
        foreach (array_slice($kasar, 0, 60, true) as $id => $_) {
            $s = self::skorBarang($token, $ntn['barang'][$id], $ntn);
            if ($s >= self::SKOR_CALON) {
                $hasil[] = [(int) $id, round($s, 3)];
            }
        }
        usort($hasil, fn ($x, $y) => $y[1] <=> $x[1] ?: $x[0] <=> $y[0]);

        return $hasil;
    }

    private static function kandidat(array $g, float $skor): array
    {
        return ['good_id' => $g['id'], 'code' => $g['code'], 'name' => $g['name'], 'unit' => $g['unit'], 'skor' => round($skor, 3)];
    }

    private static function potong($s, int $max): ?string
    {
        return $s === null ? null : mb_substr((string) $s, 0, $max);
    }
}
