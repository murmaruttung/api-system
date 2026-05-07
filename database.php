<?php
/**
 * Konfigurasi Database
 * Sesuaikan dengan environment server Anda
 */

// Konfigurasi Database - Sesuaikan dengan server Anda
define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'api_system');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Opsi PDO
define('PDO_ERRMODE', PDO::ERRMODE_EXCEPTION);
define('PDO_FETCH_MODE', PDO::FETCH_ASSOC);
define('PDO_EMULATE_PREPARES', false); // WAJIB false untuk keamanan SQL Injection
