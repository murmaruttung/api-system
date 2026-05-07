<?php
/**
 * API Authentication Class
 * Menangani autentikasi via API Key untuk akses API
 * Semua akses data tabel harus melalui API Key yang valid
 */

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Security.php';
require_once __DIR__ . '/../config/constants.php';

class ApiAuth
{
    private ?array $apiKeyData = null;
    private array $keySettings = [];

    /**
     * Autentikasi request menggunakan API Key
     * API Key bisa dikirim via header X-API-Key atau parameter ?api_key
     */
    public function authenticate(): array
    {
        $apiKey = $this->extractApiKey();

        if (empty($apiKey)) {
            return $this->error('API Key diperlukan. Sertakan API Key pada header X-API-Key.', 401);
        }

        // Validasi format API Key
        if (!$this->validateApiKeyFormat($apiKey)) {
            return $this->error('Format API Key tidak valid.', 401);
        }

        // Cari API Key di database
        $keyData = $this->findApiKey($apiKey);
        if (!$keyData) {
            return $this->error('API Key tidak ditemukan.', 401);
        }

        // Cek apakah API Key aktif
        if (!$keyData['is_active']) {
            return $this->error('API Key telah dinonaktifkan.', 403);
        }

        // Cek apakah API Key expired
        if ($keyData['expires_at'] && strtotime($keyData['expires_at']) < time()) {
            return $this->error('API Key telah kedaluwarsa.', 403);
        }

        // Cek rate limit
        if (!$this->checkRateLimit($keyData)) {
            return $this->error('Rate limit terlampaui. Coba lagi nanti.', 429);
        }

        // Cek domain restriction (CORS)
        $domainCheck = $this->checkDomainAccess($keyData['id']);
        if (!$domainCheck) {
            return $this->error('Akses dari domain ini tidak diizinkan.', 403);
        }

        // Cek status user
        $userStatus = $this->checkUserStatus($keyData['user_id']);
        if (!$userStatus) {
            return $this->error('Akun pemilik API Key tidak aktif.', 403);
        }

        // Semua valid - simpan data API Key
        $this->apiKeyData = $keyData;
        $this->loadKeySettings($keyData['id']);

        // Update statistik penggunaan
        $this->updateUsageStats($keyData['id']);

        return [
            'success'  => true,
            'message'  => 'Autentikasi berhasil.',
            'key_data' => $keyData,
        ];
    }

    /**
     * Cek izin akses ke tabel tertentu
     */
    public function checkTableAccess(string $tableName, string $action = 'read'): array
    {
        if (!$this->apiKeyData) {
            return $this->error('Autentikasi diperlukan.', 401);
        }

        // Admin keys bisa mengakses semua
        if ($this->apiKeyData['user_role'] === 'admin') {
            return ['success' => true, 'settings' => null];
        }

        // Cek di api_key_settings
        if (!isset($this->keySettings[$tableName])) {
            return $this->error("Akses ke tabel '{$tableName}' tidak diizinkan untuk API Key ini.", 403);
        }

        $settings = $this->keySettings[$tableName];

        if (!$settings['is_active']) {
            return $this->error("Akses ke tabel '{$tableName}' dinonaktifkan.", 403);
        }

        // Cek permission berdasarkan action
        $permissionMap = [
            'read'   => 'can_read',
            'create' => 'can_create',
            'update' => 'can_update',
            'delete' => 'can_delete',
        ];

        $permission = $permissionMap[$action] ?? null;
        if (!$permission) {
            return $this->error("Action '{$action}' tidak valid.", 400);
        }

        if (!$settings[$permission]) {
            return $this->error("Permission '{$action}' pada tabel '{$tableName}' tidak diizinkan.", 403);
        }

        return [
            'success'  => true,
            'settings' => $settings,
        ];
    }

    /**
     * Dapatkan field filters untuk tabel
     */
    public function getFieldFilters(string $tableName): ?array
    {
        if (!isset($this->keySettings[$tableName])) {
            return null;
        }

        $filters = $this->keySettings[$tableName]['field_filters'];
        if ($filters) {
            return json_decode($filters, true);
        }
        return null;
    }

    /**
     * Dapatkan record filters untuk tabel
     */
    public function getRecordFilters(string $tableName): ?array
    {
        if (!isset($this->keySettings[$tableName])) {
            return null;
        }

        $filters = $this->keySettings[$tableName]['record_filters'];
        if ($filters) {
            return json_decode($filters, true);
        }
        return null;
    }

    /**
     * Dapatkan data API Key yang terautentikasi
     */
    public function getApiKeyData(): ?array
    {
        return $this->apiKeyData;
    }

    /**
     * Dapatkan API Key ID
     */
    public function getApiKeyId(): ?int
    {
        return $this->apiKeyData['id'] ?? null;
    }

    /**
     * Dapatkan User ID pemilik API Key
     */
    public function getUserId(): ?int
    {
        return $this->apiKeyData['user_id'] ?? null;
    }

    // ========================
    // PRIVATE METHODS
    // ========================

    /**
     * Ekstrak API Key dari request
     */
    private function extractApiKey(): string
    {
        // Prioritas: Header > Query Parameter
        $headers = self::getAllHeaders();

        // Cek header X-API-Key
        if (isset($headers['X-API-Key'])) {
            return trim($headers['X-API-Key']);
        }
        if (isset($headers['x-api-key'])) {
            return trim($headers['x-api-key']);
        }

        // Cek Authorization Bearer
        if (isset($headers['Authorization'])) {
            $auth = $headers['Authorization'];
            if (preg_match('/^Bearer\s+(.+)$/i', $auth, $matches)) {
                return trim($matches[1]);
            }
        }

        // Cek query parameter
        if (isset($_GET['api_key'])) {
            return trim($_GET['api_key']);
        }

        // Cek POST parameter
        if (isset($_POST['api_key'])) {
            return trim($_POST['api_key']);
        }

        return '';
    }

    /**
     * Validasi format API Key
     */
    private function validateApiKeyFormat(string $apiKey): bool
    {
        // API Key harus diawali dengan prefix dan diikuti hex characters
        return (bool) preg_match('/^' . preg_quote(API_KEY_PREFIX, '/') . '[a-f0-9]{' . (API_KEY_LENGTH * 2) . '}$/', $apiKey);
    }

    /**
     * Cari API Key di database berdasarkan hash
     */
    private function findApiKey(string $apiKey): ?array
    {
        try {
            $pdo = Database::getInstance();
            $keyHash = hash('sha256', $apiKey);

            $stmt = $pdo->prepare("
                SELECT ak.*, au.role as user_role, au.status as user_status
                FROM api_keys ak
                JOIN api_users au ON ak.user_id = au.id
                WHERE ak.api_key_hash = :hash
                LIMIT 1
            ");
            $stmt->execute([':hash' => $keyHash]);
            $result = $stmt->fetch();

            return $result ?: null;
        } catch (Exception $e) {
            error_log("API Key lookup error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Cek rate limit
     */
    private function checkRateLimit(array $keyData): bool
    {
        $limit = $keyData['request_limit'];

        // Rate limit per jam - cek di log aktivitas jam terakhir
        try {
            $pdo = Database::getInstance();
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as total 
                FROM api_log_aktivitas 
                WHERE api_key_id = :key_id 
                AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
            ");
            $stmt->execute([':key_id' => $keyData['id']]);
            $result = $stmt->fetch();

            $hourlyCount = (int)($result['total'] ?? 0);

            if ($hourlyCount >= $limit) {
                $this->logSecurityEvent('rate_limit_exceeded', 'medium', $keyData['id'], $keyData['user_id'],
                    "Rate limit terlampaui: {$hourlyCount}/{$limit}");
                return false;
            }

            return true;
        } catch (Exception $e) {
            error_log("Rate limit check error: " . $e->getMessage());
            return true; // Allow jika gagal cek (fail open untuk availability)
        }
    }

    /**
     * Cek domain access (CORS)
     */
    private function checkDomainAccess(int $apiKeyId): bool
    {
        try {
            $pdo = Database::getInstance();

            // Jika tidak ada domain yang terdaftar, izinkan semua
            $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM api_domains WHERE api_key_id = :key_id AND is_active = 1");
            $stmt->execute([':key_id' => $apiKeyId]);
            $result = $stmt->fetch();

            if ((int)$result['total'] === 0) {
                return true; // Tidak ada domain restriction
            }

            // Cek apakah origin request diizinkan
            $origin = Security::getOrigin();
            if (empty($origin)) {
                // Server-to-server request (tanpa origin) - izinkan
                return true;
            }

            $originDomain = parse_url($origin, PHP_URL_HOST);
            if (!$originDomain) {
                return true;
            }

            $stmt = $pdo->prepare("
                SELECT domain FROM api_domains 
                WHERE api_key_id = :key_id AND is_active = 1
            ");
            $stmt->execute([':key_id' => $apiKeyId]);
            $domains = $stmt->fetchAll(PDO::FETCH_COLUMN);

            foreach ($domains as $domain) {
                // Support wildcard domain
                if ($domain === '*' || $domain === $originDomain) {
                    return true;
                }
                // Support subdomain matching (*.example.com)
                if (str_starts_with($domain, '*.')) {
                    $baseDomain = substr($domain, 2);
                    if (str_ends_with($originDomain, $baseDomain)) {
                        return true;
                    }
                }
            }

            return false;
        } catch (Exception $e) {
            error_log("Domain check error: " . $e->getMessage());
            return true;
        }
    }

    /**
     * Cek status user pemilik API Key
     */
    private function checkUserStatus(int $userId): bool
    {
        try {
            $pdo = Database::getInstance();
            $stmt = $pdo->prepare("SELECT status FROM api_users WHERE id = :id");
            $stmt->execute([':id' => $userId]);
            $result = $stmt->fetch();
            return $result && $result['status'] === 'active';
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Load pengaturan akses tabel untuk API Key
     */
    private function loadKeySettings(int $apiKeyId): void
    {
        try {
            $pdo = Database::getInstance();
            $stmt = $pdo->prepare("
                SELECT * FROM api_key_settings 
                WHERE api_key_id = :key_id AND is_active = 1
            ");
            $stmt->execute([':key_id' => $apiKeyId]);
            $results = $stmt->fetchAll();

            foreach ($results as $row) {
                $this->keySettings[$row['table_name']] = $row;
            }
        } catch (Exception $e) {
            error_log("Load key settings error: " . $e->getMessage());
        }
    }

    /**
     * Update statistik penggunaan API Key
     */
    private function updateUsageStats(int $apiKeyId): void
    {
        try {
            $pdo = Database::getInstance();
            $stmt = $pdo->prepare("
                UPDATE api_keys 
                SET request_count = request_count + 1, last_used_at = NOW() 
                WHERE id = :id
            ");
            $stmt->execute([':id' => $apiKeyId]);
        } catch (Exception $e) {
            error_log("Update usage stats error: " . $e->getMessage());
        }
    }

    /**
     * Catat event keamanan
     */
    private function logSecurityEvent(
        string $eventType,
        string $severity,
        ?int $apiKeyId = null,
        ?int $userId = null,
        ?string $details = null
    ): void {
        try {
            $pdo = Database::getInstance();
            $stmt = $pdo->prepare("
                INSERT INTO api_security 
                    (event_type, severity, details, api_key_id, user_id, ip_address, user_agent, origin, action_taken, created_at)
                VALUES 
                    (:event_type, :severity, :details, :api_key_id, :user_id, :ip_address, :user_agent, :origin, :action_taken, NOW())
            ");
            $stmt->execute([
                ':event_type'   => $eventType,
                ':severity'     => $severity,
                ':details'      => $details,
                ':api_key_id'   => $apiKeyId,
                ':user_id'      => $userId,
                ':ip_address'   => Security::getClientIp(),
                ':user_agent'   => Security::getUserAgent(),
                ':origin'       => Security::getOrigin(),
                ':action_taken' => $eventType,
            ]);
        } catch (Exception $e) {
            error_log("Security event log error: " . $e->getMessage());
        }
    }

    /**
     * Helper untuk membuat error response
     */
    private function error(string $message, int $code): array
    {
        return [
            'success' => false,
            'message' => $message,
            'code'    => $code,
        ];
    }

    /**
     * Fallback untuk getallheaders() - kompatibel dengan Nginx/php-fpm
     */
    private static function getAllHeaders(): array
    {
        if (function_exists('getallheaders')) {
            return getallheaders();
        }

        // Fallback: baca dari $_SERVER
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $headerKey = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
                $headers[$headerKey] = $value;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['Content-Type'] = $_SERVER['CONTENT_TYPE'];
        }
        if (isset($_SERVER['CONTENT_LENGTH'])) {
            $headers['Content-Length'] = $_SERVER['CONTENT_LENGTH'];
        }
        return $headers;
    }
}
