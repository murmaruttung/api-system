<?php
/**
 * CSRF Protection Class
 * Melindungi form dari serangan Cross-Site Request Forgery
 */

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/Security.php';

class Csrf
{
    private static string $tokenKey = 'csrf_tokens';

    /**
     * Generate dan simpan CSRF token ke session
     */
    public static function generateToken(string $formId = 'default'): string
    {
        self::ensureSession();

        $token = Security::generateCsrfToken();
        $tokenData = [
            'token'   => hash('sha256', $token),
            'expires' => time() + CSRF_TOKEN_EXPIRY,
        ];

        if (!isset($_SESSION[self::$tokenKey])) {
            $_SESSION[self::$tokenKey] = [];
        }

        // Simpan token per form ID
        $_SESSION[self::$tokenKey][$formId] = $tokenData;

        // Batasi jumlah token yang disimpan (maks 10 form)
        if (count($_SESSION[self::$tokenKey]) > 10) {
            array_shift($_SESSION[self::$tokenKey]);
        }

        return $token;
    }

    /**
     * Verifikasi CSRF token
     */
    public static function verifyToken(string $token, string $formId = 'default'): bool
    {
        self::ensureSession();

        if (!isset($_SESSION[self::$tokenKey][$formId])) {
            return false;
        }

        $tokenData = $_SESSION[self::$tokenKey][$formId];

        // Cek expired
        if (time() > $tokenData['expires']) {
            unset($_SESSION[self::$tokenKey][$formId]);
            return false;
        }

        // Verifikasi hash
        $isValid = hash_equals($tokenData['token'], hash('sha256', $token));

        // Hapus token setelah digunakan (one-time use)
        unset($_SESSION[self::$tokenKey][$formId]);

        return $isValid;
    }

    /**
     * Render hidden input field untuk CSRF token
     */
    public static function field(string $formId = 'default'): string
    {
        $token = self::generateToken($formId);
        return sprintf(
            '<input type="hidden" name="_csrf_token" value="%s">',
            Security::escapeAttr($token)
        );
    }

    /**
     * Render meta tag untuk AJAX CSRF token
     */
    public static function metaTag(string $formId = 'default'): string
    {
        $token = self::generateToken($formId);
        return sprintf(
            '<meta name="csrf-token" content="%s">',
            Security::escapeAttr($token)
        );
    }

    /**
     * Bersihkan token expired dari session
     */
    public static function cleanup(): void
    {
        self::ensureSession();

        if (!isset($_SESSION[self::$tokenKey])) {
            return;
        }

        $now = time();
        foreach ($_SESSION[self::$tokenKey] as $formId => $tokenData) {
            if ($now > $tokenData['expires']) {
                unset($_SESSION[self::$tokenKey][$formId]);
            }
        }
    }

    /**
     * Pastikan session aktif
     */
    private static function ensureSession(): void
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
}
