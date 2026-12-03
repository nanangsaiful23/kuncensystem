-- Pengganti:
--   php artisan migrate --path=database/migrations/2026_12_03_000002_create_ai_settings_tables.php
--
-- Pengaturan AI (penyedia, model, API key terenkripsi) dan log pemakaiannya,
-- untuk fitur "Isi dari Foto Nota" di Tambah Loading Barang.
--
-- Cara termudah: buka Pengaturan > Pengaturan AI sebagai superadmin; tabel
-- dibuat otomatis. File ini hanya cadangan kalau pembuatan otomatis gagal.
-- Jalankan SEKALI di phpMyAdmin (tab SQL) pada database toko. Kalau muncul
-- "Table ... already exists", tabelnya sudah ada.
--
-- Hanya tabel baru. Data lama tidak diubah.
--
-- Kalau tabel ai_settings sudah ada dari versi awal (tanpa kolom
-- fallback_model & thinking), cukup jalankan dua baris ini:
--   ALTER TABLE `ai_settings` ADD `fallback_model` varchar(100) DEFAULT NULL AFTER `model`;
--   ALTER TABLE `ai_settings` ADD `thinking` varchar(10) DEFAULT NULL AFTER `model`;

CREATE TABLE `ai_settings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `provider` varchar(30) NOT NULL,
  `model` varchar(100) DEFAULT NULL,
  `fallback_model` varchar(100) DEFAULT NULL,
  `thinking` varchar(10) DEFAULT NULL,
  `api_key` text DEFAULT NULL,
  `base_url` varchar(255) DEFAULT NULL,
  `timeout` smallint unsigned NOT NULL DEFAULT 90,
  `is_active` tinyint(1) NOT NULL DEFAULT 0,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ai_settings_provider_unique` (`provider`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `ai_usage_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `feature` varchar(30) NOT NULL,
  `provider` varchar(30) NOT NULL,
  `model` varchar(100) DEFAULT NULL,
  `admin_id` bigint unsigned DEFAULT NULL,
  `status` varchar(10) NOT NULL,
  `duration_ms` int unsigned NOT NULL DEFAULT 0,
  `images` tinyint unsigned NOT NULL DEFAULT 0,
  `input_tokens` int unsigned DEFAULT NULL,
  `output_tokens` int unsigned DEFAULT NULL,
  `total_tokens` int unsigned DEFAULT NULL,
  `error` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ai_usage_logs_created_at_index` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
