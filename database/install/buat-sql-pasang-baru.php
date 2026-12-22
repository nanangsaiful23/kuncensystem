<?php
/**
 * Membuat database/install/kuncen-pasang-baru.sql: struktur lengkap + daftar
 * migrasi yang sudah dianggap jalan + data awal bersih (PasangBaruSeeder).
 * Lihat docs/pasang-baru.md.
 *
 * Kenapa tidak cukup `php artisan migrate`: migrasi 2022–2023 tidak sama dengan
 * struktur yang dipakai (beberapa tabel dan kolom dulu dibuat manual), jadi
 * migrate dari database kosong gagal. Skrip ini mengambil struktur dari database
 * sumber (lokal), lalu menjalankan migrasi yang aman diulang (punya pengecekan
 * hasTable/hasColumn) supaya yang belum ada di sumber ikut terpasang.
 *
 * Jalankan dari folder proyek (MySQL XAMPP harus menyala):
 *   php database/install/buat-sql-pasang-baru.php [db_sumber] [folder_bin_mysql]
 * Bawaan: kuncen_multitoko, C:/xamppnew7/mysql/bin. User root tanpa password.
 */

$root   = dirname(__DIR__, 2);
$sumber = $argv[1] ?? 'kuncen_multitoko';
$bin    = rtrim($argv[2] ?? 'C:/xamppnew7/mysql/bin', '/\\');
$build  = 'kuncen_pasang_baru_build';
$hasil  = __DIR__ . '/kuncen-pasang-baru.sql';
$tmp    = sys_get_temp_dir() . '/kuncen-pasang-baru-' . getmypid() . '.sql';
$php    = PHP_BINARY;

// Migrasi yang tidak punya pengecekan, jadi tidak boleh diulang di atas struktur
// yang sudah ada: semua migrasi sebelum 2026_11_12 ditambah daftar ini.
// Migrasi baru WAJIB memakai pengecekan hasTable/hasColumn (lihat docs/pasang-baru.md).
$tanpaPengecekan = [
    '2026_11_12_000002_add_journal_date_indexes',
    '2026_11_12_000003_add_stock_history_indexes',
    '2026_11_18_000001_add_area_and_model_control_to_categories_and_types',
    '2026_12_06_000001_add_type_created_index_to_transaction_details',
];
// Tabel cadangan sekali pakai yang tidak ikut dipasang.
$abaikanAwalan = ['bak_'];
// Data umum yang disalin dari sumber (bukan data toko).
$salinData = ['units', 'colors'];

function jalan(string $cmd): void
{
    echo "> $cmd\n";
    passthru($cmd, $kode);
    if ($kode !== 0) {
        fwrite(STDERR, "Gagal (kode $kode).\n");
        exit(1);
    }
}

$mysql     = escapeshellarg("$bin/mysql") . ' -uroot --default-character-set=utf8mb4';
$mysqldump = escapeshellarg("$bin/mysqldump") . ' -uroot --default-character-set=utf8mb4 --skip-comments --skip-dump-date';

$pdo    = new PDO('mysql:host=127.0.0.1;port=3306', 'root', '');
$tabel  = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema = " . $pdo->quote($sumber) . " AND table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
$ignore = '';
foreach ($tabel as $t) {
    foreach ($abaikanAwalan as $a) {
        if (str_starts_with($t, $a)) {
            $ignore .= ' --ignore-table=' . escapeshellarg("$sumber.$t");
        }
    }
}

// 1. Database build kosong berisi struktur sumber (tanpa nilai AUTO_INCREMENT lama).
$pdo->exec("DROP DATABASE IF EXISTS `$build`");
$pdo->exec("CREATE DATABASE `$build` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
jalan("$mysqldump --no-data $ignore " . escapeshellarg($sumber) . ' > ' . escapeshellarg($tmp));
file_put_contents($tmp, preg_replace('/ AUTO_INCREMENT=\d+/', '', file_get_contents($tmp)));
jalan("$mysql $build < " . escapeshellarg($tmp));
jalan("$mysqldump --no-create-info " . escapeshellarg($sumber) . ' ' . implode(' ', $salinData) . ' > ' . escapeshellarg($tmp));
jalan("$mysql $build < " . escapeshellarg($tmp));

// 2. Tandai migrasi tanpa pengecekan sebagai sudah jalan, sisanya dijalankan.
$pdo->exec("USE `$build`");
$pdo->exec('TRUNCATE TABLE migrations');
$ins = $pdo->prepare('INSERT INTO migrations (migration, batch) VALUES (?, 1)');
foreach (glob("$root/database/migrations/*.php") as $f) {
    $nama = basename($f, '.php');
    if (strcmp($nama, '2026_11_12') < 0 || in_array($nama, $tanpaPengecekan, true)) {
        $ins->execute([$nama]);
    }
}

putenv("DB_DATABASE=$build");
$_ENV['DB_DATABASE'] = $_SERVER['DB_DATABASE'] = $build;
chdir($root);
jalan(escapeshellarg($php) . ' artisan migrate --force --no-ansi');
jalan(escapeshellarg($php) . ' artisan db:seed --class=PasangBaruSeeder --force --no-ansi');

// Semua migrasi tercatat batch 1 supaya rapi.
$pdo->exec('UPDATE migrations SET batch = 1');

// 3. Simpan hasil.
jalan("$mysqldump --skip-extended-insert --skip-add-drop-table $build > " . escapeshellarg($tmp));
$kepala = "-- Database pasang baru kuncensystem (struktur + data awal bersih).\n"
    . "-- Dibuat oleh database/install/buat-sql-pasang-baru.php pada " . date('Y-m-d') . ". Jangan diedit manual.\n"
    . "-- Import ke database KOSONG (phpMyAdmin > Import), lalu ikuti docs/pasang-baru.md.\n\n";
file_put_contents($hasil, $kepala . str_replace("\r\n", "\n", file_get_contents($tmp)));
unlink($tmp);
$pdo->exec("DROP DATABASE `$build`");

echo "\nSelesai: $hasil (" . round(filesize($hasil) / 1024) . " KB)\n";
