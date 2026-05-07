<?php
/**
 * Rate Limit Class
 * Membatasi jumlah request per API Key untuk mencegah abuse
 */

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Security.php';

class RateLimit
{
    /**
     * Cek apakah request diizinkan berdasarkan rate limit
     * Menggunakan database untuk tracking (scalable untuk multi-server)
     */
    public static function check(int $apiKeyId, int $limit = DEFAULT_RATE_LIMIT): bool
    {
        try {
            $pdo = Database::getInstance();

            // Hitung request dalam window waktu terakhir
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as total 
                FROM api_log_aktivitas 
                WHERE api_key_id = :key_id 
                AND created_at >= DATE_SUB(NOW(), INTERVAL :window SECOND)
            ");
            $stmt->execute([
                ':key_id' => $apiKeyId,
                ':window' => RATE_LIMIT_WINDOW,
            ]);
            $result = $stmt->fetch();

            return (int)$result['total'] < $limit;
        } catch (Exception $e) {
            error_log("Rate limit check error: " . $e->getMessage());
            return true; // Fail open
        }
    }

    /**
     * Dapatkan sisa kuota request
     */
    public static function getRemaining(int $apiKeyId, int $limit = DEFAULT_RATE_LIMIT): int
    {
        try {
            $pdo = Database::getInstance();

            $stmt = $pdo->prepare("
                SELECT COUNT(*) as total 
                FROM api_log_aktivitas 
                WHERE api_key_id = :key_id 
                AND created_at >= DATE_SUB(NOW(), INTERVAL :window SECOND)
            ");
            $stmt->execute([
                ':key_id' => $apiKeyId,
                ':window' => RATE_LIMIT_WINDOW,
            ]);
            $result = $stmt->fetch();

            $used = (int)$result['total'];
            return max(0, $limit - $used);
        } catch (Exception $e) {
            return $limit;
        }
    }

    /**
     * Set rate limit headers pada response
     */
    public static function setHeaders(int $apiKeyId, int $limit = DEFAULT_RATE_LIMIT): void
    {
        $remaining = self::getRemaining($apiKeyId, $limit);

        if (!headers_sent()) {
            header("X-RateLimit-Limit: {$limit}");
            header("X-RateLimit-Remaining: {$remaining}");
            header("X-RateLimit-Reset: " . (time() + RATE_LIMIT_WINDOW));
        }
    }
}
