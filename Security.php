<?php
/**
 * Security Class - Keamanan Aplikasi
 * Menangani sanitasi input, pencegahan XSS, SQL Injection, dan keamanan lainnya
 */

require_once __DIR__ . '/../config/constants.php';

class Security
{
    /**
     * Sanitasi string output untuk mencegah XSS
     * Selalu gunakan ini saat menampilkan data ke HTML
     */
    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8', true);
    }

    /**
     * Sanitasi output untuk atribut HTML
     */
    public static function escapeAttr(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8', true);
    }

    /**
     * Sanitasi output untuk JavaScript
     */
    public static function escapeJs(string $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }

    /**
     * Sanitasi output untuk CSS
     */
    public static function escapeCss(string $value): string
    {
        return preg_replace('/[^a-zA-Z0-9\-_]/', '', $value);
    }

    /**
     * Sanitasi URL
     */
    public static function sanitizeUrl(string $url): string
    {
        $url = filter_var($url, FILTER_SANITIZE_URL);
        $allowedSchemes = ['http', 'https'];
        $scheme = parse_url($url, PHP_URL_SCHEME);
        if ($scheme && !in_array(strtolower($scheme), $allowedSchemes, true)) {
            return '';
        }
        return $url;
    }

    /**
     * Bersihkan input string secara umum
     * Hapus karakter berbahaya, trim whitespace
     */
    public static function cleanInput(string $value): string
    {
        $value = trim($value);
        $value = stripslashes($value);
        // Jangan double-encode HTML entities
        $value = htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8', false);
        return $value;
    }

    /**
     * Sanitasi input berdasarkan tipe data
     */
    public static function sanitize(mixed $value, string $type = 'string'): mixed
    {
        switch ($type) {
            case 'int':
            case 'integer':
                return filter_var($value, FILTER_SANITIZE_NUMBER_INT);

            case 'float':
            case 'decimal':
                return filter_var($value, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);

            case 'email':
                return filter_var($value, FILTER_SANITIZE_EMAIL);

            case 'url':
                return self::sanitizeUrl((string)$value);

            case 'bool':
            case 'boolean':
                return filter_var($value, FILTER_VALIDATE_BOOLEAN);

            case 'alpha':
                return preg_replace('/[^a-zA-Z]/', '', (string)$value);

            case 'alphanumeric':
                return preg_replace('/[^a-zA-Z0-9]/', '', (string)$value);

            case 'username':
                return preg_replace('/[^a-zA-Z0-9_\.]/', '', (string)$value);

            case 'tablename':
                return preg_replace('/[^a-zA-Z0-9_]/', '', (string)$value);

            case 'string':
            default:
                return self::cleanInput((string)$value);
        }
    }

    /**
     * Validasi input berdasarkan aturan
     */
    public static function validate(mixed $value, string $rule): bool
    {
        switch ($rule) {
            case 'email':
                return filter_var($value, FILTER_VALIDATE_EMAIL) !== false;

            case 'url':
                return filter_var($value, FILTER_VALIDATE_URL) !== false;

            case 'int':
            case 'integer':
                return filter_var($value, FILTER_VALIDATE_INT) !== false;

            case 'float':
                return is_numeric($value);

            case 'alpha':
                return preg_match('/^[a-zA-Z]+$/', (string)$value) === 1;

            case 'alphanumeric':
                return preg_match('/^[a-zA-Z0-9]+$/', (string)$value) === 1;

            case 'username':
                return preg_match('/^[a-zA-Z0-9_\.]{3,50}$/', (string)$value) === 1;

            case 'tablename':
                return preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{1,99}$/', (string)$value) === 1;

            case 'strong_password':
                return strlen((string)$value) >= PASSWORD_MIN_LENGTH
                    && preg_match('/[A-Z]/', (string)$value)
                    && preg_match('/[a-z]/', (string)$value)
                    && preg_match('/[0-9]/', (string)$value);

            default:
                return false; // Unknown rule = gagal (aman)
        }
    }

    /**
     * Hash password menggunakan bcrypt
     */
    public static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
    }

    /**
     * Verifikasi password
     */
    public static function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    /**
     * Generate API Key yang aman
     */
    public static function generateApiKey(): string
    {
        $randomBytes = random_bytes(API_KEY_LENGTH);
        $hex = bin2hex($randomBytes);
        return API_KEY_PREFIX . $hex;
    }

    /**
     * Hash API Key untuk disimpan di database
     */
    public static function hashApiKey(string $apiKey): string
    {
        return hash('sha256', $apiKey);
    }

    /**
     * Generate token CSRF
     */
    public static function generateCsrfToken(): string
    {
        return bin2hex(random_bytes(CSRF_TOKEN_LENGTH));
    }

    /**
     * Generate random token umum
     */
    public static function generateToken(int $length = 32): string
    {
        return bin2hex(random_bytes($length));
    }

    /**
     * Set security headers untuk response
     */
    public static function setSecurityHeaders(): void
    {
        if (!headers_sent()) {
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: SAMEORIGIN');
            header('X-XSS-Protection: 1; mode=block');
            header('Referrer-Policy: strict-origin-when-cross-origin');
            header('Content-Type: application/json; charset=UTF-8');

            // Hapus header yang membocorkan info server
            header_remove('Server');
            header_remove('X-Powered-By');
        }
    }

    /**
     * Cek apakah request berasal dari HTTPS
     */
    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($_SERVER['SERVER_PORT'] ?? '') === '443';
    }

    /**
     * Dapatkan IP address pengguna secara aman
     */
    public static function getClientIp(): string
    {
        $ipKeys = [
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_REAL_IP',
            'HTTP_CF_CONNECTING_IP',
            'REMOTE_ADDR'
        ];

        foreach ($ipKeys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = $_SERVER[$key];
                // Handle multiple IPs in X-Forwarded-For
                if (strpos($ip, ',') !== false) {
                    $ips = explode(',', $ip);
                    $ip = trim($ips[0]);
                }
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }

        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    /**
     * Dapatkan User Agent secara aman
     */
    public static function getUserAgent(): string
    {
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        return substr($ua, 0, 500); // Batasi panjang
    }

    /**
     * Dapatkan Origin/Referer
     */
    public static function getOrigin(): string
    {
        return $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '';
    }

    /**
     * Deteksi potensi serangan SQL Injection pada input
     */
    public static function detectSqlInjection(string $input): bool
    {
        $patterns = [
            '/(\bUNION\b.*\bSELECT\b)/i',
            '/(\bSELECT\b.*\bFROM\b)/i',
            '/(\bINSERT\b.*\bINTO\b)/i',
            '/(\bDELETE\b.*\bFROM\b)/i',
            '/(\bUPDATE\b.*\bSET\b)/i',
            '/(\bDROP\b.*\bTABLE\b)/i',
            '/(\bALTER\b.*\bTABLE\b)/i',
            '/(--|\/\*|\*\/)/',
            '/(\bOR\b\s+\d+\s*=\s*\d+)/i',
            '/(\bAND\b\s+\d+\s*=\s*\d+)/i',
            "/('|\")(\s*)(;)/i",
            '/(\bCHAR\b\s*\()/i',
            '/(\bCONCAT\b\s*\()/i',
            '/(\bLOAD_FILE\b\s*\()/i',
            '/(\bBENCHMARK\b\s*\()/i',
            '/(\bSLEEP\b\s*\()/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $input)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Deteksi potensi serangan XSS pada input
     */
    public static function detectXss(string $input): bool
    {
        $patterns = [
            '/<script\b[^>]*>(.*?)<\/script>/is',
            '/<iframe\b[^>]*>/i',
            '/<object\b[^>]*>/i',
            '/<embed\b[^>]*>/i',
            '/javascript\s*:/i',
            '/vbscript\s*:/i',
            '/on\w+\s*=\s*["\']?/i',
            '/<img\b[^>]*\bon\w+\s*=/i',
            '/<svg\b[^>]*\bon\w+\s*=/i',
            '/<body\b[^>]*\bon\w+\s*=/i',
            '/expression\s*\(/i',
            '/url\s*\(\s*javascript/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $input)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Validasi dan bersihkan nama tabel database
     * Hanya izinkan alphanumeric dan underscore
     */
    public static function validateTableName(string $name): bool
    {
        return preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{1,63}$/', $name) === 1;
    }

    /**
     * Validasi nama kolom database
     */
    public static function validateColumnName(string $name): bool
    {
        return preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{0,63}$/', $name) === 1;
    }

    /**
     * Validasi tipe data kolom MySQL yang diizinkan
     */
    public static function validateColumnType(string $type): bool
    {
        $allowedTypes = [
            'INT', 'TINYINT', 'SMALLINT', 'MEDIUMINT', 'BIGINT',
            'FLOAT', 'DOUBLE', 'DECIMAL',
            'CHAR', 'VARCHAR', 'TEXT', 'MEDIUMTEXT', 'LONGTEXT',
            'ENUM',
            'DATE', 'DATETIME', 'TIMESTAMP', 'TIME',
            'BOOLEAN', 'TINYINT(1)',
        ];

        $normalizedType = strtoupper(trim($type));
        // Hapus panjang dari tipe, misal VARCHAR(255) -> VARCHAR
        $baseType = preg_replace('/\(.*\)$/', '', $normalizedType);

        return in_array($baseType, $allowedTypes, true) || in_array($normalizedType, $allowedTypes, true);
    }
}
