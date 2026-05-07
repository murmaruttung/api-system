<?php
/**
 * API Auth Endpoint
 * POST /api/v1/auth/login   - Login user
 * POST /api/v1/auth/logout  - Logout user
 * GET  /api/v1/auth/me      - Dapatkan info user yang login
 */

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'POST':
        $action = $subEndpoint;

        if ($action === 'login') {
            handleLogin();
        } elseif ($action === 'logout') {
            handleLogout();
        } else {
            ApiResponse::notFound('Endpoint tidak ditemukan.');
        }
        break;

    case 'GET':
        if ($subEndpoint === '' || $subEndpoint === 'me') {
            handleMe();
        } else {
            ApiResponse::notFound('Endpoint tidak ditemukan.');
        }
        break;

    default:
        ApiResponse::error('Method tidak diizinkan.', 405);
        break;
}

/**
 * Handle login
 */
function handleLogin(): void
{
    $startTime = microtime(true);

    // Ambil input
    $input = Helpers::getJsonInput();
    if (empty($input)) {
        $input = $_POST;
    }

    $username = trim($input['username'] ?? '');
    $password = $input['password'] ?? '';

    // Validasi input
    if (empty($username) || empty($password)) {
        ApiResponse::validationError([
            'username' => empty($username) ? 'Username harus diisi' : null,
            'password' => empty($password) ? 'Password harus diisi' : null,
        ]);
    }

    // Sanitasi
    $username = Security::sanitize($username, 'username');

    // Deteksi serangan pada input
    if (Security::detectSqlInjection($username) || Security::detectXss($username)) {
        Helpers::logSecurityEvent('malicious_input_login', 'high', null, null,
            "Input mencurigakan terdeteksi pada login: username={$username}");
        ApiResponse::error('Input tidak valid.', 400);
    }

    // Proses login
    $result = Auth::login($username, $password);

    $responseTime = round(microtime(true) - $startTime, 4);
    Helpers::logApiActivity(null, $result['user']['id'] ?? null, '/api/v1/auth/login', 'POST',
        json_encode(['username' => $username]), $result['success'] ? 200 : 401, $responseTime);

    if ($result['success']) {
        ApiResponse::success([
            'user' => $result['user'],
        ], 'Login berhasil.', 200);
    } else {
        ApiResponse::error($result['message'], 401);
    }
}

/**
 * Handle logout
 */
function handleLogout(): void
{
    Auth::startSession();
    $user = Auth::getCurrentUser();

    Auth::logout();

    Helpers::logApiActivity(null, $user['id'] ?? null, '/api/v1/auth/logout', 'POST', null, 200);

    ApiResponse::success(null, 'Logout berhasil.');
}

/**
 * Handle me - get current user info
 */
function handleMe(): void
{
    if (!Auth::isLoggedIn()) {
        ApiResponse::unauthorized('Anda harus login terlebih dahulu.');
    }

    $user = Auth::getCurrentUser();

    // Dapatkan API keys user
    try {
        $pdo = Database::getInstance();
        $stmt = $pdo->prepare("
            SELECT id, app_name, description, request_limit, request_count, is_active, 
                   last_used_at, expires_at, created_at
            FROM api_keys 
            WHERE user_id = :user_id
            ORDER BY created_at DESC
        ");
        $stmt->execute([':user_id' => $user['id']]);
        $apiKeys = $stmt->fetchAll();
    } catch (Exception $e) {
        $apiKeys = [];
    }

    ApiResponse::success([
        'user'     => $user,
        'api_keys' => $apiKeys,
    ]);
}
