<?php
/**
 * Konstanta Aplikasi Humas API Core
 * Semua konstanta global didefinisikan di sini
 */

// Versi Aplikasi
define('APP_VERSION', '1.0.0');
define('APP_NAME', 'Humas API Core');

// Path
define('BASE_PATH', dirname(__DIR__));
define('CONFIG_PATH', BASE_PATH . '/config');
define('INCLUDES_PATH', BASE_PATH . '/includes');
define('API_PATH', BASE_PATH . '/api');
define('ADMIN_PATH', BASE_PATH . '/admin');
define('ASSETS_PATH', BASE_PATH . '/assets');

// Keamanan
define('CSRF_TOKEN_LENGTH', 32);
define('CSRF_TOKEN_EXPIRY', 3600); // 1 jam
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_TIME', 900); // 15 menit
define('PASSWORD_MIN_LENGTH', 8);
define('BCRYPT_COST', 12);

// API Key
define('API_KEY_PREFIX', 'humas_api_');
define('API_KEY_LENGTH', 32);
define('DEFAULT_RATE_LIMIT', 1000); // request per jam
define('RATE_LIMIT_WINDOW', 3600); // 1 jam

// Session
define('SESSION_LIFETIME', 7200); // 2 jam
define('SESSION_NAME', 'humas_api_session');

// Pagination
define('DEFAULT_PAGE_SIZE', 25);
define('MAX_PAGE_SIZE', 100);

// Upload
define('MAX_UPLOAD_SIZE', 5242880); // 5MB

// Log
define('LOG_PATH', BASE_PATH . '/logs');
define('LOG_MAX_SIZE', 10485760); // 10MB

// Charset
define('CHARSET', 'UTF-8');
