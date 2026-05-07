<?php
/**
 * Authentication Class
 * Menangani login, logout, dan session management yang aman
 */

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Security.php';
require_once __DIR__ . '/../config/constants.php';

class Auth
{
    private static ?array $currentUser = null;

    /**
     * Mulai session dengan pengaturan keamanan
     */
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_name(SESSION_NAME);
            session_set_cookie_params([
                'lifetime'  => SESSION_LIFETIME,
                'path'      => '/',
                'secure'    => Security::isHttps(),
                'httponly'  => true,
                'samesite'  => 'Strict',
            ]);
            session_start();
        }
    }

    /**
     * Login user dengan username dan password
     * Mengembalikan array [success => bool, message => string, user => array|null]
     */
    public static function login(string $username, string $password): array
    {
        self::startSession();

        // Sanitasi username SEBELUM lockout check untuk mencegah bypass
        $username = Security::sanitize($username, 'username');

        // Cek apakah akun terkunci karena terlalu banyak percobaan
        if (self::isLockedOut($username)) {
            self::logSecurityEvent('login_locked_out', 'high', null, null,
                "Akun terkunci karena terlalu banyak percobaan login gagal: {$username}");
            return [
                'success' => false,
                'message' => 'Akun sementara dikunci karena terlalu banyak percobaan login gagal. Coba lagi dalam 15 menit.',
                'user'    => null,
            ];
        }

        // Validasi input
        if (empty($username) || empty($password)) {
            return [
                'success' => false,
                'message' => 'Username dan password harus diisi.',
                'user'    => null,
            ];
        }

        try {
            $pdo = Database::getInstance();

            // Cari user berdasarkan username
            $stmt = $pdo->prepare("
                SELECT id, username, password, email, nama_lengkap, role, status, api_key_limit
                FROM api_users
                WHERE username = :username
                LIMIT 1
            ");
            $stmt->execute([':username' => $username]);
            $user = $stmt->fetch();

            if (!$user) {
                self::recordFailedAttempt($username);
                return [
                    'success' => false,
                    'message' => 'Username atau password salah.',
                    'user'    => null,
                ];
            }

            // Cek status akun
            if ($user['status'] !== 'active') {
                self::logSecurityEvent('login_inactive', 'medium', null, $user['id'],
                    "Percobaan login pada akun tidak aktif: {$username}");
                return [
                    'success' => false,
                    'message' => 'Akun Anda tidak aktif. Hubungi administrator.',
                    'user'    => null,
                ];
            }

            // Verifikasi password
            if (!Security::verifyPassword($password, $user['password'])) {
                self::recordFailedAttempt($username);
                self::logSecurityEvent('login_failed', 'medium', null, $user['id'],
                    "Password salah untuk user: {$username}");
                return [
                    'success' => false,
                    'message' => 'Username atau password salah.',
                    'user'    => null,
                ];
            }

            // Login berhasil - regenerate session ID untuk mencegah session fixation
            session_regenerate_id(true);

            // Simpan data user ke session (TANPA password)
            unset($user['password']);
            $_SESSION['user'] = $user;
            $_SESSION['login_time'] = time();
            $_SESSION['last_activity'] = time();
            $_SESSION['ip_address'] = Security::getClientIp();
            $_SESSION['user_agent'] = hash('sha256', Security::getUserAgent());

            // Reset failed attempts
            self::clearFailedAttempts($username);

            // Update last login
            $stmt = $pdo->prepare("UPDATE api_users SET last_login_at = NOW() WHERE id = :id");
            $stmt->execute([':id' => $user['id']]);

            self::$currentUser = $user;

            self::logSecurityEvent('login_success', 'low', null, $user['id'],
                "Login berhasil: {$username}");

            return [
                'success' => true,
                'message' => 'Login berhasil.',
                'user'    => $user,
            ];
        } catch (Exception $e) {
            error_log("Login error: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Terjadi kesalahan sistem. Silakan coba lagi.',
                'user'    => null,
            ];
        }
    }

    /**
     * Logout user
     */
    public static function logout(): void
    {
        self::startSession();

        $userId = $_SESSION['user']['id'] ?? null;
        if ($userId) {
            self::logSecurityEvent('logout', 'low', null, $userId, 'User logout');
        }

        // Hapus semua data session
        $_SESSION = [];

        // Hapus cookie session
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }

        session_destroy();
        self::$currentUser = null;
    }

    /**
     * Cek apakah user sudah login
     */
    public static function isLoggedIn(): bool
    {
        self::startSession();

        if (!isset($_SESSION['user'])) {
            return false;
        }

        // Cek session timeout
        if (time() - ($_SESSION['last_activity'] ?? 0) > SESSION_LIFETIME) {
            self::logout();
            return false;
        }

        // Cek IP binding (opsional, bisa di-nonaktifkan jika user menggunakan proxy)
        // if ($_SESSION['ip_address'] !== Security::getClientIp()) {
        //     self::logout();
        //     return false;
        // }

        // Cek User Agent binding
        if ($_SESSION['user_agent'] !== hash('sha256', Security::getUserAgent())) {
            self::logout();
            return false;
        }

        // Update last activity
        $_SESSION['last_activity'] = time();

        return true;
    }

    /**
     * Dapatkan data user yang sedang login
     */
    public static function getCurrentUser(): ?array
    {
        if (self::$currentUser !== null) {
            return self::$currentUser;
        }

        if (!self::isLoggedIn()) {
            return null;
        }

        self::$currentUser = $_SESSION['user'];
        return self::$currentUser;
    }

    /**
     * Require login - redirect ke halaman login jika belum login
     */
    public static function requireLogin(): void
    {
        if (!self::isLoggedIn()) {
            $basePath = dirname($_SERVER['SCRIPT_NAME']);
            // Deteksi jika ini API call
            if (strpos($_SERVER['SCRIPT_NAME'], '/api/') !== false) {
                http_response_code(401);
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['error' => 'Unauthorized', 'message' => 'Anda harus login terlebih dahulu.']);
                exit;
            }
            header('Location: ' . $basePath . '/index.php');
            exit;
        }
    }

    /**
     * Require role tertentu
     */
    public static function requireRole(string|array $roles): void
    {
        self::requireLogin();

        $user = self::getCurrentUser();
        $roles = (array) $roles;

        if (!in_array($user['role'], $roles, true)) {
            self::logSecurityEvent('unauthorized_access', 'high', null, $user['id'],
                "Akses ditolak. Dibutuhkan role: " . implode(',', $roles) . ", user role: {$user['role']}");

            http_response_code(403);
            header('Content-Type: text/html; charset=UTF-8');
            echo '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>';
            echo '<h1>403 - Akses Ditolak</h1><p>Anda tidak memiliki izin untuk mengakses halaman ini.</p>';
            echo '</body></html>';
            exit;
        }
    }

    /**
     * Cek apakah user memiliki role tertentu
     */
    public static function hasRole(string $role): bool
    {
        $user = self::getCurrentUser();
        return $user && $user['role'] === $role;
    }

    /**
     * Cek apakah user adalah admin
     */
    public static function isAdmin(): bool
    {
        return self::hasRole('admin');
    }

    // ========================
    // LOGIN PROTECTION
    // ========================

    /**
     * Cek apakah akun terkunci karena terlalu banyak percobaan gagal
     */
    private static function isLockedOut(string $username): bool
    {
        self::startSession();
        $key = 'login_attempts_' . md5($username);

        if (!isset($_SESSION[$key])) {
            return false;
        }

        $attempts = $_SESSION[$key];

        // Cek apakah lockout sudah expired
        if (time() > $attempts['lockout_until'] ?? 0) {
            unset($_SESSION[$key]);
            return false;
        }

        return ($attempts['count'] ?? 0) >= MAX_LOGIN_ATTEMPTS;
    }

    /**
     * Catat percobaan login gagal
     */
    private static function recordFailedAttempt(string $username): void
    {
        self::startSession();
        $key = 'login_attempts_' . md5($username);

        if (!isset($_SESSION[$key])) {
            $_SESSION[$key] = ['count' => 0, 'lockout_until' => 0];
        }

        $_SESSION[$key]['count']++;

        // Jika mencapai batas, kunci akun
        if ($_SESSION[$key]['count'] >= MAX_LOGIN_ATTEMPTS) {
            $_SESSION[$key]['lockout_until'] = time() + LOGIN_LOCKOUT_TIME;
        }
    }

    /**
     * Hapus catatan percobaan gagal (setelah login berhasil)
     */
    private static function clearFailedAttempts(string $username): void
    {
        self::startSession();
        $key = 'login_attempts_' . md5($username);
        unset($_SESSION[$key]);
    }

    /**
     * Catat event keamanan ke database
     */
    private static function logSecurityEvent(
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
            error_log("Failed to log security event: " . $e->getMessage());
        }
    }
}
