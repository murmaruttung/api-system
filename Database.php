<?php
/**
 * Database Connection - PDO Singleton
 * Menggunakan PDO dengan prepared statements untuk mencegah SQL Injection
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/constants.php';

class Database
{
    private static ?PDO $instance = null;

    /**
     * Mendapatkan instance PDO (Singleton Pattern)
     * Pastikan hanya ada satu koneksi database sepanjang request
     */
    public static function getInstance(): PDO
    {
        if (self::$instance === null) {
            try {
                $dsn = sprintf(
                    'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                    DB_HOST,
                    DB_PORT,
                    DB_NAME,
                    DB_CHARSET
                );

                $options = [
                    PDO::ATTR_ERRMODE            => PDO_ERRMODE,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO_FETCH_MODE,
                    PDO::ATTR_EMULATE_PREPARES   => PDO_EMULATE_PREPARES,
                    PDO::ATTR_PERSISTENT         => false,
                    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
                ];

                self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);

                // Log koneksi berhasil (hanya di development)
                if (defined('APP_DEBUG') && APP_DEBUG) {
                    error_log("Database connection established successfully");
                }
            } catch (PDOException $e) {
                // Jangan expose detail error database ke user
                error_log("Database connection failed: " . $e->getMessage());
                throw new RuntimeException("Koneksi database gagal. Silakan coba lagi nanti.");
            }
        }

        return self::$instance;
    }

    /**
     * Reset instance (untuk testing)
     */
    public static function resetInstance(): void
    {
        self::$instance = null;
    }

    /**
     * Cek koneksi database
     */
    public static function testConnection(): bool
    {
        try {
            $pdo = self::getInstance();
            $stmt = $pdo->query("SELECT 1");
            return $stmt !== false;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Mulai transaksi
     */
    public static function beginTransaction(): bool
    {
        return self::getInstance()->beginTransaction();
    }

    /**
     * Commit transaksi
     */
    public static function commit(): bool
    {
        return self::getInstance()->commit();
    }

    /**
     * Rollback transaksi
     */
    public static function rollback(): bool
    {
        return self::getInstance()->rollBack();
    }

    /**
     * Cek apakah dalam transaksi
     */
    public static function inTransaction(): bool
    {
        return self::getInstance()->inTransaction();
    }

    /** Privatize constructor - Singleton */
    private function __construct() {}
    private function __clone() {}
    private function __wakeup() { throw new RuntimeException("Cannot unserialize singleton"); }
}
