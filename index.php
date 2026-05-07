<?php
/**
 * API V1 Router
 * Mengarahkan request ke endpoint yang sesuai
 */

// Set zona waktu
date_default_timezone_set('Asia/Jakarta');

// Load dependencies
require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../../includes/Database.php';
require_once __DIR__ . '/../../includes/Security.php';
require_once __DIR__ . '/../../includes/ApiResponse.php';
require_once __DIR__ . '/../../includes/Helpers.php';

// Set security headers
Security::setSecurityHeaders();

// Handle CORS preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, PATCH');
    header('Access-Control-Allow-Headers: Content-Type, X-API-Key, Authorization');
    header('Access-Control-Max-Age: 86400');
    exit;
}

// Parse URL path
$requestUri = $_SERVER['REQUEST_URI'];
$scriptName = $_SERVER['SCRIPT_NAME'];

// Remove script name from URI to get the path
$path = parse_url($requestUri, PHP_URL_PATH);
$basePath = dirname($scriptName);
if ($basePath !== '/' && strpos($path, $basePath) === 0) {
    $path = substr($path, strlen($basePath));
}

// Remove /api/v1 prefix
$path = preg_replace('#^/api/v1#', '', $path);
$path = trim($path, '/');
$segments = array_filter(explode('/', $path));

// Route to endpoint
$endpoint = $segments[0] ?? '';
$subEndpoint = $segments[1] ?? '';
$param = $segments[2] ?? null;

try {
    switch ($endpoint) {
        case 'auth':
            require_once __DIR__ . '/../../includes/Auth.php';
            require_once __DIR__ . '/auth.php';
            break;

        case 'keys':
            require_once __DIR__ . '/../../includes/Auth.php';
            require_once __DIR__ . '/../../includes/ApiAuth.php';
            require_once __DIR__ . '/../../includes/Csrf.php';
            require_once __DIR__ . '/../../includes/RateLimit.php';
            require_once __DIR__ . '/keys.php';
            break;

        case 'tables':
            require_once __DIR__ . '/../../includes/Auth.php';
            require_once __DIR__ . '/../../includes/ApiAuth.php';
            require_once __DIR__ . '/../../includes/Csrf.php';
            require_once __DIR__ . '/../../includes/RateLimit.php';
            require_once __DIR__ . '/../../includes/TableManager.php';
            require_once __DIR__ . '/tables.php';
            break;

        case 'data':
            require_once __DIR__ . '/../../includes/Auth.php';
            require_once __DIR__ . '/../../includes/ApiAuth.php';
            require_once __DIR__ . '/../../includes/Csrf.php';
            require_once __DIR__ . '/../../includes/RateLimit.php';
            require_once __DIR__ . '/../../includes/TableManager.php';
            require_once __DIR__ . '/data.php';
            break;

        case '':
            // API info
            ApiResponse::success([
                'name'      => APP_NAME,
                'version'   => APP_VERSION,
                'endpoints' => [
                    'POST   /api/v1/auth/login'     => 'Login untuk mendapatkan session',
                    'POST   /api/v1/auth/logout'    => 'Logout dan hapus session',
                    'GET    /api/v1/keys'           => 'Daftar API Keys (butuh auth)',
                    'POST   /api/v1/keys'           => 'Buat API Key baru (butuh auth)',
                    'GET    /api/v1/keys/{id}'      => 'Detail API Key (butuh auth)',
                    'PUT    /api/v1/keys/{id}'      => 'Update API Key (butuh auth)',
                    'DELETE /api/v1/keys/{id}'      => 'Hapus API Key (butuh auth)',
                    'GET    /api/v1/tables'         => 'Daftar tabel (butuh API Key)',
                    'POST   /api/v1/tables'         => 'Buat tabel baru (butuh auth)',
                    'GET    /api/v1/tables/{name}'  => 'Info tabel (butuh API Key)',
                    'PUT    /api/v1/tables/{name}'  => 'Ubah tabel (butuh auth)',
                    'DELETE /api/v1/tables/{name}'  => 'Hapus tabel (butuh auth)',
                    'GET    /api/v1/data/{table}'   => 'Baca data tabel (butuh API Key)',
                    'POST   /api/v1/data/{table}'   => 'Tambah data (butuh API Key)',
                    'PUT    /api/v1/data/{table}/{id}' => 'Update data (butuh API Key)',
                    'DELETE /api/v1/data/{table}/{id}' => 'Hapus data (butuh API Key)',
                ],
            ], 'Selamat datang di Humas API Core');
            break;

        default:
            ApiResponse::notFound("Endpoint '/{$endpoint}' tidak ditemukan.");
            break;
    }
} catch (Exception $e) {
    error_log("API Router Error: " . $e->getMessage());
    ApiResponse::serverError('Terjadi kesalahan internal server.');
}
