<?php

namespace App\Services;

use App\Models\StockTransfer;
use App\Models\Store;
use Illuminate\Support\Str;

/**
 * Isi sidebar, tab antar halaman, dan tombol "Tambah ..." dari SATU daftar.
 *
 * Satu menu bisa punya beberapa halaman:
 * - 'halaman' : [label, kunci, url, pola]. Menu di sidebar membuka halaman pertama yang
 *               boleh dibuka; kalau lebih dari satu, sisanya jadi tab di atas halaman.
 * - 'tombol'  : [label, kunci, url]. Tombol di atas halaman menu itu (mis. Tambah Brand).
 *               Kalau tidak satu pun 'halaman' boleh dibuka, tombolnya jadi menu sendiri,
 *               supaya halaman yang diizinkan selalu punya jalan masuk.
 *
 * Tab dan tombol tampil lewat @include('layout.menu-halaman', ['menu' => 'nama']).
 *
 * 'kunci' = kunci di config/menu_akses.php (array = semuanya harus boleh), atau
 * self::SUPERADMIN. URL dan pola ditulis tanpa awalan admin/ atau cashier/.
 * Menu yang menyala = pola cocok yang paling spesifik, jadi selalu paling banyak satu.
 */
class MenuSidebar
{
    public const SUPERADMIN = '@superadmin';

    /**
     * Sidebar untuk satu awalan URL ('admin' / 'cashier'), hanya yang boleh dibuka akun ini.
     *
     * @return array<int, array{judul: string, isi: array<int, array>}> isi: menu (tanpa 'anak')
     *         atau grup (dengan 'anak'). Grup yang isinya tinggal satu menu tampil sebagai menu biasa.
     */
    public static function untuk(string $awalan): array
    {
        $bagian = [];
        foreach (self::susunan() as $judul => $daftar) {
            $isi = [];
            foreach ($daftar as $baris) {
                if (! isset($baris['anak'])) {
                    array_push($isi, ...self::menuBoleh($baris, $awalan));
                    continue;
                }
                $anak = [];
                foreach ($baris['anak'] as $menu) {
                    array_push($anak, ...self::menuBoleh($menu, $awalan));
                }
                if (count($anak) === 1 && empty($baris['selaluGrup'])) {
                    $isi[] = $anak[0];
                } elseif ($anak) {
                    $isi[] = ['anak' => $anak] + $baris;
                }
            }
            if ($isi) {
                $bagian[] = ['judul' => $judul, 'isi' => $isi];
            }
        }

        return self::nyalakan($bagian, $awalan);
    }

    /** Tab (hanya kalau lebih dari satu) dan tombol untuk halaman menu $nama. */
    public static function halaman(string $nama, string $awalan): array
    {
        $menu = self::cari($nama);
        $tab  = [];
        foreach ($menu['halaman'] as [$label, $kunci, $url, $pola]) {
            if (self::boleh($kunci)) {
                $tab[] = ['label' => $label, 'url' => url($awalan . '/' . $url), 'skor' => self::skor($pola, $awalan)];
            }
        }
        $terbaik = $tab ? max(array_column($tab, 'skor')) : -1;
        $tab     = array_map(fn ($t) => $t + ['aktif' => $terbaik >= 0 && $t['skor'] === $terbaik], $tab);

        $tombol = [];
        foreach ($menu['tombol'] ?? [] as [$label, $kunci, $url]) {
            if (self::boleh($kunci)) {
                $tombol[] = ['label' => $label, 'url' => url($awalan . '/' . $url)];
            }
        }

        return ['tab' => count($tab) > 1 ? $tab : [], 'tombol' => $tombol];
    }

    /**
     * Letak dan nama tiap kunci di sidebar, urut seperti sidebar, supaya halaman Hak Akses Menu
     * tersusun sama. Kunci yang tidak punya menu (info.*, aksi.*, dll.) tidak ada di sini.
     *
     * @return array<string, array{grup: string, induk: ?string, label: string}>
     */
    public static function letakKunci(): array
    {
        $hasil = [];
        foreach (self::susunan() as $judul => $daftar) {
            foreach ($daftar as $baris) {
                foreach ($baris['anak'] ?? [$baris] as $menu) {
                    foreach (array_merge($menu['halaman'], $menu['tombol'] ?? []) as [$label, $kunci]) {
                        $kunci = ((array) $kunci)[0];
                        if (is_string($kunci) && $kunci !== self::SUPERADMIN) {
                            $hasil[$kunci] = ['grup' => $judul, 'induk' => isset($baris['anak']) ? $baris['label'] : null, 'label' => $label];
                        }
                    }
                }
            }
        }

        return $hasil;
    }

    // ------------------------------------------------------------------

    private static function susunan(): array
    {
        $hari = date('Y-m-d');
        $menu = fn (string $label, string $ikon, $kunci, string $url, $pola, array $lain = []) => $lain + [
            'label' => $label, 'ikon' => $ikon, 'halaman' => [[$label, $kunci, $url, (array) $pola]],
        ];
        /** Menu "Daftar X" dengan tombol "Tambah X". */
        $daftar = fn (string $nama, string $label, string $ikon, string $kunci, string $url, string $awal, string $tambah) => $menu(
            $label, $ikon, "$kunci.daftar", $url, "$awal/*",
            ['nama' => $nama, 'tombol' => [[$tambah, "$kunci.tambah", "$awal/create"]]]
        );

        return [
            'HARIAN' => [
                ['label' => 'Beranda', 'ikon' => 'fa-home', 'halaman' => [['Beranda', true, '', ['']]]],
                $menu('Cari Barang', 'fa-search', 'cari_barang', '../search/beras', [], ['tabBaru' => true]),
                ['nama' => 'kasir', 'label' => 'Tutup Kasir & Resume', 'ikon' => 'fa-inbox', 'halaman' => [
                    ['Tutup Kasir & Resume', 'transaksi.resume_total', "transaction/resumeTotal/$hari/$hari", ['transaction/resumeTotal/*']],
                    ['Riwayat Pengambilan Kas', 'kas.riwayat', "cashFlow/$hari/$hari/15", ['cashFlow/*']],
                ]],
                ['label' => 'Penjualan', 'ikon' => 'fa-money', 'anak' => [
                    $menu('Tambah Transaksi', 'fa-plus', 'transaksi.tambah', 'transaction/create', ['transaction/create', 'transaction/createTouch']),
                    $menu('Daftar Transaksi', 'fa-list', 'transaksi.daftar', "transaction/all/all/$hari/$hari/20", 'transaction/*', [
                        // Versi kasir lain yang jarang dipakai; sehari-hari memakai Tambah Transaksi yang biasa.
                        'nama' => 'transaksi', 'tombol' => [
                            ['Tambah Transaksi (new page)', 'transaksi.tambah_gpt', 'transaction/createGpt'],
                            ['Tambah Transaksi (HP)', 'transaksi.tambah_hp', 'transaction/createMobile'],
                        ],
                    ]),
                    $menu('Penjualan per Barang', 'fa-cube', 'transaksi.resume_barang', "transaction/resume/normal/all/all/$hari/$hari/100", 'transaction/resume/*'),
                ]],
                ['label' => 'Pembelian', 'ikon' => 'fa-truck', 'anak' => [
                    $menu('Tambah Loading Barang', 'fa-plus', 'loading.tambah', 'good-loading/normal/create', ['good-loading/normal/create', 'good-loading/normal/createnew']),
                    ['nama' => 'loading', 'label' => 'Daftar Loading Barang', 'ikon' => 'fa-list', 'halaman' => [
                        ['Daftar Loading', 'loading.daftar', "good-loading/$hari/$hari/all/50", ['good-loading/*']],
                        ['Alias Barang Distributor', 'loading.alias', 'loading-alias', ['loading-alias', 'loading-alias/*']],
                        ['Import Excel', 'loading.import', 'good-loading/excel', ['good-loading/excel']],
                    ], 'tombol' => [
                        ['Loading Internal', 'loading.tambah_internal', 'good-loading/internal/create'],
                    ]],
                    $menu('Rekomendasi Reorder', 'fa-shopping-basket', 'laporan.reorder', 'reports/reorder', ['reports/reorder', 'reports/reorder/*']),
                    $menu('Retur ke Distributor', 'fa-reply', 'retur', 'retur/all/null/20', 'retur/*'),
                    $daftar('distributor', 'Distributor & Hutang', 'fa-address-book-o', 'distributor', 'distributor/total_aset/desc/20', 'distributor', 'Tambah Distributor'),
                ]],
                ['label' => 'Barang & Harga', 'ikon' => 'fa-cubes', 'anak' => [
                    $menu('Daftar Barang', 'fa-list', 'barang.daftar', 'good/all/all/all/goods.id/desc/20', 'good/*'),
                    $menu('Ubah Harga Massal', 'fa-pencil-square-o', ['barang.ubah_harga_massal', 'info.harga_beli'], 'ubah-harga-massal', ['ubah-harga-massal', 'ubah-harga-massal/*']),
                    $menu('Cetak Harga Display', 'fa-print', 'barang.print_display', 'good/printDisplay', 'good/printDisplay'),
                    $menu('Cetak Label Barcode', 'fa-barcode', 'barang.print_barcode', 'good/printBarcode', ['good/printBarcode', 'good/printBarcode/*', 'good/labelTest']),
                    $menu('Broadcast Harga WA', 'fa-whatsapp', 'barang.broadcast_harga', 'broadcast-harga', ['broadcast-harga', 'broadcast-harga/*']),
                    ['nama' => 'cek-harga', 'label' => 'Cek Harga', 'ikon' => 'fa-check-square-o', 'halaman' => [
                        ['Harga Grosir Tidak Sesuai', 'barang.grosir', 'good/wholesalePrice', ['good/wholesalePrice']],
                        ['Harga Beli Antarsatuan Tidak Cocok', ['barang.harga_beli_satuan', 'info.harga_beli'], 'harga-beli-tidak-cocok', ['harga-beli-tidak-cocok']],
                    ]],
                ]],
                ['label' => 'Stok', 'ikon' => 'fa-archive', 'anak' => [
                    ['nama' => 'stok', 'label' => 'Stok Habis & Minus', 'ikon' => 'fa-exclamation-circle', 'halaman' => [
                        ['Stok Habis', 'barang.stok_habis', 'good/zeroStock/all/all/all/all/0', ['good/zeroStock/*']],
                        ['Stok Minus', 'barang.stok_minus', 'good/zeroStock/all/all/all/all/-1', ['good/zeroStock/*/-1']],
                    ]],
                    $menu('Barang Expired', 'fa-calendar-times-o', 'barang.expired', 'good/exp', 'good/exp'),
                    $menu('Cek Stok Rutin', 'fa-check-square', self::SUPERADMIN, 'kasir-hp/cek-stok', ['kasir-hp/cek-stok', 'kasir-hp/cek-stok/*']),
                    $menu('Sidak Stok Toko', 'fa-barcode', 'sidak', 'sidak-stok', ['sidak-stok', 'sidak-stok/*']),
                    $daftar('stock-opname', 'Stock Opname', 'fa-search-plus', 'stock_opname', "stock-opname/$hari/$hari/20", 'stock-opname', 'Tambah Stock Opname'),
                    $menu('Transfer Antar Toko', 'fa-exchange', 'barang.transfer', 'transfer-stok', ['transfer-stok', 'transfer-stok/*'], [
                        'jika'    => fn () => Store::aktif()->count() > 1,
                        'lencana' => fn () => StockTransfer::menungguDiterima(),
                        'ketLencana' => 'Kiriman menunggu diterima',
                    ]),
                    $daftar('transaksi-internal', 'Transaksi Internal', 'fa-building-o', 'transaksi_internal', "internal-transaction/all/all/$hari/$hari/20", 'internal-transaction', 'Tambah Transaksi Internal'),
                ]],
                ['label' => 'Kas & Biaya', 'ikon' => 'fa-dollar', 'anak' => [
                    $daftar('pemasukan', 'Pemasukan Lain', 'fa-plus-circle', 'transaksi_lain', "other-transaction/$hari/$hari/20", 'other-transaction', 'Tambah Pemasukan Lain'),
                    $daftar('pengeluaran', 'Pengeluaran (Biaya Lain)', 'fa-minus-circle', 'biaya_lain', "other-payment/$hari/$hari/20", 'other-payment', 'Tambah Pengeluaran'),
                ]],
                ['label' => 'Member & Voucher', 'ikon' => 'fa-users', 'anak' => [
                    $daftar('member', 'Daftar Member', 'fa-users', 'member', "member/2020-01-01/$hari/name/asc/15", 'member', 'Tambah Member'),
                    $menu('Umur Piutang', 'fa-hourglass-half', 'member.umur_piutang', 'member/umur-piutang', 'member/umur-piutang'),
                    $daftar('voucher', 'Voucher', 'fa-ticket', 'voucher', 'voucher/all', 'voucher', 'Tambah Voucher'),
                ]],
            ],
            'LAPORAN' => [
                ['label' => 'Laporan Toko', 'ikon' => 'fa-bar-chart', 'anak' => [
                    $menu('Ringkasan Pemilik', 'fa-dashboard', 'laporan.pemilik', 'reports/owner', ['reports/owner', 'reports/owner/*']),
                    $menu('Perbandingan Toko', 'fa-columns', 'laporan.perbandingan_toko', 'reports/perbandingan-toko', ['reports/perbandingan-toko', 'reports/perbandingan-toko/*'], [
                        'jika' => fn () => SemuaToko::tampil(),
                    ]),
                    ['nama' => 'laporan-penjualan', 'label' => 'Laporan Penjualan', 'ikon' => 'fa-shopping-cart', 'halaman' => [
                        ['Laporan Penjualan', 'laporan.penjualan', 'reports/sales', ['reports/sales', 'reports/sales/*']],
                        ['Grafik per Bulan', 'grafik.bulan', "salesGraph/month/2020-01-01/$hari", ['salesGraph/month/*']],
                        ['Grafik per Kategori', 'grafik.kategori', "salesGraph/category/2020-01-01/$hari", ['salesGraph/category/*']],
                    ]],
                    $menu('Perputaran Barang', 'fa-refresh', 'laporan.perputaran', 'reports/movement', ['reports/movement', 'reports/movement/*']),
                    $menu('Efisiensi Belanja', 'fa-balance-scale', 'laporan.efisiensi_belanja', 'reports/purchase-efficiency', ['reports/purchase-efficiency', 'reports/purchase-efficiency/*']),
                    $menu('Barang Sering Hilang', 'fa-line-chart', 'laporan.sering_hilang', 'reports/lost-goods', ['reports/lost-goods', 'reports/lost-goods/*']),
                ]],
                ['label' => 'Keuangan', 'ikon' => 'fa-calculator', 'anak' => [
                    $menu('Grafik Ledger (laba rugi per bulan)', 'fa-area-chart', 'laporan.ledger', "scaleLedger/2020-01-01/$hari", 'scaleLedger/*'),
                    $menu('Laba Rugi, Neraca & Kas', 'fa-calculator', 'laporan.keuangan', 'reports/financial', ['reports/financial', 'reports/financial/*']),
                    $menu('Jurnal', 'fa-pencil-square', 'laporan.jurnal', "journal/all/all/$hari/$hari/id/asc/15", 'journal/*'),
                    $menu('Detail Neraca', 'fa-balance-scale', 'laporan.neraca', "scale/2020-01-01/$hari", 'scale/*'),
                    $menu('Mutasi Bank', 'fa-university', 'keuangan.mutasi_bank', 'mutasi-bank', ['mutasi-bank', 'mutasi-bank/*']),
                    $daftar('akun', 'Akun', 'fa-book', 'akun', 'account/15', 'account', 'Tambah Akun'),
                ]],
            ],
            'PENGATURAN' => [
                ['label' => 'Pegawai', 'ikon' => 'fa-id-badge', 'anak' => [
                    $menu('Absensi Pegawai', 'fa-clock-o', self::SUPERADMIN, 'absensi', ['absensi', 'absensi/*']),
                    $menu('Data Pegawai', 'fa-users', self::SUPERADMIN, 'pegawai', ['pegawai', 'pegawai/*']),
                ]],
                ['label' => 'Data Master', 'ikon' => 'fa-database', 'anak' => [
                    ['nama' => 'kategori', 'label' => 'Kategori & Jenis', 'ikon' => 'fa-sitemap', 'halaman' => [
                        ['Rangkuman', 'kategori.rangkuman', 'category/rangkuman', ['category/rangkuman']],
                        ['Daftar Kategori', 'kategori.daftar', 'category/15', ['category/*']],
                        ['Daftar Jenis Barang', 'jenis.daftar', 'type/name/asc/30', ['type/*']],
                    ], 'tombol' => [
                        ['Tambah Kategori', 'kategori.tambah', 'category/create'],
                        ['Tambah Jenis Barang', 'jenis.tambah', 'type/create'],
                    ]],
                    $daftar('brand', 'Brand', 'fa-tag', 'brand', 'brand/15', 'brand', 'Tambah Brand'),
                    $daftar('satuan', 'Satuan', 'fa-shopping-basket', 'satuan', 'unit/all', 'unit', 'Tambah Satuan'),
                    $daftar('ongkir', 'Ongkir (Delivery Fee)', 'fa-car', 'delivery_fee', 'delivery-fee/15', 'delivery-fee', 'Tambah Ongkir'),
                    $menu('Biaya Tambahan Nota', 'fa-shopping-bag', 'transaksi.biaya_tambahan', 'biaya-tambahan', ['biaya-tambahan', 'biaya-tambahan/*']),
                ]],
                ['label' => 'Pengaturan', 'ikon' => 'fa-cog', 'anak' => [
                    $menu('Data Toko', 'fa-building', self::SUPERADMIN, 'warna-toko', ['warna-toko', 'warna-toko/*']),
                    $menu('Akun Admin', 'fa-user-secret', self::SUPERADMIN, 'akun-admin', ['akun-admin', 'akun-admin/*']),
                    $menu('Hak Akses Menu', 'fa-lock', self::SUPERADMIN, 'hak-akses', ['hak-akses', 'hak-akses/*']),
                    $menu('Kasir HP & PC', 'fa-mobile', self::SUPERADMIN, 'kasir-hp', ['kasir-hp', 'kasir-hp/*']),
                    $menu('Pengaturan AI', 'fa-magic', self::SUPERADMIN, 'pengaturan-ai', ['pengaturan-ai', 'pengaturan-ai/*']),
                ]],
                // Dipakai sekali saat migrasi / penataan awal: satu grup redup, selalu tertutup.
                ['label' => 'Alat Migrasi', 'ikon' => 'fa-wrench', 'kelas' => 'menu-migrasi', 'selaluGrup' => true, 'anak' => [
                    $menu('Pencocokan Barang', 'fa-random', self::SUPERADMIN, 'pencocokan-barang', ['pencocokan-barang', 'pencocokan-barang/*']),
                    $menu('Pemindahan Toko', 'fa-truck', self::SUPERADMIN, 'pemindahan-toko', ['pemindahan-toko', 'pemindahan-toko/*']),
                    $menu('Stok Toko', 'fa-cubes', self::SUPERADMIN, 'stok-toko', ['stok-toko', 'stok-toko/*']),
                    $menu('Harga Toko', 'fa-tags', self::SUPERADMIN, 'harga-toko', ['harga-toko', 'harga-toko/*']),
                    $menu('Penataan Kategori', 'fa-sitemap', 'kategori.penataan', 'penataan-kategori', ['penataan-kategori', 'penataan-kategori/*']),
                    $menu('Ganti Nama Barang (Import)', 'fa-pencil', 'barang.ganti_nama', 'good/changeNameImport', 'good/changeNameImport'),
                ]],
            ],
        ];
    }

    private static function cari(string $nama): array
    {
        foreach (self::susunan() as $daftar) {
            foreach ($daftar as $baris) {
                foreach ($baris['anak'] ?? [$baris] as $menu) {
                    if (($menu['nama'] ?? null) === $nama) {
                        return $menu;
                    }
                }
            }
        }

        throw new \InvalidArgumentException("Menu '$nama' tidak ada di MenuSidebar.");
    }

    /** @param string|bool|string[] $kunci */
    private static function boleh($kunci): bool
    {
        if (is_bool($kunci)) {
            return $kunci;
        }
        foreach ((array) $kunci as $k) {
            if (! ($k === self::SUPERADMIN ? isSuperadmin() && ! request()->is('cashier', 'cashier/*') : canMenu($k))) {
                return false;
            }
        }

        return true;
    }

    /** Menu siap tampil: satu, tidak ada, atau tombol-tombolnya kalau halaman utamanya tertutup. */
    private static function menuBoleh(array $menu, string $awalan): array
    {
        $boleh = array_values(array_filter($menu['halaman'], fn ($h) => self::boleh($h[1])));
        if ($boleh) {
            if (isset($menu['jika']) && ! $menu['jika']()) {
                return [];
            }

            return [[
                'label'   => count($menu['halaman']) > 1 && count($boleh) === 1 ? $boleh[0][0] : $menu['label'],
                'ikon'    => $menu['ikon'],
                'url'     => self::url($awalan, $boleh[0][2]),
                'pola'    => array_merge(array_merge(...array_column($boleh, 3)), array_column($menu['tombol'] ?? [], 2)),
                'tabBaru' => $menu['tabBaru'] ?? false,
                'lencana' => isset($menu['lencana']) ? (int) $menu['lencana']() : 0,
                'ketLencana' => $menu['ketLencana'] ?? '',
            ]];
        }

        $sendiri = [];
        foreach ($menu['tombol'] ?? [] as [$label, $kunci, $url]) {
            if (self::boleh($kunci)) {
                $sendiri[] = ['label' => $label, 'ikon' => 'fa-plus', 'url' => self::url($awalan, $url), 'pola' => [$url],
                              'tabBaru' => false, 'lencana' => 0, 'ketLencana' => ''];
            }
        }

        return $sendiri;
    }

    private static function url(string $awalan, string $url): string
    {
        return url(Str::startsWith($url, '../') ? substr($url, 3) : rtrim($awalan . '/' . $url, '/'));
    }

    /** Seberapa spesifik pola yang cocok dengan halaman yang sedang dibuka; -1 = tidak cocok. */
    private static function skor(array $pola, string $awalan): int
    {
        $path = trim(request()->path(), '/');
        if ($path !== $awalan && ! Str::startsWith($path, $awalan . '/')) {
            return -1;
        }
        $path = trim(substr($path, strlen($awalan)), '/');
        $skor = -1;
        foreach ($pola as $p) {
            if ($p === $path || ($p !== '' && Str::is($p, $path))) {
                $skor = max($skor, strlen(str_replace('*', '', $p)));
            }
        }

        return $skor;
    }

    /** Tandai satu menu (dan grupnya) yang sedang dibuka. */
    private static function nyalakan(array $bagian, string $awalan): array
    {
        $terbaik = -1;
        $letak   = null;
        foreach ($bagian as $b => $isi) {
            foreach ($isi['isi'] as $i => $baris) {
                foreach ($baris['anak'] ?? [$baris] as $a => $menu) {
                    $skor = self::skor($menu['pola'], $awalan);
                    if ($skor > $terbaik) {
                        [$terbaik, $letak] = [$skor, [$b, $i, isset($baris['anak']) ? $a : null]];
                    }
                }
            }
        }
        if ($letak !== null) {
            [$b, $i, $a] = $letak;
            $bagian[$b]['isi'][$i]['aktif'] = true;
            if ($a !== null) {
                $bagian[$b]['isi'][$i]['anak'][$a]['aktif'] = true;
            }
        }

        return $bagian;
    }
}
