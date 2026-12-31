<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Good;
use App\Models\Type;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Pencarian barang yang tidak harus sama persis dengan nama di database.
 *
 * - Kata kunci dipecah per kata; tiap kata dicari di jenis, nama, merek dan
 *   kategori barang, urutannya bebas ("indomie rendang" menemukan
 *   "Indomie goreng rendang jumbo", "jerigen 5" menemukan jenis Jerigen
 *   bernama "5 L").
 * - Penulisan satuan disamakan: "170ml" = "170 ml", "liter" = "lt" = "L",
 *   "gram" = "gr" = "g".
 * - Salah ketik kecil dan potongan kata tetap ketemu ("tisu" → "tissue",
 *   "indomi" → "indomie", "goodday" → "good day").
 * - Potongan teks apa adanya seperti pencarian lama juga ketemu ("asir" atau
 *   "la pas" → Gula pasir, potongan barcode → barangnya).
 *
 * Tiap hasil diberi tingkat kecocokan: TEPAT (semua kata ada persis di
 * jenis/nama/merek), MIRIP (semua kata cocok, tapi ada yang lewat salah ketik,
 * awal/potongan kata, atau hanya nama kategori), SEBAGIAN (hanya sebagian kata
 * yang cocok; hanya dikirim kalau tidak ada yang TEPAT/MIRIP).
 *
 * Daftar kata semua barang (indeks) disimpan di cache dan dibuang setiap ada
 * barang/jenis/merek/kategori yang berubah (lihat pantauPerubahan). Indeks
 * dibuat per toko: stok & jumlah laku di dalamnya (untuk memilih kandidat)
 * milik toko aktif. Stok dan status discontinue tetap dibaca ulang dari
 * database saat mencari.
 *
 *   app(PencarianBarang::class)->cari('jerigen 5 liter');
 */
class PencarianBarang
{
    public const TEPAT    = 'tepat';
    public const MIRIP    = 'mirip';
    public const SEBAGIAN = 'sebagian';

    // Naikkan versinya setiap bentuk indeks berubah, supaya indeks lama di cache tidak terpakai.
    // Kunci lengkapnya ditambah ":<id toko>" (lihat kunciCache).
    private const CACHE_KEY   = 'pencarian-barang:indeks:v3';
    private const CACHE_DETIK = 1800;

    /** Bobot kata menurut asalnya. Kategori luas ("Makanan & Minuman"), jadi lebih rendah. */
    private const BOBOT = ['jenis' => 1.0, 'nama' => 1.0, 'merek' => 1.0, 'kategori' => 0.5];

    /** Penulisan satuan yang disamakan. */
    private const SATUAN = [
        'liter' => 'l', 'litre' => 'l', 'ltr' => 'l', 'lt' => 'l',
        'mililiter' => 'ml', 'mililitre' => 'ml', 'mili' => 'ml',
        'gram' => 'g', 'gr' => 'g', 'grm' => 'g', 'gm' => 'g',
        'kilogram' => 'kg', 'kilo' => 'kg', 'kgs' => 'kg',
        'centimeter' => 'cm', 'senti' => 'cm',
        'pc' => 'pcs',
    ];

    /**
     * Kata pelengkap: kalau cocok menaikkan urutan, kalau tidak cocok barang
     * tetap dianggap cocok. Mis. "jerigen 5 liter" tetap menemukan barang
     * bernama "5" saja, "indomie rasa rendang" tetap menemukan
     * "Indomie goreng rendang".
     */
    private const PELENGKAP = [
        'l', 'ml', 'g', 'kg', 'cm', 'pcs',
        'dan', 'yang', 'yg', 'untuk', 'utk', 'buat', 'dengan', 'dgn', 'atau',
        'merk', 'merek', 'ukuran', 'uk', 'size', 'jenis', 'tipe', 'type',
        'rasa', 'warna', 'varian', 'isi', 'per', 'model',
    ];

    /** Skor barang yang kode/barcode-nya diketik persis (jauh di atas skor kata, yang paling tinggi sekitar 1). */
    private const SKOR_KODE = 10.0;

    /** Batas jumlah barang yang diperiksa ulang ke database sekali cari (whereIn MariaDB aman di bawah 1000). */
    private const MAKS_KANDIDAT = 500;

    /**
     * Cari barang. Hasil: [
     *   'barang'         => [['id' => 12, 'cocok' => 'tepat', 'skor' => 1.1], ...] urut dari yang paling cocok,
     *   'kata_dipakai'   => kata kunci yang dikenali,
     *   'kata_diabaikan' => kata kunci yang tidak ada di barang mana pun,
     * ]
     * Barang terhapus tidak pernah ikut; barang discontinue hanya kalau diminta.
     *
     * $urutNama: barang yang sama cocoknya diurutkan menurut nama (angka dibaca
     * sebagai angka: "Wajan SP 14, 16, 26"), bukan menurut stok & jumlah terjual.
     * Dipakai halaman Cari Barang supaya ukuran/varian tampil berurutan.
     *
     * Barang discontinue (kalau diminta) selalu di bawah semua barang aktif, supaya
     * tidak menggeser barang aktif keluar dari $batas. Kecuali barcode yang diketik
     * persis: tetap paling atas.
     */
    public function cari(string $kataKunci, int $batas = 10, bool $termasukDiscontinue = false, bool $urutNama = false): array
    {
        $batas = max(1, min($batas, 100));
        $hasil = self::nilai($this->indeks(), $kataKunci);

        $kandidat = array_slice($hasil['barang'], 0, self::MAKS_KANDIDAT);
        if (! $kandidat) {
            return $hasil;
        }

        // Cek ulang ke database: status hapus/discontinue di indeks bisa tertinggal
        // (discontinue diubah lewat update massal tanpa event), dan stok terbaru
        // dipakai untuk mengurutkan (barang yang ada stoknya didahulukan).
        // Stok & jumlah laku toko aktif (good_stocks); indeks di cache berlaku untuk semua toko.
        $segar = DB::table('goods')
            ->tap(fn ($q) => \App\Models\Good::joinStokToko($q))
            ->whereIntegerInRaw('goods.id', array_column($kandidat, 'id'))
            ->whereNull('goods.deleted_at')
            ->when(! $termasukDiscontinue, fn ($q) => $q->where('goods.is_discontinued', 0))
            ->get(['goods.id', 'goods.is_discontinued', DB::raw('COALESCE(gs.last_stock, 0) AS last_stock'), DB::raw('COALESCE(gs.total_transaction, 0) AS total_transaction')])
            ->keyBy('id');

        $barang = [];
        foreach ($kandidat as $b) {
            if (! isset($segar[$b['id']])) {
                continue;
            }
            $b['stok'] = (float) $segar[$b['id']]->last_stock;
            $b['laku'] = (float) $segar[$b['id']]->total_transaction;
            $b['bawah'] = (int) $segar[$b['id']]->is_discontinued === 1 && $b['skor'] < self::SKOR_KODE;
            $barang[]  = $b;
        }
        $banding = $urutNama ? [self::class, 'bandingkanNama'] : [self::class, 'bandingkan'];
        usort($barang, fn ($a, $b) => $a['bawah'] <=> $b['bawah'] ?: $banding($a, $b));

        $hasil['barang'] = array_map(
            fn ($b) => ['id' => $b['id'], 'cocok' => $b['cocok'], 'skor' => $b['skor']],
            array_slice($barang, 0, $batas)
        );

        return $hasil;
    }

    /** Id barang hasil cari, urut dari yang paling cocok. */
    public function cariId(string $kataKunci, int $batas = 10, bool $termasukDiscontinue = false): array
    {
        return array_column($this->cari($kataKunci, $batas, $termasukDiscontinue)['barang'], 'id');
    }

    /** Kunci cache indeks satu toko. */
    private static function kunciCache(int $tokoId): string
    {
        return self::CACHE_KEY . ':' . $tokoId;
    }

    /** Indeks toko aktif dari cache (dibuat kalau belum ada). Sengaja tidak disimpan di objek: controller bisa dipakai ulang antar-request. */
    public function indeks(): array
    {
        $toko = tokoAktif();

        return Cache::remember(self::kunciCache($toko), self::CACHE_DETIK, fn () => self::bangunIndeks(
            DB::table('goods')
                ->leftJoin('types', 'types.id', '=', 'goods.type_id')
                ->leftJoin('brands', 'brands.id', '=', 'goods.brand_id')
                ->leftJoin('categories', 'categories.id', '=', 'goods.category_id')
                // Stok & laku toko aktif: menentukan kandidat mana yang masuk
                // MAKS_KANDIDAT; cari() mengurutkan ulang dengan stok terbaru.
                ->tap(fn ($q) => \App\Models\Good::joinStokToko($q, $toko))
                ->whereNull('goods.deleted_at')
                ->select(
                    'goods.id', 'goods.code as kode', 'goods.name as nama', 'types.name as jenis',
                    'brands.name as merek', 'categories.name as kategori',
                    DB::raw('COALESCE(gs.last_stock, 0) as stok'), DB::raw('COALESCE(gs.total_transaction, 0) as laku')
                )
                ->get()
        ));
    }

    /** Buang indeks semua toko di cache; dibuat ulang saat pencarian berikutnya. */
    public static function lupakan(): void
    {
        DB::afterCommit(function () {
            foreach (DB::table('stores')->pluck('id') as $toko) {
                Cache::forget(self::kunciCache((int) $toko));
            }
        });
    }

    /** Dipanggil dari AppServiceProvider: indeks dibuang saat nama barang/jenis/merek/kategori berubah. */
    public static function pantauPerubahan(): void
    {
        Good::saved(function (Good $good) {
            if ($good->wasRecentlyCreated || $good->wasChanged(['name', 'code', 'type_id', 'brand_id', 'category_id'])) {
                self::lupakan();
            }
        });
        Good::deleted(fn () => self::lupakan());
        Good::restored(fn () => self::lupakan());

        foreach ([Type::class, Brand::class, Category::class] as $model) {
            $model::saved(function ($m) {
                if ($m->wasRecentlyCreated || $m->wasChanged('name')) {
                    self::lupakan();
                }
            });
            $model::deleted(fn () => self::lupakan());
            $model::restored(fn () => self::lupakan());
        }
    }

    // ══════════════════════════════════════════════════════════
    //  Bagian di bawah tidak menyentuh database (diuji di tests/Unit)
    // ══════════════════════════════════════════════════════════

    /** Pecah teks jadi kata-kata yang sudah dirapikan: huruf kecil, tanpa tanda baca, angka & satuan dipisah. */
    public static function pecahKata(?string $teks): array
    {
        $t = mb_strtolower((string) $teks, 'UTF-8');
        $t = preg_replace('/\{[^}]*\}/u', ' ', $t);                          // label "{PROMO 25K}"
        $t = preg_replace('/(?<=\d),(?=\d)/', '.', $t);                      // 9,5 → 9.5
        $t = preg_replace('/[^a-z0-9.]+/', ' ', $t);                         // tanda baca jadi spasi
        $t = preg_replace('/(?<!\d)\.|\.(?!\d)/', ' ', $t);                  // titik yang bukan desimal
        $t = preg_replace('/(?<=[a-z])(?=\d)|(?<=\d)(?=[a-z])/', ' ', $t);  // 170ml → 170 ml

        $kata = [];
        foreach (preg_split('/\s+/', trim($t), -1, PREG_SPLIT_NO_EMPTY) as $k) {
            $kata[] = self::SATUAN[$k] ?? $k;
        }

        return $kata;
    }

    /**
     * Susun indeks dari baris barang. Tiap baris: id, nama, jenis, merek,
     * kategori, kode, stok, laku (boleh array atau object).
     */
    public static function bangunIndeks(iterable $baris): array
    {
        $kata = [];   // kata => [id barang => bobot]
        $gabung = []; // dua kata berurutan yang disambung => [id barang => 1]
        $teks = [];   // id => " jenis nama " (untuk bonus urutan kata sama)
        $mentah = []; // id => " jenis nama " apa adanya (huruf kecil), untuk potongan teks
        $kode = [];   // kode barang (huruf kecil) => id
        $info = [];   // id => [stok, laku]

        foreach ($baris as $b) {
            $b  = (array) $b;
            $id = (int) $b['id'];

            $utama = [];
            foreach (self::BOBOT as $kolom => $bobot) {
                $pecahan = self::pecahKata($b[$kolom] ?? '');
                foreach ($pecahan as $k) {
                    if ($bobot > ($kata[$k][$id] ?? 0)) {
                        $kata[$k][$id] = $bobot;
                    }
                }
                if ($kolom === 'jenis' || $kolom === 'nama') {
                    array_push($utama, ...$pecahan);
                }
            }

            // Dua kata berurutan juga dikenali sebagai satu kata: "good day" → "goodday".
            // Hanya untuk kata kunci yang sama persis (tidak ikut salah ketik/potongan kata).
            for ($i = 0; $i + 1 < count($utama); $i++) {
                if (ctype_alpha($utama[$i]) && ctype_alpha($utama[$i + 1])) {
                    $gabung[$utama[$i] . $utama[$i + 1]][$id] = 1;
                }
            }

            $teks[$id]   = ' ' . implode(' ', $utama) . ' ';
            $mentah[$id] = ' ' . self::rapikanMentah(($b['jenis'] ?? '') . ' ' . ($b['nama'] ?? '')) . ' ';
            $info[$id]   = [(float) ($b['stok'] ?? 0), (float) ($b['laku'] ?? 0)];

            $k = mb_strtolower(trim((string) ($b['kode'] ?? '')), 'UTF-8');
            if ($k !== '') {
                $kode[$k] = $id;
            }
        }

        return ['kata' => $kata, 'gabung' => $gabung, 'teks' => $teks, 'mentah' => $mentah, 'kode' => $kode, 'info' => $info];
    }

    /** Huruf kecil dan spasi dirapikan, tanda baca tetap (untuk pencocokan potongan teks). */
    private static function rapikanMentah(string $teks): string
    {
        return trim(preg_replace('/\s+/u', ' ', mb_strtolower($teks, 'UTF-8')));
    }

    /**
     * Nilai semua barang di indeks terhadap kata kunci. Stok & jumlah terjual
     * yang dipakai untuk urutan diambil dari indeks (lihat cari() untuk versi
     * yang memakai stok terbaru).
     */
    public static function nilai(array $indeks, string $kataKunci): array
    {
        $kosong = ['barang' => [], 'kata_dipakai' => [], 'kata_diabaikan' => []];
        $jumlahBarang = count($indeks['teks']);
        if ($jumlahBarang === 0) {
            return $kosong;
        }

        // Kode/barcode yang diketik lengkap langsung ditaruh paling atas.
        $kodeId = $indeks['kode'][mb_strtolower(trim($kataKunci), 'UTF-8')] ?? null;

        // Potongan teks yang diketik apa adanya, seperti pencarian lama (LIKE '%...%'):
        // "asir" dan "la pas" menemukan gula pasir, potongan barcode menemukan barangnya.
        // Ditaruh tepat di bawah barang yang semua katanya cocok persis, jadi "air"
        // tetap mendahulukan barang ber-kata "air" daripada "hair".
        $potongan = self::rapikanMentah($kataKunci);
        $kenaPotongan = [];
        if (mb_strlen($potongan, 'UTF-8') >= 3) {
            foreach ($indeks['mentah'] as $id => $t) {
                if (str_contains($t, $potongan)) {
                    $kenaPotongan[$id] = str_contains($t, ' ' . $potongan) ? 0.97 : 0.95;   // di awal kata sedikit lebih tinggi
                }
            }
            foreach ($indeks['kode'] as $k => $id) {
                if (str_contains((string) $k, $potongan)) {
                    $kenaPotongan[$id] = max($kenaPotongan[$id] ?? 0, 0.95);
                }
            }
        }

        // Untuk tiap kata kunci: barang mana saja yang cocok, dan seberapa cocok.
        $cocok = [];
        $dipakai = $diabaikan = [];
        foreach (array_values(array_unique(self::pecahKata($kataKunci))) as $q) {
            // Kata pendek yang memang ada di katalog, atau yang ketikannya ketemu apa
            // adanya di nama barang, dianggap sudah benar: "baki" tidak dicocokkan ke
            // "kaki"/"bayi", "asir" (dari "pasir") tidak ke "air"/"asin". Kata yang tidak
            // dikenal (kemungkinan salah ketik) dan kata panjang tetap boleh meleset sedikit.
            $bolehMeleset = strlen($q) >= 7
                || (! $kenaPotongan && ! isset($indeks['kata'][$q]) && ! isset($indeks['gabung'][$q]));

            $kena = [];
            foreach ($indeks['kata'] as $k => $daftar) {
                $n = self::nilaiKata($q, (string) $k, $bolehMeleset);
                if ($n <= 0) {
                    continue;
                }
                foreach ($daftar as $id => $bobot) {
                    if ($n * $bobot > ($kena[$id] ?? 0)) {
                        $kena[$id] = $n * $bobot;
                    }
                }
            }
            foreach ($indeks['gabung'][$q] ?? [] as $id => $_) {
                $kena[$id] = 1.0;
            }
            if ($kena) {
                $dipakai[]  = $q;
                $cocok[$q]  = $kena;
            } else {
                $diabaikan[] = $q;
            }
        }

        $wajib = array_values(array_filter($dipakai, fn ($q) => ! in_array($q, self::PELENGKAP, true)));
        if (! $wajib) {
            $wajib = $dipakai;   // kata kunci hanya berisi kata pelengkap: semuanya jadi wajib
        }
        $pelengkap = array_values(array_diff($dipakai, $wajib));

        // Kata yang jarang (mis. merek) lebih menentukan daripada kata umum (mis. "hijau").
        // Kata pertama biasanya inti barangnya ("sendal jepit", "piring kaca"), jadi
        // bobotnya ditambah: kalau tidak ada yang cocok semua, sendal didahulukan
        // daripada jepit jemuran.
        $bobotKata = [];
        foreach ($wajib as $i => $q) {
            $bobotKata[$q] = log(1 + $jumlahBarang / count($cocok[$q])) * ($i === 0 ? 2.0 : 1.0);
        }
        $totalBobot = array_sum($bobotKata);
        $frasa = count($wajib) > 1 ? ' ' . implode(' ', $wajib) . ' ' : null;

        $calon = [];
        foreach ($wajib as $q) {
            $calon += $cocok[$q];
        }
        $calon += $kenaPotongan;
        if ($kodeId !== null) {
            $calon[$kodeId] = true;
        }

        $barang = [];
        $adaLengkap = false;
        foreach (array_keys($calon) as $id) {
            $nilai = 0.0;
            $kenaWajib = 0;
            $terendah = 1.0;
            foreach ($wajib as $q) {
                $v = $cocok[$q][$id] ?? 0;
                if ($v > 0) {
                    $kenaWajib++;
                }
                $nilai += $bobotKata[$q] * $v;
                $terendah = min($terendah, $v);
            }
            $skor = $totalBobot > 0 ? $nilai / $totalBobot : 0;
            foreach ($pelengkap as $q) {
                $skor += 0.05 * ($cocok[$q][$id] ?? 0);
            }
            if ($frasa !== null && str_contains($indeks['teks'][$id] ?? '', $frasa)) {
                $skor += 0.1;
            }

            $lengkap = $wajib && $kenaWajib === count($wajib);
            $tingkat = ! $lengkap ? self::SEBAGIAN : ($terendah >= 0.99 ? self::TEPAT : self::MIRIP);
            if (isset($kenaPotongan[$id]) && $tingkat !== self::TEPAT) {
                [$lengkap, $tingkat, $skor] = [true, self::MIRIP, max($skor, $kenaPotongan[$id])];
            }
            if ($id === $kodeId) {
                [$lengkap, $tingkat, $skor] = [true, self::TEPAT, self::SKOR_KODE];
            }
            $adaLengkap = $adaLengkap || $lengkap;

            $barang[] = [
                'id'      => (int) $id,
                'cocok'   => $tingkat,
                'skor'    => round($skor, 3),
                'lengkap' => $lengkap,
                'stok'    => $indeks['info'][$id][0] ?? 0,
                'laku'    => $indeks['info'][$id][1] ?? 0,
                'nama'    => trim($indeks['mentah'][$id] ?? ''),
            ];
        }

        // Kalau ada barang yang semua katanya cocok, yang cocok sebagian tidak dikirim.
        // Kalau tidak ada, hanya yang cocok sebagian dengan skor mendekati yang terbaik
        // ("jerigen hijau" → jerigen apa saja, bukan semua barang hijau).
        $minimal = $adaLengkap ? 0 : max(0.3, 0.85 * max(array_column($barang, 'skor') ?: [0]));
        $barang = array_values(array_filter($barang, fn ($b) => $adaLengkap ? $b['lengkap'] : $b['skor'] >= $minimal));
        usort($barang, [self::class, 'bandingkan']);

        // Teks yang diketik ketemu utuh di nama barang: tidak ada kata yang perlu dilaporkan tak dikenal.
        if ($kenaPotongan) {
            $diabaikan = [];
        }

        return ['barang' => $barang, 'kata_dipakai' => $dipakai, 'kata_diabaikan' => $diabaikan];
    }

    /**
     * Seberapa cocok satu kata kunci dengan satu kata di nama barang (0 = tidak cocok).
     * Angka dan huruf tunggal harus sama persis ("5" tidak cocok dengan "25").
     */
    private static function nilaiKata(string $q, string $k, bool $bolehMeleset = true): float
    {
        if ($q === $k) {
            return 1.0;
        }

        $pq = strlen($q);
        if ($pq < 2 || is_numeric($q) || is_numeric($k)) {
            return 0.0;
        }
        if (str_starts_with($k, $q)) {
            return 0.9;                                   // awal kata: "indomi" → "indomie"
        }
        if ($pq >= 3 && str_contains($k, $q)) {
            return 0.8;                                   // potongan kata: "asir" → "pasir" (di atas tebakan salah ketik)
        }
        if ($pq < 4 || ! $bolehMeleset) {
            return 0.0;
        }

        // Salah ketik: 1 huruf untuk kata 4-7 huruf, 2 huruf untuk kata yang lebih panjang
        // ("kontener" → "kontainer"; "pampers" tidak sampai nyasar ke "paper").
        $batas = $pq >= 8 ? 2 : 1;
        $pk = strlen($k);
        if (abs($pk - $pq) <= $batas && self::jarak($q, $k) <= $batas) {
            return 0.75;
        }
        // Salah ketik di awal kata yang lebih panjang: "tisu" → "tissue".
        if ($pk > $pq && (self::jarak($q, substr($k, 0, $pq)) <= $batas || self::jarak($q, substr($k, 0, $pq + 1)) <= $batas)) {
            return 0.6;
        }

        return 0.0;
    }

    /** Jumlah huruf yang berbeda; dua huruf bersebelahan yang tertukar ("indomei") dihitung satu. */
    private static function jarak(string $a, string $b): int
    {
        $d = levenshtein($a, $b);
        if ($d === 2 && strlen($a) === strlen($b)) {
            for ($i = 0; $i + 1 < strlen($a); $i++) {
                if ($a[$i] !== $b[$i]) {
                    return $a[$i] === $b[$i + 1] && $a[$i + 1] === $b[$i] && substr($a, $i + 2) === substr($b, $i + 2) ? 1 : 2;
                }
            }
        }

        return $d;
    }

    /** Urutan hasil: tingkat kecocokan, skor, ada stok, paling laku. */
    private static function bandingkan(array $a, array $b): int
    {
        static $urutan = [self::TEPAT => 0, self::MIRIP => 1, self::SEBAGIAN => 2];

        return [$urutan[$a['cocok']], -$a['skor'], $a['stok'] > 0 ? 0 : 1, -$a['laku'], $a['id']]
           <=> [$urutan[$b['cocok']], -$b['skor'], $b['stok'] > 0 ? 0 : 1, -$b['laku'], $b['id']];
    }

    /** Urutan hasil: tingkat kecocokan, skor, lalu nama secara alami ("sp 9" sebelum "sp 14"). */
    private static function bandingkanNama(array $a, array $b): int
    {
        static $urutan = [self::TEPAT => 0, self::MIRIP => 1, self::SEBAGIAN => 2];

        return [$urutan[$a['cocok']], -$a['skor']] <=> [$urutan[$b['cocok']], -$b['skor']]
            ?: strnatcmp($a['nama'] ?? '', $b['nama'] ?? '')
            ?: $a['id'] <=> $b['id'];
    }
}
