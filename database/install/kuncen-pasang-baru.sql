-- Database pasang baru kuncensystem (struktur + data awal bersih).
-- Dibuat oleh database/install/buat-sql-pasang-baru.php pada 2026-12-22. Jangan diedit manual.
-- Import ke database KOSONG (phpMyAdmin > Import), lalu ikuti docs/pasang-baru.md.


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `account_balances` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `account_id` bigint(20) unsigned NOT NULL,
  `balance` decimal(15,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `account_balances_store_id_account_id_unique` (`store_id`,`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `account_balances` WRITE;
/*!40000 ALTER TABLE `account_balances` DISABLE KEYS */;
/*!40000 ALTER TABLE `account_balances` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `accounts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `type` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `group` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `activa` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `balance` decimal(14,2) DEFAULT NULL,
  `color` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=41 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `accounts` WRITE;
/*!40000 ALTER TABLE `accounts` DISABLE KEYS */;
INSERT INTO `accounts` VALUES (1,'1111','Kas di Tangan','Debet','Neraca','aktiva',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (2,'1112','Kas di Bank','Debet','Neraca','aktiva',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (3,'1113','Kas di Pemilik','Debet','Neraca','aktiva',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (4,'1114','Kas Uang Tukar','Debet','Neraca','aktiva',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (5,'1116','Kas Saldo Digital','Debet','Neraca','aktiva',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (6,'1131','Piutang Dagang','Debet','Neraca','aktiva',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (7,'1132','Cadangan Kerugian Piutang','Debet','Neraca','aktiva',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (8,'1133','Piutang Karyawan','Debet','Neraca','aktiva',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (9,'1134','Piutang Lain-lain','Debet','Neraca','aktiva',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (10,'1141','Persediaan Barang','Debet','Neraca','aktiva',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (11,'1151','Persekot Biaya Perjalanan','Debet','Neraca','aktiva',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (12,'1201','Investasi Jangka Panjang','Debet','Neraca','aktiva',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (13,'1311','Tanah','Debet','Neraca','aktiva',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (14,'1312','Peralatan Toko','Debet','Neraca','aktiva',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (15,'1313','Kendaraan','Debet','Neraca','aktiva',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (16,'1322','Akumulasi Penyusutan Peralatan Toko','Debet','Neraca','aktiva',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (17,'1323','Akumulasi Penyusutan Kendaraan','Debet','Neraca','aktiva',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (18,'2101','Utang Dagang','Kredit','Neraca','pasiva',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (19,'2102','Utang Gaji','Kredit','Neraca','pasiva',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (20,'2104','Utang Jangka Pendek Lain-lain','Kredit','Neraca','pasiva',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (21,'3001','Modal Pemilik','Kredit','Neraca','pasiva',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (22,'3002','Laba Periode Berjalan','Kredit','Neraca','pasiva',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (23,'4101','Penjualan','Kredit','Laba Rugi','',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (24,'5101','Harga Pokok Penjualan','Debet','Laba Rugi','',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (25,'5211','Biaya Gaji','Debet','Laba Rugi','',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (26,'5212','Biaya Pemasaran','Debet','Laba Rugi','',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (27,'5213','Biaya Penyusutan Peralatan Toko','Debet','Laba Rugi','',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (28,'5214','Biaya Pengiriman','Debet','Laba Rugi','',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (29,'5215','Biaya Penyusutan Barang','Debet','Laba Rugi','',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (30,'5216','Biaya Sewa','Debet','Laba Rugi','',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (31,'5217','Biaya Penyusutan Kendaraan','Debet','Laba Rugi','',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (32,'5218','Biaya Perjalanan','Debet','Laba Rugi','',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (33,'5219','Biaya Uang Hilang','Debet','Laba Rugi','',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (34,'5220','Biaya Operasional Toko','Debet','Laba Rugi','',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (35,'5221','Biaya Charity','Debet','Laba Rugi','',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (36,'5222','Biaya Zakat','Debet','Laba Rugi','',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (37,'5223','Biaya Lain-lain','Debet','Laba Rugi','',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (38,'5225','Biaya Dapur & Pasar','Debet','Laba Rugi','',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (39,'6101','Pendapatan Lain-lain','Kredit','Laba Rugi','',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
INSERT INTO `accounts` VALUES (40,'0000','Sistem Error','Debet','Laba Rugi','',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
/*!40000 ALTER TABLE `accounts` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `action_logs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `action` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `transaction_id` bigint(20) unsigned DEFAULT NULL,
  `good_loading_id` bigint(20) unsigned DEFAULT NULL,
  `role` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `role_id` bigint(20) unsigned DEFAULT NULL,
  `actor_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `note` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `action_logs_transaction_id_index` (`transaction_id`),
  KEY `action_logs_good_loading_id_index` (`good_loading_id`),
  KEY `action_logs_store_id_index` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `action_logs` WRITE;
/*!40000 ALTER TABLE `action_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `action_logs` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `admin_password_resets` (
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  KEY `admin_password_resets_email_index` (`email`),
  KEY `admin_password_resets_token_index` (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `admin_password_resets` WRITE;
/*!40000 ALTER TABLE `admin_password_resets` DISABLE KEYS */;
/*!40000 ALTER TABLE `admin_password_resets` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `admins` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 0,
  `role` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'admin',
  `color` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remember_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `admins_email_unique` (`email`),
  KEY `admins_store_id_index` (`store_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `admins` WRITE;
/*!40000 ALTER TABLE `admins` DISABLE KEYS */;
INSERT INTO `admins` VALUES (1,NULL,'Pemilik','admin','$2y$10$UeBntLTiy8ADY1Bk.geaYuPZ9cI8kEc1Is5MQAKikv6Izw5y0Gd8C',1,'superadmin',NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
/*!40000 ALTER TABLE `admins` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ai_settings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `provider` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `model` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `thinking` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fallback_model` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `api_key` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `base_url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `timeout` smallint(5) unsigned NOT NULL DEFAULT 90,
  `is_active` tinyint(1) NOT NULL DEFAULT 0,
  `updated_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ai_settings_provider_unique` (`provider`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `ai_settings` WRITE;
/*!40000 ALTER TABLE `ai_settings` DISABLE KEYS */;
/*!40000 ALTER TABLE `ai_settings` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ai_usage_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `feature` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `provider` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `model` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `admin_id` bigint(20) unsigned DEFAULT NULL,
  `status` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `duration_ms` int(10) unsigned NOT NULL DEFAULT 0,
  `images` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `input_tokens` int(10) unsigned DEFAULT NULL,
  `output_tokens` int(10) unsigned DEFAULT NULL,
  `total_tokens` int(10) unsigned DEFAULT NULL,
  `error` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ai_usage_logs_created_at_index` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `ai_usage_logs` WRITE;
/*!40000 ALTER TABLE `ai_usage_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `ai_usage_logs` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `attendance_logs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `client_uuid` char(36) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cashier_id` bigint(20) unsigned NOT NULL,
  `pos_device_id` int(10) unsigned DEFAULT NULL,
  `type` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `at` datetime NOT NULL,
  `tapped_at` datetime DEFAULT NULL,
  `received_at` datetime DEFAULT NULL,
  `delay_seconds` int(10) unsigned DEFAULT NULL,
  `offline` tinyint(1) NOT NULL DEFAULT 0,
  `lat` decimal(10,7) DEFAULT NULL,
  `lng` decimal(10,7) DEFAULT NULL,
  `accuracy` int(10) unsigned DEFAULT NULL,
  `source` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'hp',
  `created_by` int(10) unsigned DEFAULT NULL,
  `note` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `attendance_logs_client_uuid_unique` (`client_uuid`),
  KEY `attendance_logs_cashier_id_at_index` (`cashier_id`,`at`),
  KEY `attendance_logs_at_index` (`at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `attendance_logs` WRITE;
/*!40000 ALTER TABLE `attendance_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `attendance_logs` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `attendance_places` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `lat` decimal(10,7) NOT NULL,
  `lng` decimal(10,7) NOT NULL,
  `radius` smallint(5) unsigned NOT NULL DEFAULT 150,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `attendance_places` WRITE;
/*!40000 ALTER TABLE `attendance_places` DISABLE KEYS */;
/*!40000 ALTER TABLE `attendance_places` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bank_mutation_rules` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `keyword` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `direction` varchar(6) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `account_id` int(10) unsigned NOT NULL,
  `name` varchar(191) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_bank_mutation_rule` (`store_id`,`keyword`,`direction`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `bank_mutation_rules` WRITE;
/*!40000 ALTER TABLE `bank_mutation_rules` DISABLE KEYS */;
/*!40000 ALTER TABLE `bank_mutation_rules` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bank_mutations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `account_id` int(10) unsigned NOT NULL,
  `mutation_date` date NOT NULL,
  `mutation_time` varchar(8) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `direction` varchar(6) COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `balance` decimal(15,2) DEFAULT NULL,
  `hash` char(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'baru',
  `journal_id` bigint(20) unsigned DEFAULT NULL,
  `rejected_journal_ids` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `source_file` varchar(191) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `admin_id` int(10) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_bank_mutation` (`store_id`,`account_id`,`hash`),
  KEY `idx_bank_mutation_status` (`store_id`,`account_id`,`status`,`mutation_date`),
  KEY `bank_mutations_journal_id_index` (`journal_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `bank_mutations` WRITE;
/*!40000 ALTER TABLE `bank_mutations` DISABLE KEYS */;
/*!40000 ALTER TABLE `bank_mutations` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `brands` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `brands` WRITE;
/*!40000 ALTER TABLE `brands` DISABLE KEYS */;
/*!40000 ALTER TABLE `brands` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cash_closings` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `closing_date` date NOT NULL,
  `system_balance` decimal(14,2) NOT NULL,
  `physical_cash` decimal(14,2) NOT NULL,
  `drawers` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `difference` decimal(14,2) NOT NULL,
  `draw_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `adjustment_journal_id` bigint(20) unsigned DEFAULT NULL,
  `draw_journal_id` bigint(20) unsigned DEFAULT NULL,
  `note` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `role` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `role_id` int(10) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `cash_closings_closing_date_index` (`closing_date`),
  KEY `cash_closings_store_id_index` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `cash_closings` WRITE;
/*!40000 ALTER TABLE `cash_closings` DISABLE KEYS */;
/*!40000 ALTER TABLE `cash_closings` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cash_drawer_moves` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `move_date` date NOT NULL,
  `from_key` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `to_key` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_by_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cash_drawer_moves_unik` (`store_id`,`move_date`,`from_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `cash_drawer_moves` WRITE;
/*!40000 ALTER TABLE `cash_drawer_moves` DISABLE KEYS */;
/*!40000 ALTER TABLE `cash_drawer_moves` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cashier_password_resets` (
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  KEY `cashier_password_resets_email_index` (`email`),
  KEY `cashier_password_resets_token_index` (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `cashier_password_resets` WRITE;
/*!40000 ALTER TABLE `cashier_password_resets` DISABLE KEYS */;
/*!40000 ALTER TABLE `cashier_password_resets` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cashier_stores` (
  `cashier_id` bigint(20) unsigned NOT NULL,
  `store_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`cashier_id`,`store_id`),
  KEY `cashier_stores_store_id_foreign` (`store_id`),
  CONSTRAINT `cashier_stores_cashier_id_foreign` FOREIGN KEY (`cashier_id`) REFERENCES `cashiers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `cashier_stores_store_id_foreign` FOREIGN KEY (`store_id`) REFERENCES `stores` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `cashier_stores` WRITE;
/*!40000 ALTER TABLE `cashier_stores` DISABLE KEYS */;
/*!40000 ALTER TABLE `cashier_stores` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cashiers` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `jenis` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'kasir',
  `email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 0,
  `color` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remember_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cashiers_email_unique` (`email`),
  KEY `cashiers_store_id_index` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `cashiers` WRITE;
/*!40000 ALTER TABLE `cashiers` DISABLE KEYS */;
/*!40000 ALTER TABLE `cashiers` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `categories` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `main_category_id` bigint(20) DEFAULT NULL,
  `code` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `eng_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `unit_id` bigint(20) unsigned DEFAULT NULL,
  `color` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `habis_pakai` tinyint(4) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `categories_code_unique` (`code`),
  KEY `categories_unit_id_foreign` (`unit_id`),
  KEY `idx_categories_main_category` (`main_category_id`),
  CONSTRAINT `categories_unit_id_foreign` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `categories` WRITE;
/*!40000 ALTER TABLE `categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `categories` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `colors` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `eng_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `hex` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `colors_code_unique` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=25 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `colors` WRITE;
/*!40000 ALTER TABLE `colors` DISABLE KEYS */;
INSERT INTO `colors` VALUES (1,'NONE','Tidak ada warna','None','#FFFFFF',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (2,'BLK','Hitam','Black','#000000',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (3,'RED','Merah','Red','#FF0000',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (4,'PIN','Pink','Pink','#FFC0CB',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (5,'WHT','Putih','White','#FFFFFF',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (6,'BLU','Biru','Blue','#0000FF',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (7,'LBL','Biru muda','Light Blue','#44e0f6',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (8,'DBL','Biru tua','Dark Blue','#000dc7',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (9,'GRE','Hijau','Green','#06870e',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (10,'LGR','Hijau muda','Light Green','#49f254',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (11,'DGR','Hijau tua','Dark Green','#014905',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (12,'ORE','Jingga','Orange','#eeb13e',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (13,'BRW','Coklat','Brown','#563904',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (14,'LBR','Coklat muda','Light Brown','#c39948',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (15,'DBR','Coklat tua','Dark Brown','#362300',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (16,'GRY','Abu-abu','Gray','#94928e',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (17,'PUR','Ungu','Purple','#bd00ff',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (18,'MRO','Merah marun','Maroon','#800000',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (19,'TOS','Tosca','Tosca','#1edf8c',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (20,'VIO','Violet','Violet','#1edf8c',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (21,'YEL','Kuning','Yellow','#1edf8c',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (22,'GLD','Emas','Gold','#1edf8c',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (23,'RBW','Warna-warni','Rainbow','#e59736',NULL,NULL,NULL);
INSERT INTO `colors` VALUES (24,'MRN','Merah marun','Maroon','#e59736',NULL,NULL,NULL);
/*!40000 ALTER TABLE `colors` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `delivery_fees` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `provinsi` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `kota_kab` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `kecamatan` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `desa` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `rt_rw` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `distance` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fee` decimal(14,2) DEFAULT NULL,
  `date_fee` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `delivery_fees` WRITE;
/*!40000 ALTER TABLE `delivery_fees` DISABLE KEYS */;
/*!40000 ALTER TABLE `delivery_fees` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `distributor_good_aliases` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `distributor_id` bigint(20) unsigned NOT NULL,
  `alias_name` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `alias_code` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `good_id` bigint(20) unsigned NOT NULL,
  `unit_id` bigint(20) unsigned DEFAULT NULL,
  `unit_qty` decimal(10,3) NOT NULL DEFAULT 1.000,
  `nota_qty` decimal(10,3) NOT NULL DEFAULT 1.000,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `inactive_reason` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `used_count` int(10) unsigned NOT NULL DEFAULT 0,
  `last_good_loading_id` bigint(20) unsigned DEFAULT NULL,
  `confirmed_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `distributor_good_aliases_distributor_id_alias_name_unique` (`distributor_id`,`alias_name`),
  KEY `distributor_good_aliases_distributor_id_alias_code_index` (`distributor_id`,`alias_code`),
  KEY `distributor_good_aliases_good_id_index` (`good_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `distributor_good_aliases` WRITE;
/*!40000 ALTER TABLE `distributor_good_aliases` DISABLE KEYS */;
/*!40000 ALTER TABLE `distributor_good_aliases` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `distributor_ledgers` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `distributor_id` bigint(20) DEFAULT NULL,
  `name` varchar(255) DEFAULT NULL,
  `nominal` decimal(12,2) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `distributor_ledgers_store_id_index` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `distributor_ledgers` WRITE;
/*!40000 ALTER TABLE `distributor_ledgers` DISABLE KEYS */;
/*!40000 ALTER TABLE `distributor_ledgers` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `distributor_totals` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `distributor_id` bigint(20) unsigned NOT NULL,
  `total_aset` decimal(15,2) NOT NULL DEFAULT 0.00,
  `total_profit` decimal(15,2) NOT NULL DEFAULT 0.00,
  `total_rugi` decimal(15,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `distributor_totals_store_id_distributor_id_unique` (`store_id`,`distributor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `distributor_totals` WRITE;
/*!40000 ALTER TABLE `distributor_totals` DISABLE KEYS */;
/*!40000 ALTER TABLE `distributor_totals` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `distributors` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `distributors` WRITE;
/*!40000 ALTER TABLE `distributors` DISABLE KEYS */;
/*!40000 ALTER TABLE `distributors` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `extra_charge_options` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `name` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nominal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `sort` int(10) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `extra_charge_options_store_id_index` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `extra_charge_options` WRITE;
/*!40000 ALTER TABLE `extra_charge_options` DISABLE KEYS */;
/*!40000 ALTER TABLE `extra_charge_options` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `failed_jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `connection` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `queue` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `exception` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `failed_jobs` WRITE;
/*!40000 ALTER TABLE `failed_jobs` DISABLE KEYS */;
/*!40000 ALTER TABLE `failed_jobs` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `good_loading_details` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `good_loading_id` bigint(20) unsigned DEFAULT NULL,
  `good_unit_id` bigint(20) unsigned DEFAULT NULL,
  `last_stock` decimal(14,4) DEFAULT NULL,
  `quantity` decimal(8,2) DEFAULT NULL,
  `real_quantity` decimal(8,2) DEFAULT NULL,
  `price` decimal(14,2) DEFAULT NULL,
  `selling_price` decimal(14,2) DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `good_loading_details_good_loading_id_foreign` (`good_loading_id`),
  KEY `good_loading_details_good_unit_id_foreign` (`good_unit_id`),
  KEY `good_loading_details_store_id_index` (`store_id`),
  KEY `idx_gld_stock_toko` (`store_id`,`good_unit_id`,`deleted_at`,`real_quantity`,`good_loading_id`),
  CONSTRAINT `good_loading_details_good_loading_id_foreign` FOREIGN KEY (`good_loading_id`) REFERENCES `good_loadings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `good_loading_details_good_unit_id_foreign` FOREIGN KEY (`good_unit_id`) REFERENCES `good_units` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `good_loading_details` WRITE;
/*!40000 ALTER TABLE `good_loading_details` DISABLE KEYS */;
/*!40000 ALTER TABLE `good_loading_details` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `good_loadings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `role` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `role_id` bigint(20) DEFAULT NULL,
  `type` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT 'normal',
  `checker` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `loading_date` date DEFAULT NULL,
  `distributor_id` bigint(20) unsigned DEFAULT NULL,
  `total_item_price` decimal(14,2) DEFAULT NULL,
  `discount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `note` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `payment` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cash_drawer` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `good_loadings_distributor_id_foreign` (`distributor_id`),
  KEY `idx_gl_deleted_at` (`deleted_at`),
  KEY `good_loadings_store_id_index` (`store_id`),
  KEY `idx_gl_store_date` (`store_id`,`loading_date`),
  CONSTRAINT `good_loadings_distributor_id_foreign` FOREIGN KEY (`distributor_id`) REFERENCES `distributors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `good_loadings` WRITE;
/*!40000 ALTER TABLE `good_loadings` DISABLE KEYS */;
/*!40000 ALTER TABLE `good_loadings` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `good_photos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `good_id` bigint(20) unsigned DEFAULT NULL,
  `server` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_profile_picture` tinyint(1) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `good_photos_good_id_foreign` (`good_id`),
  CONSTRAINT `good_photos_good_id_foreign` FOREIGN KEY (`good_id`) REFERENCES `goods` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `good_photos` WRITE;
/*!40000 ALTER TABLE `good_photos` DISABLE KEYS */;
/*!40000 ALTER TABLE `good_photos` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `good_prices` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `role` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `role_id` bigint(20) DEFAULT NULL,
  `good_unit_id` bigint(20) unsigned DEFAULT NULL,
  `old_buy_price` decimal(14,2) DEFAULT NULL,
  `recent_buy_price` decimal(14,2) DEFAULT NULL,
  `old_price` decimal(14,2) DEFAULT NULL,
  `recent_price` decimal(14,2) DEFAULT NULL,
  `reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_checked` tinyint(1) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `good_prices_good_unit_id_foreign` (`good_unit_id`),
  KEY `good_prices_store_id_index` (`store_id`),
  CONSTRAINT `good_prices_good_unit_id_foreign` FOREIGN KEY (`good_unit_id`) REFERENCES `good_units` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `good_prices` WRITE;
/*!40000 ALTER TABLE `good_prices` DISABLE KEYS */;
/*!40000 ALTER TABLE `good_prices` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `good_stocks` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `good_id` bigint(20) unsigned NOT NULL,
  `total_loading` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_transaction` decimal(12,2) NOT NULL DEFAULT 0.00,
  `last_stock` decimal(12,2) NOT NULL DEFAULT 0.00,
  `last_loading` date DEFAULT NULL,
  `last_transaction` date DEFAULT NULL,
  `is_clearance` tinyint(1) NOT NULL DEFAULT 0,
  `clearance_at` timestamp NULL DEFAULT NULL,
  `clearance_reason` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `clearance_by` bigint(20) unsigned DEFAULT NULL,
  `clearance_stock` decimal(12,2) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `good_stocks_store_id_good_id_unique` (`store_id`,`good_id`),
  KEY `good_stocks_good_id_index` (`good_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `good_stocks` WRITE;
/*!40000 ALTER TABLE `good_stocks` DISABLE KEYS */;
/*!40000 ALTER TABLE `good_stocks` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `good_unit_prices` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `good_unit_id` bigint(20) unsigned NOT NULL,
  `buy_price` decimal(12,2) DEFAULT NULL,
  `selling_price` decimal(12,2) DEFAULT NULL,
  `clearance_normal_price` decimal(12,2) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `good_unit_prices_store_id_good_unit_id_unique` (`store_id`,`good_unit_id`),
  KEY `good_unit_prices_good_unit_id_index` (`good_unit_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `good_unit_prices` WRITE;
/*!40000 ALTER TABLE `good_unit_prices` DISABLE KEYS */;
/*!40000 ALTER TABLE `good_unit_prices` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `good_units` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `good_id` bigint(20) unsigned DEFAULT NULL,
  `unit_id` bigint(20) unsigned DEFAULT NULL,
  `buy_price` decimal(12,2) DEFAULT NULL,
  `selling_price` decimal(12,2) DEFAULT NULL,
  `clearance_normal_price` decimal(12,2) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `good_units_good_id_foreign` (`good_id`),
  KEY `good_units_unit_id_foreign` (`unit_id`),
  CONSTRAINT `good_units_good_id_foreign` FOREIGN KEY (`good_id`) REFERENCES `goods` (`id`) ON DELETE CASCADE,
  CONSTRAINT `good_units_unit_id_foreign` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `good_units` WRITE;
/*!40000 ALTER TABLE `good_units` DISABLE KEYS */;
/*!40000 ALTER TABLE `good_units` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `goods` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `category_id` bigint(20) unsigned DEFAULT NULL,
  `type_id` bigint(20) DEFAULT NULL,
  `brand_id` bigint(20) unsigned DEFAULT NULL,
  `code` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `last_distributor_id` bigint(20) unsigned DEFAULT NULL,
  `base_unit_id` bigint(20) unsigned DEFAULT NULL,
  `is_discontinued` tinyint(1) NOT NULL DEFAULT 0,
  `discontinued_at` timestamp NULL DEFAULT NULL,
  `discontinued_reason` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discontinued_by` bigint(20) unsigned DEFAULT NULL,
  `season_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `goods_code_unique` (`code`),
  KEY `goods_category_id_foreign` (`category_id`),
  KEY `goods_brand_id_foreign` (`brand_id`),
  KEY `goods_last_distributor_id_foreign` (`last_distributor_id`),
  KEY `idx_goods_discontinued` (`is_discontinued`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `goods` WRITE;
/*!40000 ALTER TABLE `goods` DISABLE KEYS */;
/*!40000 ALTER TABLE `goods` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `journals` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `type` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'jenisnya transaksi/loading/lain2',
  `type_id` bigint(20) DEFAULT NULL,
  `journal_date` date DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `debit_account_id` bigint(20) unsigned DEFAULT NULL,
  `debit` decimal(12,2) DEFAULT NULL,
  `credit_account_id` bigint(20) unsigned DEFAULT NULL,
  `credit` decimal(12,2) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `created_by_role` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by_id` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `journals_debit_account_id_foreign` (`debit_account_id`),
  KEY `journals_credit_account_id_foreign` (`credit_account_id`),
  KEY `idx_journals_type_date` (`type`,`journal_date`),
  KEY `idx_journals_date` (`journal_date`),
  KEY `journals_store_id_index` (`store_id`),
  KEY `idx_journal_store_date` (`store_id`,`journal_date`),
  CONSTRAINT `journals_credit_account_id_foreign` FOREIGN KEY (`credit_account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `journals_debit_account_id_foreign` FOREIGN KEY (`debit_account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `journals` WRITE;
/*!40000 ALTER TABLE `journals` DISABLE KEYS */;
/*!40000 ALTER TABLE `journals` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `main_categories` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `code` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `eng_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `main_categories` WRITE;
/*!40000 ALTER TABLE `main_categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `main_categories` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `members` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone_number` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `store_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `store_address` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `members` WRITE;
/*!40000 ALTER TABLE `members` DISABLE KEYS */;
INSERT INTO `members` VALUES (1,'Non Member',NULL,NULL,NULL,NULL,'2026-12-22 06:17:55','2026-12-22 06:17:55',NULL);
/*!40000 ALTER TABLE `members` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `menu_permissions` (
  `role` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `menu_key` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `allowed` tinyint(1) NOT NULL DEFAULT 0,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`role`,`menu_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `menu_permissions` WRITE;
/*!40000 ALTER TABLE `menu_permissions` DISABLE KEYS */;
/*!40000 ALTER TABLE `menu_permissions` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=70 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `migrations` WRITE;
/*!40000 ALTER TABLE `migrations` DISABLE KEYS */;
INSERT INTO `migrations` VALUES (1,'2014_10_12_000000_create_users_table',1);
INSERT INTO `migrations` VALUES (2,'2014_10_12_100000_create_password_resets_table',1);
INSERT INTO `migrations` VALUES (3,'2019_08_19_000000_create_failed_jobs_table',1);
INSERT INTO `migrations` VALUES (4,'2022_12_06_232150_create_members_table',1);
INSERT INTO `migrations` VALUES (5,'2022_12_06_232206_create_units_table',1);
INSERT INTO `migrations` VALUES (6,'2022_12_06_232221_create_colors_table',1);
INSERT INTO `migrations` VALUES (7,'2022_12_06_232306_create_distributors_table',1);
INSERT INTO `migrations` VALUES (8,'2022_12_06_232321_create_categories_table',1);
INSERT INTO `migrations` VALUES (9,'2022_12_06_232351_create_brands_table',1);
INSERT INTO `migrations` VALUES (10,'2022_12_06_233530_create_admins_table',1);
INSERT INTO `migrations` VALUES (11,'2022_12_06_233531_create_admin_password_resets_table',1);
INSERT INTO `migrations` VALUES (12,'2022_12_06_233537_create_cashiers_table',1);
INSERT INTO `migrations` VALUES (13,'2022_12_06_233538_create_cashier_password_resets_table',1);
INSERT INTO `migrations` VALUES (14,'2022_12_06_234251_create_goods_table',1);
INSERT INTO `migrations` VALUES (15,'2022_12_06_234339_create_good_units_table',1);
INSERT INTO `migrations` VALUES (16,'2022_12_06_234415_create_good_prices_table',1);
INSERT INTO `migrations` VALUES (17,'2022_12_06_234448_create_good_loadings_table',1);
INSERT INTO `migrations` VALUES (18,'2022_12_06_234501_create_good_loading_details_table',1);
INSERT INTO `migrations` VALUES (19,'2022_12_06_235916_create_transactions_table',1);
INSERT INTO `migrations` VALUES (20,'2022_12_06_235930_create_transaction_details_table',1);
INSERT INTO `migrations` VALUES (21,'2022_12_07_001253_create_good_photos_table',1);
INSERT INTO `migrations` VALUES (22,'2022_12_07_001306_create_reports_table',1);
INSERT INTO `migrations` VALUES (23,'2023_03_12_025009_create_accounts_table',1);
INSERT INTO `migrations` VALUES (24,'2023_03_12_025124_create_journals_table',1);
INSERT INTO `migrations` VALUES (25,'2023_03_12_074521_create_piutang_payments_table',1);
INSERT INTO `migrations` VALUES (26,'2023_06_01_125909_create_retur_items_table',1);
INSERT INTO `migrations` VALUES (27,'2023_12_29_203635_create_delivery_fees_table',1);
INSERT INTO `migrations` VALUES (28,'2024_01_01_000002_add_discontinued_to_goods_table',1);
INSERT INTO `migrations` VALUES (29,'2026_11_12_000002_add_journal_date_indexes',1);
INSERT INTO `migrations` VALUES (30,'2026_11_12_000003_add_stock_history_indexes',1);
INSERT INTO `migrations` VALUES (31,'2026_11_18_000001_add_area_and_model_control_to_categories_and_types',1);
INSERT INTO `migrations` VALUES (32,'2026_12_06_000001_add_type_created_index_to_transaction_details',1);
INSERT INTO `migrations` VALUES (33,'2026_11_12_000001_add_loss_reason_to_transactions_table',1);
INSERT INTO `migrations` VALUES (34,'2026_11_13_000001_convert_numeric_columns_to_decimal',1);
INSERT INTO `migrations` VALUES (35,'2026_11_13_000002_create_stock_inspections_table',1);
INSERT INTO `migrations` VALUES (36,'2026_11_13_000003_add_stock_opname_id_to_stock_inspections_table',1);
INSERT INTO `migrations` VALUES (37,'2026_11_18_000002_create_menu_permissions_table',1);
INSERT INTO `migrations` VALUES (38,'2026_11_23_000001_create_kasir_hp_tables',1);
INSERT INTO `migrations` VALUES (39,'2026_11_24_000001_create_cash_closings_table',1);
INSERT INTO `migrations` VALUES (40,'2026_11_26_000001_create_reconciliation_checks_table',1);
INSERT INTO `migrations` VALUES (41,'2026_11_26_000002_create_stock_minus_logs_table',1);
INSERT INTO `migrations` VALUES (42,'2026_11_27_000001_add_clearance_and_seasons',1);
INSERT INTO `migrations` VALUES (43,'2026_11_28_000001_add_sidak_targets_and_clearance_price',1);
INSERT INTO `migrations` VALUES (44,'2026_11_28_000002_add_cash_drawer_to_good_loadings',1);
INSERT INTO `migrations` VALUES (45,'2026_11_29_000001_create_stock_snapshots',1);
INSERT INTO `migrations` VALUES (46,'2026_11_29_000002_add_voucher_rules',1);
INSERT INTO `migrations` VALUES (47,'2026_12_02_000001_add_cash_columns_to_retur_items',1);
INSERT INTO `migrations` VALUES (48,'2026_12_03_000001_create_distributor_good_aliases_table',1);
INSERT INTO `migrations` VALUES (49,'2026_12_03_000002_create_ai_settings_tables',1);
INSERT INTO `migrations` VALUES (50,'2026_12_03_000003_add_nota_qty_to_distributor_good_aliases',1);
INSERT INTO `migrations` VALUES (51,'2026_12_03_000004_add_discount_to_good_loadings',1);
INSERT INTO `migrations` VALUES (52,'2026_12_06_000002_add_created_at_index_to_transactions',1);
INSERT INTO `migrations` VALUES (53,'2026_12_06_000003_add_pegawai_and_device_menus',1);
INSERT INTO `migrations` VALUES (54,'2026_12_07_000001_add_multi_store_tables',1);
INSERT INTO `migrations` VALUES (55,'2026_12_08_000001_create_attendance_tables',1);
INSERT INTO `migrations` VALUES (56,'2026_12_14_000001_add_store_changed_at_to_pos_devices',1);
INSERT INTO `migrations` VALUES (57,'2026_12_15_000001_multi_toko_tahap_3e',1);
INSERT INTO `migrations` VALUES (58,'2026_12_16_000001_multi_toko_tahap_3f',1);
INSERT INTO `migrations` VALUES (59,'2026_12_17_000001_transfer_stok_antar_toko',1);
INSERT INTO `migrations` VALUES (60,'2026_12_18_000001_pencocokan_barang',1);
INSERT INTO `migrations` VALUES (61,'2026_12_19_000001_add_color_to_stores',1);
INSERT INTO `migrations` VALUES (62,'2026_12_19_000002_pemindahan_barang',1);
INSERT INTO `migrations` VALUES (63,'2026_12_20_000001_add_logo_to_stores',1);
INSERT INTO `migrations` VALUES (64,'2026_12_21_000001_add_cashier_stores',1);
INSERT INTO `migrations` VALUES (65,'2026_12_22_000001_create_cash_drawer_moves_table',1);
INSERT INTO `migrations` VALUES (66,'2026_12_23_000001_mutasi_bank',1);
INSERT INTO `migrations` VALUES (67,'2026_12_23_000002_cek_stok_rutin',1);
INSERT INTO `migrations` VALUES (68,'2026_12_24_000001_broadcast_harga',1);
INSERT INTO `migrations` VALUES (69,'2026_12_25_000001_biaya_tambahan',1);
/*!40000 ALTER TABLE `migrations` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `password_resets` (
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  KEY `password_resets_email_index` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `password_resets` WRITE;
/*!40000 ALTER TABLE `password_resets` DISABLE KEYS */;
/*!40000 ALTER TABLE `password_resets` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pemindahan_barang` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `pemindahan_id` bigint(20) unsigned NOT NULL,
  `store_id` int(10) unsigned NOT NULL,
  `pencocokan_id` bigint(20) unsigned DEFAULT NULL,
  `sumber_good_id` bigint(20) unsigned NOT NULL,
  `sumber_code` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sumber_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sumber_unit` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sumber_stock` decimal(14,2) NOT NULL DEFAULT 0.00,
  `sumber_buy_price` decimal(14,2) NOT NULL DEFAULT 0.00,
  `good_id` bigint(20) unsigned DEFAULT NULL,
  `good_unit_id` bigint(20) unsigned DEFAULT NULL,
  `konversi` decimal(20,8) DEFAULT NULL,
  `stok` decimal(14,2) NOT NULL DEFAULT 0.00,
  `harga_beli` decimal(14,2) NOT NULL DEFAULT 0.00,
  `nilai` decimal(16,2) NOT NULL DEFAULT 0.00,
  `nilai_lama` decimal(16,2) NOT NULL DEFAULT 0.00,
  `ditulis` tinyint(1) NOT NULL DEFAULT 1,
  `catatan` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `good_loading_detail_id` bigint(20) unsigned DEFAULT NULL,
  `cara` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `diputuskan_oleh` bigint(20) unsigned DEFAULT NULL,
  `diputuskan_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `pemindahan_barang_pemindahan_id_index` (`pemindahan_id`),
  KEY `pemindahan_barang_store_id_good_id_index` (`store_id`,`good_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `pemindahan_barang` WRITE;
/*!40000 ALTER TABLE `pemindahan_barang` DISABLE KEYS */;
/*!40000 ALTER TABLE `pemindahan_barang` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pemindahan_toko` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `good_loading_id` bigint(20) unsigned DEFAULT NULL,
  `jumlah_ditulis` int(10) unsigned NOT NULL DEFAULT 0,
  `jumlah_dilewati` int(10) unsigned NOT NULL DEFAULT 0,
  `nilai` decimal(16,2) NOT NULL DEFAULT 0.00,
  `nilai_lama` decimal(16,2) NOT NULL DEFAULT 0.00,
  `ringkasan` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`ringkasan`)),
  `sumber` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`sumber`)),
  `cek_ntn` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`cek_ntn`)),
  `role` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `role_id` bigint(20) unsigned DEFAULT NULL,
  `detik` decimal(8,1) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `pemindahan_toko_store_id_index` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `pemindahan_toko` WRITE;
/*!40000 ALTER TABLE `pemindahan_toko` DISABLE KEYS */;
/*!40000 ALTER TABLE `pemindahan_toko` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pencocokan_barang` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `sumber_good_id` bigint(20) unsigned NOT NULL,
  `sumber_code` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sumber_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sumber_unit` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sumber_unit_qty` decimal(16,6) DEFAULT NULL,
  `sumber_unit_base` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sumber_stock` decimal(14,2) NOT NULL DEFAULT 0.00,
  `sumber_buy_price` decimal(14,2) NOT NULL DEFAULT 0.00,
  `sumber_selling_price` decimal(14,2) NOT NULL DEFAULT 0.00,
  `good_id` bigint(20) unsigned DEFAULT NULL,
  `good_unit_id` bigint(20) unsigned DEFAULT NULL,
  `konversi` decimal(20,8) DEFAULT NULL,
  `stok` decimal(14,2) DEFAULT NULL,
  `stok_manual` decimal(14,2) DEFAULT NULL,
  `cara` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `skor` decimal(5,3) DEFAULT NULL,
  `kandidat` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`kandidat`)),
  `hasil_awal` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`hasil_awal`)),
  `penanda` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `catatan` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `diputuskan_oleh` bigint(20) unsigned DEFAULT NULL,
  `diputuskan_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pencocokan_barang_store_id_sumber_good_id_unique` (`store_id`,`sumber_good_id`),
  KEY `pencocokan_barang_store_id_status_index` (`store_id`,`status`),
  KEY `pencocokan_barang_store_id_good_id_index` (`store_id`,`good_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `pencocokan_barang` WRITE;
/*!40000 ALTER TABLE `pencocokan_barang` DISABLE KEYS */;
/*!40000 ALTER TABLE `pencocokan_barang` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `piutang_payments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `member_id` bigint(20) unsigned DEFAULT NULL,
  `payment_date` date DEFAULT NULL,
  `money` decimal(14,2) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `piutang_payments_member_id_foreign` (`member_id`),
  KEY `piutang_payments_store_id_index` (`store_id`),
  CONSTRAINT `piutang_payments_member_id_foreign` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `piutang_payments` WRITE;
/*!40000 ALTER TABLE `piutang_payments` DISABLE KEYS */;
/*!40000 ALTER TABLE `piutang_payments` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pos_devices` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `store_changed_at` timestamp NULL DEFAULT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `code` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token_hash` char(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pair_code` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pair_expires_at` datetime DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `menus` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'kasir',
  `cashier_id` bigint(20) unsigned DEFAULT NULL,
  `last_seen_at` datetime DEFAULT NULL,
  `last_sync_at` datetime DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pos_devices_code_unique` (`code`),
  UNIQUE KEY `pos_devices_token_hash_unique` (`token_hash`),
  KEY `pos_devices_store_id_index` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `pos_devices` WRITE;
/*!40000 ALTER TABLE `pos_devices` DISABLE KEYS */;
/*!40000 ALTER TABLE `pos_devices` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pos_sync_rejects` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `pos_device_id` int(10) unsigned NOT NULL,
  `client_uuid` char(36) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `receipt_no` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `reason` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `resolved_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `pos_sync_rejects_client_uuid_index` (`client_uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `pos_sync_rejects` WRITE;
/*!40000 ALTER TABLE `pos_sync_rejects` DISABLE KEYS */;
/*!40000 ALTER TABLE `pos_sync_rejects` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `price_broadcast_items` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `good_unit_id` int(10) unsigned DEFAULT NULL,
  `label` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sort` int(10) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `price_broadcast_items_store_id_index` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `price_broadcast_items` WRITE;
/*!40000 ALTER TABLE `price_broadcast_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `price_broadcast_items` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `price_broadcasts` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `header` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `footer` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `price_broadcasts_store_id_unique` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `price_broadcasts` WRITE;
/*!40000 ALTER TABLE `price_broadcasts` DISABLE KEYS */;
/*!40000 ALTER TABLE `price_broadcasts` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reconciliation_checks` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `check_date` date NOT NULL,
  `cash_closing_id` int(10) unsigned DEFAULT NULL,
  `problem_count` smallint(5) unsigned NOT NULL DEFAULT 0,
  `results` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `resolved_at` datetime DEFAULT NULL,
  `resolution` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `resolved_by_role` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `resolved_by_id` int(10) unsigned DEFAULT NULL,
  `resolve_note` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `reconciliation_checks_check_date_index` (`check_date`),
  KEY `reconciliation_checks_cash_closing_id_index` (`cash_closing_id`),
  KEY `reconciliation_checks_store_id_index` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `reconciliation_checks` WRITE;
/*!40000 ALTER TABLE `reconciliation_checks` DISABLE KEYS */;
/*!40000 ALTER TABLE `reconciliation_checks` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reports` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `code` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `start_query` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ongoing_query` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `end_query` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `reports` WRITE;
/*!40000 ALTER TABLE `reports` DISABLE KEYS */;
/*!40000 ALTER TABLE `reports` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `retur_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `good_id` bigint(20) unsigned DEFAULT NULL,
  `good_unit_id` bigint(20) unsigned DEFAULT NULL,
  `last_distributor_id` bigint(20) unsigned DEFAULT NULL,
  `returned_date` date DEFAULT NULL,
  `returned_type` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cash_account` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cash_drawer` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `journal_id` bigint(20) unsigned DEFAULT NULL,
  `good_loading_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `retur_items_good_id_foreign` (`good_id`),
  KEY `retur_items_last_distributor_id_foreign` (`last_distributor_id`),
  KEY `retur_items_good_unit_id_foreign` (`good_unit_id`),
  KEY `retur_items_journal_id_index` (`journal_id`),
  KEY `retur_items_store_id_index` (`store_id`),
  CONSTRAINT `retur_items_good_id_foreign` FOREIGN KEY (`good_id`) REFERENCES `goods` (`id`) ON DELETE CASCADE,
  CONSTRAINT `retur_items_last_distributor_id_foreign` FOREIGN KEY (`last_distributor_id`) REFERENCES `distributors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `retur_items` WRITE;
/*!40000 ALTER TABLE `retur_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `retur_items` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `scale_ledgers` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `account_id` bigint(20) DEFAULT NULL,
  `initial` int(11) DEFAULT NULL,
  `ongoing` int(11) DEFAULT NULL,
  `current` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `scale_ledgers_store_id_index` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `scale_ledgers` WRITE;
/*!40000 ALTER TABLE `scale_ledgers` DISABLE KEYS */;
/*!40000 ALTER TABLE `scale_ledgers` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `season_periods` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `season_id` bigint(20) unsigned NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_season_periods_season` (`season_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `season_periods` WRITE;
/*!40000 ALTER TABLE `season_periods` DISABLE KEYS */;
/*!40000 ALTER TABLE `season_periods` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `seasons` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `repeats_yearly` tinyint(4) NOT NULL DEFAULT 0,
  `prep_days` smallint(5) unsigned NOT NULL DEFAULT 30,
  `note` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `seasons` WRITE;
/*!40000 ALTER TABLE `seasons` DISABLE KEYS */;
/*!40000 ALTER TABLE `seasons` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stock_check_schedules` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` bigint(20) unsigned NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `check_time` varchar(5) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '20:30',
  `days` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '1,2,3,4,5,6,7',
  `fixed_good_ids` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `random_count` tinyint(3) unsigned NOT NULL DEFAULT 5,
  `cashier_ids` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_scs_store` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `stock_check_schedules` WRITE;
/*!40000 ALTER TABLE `stock_check_schedules` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_check_schedules` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stock_inspection_details` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `stock_inspection_id` bigint(20) unsigned NOT NULL,
  `good_id` bigint(20) unsigned NOT NULL,
  `good_unit_id` bigint(20) unsigned DEFAULT NULL,
  `unit_name` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `system_stock` decimal(14,4) NOT NULL DEFAULT 0.0000,
  `real_stock` decimal(14,4) NOT NULL DEFAULT 0.0000,
  `difference` decimal(14,4) NOT NULL DEFAULT 0.0000,
  `buy_price` decimal(14,2) NOT NULL DEFAULT 0.00,
  `source` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'scan',
  `note` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `cashier_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sid_inspection_good` (`stock_inspection_id`,`good_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `stock_inspection_details` WRITE;
/*!40000 ALTER TABLE `stock_inspection_details` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_inspection_details` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stock_inspection_targets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `stock_inspection_id` bigint(20) unsigned NOT NULL,
  `good_id` bigint(20) unsigned NOT NULL,
  `position` int(10) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sit_inspection_good` (`stock_inspection_id`,`good_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `stock_inspection_targets` WRITE;
/*!40000 ALTER TABLE `stock_inspection_targets` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_inspection_targets` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stock_inspections` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `role` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `role_id` bigint(20) unsigned DEFAULT NULL,
  `note` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `counted_by` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `finished_at` timestamp NULL DEFAULT NULL,
  `stock_opname_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `stock_check_schedule_id` bigint(20) unsigned DEFAULT NULL,
  `task_date` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_si_schedule_date` (`stock_check_schedule_id`,`task_date`),
  KEY `idx_si_created` (`created_at`),
  KEY `stock_inspections_store_id_index` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `stock_inspections` WRITE;
/*!40000 ALTER TABLE `stock_inspections` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_inspections` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stock_minus_logs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `good_id` bigint(20) unsigned NOT NULL,
  `stock` decimal(15,2) NOT NULL DEFAULT 0.00,
  `action` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `transaction_id` bigint(20) unsigned DEFAULT NULL,
  `good_loading_id` bigint(20) unsigned DEFAULT NULL,
  `role` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `role_id` bigint(20) unsigned DEFAULT NULL,
  `actor_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `started_at` datetime DEFAULT NULL,
  `ended_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `stock_minus_logs_good_id_ended_at_index` (`good_id`,`ended_at`),
  KEY `stock_minus_logs_store_id_index` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `stock_minus_logs` WRITE;
/*!40000 ALTER TABLE `stock_minus_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_minus_logs` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stock_opname_details` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `stock_opname_id` bigint(20) DEFAULT NULL,
  `good_unit_id` bigint(20) DEFAULT NULL,
  `old_stock` decimal(14,4) DEFAULT NULL,
  `new_stock` decimal(14,4) DEFAULT NULL,
  `total` decimal(14,4) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `stock_opname_details` WRITE;
/*!40000 ALTER TABLE `stock_opname_details` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_opname_details` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stock_opnames` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `role` varchar(255) DEFAULT NULL,
  `role_id` bigint(20) DEFAULT NULL,
  `checker` varchar(255) DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `total` decimal(14,4) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `stock_opnames_store_id_index` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `stock_opnames` WRITE;
/*!40000 ALTER TABLE `stock_opnames` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_opnames` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stock_snapshot_goods` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `stock_snapshot_id` bigint(20) unsigned NOT NULL,
  `good_id` bigint(20) unsigned NOT NULL,
  `category_id` bigint(20) unsigned DEFAULT NULL,
  `status` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL,
  `stock` decimal(14,2) NOT NULL DEFAULT 0.00,
  `buy_price` decimal(14,2) NOT NULL DEFAULT 0.00,
  `value` decimal(16,2) NOT NULL DEFAULT 0.00,
  `avg_daily` decimal(12,3) NOT NULL DEFAULT 0.000,
  `trx_90` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ssg_snapshot_good` (`stock_snapshot_id`,`good_id`),
  KEY `idx_ssg_good` (`good_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `stock_snapshot_goods` WRITE;
/*!40000 ALTER TABLE `stock_snapshot_goods` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_snapshot_goods` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stock_snapshots` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `period` char(7) COLLATE utf8mb4_unicode_ci NOT NULL,
  `as_of` datetime NOT NULL,
  `is_estimate` tinyint(1) NOT NULL DEFAULT 0,
  `rules` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'v1',
  `goods_count` int(10) unsigned NOT NULL DEFAULT 0,
  `total_value` decimal(18,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_stock_snapshots_store_period` (`store_id`,`period`),
  KEY `stock_snapshots_store_id_index` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `stock_snapshots` WRITE;
/*!40000 ALTER TABLE `stock_snapshots` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_snapshots` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stock_transfer_details` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `stock_transfer_id` bigint(20) unsigned NOT NULL,
  `good_unit_id` bigint(20) unsigned NOT NULL,
  `quantity_sent` decimal(12,3) NOT NULL,
  `quantity_received` decimal(12,3) DEFAULT NULL,
  `buy_price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `transaction_detail_id` bigint(20) unsigned DEFAULT NULL,
  `good_loading_detail_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `stock_transfer_details_stock_transfer_id_index` (`stock_transfer_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `stock_transfer_details` WRITE;
/*!40000 ALTER TABLE `stock_transfer_details` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_transfer_details` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stock_transfers` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `from_store_id` int(10) unsigned NOT NULL,
  `to_store_id` int(10) unsigned NOT NULL,
  `status` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'dikirim',
  `sent_date` date NOT NULL,
  `received_at` datetime DEFAULT NULL,
  `transaction_id` bigint(20) unsigned DEFAULT NULL,
  `good_loading_id` bigint(20) unsigned DEFAULT NULL,
  `total_sent` decimal(15,2) NOT NULL DEFAULT 0.00,
  `total_received` decimal(15,2) DEFAULT NULL,
  `note` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `received_note` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sent_role` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sent_role_id` bigint(20) unsigned DEFAULT NULL,
  `received_role` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `received_role_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `stock_transfers_to_store_id_status_index` (`to_store_id`,`status`),
  KEY `stock_transfers_from_store_id_status_index` (`from_store_id`,`status`),
  KEY `stock_transfers_transaction_id_index` (`transaction_id`),
  KEY `stock_transfers_good_loading_id_index` (`good_loading_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `stock_transfers` WRITE;
/*!40000 ALTER TABLE `stock_transfers` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_transfers` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stores` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `color` varchar(7) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `logo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `receipt_footer` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `distributor_id` bigint(20) unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `stores_code_unique` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `stores` WRITE;
/*!40000 ALTER TABLE `stores` DISABLE KEYS */;
INSERT INTO `stores` VALUES (1,'TOKO1','Toko Utama',NULL,NULL,NULL,NULL,NULL,NULL,1,'2026-12-22 06:17:55','2026-12-22 06:17:55');
/*!40000 ALTER TABLE `stores` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sub_categories` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `main_category_id` bigint(20) DEFAULT NULL,
  `category_id` bigint(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `sub_categories` WRITE;
/*!40000 ALTER TABLE `sub_categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `sub_categories` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `transaction_details` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `type` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `transaction_id` bigint(20) unsigned DEFAULT NULL,
  `good_unit_id` bigint(20) unsigned DEFAULT NULL,
  `quantity` decimal(8,2) DEFAULT NULL,
  `real_quantity` decimal(8,2) DEFAULT NULL,
  `last_stock` decimal(8,2) DEFAULT NULL,
  `buy_price` decimal(12,2) DEFAULT NULL,
  `selling_price` decimal(12,2) DEFAULT NULL,
  `discount_price` decimal(8,2) DEFAULT NULL,
  `sum_price` decimal(12,2) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `transaction_details_transaction_id_foreign` (`transaction_id`),
  KEY `transaction_details_good_unit_id_foreign` (`good_unit_id`),
  KEY `idx_td_type_created` (`type`,`created_at`),
  KEY `transaction_details_store_id_index` (`store_id`),
  KEY `idx_td_stock_toko` (`store_id`,`good_unit_id`,`deleted_at`,`type`,`real_quantity`,`transaction_id`),
  CONSTRAINT `transaction_details_good_unit_id_foreign` FOREIGN KEY (`good_unit_id`) REFERENCES `good_units` (`id`) ON DELETE CASCADE,
  CONSTRAINT `transaction_details_transaction_id_foreign` FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `transaction_details` WRITE;
/*!40000 ALTER TABLE `transaction_details` DISABLE KEYS */;
/*!40000 ALTER TABLE `transaction_details` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `transactions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned NOT NULL,
  `client_uuid` char(36) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pos_device_id` int(10) unsigned DEFAULT NULL,
  `receipt_no` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sold_at` datetime DEFAULT NULL,
  `type` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `loss_reason` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `role` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `role_id` bigint(20) DEFAULT NULL,
  `member_id` bigint(20) unsigned DEFAULT NULL,
  `total_item_price` decimal(12,2) DEFAULT NULL,
  `total_discount_price` decimal(8,2) DEFAULT NULL,
  `total_sum_price` decimal(12,2) DEFAULT NULL,
  `voucher` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `voucher_nominal` decimal(14,2) DEFAULT NULL,
  `money_paid` decimal(12,2) DEFAULT NULL,
  `money_returned` decimal(12,2) DEFAULT NULL,
  `payment` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'cash/credit',
  `note` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_promo` tinyint(1) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `extra_charge` decimal(15,2) NOT NULL DEFAULT 0.00,
  `extra_charges` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `transactions_client_uuid_unique` (`client_uuid`),
  KEY `transactions_member_id_foreign` (`member_id`),
  KEY `idx_trx_deleted_at` (`deleted_at`),
  KEY `idx_trx_voucher` (`voucher`(40)),
  KEY `idx_trx_created_at` (`created_at`),
  KEY `transactions_store_id_index` (`store_id`),
  KEY `idx_trx_store_created` (`store_id`,`created_at`),
  CONSTRAINT `transactions_member_id_foreign` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `transactions` WRITE;
/*!40000 ALTER TABLE `transactions` DISABLE KEYS */;
/*!40000 ALTER TABLE `transactions` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `types` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `category_id` bigint(20) unsigned DEFAULT NULL,
  `code` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `eng_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tipe_kontrol` enum('fungsional','pilihan_desain','musiman') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `min_model` smallint(5) unsigned DEFAULT NULL,
  `max_model` smallint(5) unsigned DEFAULT NULL,
  `season_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_types_category` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `types` WRITE;
/*!40000 ALTER TABLE `types` DISABLE KEYS */;
/*!40000 ALTER TABLE `types` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `units` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `eng_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `quantity` decimal(14,4) DEFAULT NULL,
  `base` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `units_code_unique` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=92 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `units` WRITE;
/*!40000 ALTER TABLE `units` DISABLE KEYS */;
INSERT INTO `units` VALUES (1,'PCS','pcs','Pieces',1.0000,'pcs',NULL,'2026-07-06 14:56:16',NULL);
INSERT INTO `units` VALUES (2,'PCS2','2 pcs','Two',2.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (3,'PCS3','3 pcs','Three',3.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (4,'PCS4','4 pcs','Four',4.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (5,'PCS5','5 pcs','Five',5.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (6,'PCS6','6 pcs','Six',6.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (7,'PCS10','10 pcs','Ten',10.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (8,'PCS24','24 pcs','24 pcs',24.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (9,'PCS25','25 pcs','25 pcs',25.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (10,'DOZ','Lusin','Dozen',12.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (11,'CODE','Kodi','Code',20.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (12,'HDR1','Seratus','1 Hundred',100.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (13,'HDR2','Dua ratus','2 Hundred',200.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (14,'GROSS','Gross','Gross',144.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (15,'RIM','Rim','Rim',500.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (16,'KG1','1 Kg','1 Kg',1.0000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (17,'KG1.4','1.4 Kg','1.4 Kg',1.4000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (18,'KG1.5','1.5 Kg','1.5 Kg',1.5000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (19,'KG1.7','1.7 Kg','1.7 Kg',1.7000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (20,'KG1.8','1.8 Kg','1.8 Kg',1.8000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (21,'KG1.9','1.9 Kg','1.9 Kg',1.9000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (22,'KG2','2 Kg','2 Kg',2.0000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (23,'KG2.2','2.2 Kg','2.2 Kg',2.2000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (24,'KG2.4','2.4 Kg','2.4 Kg',2.4000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (25,'KG2.5','2.5 Kg','2.5 Kg',2.5000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (26,'KG3','3 Kg','3 Kg',3.0000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (27,'KG4','4 Kg','4 Kg',4.0000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (28,'KG4.5','4.5 Kg','4.5 Kg',4.5000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (29,'KG4.8','4.8 Kg','4.8 Kg',4.8000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (30,'KG5','5 Kg','5 Kg',5.0000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (31,'KG6','6 Kg','6 Kg',6.0000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (32,'KG10','10 Kg','10 Kg',10.0000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (33,'KG25','25 Kg','25 Kg',25.0000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (34,'GR1','1 Gram','1 Gram',0.0010,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (35,'GR10','10 Gram','10 Gram',0.0100,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (36,'GR100','100 Gram','100 Gram',0.1000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (37,'GR150','150 Gram','150 Gram',0.1500,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (38,'GR170','170 Gram','170 Gram',0.1700,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (39,'GR189','189 Gram','189 Gram',0.1890,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (40,'GR200','200 Gram','200 Gram',0.2000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (41,'GR250','250 Gram','250 Gram',0.2500,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (42,'GR350','350 Gram','350 Gram',0.3500,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (43,'GR400','400 Gram','400 Gram',0.4000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (44,'GR500','500 Gram','500 Gram',0.5000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (45,'GR750','750 Gram','750 Gram',0.7500,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (46,'M0.5','0.5 Meter','0.5 Meter',0.5000,'meter',NULL,NULL,NULL);
INSERT INTO `units` VALUES (47,'M1','1 Meter','1 Meter',1.0000,'meter',NULL,NULL,NULL);
INSERT INTO `units` VALUES (48,'M2','2 Meter','2 Meter',2.0000,'meter',NULL,NULL,NULL);
INSERT INTO `units` VALUES (49,'M3','3 Meter','3 Meter',3.0000,'meter',NULL,NULL,NULL);
INSERT INTO `units` VALUES (50,'M6','6 Meter','6 Meter',6.0000,'meter',NULL,NULL,NULL);
INSERT INTO `units` VALUES (51,'M15','15 Meter','15 Meter',15.0000,'meter',NULL,NULL,NULL);
INSERT INTO `units` VALUES (52,'M20','20 Meter','20 Meter',20.0000,'meter',NULL,NULL,NULL);
INSERT INTO `units` VALUES (53,'PCS48','48 pcs','48 pcs',48.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (54,'PCS50','50 pcs','50 pcs',50.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (55,'PCS40','40 pcs','40 pcs',40.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (56,'PCS15','15 pcs','15 pcs',15.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (57,'GR60','60 Gram','60 Gram',0.0600,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (58,'GR600','600 Gram','600 Gram',0.6000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (59,'THSD1','1000 pcs','1000 pcs',1000.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (60,'PCS20','20 pcs','20 pcs',20.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (61,'PCS17','17 pcs','17 pcs',17.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (62,'PCS60','60 pcs','60 pcs',60.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (63,'PCS36','36 pcs','36 pcs',36.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (64,'PCS30','30 pcs','30 pcs',30.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (65,'PCS28','28 pcs','28 pcs',28.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (66,'PCS7','7 pcs','7 pcs',7.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (67,'PCS42','42 pcs','42 pcs',42.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (68,'PCS55','55 pcs','55 pcs',55.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (69,'HDR2.5','250 pcs','250 pcs',250.0000,'pcs',NULL,NULL,NULL);
INSERT INTO `units` VALUES (70,'KG3.5','3.5 Kg','3.5 Kg',3.5000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (71,'KG50','50 Kg','50 Kg',50.0000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (72,'KG8.5','8.5 kg','8.5 kg',8.5000,'kg',NULL,NULL,NULL);
INSERT INTO `units` VALUES (73,'M0.3','0.3 Meter','0.3 Meter',0.3000,'meter',NULL,NULL,NULL);
INSERT INTO `units` VALUES (74,'pcs11','11 pcs','11 pcs',11.0000,'pcs','2023-08-20 22:28:48','2023-08-20 22:28:48',NULL);
INSERT INTO `units` VALUES (75,'GR800','800 gram','800 gram',0.8000,'kg','2023-09-10 06:13:04','2023-09-10 06:13:04',NULL);
INSERT INTO `units` VALUES (76,'PCS150','150 pcs','150 pcs',150.0000,'pcs','2023-10-22 03:52:19','2023-10-22 03:52:19',NULL);
INSERT INTO `units` VALUES (77,'PCS180','180 pcs','180 pcs',180.0000,'pcs','2023-10-23 19:31:56','2023-10-23 19:31:56',NULL);
INSERT INTO `units` VALUES (78,'PCS120','120 pcs','120 pcs',120.0000,'pcs','2023-10-23 19:43:14','2023-10-23 19:43:14',NULL);
INSERT INTO `units` VALUES (79,'GR300','300 Gr','300 Gr',300.0000,'gr','2023-11-15 04:54:26','2023-11-15 04:54:26',NULL);
INSERT INTO `units` VALUES (80,'PCS32','32 pcs','32 pcs',32.0000,'pcs','2023-12-19 23:08:35','2023-12-19 23:08:57',NULL);
INSERT INTO `units` VALUES (81,'M50','50 Meter','50 Meter',50.0000,'meter','2024-05-20 21:33:25','2024-05-20 21:33:25',NULL);
INSERT INTO `units` VALUES (82,'KG4.9','4.9 KG','4.9 KG',4.9000,'kg','2025-03-15 23:23:57','2025-03-15 23:23:57',NULL);
INSERT INTO `units` VALUES (83,'M14','14 meter','14 meter',14.0000,'meter','2025-06-11 03:08:39','2025-06-11 03:08:39',NULL);
INSERT INTO `units` VALUES (84,'KG3.25','3.25 KG','3.25 KG',3.2500,'KG','2025-07-21 23:05:46','2025-07-21 23:05:46',NULL);
INSERT INTO `units` VALUES (85,'PCS9','9 PCS','9 PCS',9.0000,'pcs','2025-10-06 18:15:17','2025-10-06 18:15:42',NULL);
INSERT INTO `units` VALUES (86,'PCS8','8 pcs','8 pcs',8.0000,'pcs','2026-02-21 19:30:35','2026-02-21 19:30:35',NULL);
INSERT INTO `units` VALUES (87,'PCS13','13 pcs','13 pcs',13.0000,'pcs','2026-02-21 19:31:21','2026-02-21 19:31:21',NULL);
INSERT INTO `units` VALUES (88,'KG20','20 KG','20 KG',20.0000,'kg','2026-05-18 03:12:21','2026-05-18 03:12:21',NULL);
INSERT INTO `units` VALUES (89,'PCS16','16 pcs','16 pcs',16.0000,'PCS','2026-07-09 00:55:09','2026-07-09 00:55:09',NULL);
INSERT INTO `units` VALUES (90,'KG3.75','3.75 KG','3.75 KG',3.7500,'kg','2026-07-14 04:06:33','2026-07-14 04:06:55',NULL);
INSERT INTO `units` VALUES (91,'PCS26','26 PCS','26 PCS',26.0000,'pcs','2026-09-21 03:09:59','2026-09-21 03:09:59',NULL);
/*!40000 ALTER TABLE `units` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `remember_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vouchers` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `store_id` int(10) unsigned DEFAULT NULL,
  `code` varchar(255) DEFAULT NULL,
  `name` varchar(255) DEFAULT NULL,
  `start_period` date DEFAULT NULL,
  `end_period` date DEFAULT NULL,
  `quota` int(10) unsigned DEFAULT NULL,
  `max_per_member` int(10) unsigned DEFAULT NULL,
  `type` varchar(255) DEFAULT NULL,
  `nominal` decimal(14,2) DEFAULT NULL,
  `min_purchase` decimal(14,2) DEFAULT NULL,
  `max_discount` decimal(14,2) DEFAULT NULL,
  `is_valid` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `vouchers_store_id_index` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `vouchers` WRITE;
/*!40000 ALTER TABLE `vouchers` DISABLE KEYS */;
/*!40000 ALTER TABLE `vouchers` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

