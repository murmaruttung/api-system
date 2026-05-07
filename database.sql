-- ========================================
-- Humas API Core - Database Setup
-- Jalankan SQL ini untuk membuat database dan tabel
-- ========================================

-- Buat Database
CREATE DATABASE IF NOT EXISTS `humas_api_core` 
  CHARACTER SET utf8mb4 
  COLLATE utf8mb4_unicode_ci;

USE `humas_api_core`;

-- ========================================
-- Tabel: api_users
-- Menyimpan data pengguna API
-- ========================================
CREATE TABLE IF NOT EXISTS `api_users` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(100) NOT NULL,
  `nama_lengkap` varchar(100) DEFAULT NULL,
  `role` enum('admin','developer','user') NOT NULL DEFAULT 'user',
  `status` enum('inactive','active','suspended') NOT NULL DEFAULT 'active',
  `api_key_limit` int(11) DEFAULT 5,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_username` (`username`),
  UNIQUE KEY `uniq_email` (`email`),
  KEY `idx_role` (`role`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default admin user (password: admin123)
-- Password di-hash dengan bcrypt cost 12
INSERT INTO `api_users` (`id`, `username`, `password`, `email`, `nama_lengkap`, `role`, `status`, `api_key_limit`) VALUES
(1, 'api_admin', '$2y$12$A6.tOa.dKctJUcHrWyWLoOF8xSOCvr6hIAqeags6lMpfpKbiMZyHm', 'api_admin@humas.sch.id', 'API Administrator', 'admin', 'active', 10);

-- ========================================
-- Tabel: api_keys
-- Menyimpan API key untuk akses data
-- ========================================
CREATE TABLE IF NOT EXISTS `api_keys` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` int(10) UNSIGNED NOT NULL,
  `api_key_hash` varchar(255) NOT NULL,
  `app_name` varchar(200) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `request_limit` int(11) DEFAULT 1000,
  `request_count` int(11) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  `last_used_at` datetime DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_hash` (`api_key_hash`),
  KEY `idx_active` (`is_active`),
  CONSTRAINT `fk_api_keys_user` FOREIGN KEY (`user_id`) REFERENCES `api_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default API key (hash of: humas_api_817b8bb7eb069896b4e7fca968450c00)
INSERT INTO `api_keys` (`id`, `user_id`, `api_key_hash`, `app_name`, `description`, `request_limit`) VALUES
(1, 1, 'humas_api_817b8bb7eb069896b4e7fca968450c00', 'Humas API Official', 'Official API key for Humas application', 5000);

-- ========================================
-- Tabel: api_domains
-- Domain yang diizinkan untuk setiap API key (CORS)
-- ========================================
CREATE TABLE IF NOT EXISTS `api_domains` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `api_key_id` int(10) UNSIGNED NOT NULL,
  `domain` varchar(255) NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_api_key` (`api_key_id`),
  UNIQUE KEY `uniq_api_key_domain` (`api_key_id`,`domain`),
  CONSTRAINT `fk_api_domains_key` FOREIGN KEY (`api_key_id`) REFERENCES `api_keys` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `api_domains` (`id`, `api_key_id`, `domain`, `is_active`) VALUES
(1, 1, 'localhost', 1),
(2, 1, '127.0.0.1', 1),
(3, 1, 'humas.sch.id', 1);

-- ========================================
-- Tabel: api_log_aktivitas
-- Log semua aktivitas API
-- ========================================
CREATE TABLE IF NOT EXISTS `api_log_aktivitas` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `api_key_id` int(10) UNSIGNED DEFAULT NULL,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `endpoint` varchar(500) NOT NULL,
  `method` varchar(10) NOT NULL,
  `request_data` text DEFAULT NULL,
  `response_status` int(11) DEFAULT NULL,
  `response_time` decimal(8,4) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_api_key` (`api_key_id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_endpoint` (`endpoint`(255)),
  KEY `idx_created` (`created_at`),
  CONSTRAINT `fk_api_log_key` FOREIGN KEY (`api_key_id`) REFERENCES `api_keys` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_api_log_user` FOREIGN KEY (`user_id`) REFERENCES `api_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- Tabel: api_security
-- Log event keamanan
-- ========================================
CREATE TABLE IF NOT EXISTS `api_security` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_type` varchar(50) NOT NULL,
  `severity` enum('low','medium','high','critical') DEFAULT 'medium',
  `details` text DEFAULT NULL,
  `api_key_id` int(10) UNSIGNED DEFAULT NULL,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `origin` varchar(500) DEFAULT NULL,
  `action_taken` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_event_type` (`event_type`),
  KEY `idx_severity` (`severity`),
  KEY `idx_api_key` (`api_key_id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_created` (`created_at`),
  CONSTRAINT `fk_api_security_key` FOREIGN KEY (`api_key_id`) REFERENCES `api_keys` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_api_security_user` FOREIGN KEY (`user_id`) REFERENCES `api_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- Tabel: api_key_settings
-- Pengaturan akses per API key per tabel
-- ========================================
CREATE TABLE IF NOT EXISTS `api_key_settings` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `api_key_id` int(10) UNSIGNED NOT NULL,
  `table_name` varchar(100) NOT NULL,
  `can_read` tinyint(1) DEFAULT 1,
  `can_create` tinyint(1) DEFAULT 0,
  `can_update` tinyint(1) DEFAULT 0,
  `can_delete` tinyint(1) DEFAULT 0,
  `field_filters` text DEFAULT NULL COMMENT 'JSON array of allowed fields',
  `record_filters` text DEFAULT NULL COMMENT 'JSON object for record filtering',
  `rate_limit_override` int(11) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_api_key_table` (`api_key_id`,`table_name`),
  KEY `idx_api_key` (`api_key_id`),
  KEY `idx_table` (`table_name`),
  CONSTRAINT `fk_api_key_settings_key` FOREIGN KEY (`api_key_id`) REFERENCES `api_keys` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- Tabel: api_attributes
-- Metadata atribut/kolom untuk tabel dinamis
-- ========================================
CREATE TABLE IF NOT EXISTS `api_attributes` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `table_name` varchar(100) NOT NULL,
  `attribute_key` varchar(100) NOT NULL,
  `attribute_value` text DEFAULT NULL,
  `attribute_type` enum('string','integer','decimal','boolean','json','date','datetime') DEFAULT 'string',
  `is_required` tinyint(1) DEFAULT 0,
  `is_unique` tinyint(1) DEFAULT 0,
  `default_value` text DEFAULT NULL,
  `validation_rules` text DEFAULT NULL COMMENT 'JSON validation rules',
  `display_name` varchar(200) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `sort_order` int(11) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_table_attribute` (`table_name`,`attribute_key`),
  KEY `idx_table_name` (`table_name`),
  KEY `idx_attribute_type` (`attribute_type`),
  KEY `idx_is_active` (`is_active`),
  KEY `idx_sort_order` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- SELESAI
-- ========================================
-- Setelah menjalankan SQL ini:
-- 1. Sesuaikan konfigurasi database di config/database.php
-- 2. Akses aplikasi melalui browser: http://your-domain.com/admin/
-- 3. Login dengan username: api_admin, password: admin123
-- 4. Segera ubah password default setelah login pertama!
-- ========================================
