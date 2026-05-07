<?php
/**
 * API Keys Endpoint
 * CRUD untuk manajemen API Keys
 * Semua operasi memerlukan autentikasi session (admin/developer)
 */

$method = $_SERVER['REQUEST_METHOD'];

// Semua operasi keys memerlukan autentikasi
Auth::startSession();
if (!Auth::isLoggedIn()) {
    ApiResponse::unauthorized('Anda harus login terlebih dahulu.');
}

$user = Auth::getCurrentUser();

switch ($method) {
    case 'GET':
        if ($subEndpoint && is_numeric($subEndpoint)) {
            getKeyDetail((int)$subEndpoint);
        } elseif ($subEndpoint === 'settings' && $param) {
            getKeyTableSettings((int)$param);
        } else {
            listKeys();
        }
        break;

    case 'POST':
        if ($subEndpoint && is_numeric($subEndpoint)) {
            $keyId = (int)$subEndpoint;
            if ($segments[2] ?? '' === 'domains') {
                addDomain($keyId);
            } elseif ($segments[2] ?? '' === 'settings') {
                addTableSetting($keyId);
            } elseif ($segments[2] ?? '' === 'regenerate') {
                regenerateKey($keyId);
            } else {
                ApiResponse::notFound('Endpoint tidak ditemukan.');
            }
        } else {
            createKey();
        }
        break;

    case 'PUT':
        if ($subEndpoint && is_numeric($subEndpoint)) {
            updateKey((int)$subEndpoint);
        } else {
            ApiResponse::notFound('Endpoint tidak ditemukan.');
        }
        break;

    case 'DELETE':
        if ($subEndpoint && is_numeric($subEndpoint)) {
            $keyId = (int)$subEndpoint;
            $subAction = $segments[2] ?? null;
            $subParam = $segments[3] ?? null;

            if ($subAction === 'domains' && $subParam) {
                deleteDomain($keyId, (int)$subParam);
            } elseif ($subAction === 'settings' && $subParam) {
                deleteTableSetting($keyId, (int)$subParam);
            } else {
                deleteKey($keyId);
            }
        } else {
            ApiResponse::notFound('Endpoint tidak ditemukan.');
        }
        break;

    default:
        ApiResponse::error('Method tidak diizinkan.', 405);
        break;
}

/**
 * List semua API Keys milik user (admin bisa lihat semua)
 */
function listKeys(): void
{
    global $user;
    $pdo = Database::getInstance();

    $pagination = Helpers::getPagination();

    if ($user['role'] === 'admin') {
        $stmt = $pdo->prepare("
            SELECT ak.*, au.username, au.nama_lengkap
            FROM api_keys ak
            JOIN api_users au ON ak.user_id = au.id
            ORDER BY ak.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
    } else {
        $stmt = $pdo->prepare("
            SELECT ak.*, au.username, au.nama_lengkap
            FROM api_keys ak
            JOIN api_users au ON ak.user_id = au.id
            WHERE ak.user_id = :user_id
            ORDER BY ak.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        $stmt->bindValue(':user_id', $user['id'], PDO::PARAM_INT);
    }

    $stmt->bindValue(':limit', $pagination['per_page'], PDO::PARAM_INT);
    $stmt->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
    $stmt->execute();
    $keys = $stmt->fetchAll();

    // Count total
    if ($user['role'] === 'admin') {
        $countStmt = $pdo->query("SELECT COUNT(*) FROM api_keys");
    } else {
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM api_keys WHERE user_id = :uid");
        $countStmt->execute([':uid' => $user['id']]);
    }
    $total = (int)$countStmt->fetchColumn();

    // Mask API key hash for security
    foreach ($keys as &$key) {
        $key['api_key_hash'] = substr($key['api_key_hash'], 0, 8) . '...' . substr($key['api_key_hash'], -8);
    }

    $data = ApiResponse::paginate($keys, $total, $pagination['page'], $pagination['per_page']);
    ApiResponse::success($data);
}

/**
 * Detail API Key
 */
function getKeyDetail(int $keyId): void
{
    global $user;
    $pdo = Database::getInstance();

    $stmt = $pdo->prepare("
        SELECT ak.*, au.username, au.nama_lengkap
        FROM api_keys ak
        JOIN api_users au ON ak.user_id = au.id
        WHERE ak.id = :id
    ");
    $stmt->execute([':id' => $keyId]);
    $key = $stmt->fetch();

    if (!$key) {
        ApiResponse::notFound('API Key tidak ditemukan.');
    }

    // Cek kepemilikan (kecuali admin)
    if ($user['role'] !== 'admin' && $key['user_id'] !== $user['id']) {
        ApiResponse::forbidden('Anda tidak memiliki akses ke API Key ini.');
    }

    // Dapatkan domains
    $domStmt = $pdo->prepare("SELECT * FROM api_domains WHERE api_key_id = :kid");
    $domStmt->execute([':kid' => $keyId]);
    $key['domains'] = $domStmt->fetchAll();

    // Dapatkan table settings
    $setStmt = $pdo->prepare("SELECT * FROM api_key_settings WHERE api_key_id = :kid");
    $setStmt->execute([':kid' => $keyId]);
    $key['table_settings'] = $setStmt->fetchAll();

    // Mask hash
    $key['api_key_hash'] = substr($key['api_key_hash'], 0, 8) . '...' . substr($key['api_key_hash'], -8);

    ApiResponse::success($key);
}

/**
 * Buat API Key baru
 */
function createKey(): void
{
    global $user;
    $pdo = Database::getInstance();

    // Cek limit API key per user
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM api_keys WHERE user_id = :uid");
    $countStmt->execute([':uid' => $user['id']]);
    $keyCount = (int)$countStmt->fetchColumn();

    if ($keyCount >= $user['api_key_limit']) {
        ApiResponse::error("Batas API Key tercapai (maks {$user['api_key_limit']}).", 400);
    }

    $input = Helpers::getJsonInput();
    if (empty($input)) {
        $input = $_POST;
    }

    // Validasi input
    $appName = Security::sanitize($input['app_name'] ?? '', 'string');
    $description = Security::sanitize($input['description'] ?? '', 'string');
    $requestLimit = (int)($input['request_limit'] ?? DEFAULT_RATE_LIMIT);
    $expiresAt = $input['expires_at'] ?? null;

    if (empty($appName)) {
        ApiResponse::validationError(['app_name' => 'Nama aplikasi harus diisi.']);
    }

    // Generate API Key
    $apiKey = Security::generateApiKey();
    $apiKeyHash = Security::hashApiKey($apiKey);

    try {
        $pdo->beginTransaction();

        // Insert API Key
        $stmt = $pdo->prepare("
            INSERT INTO api_keys (user_id, api_key_hash, app_name, description, request_limit, expires_at, created_at)
            VALUES (:user_id, :hash, :app_name, :description, :limit, :expires, NOW())
        ");
        $stmt->execute([
            ':user_id'     => $user['id'],
            ':hash'        => $apiKeyHash,
            ':app_name'    => $appName,
            ':description' => $description,
            ':limit'       => $requestLimit,
            ':expires'     => $expiresAt ?: null,
        ]);

        $keyId = (int)$pdo->lastInsertId();

        // Tambahkan domain default (localhost) jika disediakan
        if (!empty($input['domains']) && is_array($input['domains'])) {
            $domStmt = $pdo->prepare("
                INSERT INTO api_domains (api_key_id, domain, is_active, created_at)
                VALUES (:kid, :domain, 1, NOW())
            ");
            foreach ($input['domains'] as $domain) {
                $domain = Security::sanitize($domain, 'string');
                if (!empty($domain)) {
                    $domStmt->execute([':kid' => $keyId, ':domain' => $domain]);
                }
            }
        }

        $pdo->commit();

        // Log
        Helpers::logApiActivity(null, $user['id'], '/api/v1/keys', 'POST', json_encode(['app_name' => $appName]), 201);
        Helpers::logSecurityEvent('api_key_created', 'low', $keyId, $user['id'], "API Key dibuat: {$appName}");

        // Response dengan PLAIN TEXT API KEY (hanya ditampilkan sekali!)
        ApiResponse::success([
            'id'         => $keyId,
            'api_key'    => $apiKey,  // Tampilkan plain key - hanya sekali!
            'api_key_hash' => $apiKeyHash,
            'app_name'   => $appName,
            'warning'    => 'Simpan API Key ini dengan aman. API Key tidak akan ditampilkan lagi setelah ini.',
        ], 'API Key berhasil dibuat.', 201);

    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("Create API key error: " . $e->getMessage());
        ApiResponse::serverError('Gagal membuat API Key.');
    }
}

/**
 * Update API Key
 */
function updateKey(int $keyId): void
{
    global $user;
    $pdo = Database::getInstance();

    // Cek kepemilikan
    $stmt = $pdo->prepare("SELECT * FROM api_keys WHERE id = :id");
    $stmt->execute([':id' => $keyId]);
    $key = $stmt->fetch();

    if (!$key) {
        ApiResponse::notFound('API Key tidak ditemukan.');
    }

    if ($user['role'] !== 'admin' && $key['user_id'] !== $user['id']) {
        ApiResponse::forbidden('Anda tidak memiliki akses ke API Key ini.');
    }

    $input = Helpers::getJsonInput();
    if (empty($input)) {
        $input = $_POST;
        // Support PUT via _method override
        if (isset($input['_method'])) unset($input['_method']);
    }

    $fields = [];
    $params = [':id' => $keyId];

    // Build dynamic update
    $allowedFields = ['app_name', 'description', 'request_limit', 'is_active', 'expires_at'];
    foreach ($allowedFields as $field) {
        if (array_key_exists($field, $input)) {
            $value = $input[$field];
            if ($field === 'app_name') $value = Security::sanitize($value, 'string');
            if ($field === 'description') $value = Security::sanitize($value, 'string');
            if ($field === 'request_limit') $value = max(1, (int)$value);
            if ($field === 'is_active') $value = $value ? 1 : 0;
            $fields[] = "{$field} = :{$field}";
            $params[":{$field}"] = $value;
        }
    }

    if (empty($fields)) {
        ApiResponse::validationError(['update' => 'Tidak ada field yang diupdate.']);
    }

    try {
        $sql = "UPDATE api_keys SET " . implode(', ', $fields) . " WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        Helpers::logApiActivity($keyId, $user['id'], "/api/v1/keys/{$keyId}", 'PUT', null, 200);

        ApiResponse::success(null, 'API Key berhasil diupdate.');
    } catch (Exception $e) {
        error_log("Update API key error: " . $e->getMessage());
        ApiResponse::serverError('Gagal mengupdate API Key.');
    }
}

/**
 * Hapus API Key
 */
function deleteKey(int $keyId): void
{
    global $user;
    $pdo = Database::getInstance();

    $stmt = $pdo->prepare("SELECT * FROM api_keys WHERE id = :id");
    $stmt->execute([':id' => $keyId]);
    $key = $stmt->fetch();

    if (!$key) {
        ApiResponse::notFound('API Key tidak ditemukan.');
    }

    if ($user['role'] !== 'admin' && $key['user_id'] !== $user['id']) {
        ApiResponse::forbidden('Anda tidak memiliki akses ke API Key ini.');
    }

    try {
        $stmt = $pdo->prepare("DELETE FROM api_keys WHERE id = :id");
        $stmt->execute([':id' => $keyId]);

        Helpers::logSecurityEvent('api_key_deleted', 'medium', $keyId, $user['id'], "API Key dihapus: {$key['app_name']}");

        ApiResponse::success(null, 'API Key berhasil dihapus.');
    } catch (Exception $e) {
        error_log("Delete API key error: " . $e->getMessage());
        ApiResponse::serverError('Gagal menghapus API Key.');
    }
}

/**
 * Regenerate API Key
 */
function regenerateKey(int $keyId): void
{
    global $user;
    $pdo = Database::getInstance();

    $stmt = $pdo->prepare("SELECT * FROM api_keys WHERE id = :id");
    $stmt->execute([':id' => $keyId]);
    $key = $stmt->fetch();

    if (!$key) {
        ApiResponse::notFound('API Key tidak ditemukan.');
    }

    if ($user['role'] !== 'admin' && $key['user_id'] !== $user['id']) {
        ApiResponse::forbidden();
    }

    $newApiKey = Security::generateApiKey();
    $newHash = Security::hashApiKey($newApiKey);

    try {
        $stmt = $pdo->prepare("UPDATE api_keys SET api_key_hash = :hash, request_count = 0 WHERE id = :id");
        $stmt->execute([':hash' => $newHash, ':id' => $keyId]);

        Helpers::logSecurityEvent('api_key_regenerated', 'medium', $keyId, $user['id'], "API Key di-regenerate: {$key['app_name']}");

        ApiResponse::success([
            'api_key' => $newApiKey,
            'warning' => 'Simpan API Key baru ini dengan aman. Key lama sudah tidak berlaku.',
        ], 'API Key berhasil di-regenerate.');
    } catch (Exception $e) {
        error_log("Regenerate API key error: " . $e->getMessage());
        ApiResponse::serverError('Gagal me-regenerate API Key.');
    }
}

/**
 * Tambah domain ke API Key
 */
function addDomain(int $keyId): void
{
    global $user;
    $pdo = Database::getInstance();

    $input = Helpers::getJsonInput();
    if (empty($input)) $input = $_POST;

    $domain = Security::sanitize($input['domain'] ?? '', 'string');
    if (empty($domain)) {
        ApiResponse::validationError(['domain' => 'Domain harus diisi.']);
    }

    // Validasi domain
    if (!filter_var('http://' . $domain, FILTER_VALIDATE_URL) && $domain !== '*') {
        ApiResponse::validationError(['domain' => 'Format domain tidak valid.']);
    }

    try {
        $stmt = $pdo->prepare("
            INSERT INTO api_domains (api_key_id, domain, is_active, created_at)
            VALUES (:kid, :domain, 1, NOW())
        ");
        $stmt->execute([':kid' => $keyId, ':domain' => $domain]);

        ApiResponse::success(['id' => (int)$pdo->lastInsertId(), 'domain' => $domain], 'Domain berhasil ditambahkan.', 201);
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            ApiResponse::error('Domain sudah terdaftar untuk API Key ini.', 409);
        }
        ApiResponse::serverError('Gagal menambahkan domain.');
    }
}

/**
 * Hapus domain dari API Key
 */
function deleteDomain(int $keyId, int $domainId): void
{
    $pdo = Database::getInstance();
    $stmt = $pdo->prepare("DELETE FROM api_domains WHERE id = :id AND api_key_id = :kid");
    $stmt->execute([':id' => $domainId, ':kid' => $keyId]);

    if ($stmt->rowCount() > 0) {
        ApiResponse::success(null, 'Domain berhasil dihapus.');
    } else {
        ApiResponse::notFound('Domain tidak ditemukan.');
    }
}

/**
 * Tambah pengaturan akses tabel untuk API Key
 */
function addTableSetting(int $keyId): void
{
    $pdo = Database::getInstance();
    $input = Helpers::getJsonInput();
    if (empty($input)) $input = $_POST;

    $tableName = Security::sanitize($input['table_name'] ?? '', 'tablename');
    if (empty($tableName) || !Security::validateTableName($tableName)) {
        ApiResponse::validationError(['table_name' => 'Nama tabel tidak valid.']);
    }

    try {
        $stmt = $pdo->prepare("
            INSERT INTO api_key_settings 
                (api_key_id, table_name, can_read, can_create, can_update, can_delete, 
                 field_filters, record_filters, rate_limit_override, is_active, created_at, updated_at)
            VALUES 
                (:kid, :table, :can_read, :can_create, :can_update, :can_delete,
                 :field_filters, :record_filters, :rate_override, 1, NOW(), NOW())
        ");
        $stmt->execute([
            ':kid'            => $keyId,
            ':table'          => $tableName,
            ':can_read'       => !empty($input['can_read']) ? 1 : 0,
            ':can_create'     => !empty($input['can_create']) ? 1 : 0,
            ':can_update'     => !empty($input['can_update']) ? 1 : 0,
            ':can_delete'     => !empty($input['can_delete']) ? 1 : 0,
            ':field_filters'  => isset($input['field_filters']) ? json_encode($input['field_filters']) : null,
            ':record_filters' => isset($input['record_filters']) ? json_encode($input['record_filters']) : null,
            ':rate_override'  => $input['rate_limit_override'] ?? null,
        ]);

        ApiResponse::success(['id' => (int)$pdo->lastInsertId()], 'Pengaturan tabel berhasil ditambahkan.', 201);
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            ApiResponse::error('Pengaturan untuk tabel ini sudah ada.', 409);
        }
        ApiResponse::serverError('Gagal menambahkan pengaturan tabel.');
    }
}

/**
 * Hapus pengaturan akses tabel
 */
function deleteTableSetting(int $keyId, int $settingId): void
{
    $pdo = Database::getInstance();
    $stmt = $pdo->prepare("DELETE FROM api_key_settings WHERE id = :id AND api_key_id = :kid");
    $stmt->execute([':id' => $settingId, ':kid' => $keyId]);

    if ($stmt->rowCount() > 0) {
        ApiResponse::success(null, 'Pengaturan tabel berhasil dihapus.');
    } else {
        ApiResponse::notFound('Pengaturan tidak ditemukan.');
    }
}

/**
 * Dapatkan pengaturan akses tabel untuk API Key
 */
function getKeyTableSettings(int $keyId): void
{
    $pdo = Database::getInstance();
    $stmt = $pdo->prepare("SELECT * FROM api_key_settings WHERE api_key_id = :kid");
    $stmt->execute([':kid' => $keyId]);
    $settings = $stmt->fetchAll();

    ApiResponse::success($settings);
}
