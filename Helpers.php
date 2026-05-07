<?php
/**
 * Helpers Class
 * Fungsi-fungsi pembantu umum
 */

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Security.php';

class Helpers
{
    /**
     * Redirect ke URL tertentu
     */
    public static function redirect(string $url): void
    {
        if (!headers_sent()) {
            header("Location: {$url}");
            exit;
        }
        echo '<script>window.location.href=' . json_encode($url, JSON_UNESCAPED_SLASHES) . ';</script>';
        exit;
    }

    /**
     * Dapatkan base URL aplikasi
     */
    public static function getBaseUrl(): string
    {
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = preg_replace('/[^a-zA-Z0-9.\-]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
        $scriptName = dirname($_SERVER['SCRIPT_NAME']);

        // Jika di subdirectory admin/api, naik ke root
        if (str_ends_with($scriptName, '/admin') || str_ends_with($scriptName, '/api/v1')) {
            $scriptName = dirname($scriptName);
        }

        return "{$protocol}://{$host}{$scriptName}";
    }

    /**
     * Dapatkan URL saat ini
     */
    public static function currentUrl(): string
    {
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = preg_replace('/[^a-zA-Z0-9.\-]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
        return "{$protocol}://{$host}{$_SERVER['REQUEST_URI']}";
    }

    /**
     * Format angka dengan pemisah ribuan
     */
    public static function formatNumber(int|float $number, int $decimals = 0): string
    {
        return number_format($number, $decimals, ',', '.');
    }

    /**
     * Format tanggal ke format Indonesia
     */
    public static function formatDate(?string $date, string $format = 'd F Y, H:i'): string
    {
        if (empty($date) || $date === '0000-00-00 00:00:00') {
            return '-';
        }

        $months = [
            1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
        ];

        $timestamp = strtotime($date);
        if ($timestamp === false) {
            return '-';
        }
        $monthIndex = (int)date('n', $timestamp);
        if (!isset($months[$monthIndex])) {
            return date($format, $timestamp);
        }
        $format = str_replace('F', $months[$monthIndex], $format);

        return date($format, $timestamp);
    }

    /**
     * Truncate teks dengan ellipsis
     */
    public static function truncate(string $text, int $length = 100, string $append = '...'): string
    {
        if (mb_strlen($text) <= $length) {
            return $text;
        }
        return mb_substr($text, 0, $length) . $append;
    }

    /**
     * Generate breadcrumb dari path
     */
    public static function breadcrumb(string $currentPage, array $parents = []): string
    {
        $html = '<nav class="breadcrumb" aria-label="breadcrumb"><ol>';
        $html .= '<li><a href="' . self::getBaseUrl() . '/admin/dashboard.php">Dashboard</a></li>';

        foreach ($parents as $label => $url) {
            $html .= '<li><a href="' . Security::escapeAttr($url) . '">' . Security::escape($label) . '</a></li>';
        }

        $html .= '<li class="active" aria-current="page">' . Security::escape($currentPage) . '</li>';
        $html .= '</ol></nav>';
        return $html;
    }

    /**
     * Flash message helper - set message
     */
    public static function setFlash(string $type, string $message): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['flash'] = [
            'type'    => $type,    // success, error, warning, info
            'message' => $message,
        ];
    }

    /**
     * Flash message helper - get and clear message
     */
    public static function getFlash(): ?array
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (isset($_SESSION['flash'])) {
            $flash = $_SESSION['flash'];
            unset($_SESSION['flash']);
            return $flash;
        }
        return null;
    }

    /**
     * Dapatkan input lama setelah validasi gagal
     */
    public static function old(string $key, string $default = ''): string
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        return $_SESSION['old_input'][$key] ?? $default;
    }

    /**
     * Simpan input lama
     */
    public static function saveOldInput(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['old_input'] = $_POST;
    }

    /**
     * Hapus input lama
     */
    public static function clearOldInput(): void
    {
        unset($_SESSION['old_input']);
    }

    /**
     * Log aktivitas API ke database
     */
    public static function logApiActivity(
        ?int $apiKeyId,
        ?int $userId,
        string $endpoint,
        string $method,
        ?string $requestData = null,
        ?int $responseStatus = null,
        ?float $responseTime = null
    ): void {
        try {
            $pdo = Database::getInstance();
            $stmt = $pdo->prepare("
                INSERT INTO api_log_aktivitas 
                    (api_key_id, user_id, endpoint, method, request_data, response_status, response_time, ip_address, user_agent, created_at)
                VALUES 
                    (:api_key_id, :user_id, :endpoint, :method, :request_data, :response_status, :response_time, :ip_address, :user_agent, NOW())
            ");
            $stmt->execute([
                ':api_key_id'      => $apiKeyId,
                ':user_id'         => $userId,
                ':endpoint'        => substr($endpoint, 0, 500),
                ':method'          => substr($method, 0, 10),
                ':request_data'    => $requestData ? substr($requestData, 0, 65535) : null,
                ':response_status' => $responseStatus,
                ':response_time'   => $responseTime,
                ':ip_address'      => Security::getClientIp(),
                ':user_agent'      => Security::getUserAgent(),
            ]);
        } catch (Exception $e) {
            error_log("Log API activity error: " . $e->getMessage());
        }
    }

    /**
     * Catat event keamanan
     */
    public static function logSecurityEvent(
        string $eventType,
        string $severity = 'medium',
        ?int $apiKeyId = null,
        ?int $userId = null,
        ?string $details = null,
        ?string $actionTaken = null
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
                ':action_taken' => $actionTaken ?? $eventType,
            ]);
        } catch (Exception $e) {
            error_log("Security event log error: " . $e->getMessage());
        }
    }

    /**
     * Generate UUID v4
     */
    public static function uuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    /**
     * Cek apakah request adalah AJAX
     */
    public static function isAjax(): bool
    {
        return !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
            && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    }

    /**
     * Cek apakah request adalah POST
     */
    public static function isPost(): bool
    {
        return $_SERVER['REQUEST_METHOD'] === 'POST';
    }

    /**
     * Cek apakah request adalah GET
     */
    public static function isGet(): bool
    {
        return $_SERVER['REQUEST_METHOD'] === 'GET';
    }

    /**
     * Ambil request body sebagai JSON
     */
    public static function getJsonInput(): array
    {
        $input = file_get_contents('php://input');
        if (empty($input)) {
            return [];
        }
        $data = json_decode($input, true);
        return is_array($data) ? $data : [];
    }

    /**
     * Ambil parameter pagination dari request
     */
    public static function getPagination(): array
    {
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = min(MAX_PAGE_SIZE, max(1, (int)($_GET['per_page'] ?? DEFAULT_PAGE_SIZE)));
        $offset = ($page - 1) * $perPage;

        return [
            'page'     => $page,
            'per_page' => $perPage,
            'offset'   => $offset,
        ];
    }

    /**
     * Ambil parameter sorting dari request
     */
    public static function getSorting(array $allowedColumns = []): array
    {
        $sortBy = Security::sanitize($_GET['sort_by'] ?? 'id', 'tablename');
        $sortOrder = strtoupper($_GET['sort_order'] ?? 'ASC');

        if (!empty($allowedColumns) && !in_array($sortBy, $allowedColumns, true)) {
            $sortBy = 'id';
        }

        if (!in_array($sortOrder, ['ASC', 'DESC'], true)) {
            $sortOrder = 'ASC';
        }

        return [
            'sort_by'    => $sortBy,
            'sort_order' => $sortOrder,
        ];
    }
}
