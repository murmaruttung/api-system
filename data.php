<?php
/**
 * API Data Endpoint
 * CRUD data pada tabel dinamis via API Key
 * - GET    /api/v1/data/{table}       - Baca data
 * - POST   /api/v1/data/{table}       - Tambah data
 * - GET    /api/v1/data/{table}/{id}  - Baca satu record
 * - PUT    /api/v1/data/{table}/{id}  - Update data
 * - DELETE /api/v1/data/{table}/{id}  - Hapus data
 */

$method = $_SERVER['REQUEST_METHOD'];
$tableName = $subEndpoint;
$recordId = $param ? (int)$param : null;

// Validasi nama tabel
if (empty($tableName) || !Security::validateTableName($tableName)) {
    ApiResponse::error('Nama tabel tidak valid.', 400);
}

// Lindungi tabel sistem
$systemTables = ['api_users', 'api_keys', 'api_domains', 'api_log_aktivitas', 'api_security', 'api_key_settings', 'api_attributes'];
if (in_array($tableName, $systemTables, true)) {
    ApiResponse::forbidden('Akses ke tabel sistem tidak diizinkan.');
}

// Autentikasi via API Key (WAJIB)
$apiAuth = new ApiAuth();
$authResult = $apiAuth->authenticate();
if (!$authResult['success']) {
    ApiResponse::error($authResult['message'], $authResult['code'] ?? 401);
}

$tableManager = new TableManager();

// Cek tabel ada
if (!$tableManager->tableExists($tableName)) {
    ApiResponse::notFound("Tabel '{$tableName}' tidak ditemukan.");
}

// Deteksi apakah tabel punya kolom soft delete
$hasSoftDelete = false;
$tableInfo = $tableManager->getTableInfo($tableName);
foreach ($tableInfo['columns'] as $col) {
    if ($col['Field'] === 'deleted_at') {
        $hasSoftDelete = true;
        break;
    }
}

$startTime = microtime(true);

switch ($method) {
    case 'GET':
        if ($recordId) {
            readRecord($tableName, $recordId, $apiAuth);
        } else {
            readRecords($tableName, $apiAuth);
        }
        break;

    case 'POST':
        createRecord($tableName, $apiAuth);
        break;

    case 'PUT':
        if ($recordId) {
            updateRecord($tableName, $recordId, $apiAuth);
        } else {
            ApiResponse::error('ID record diperlukan untuk update.', 400);
        }
        break;

    case 'DELETE':
        if ($recordId) {
            deleteRecord($tableName, $recordId, $apiAuth);
        } else {
            ApiResponse::error('ID record diperlukan untuk delete.', 400);
        }
        break;

    default:
        ApiResponse::error('Method tidak diizinkan.', 405);
        break;
}

/**
 * Baca daftar record dari tabel
 */
function readRecords(string $tableName, ApiAuth $apiAuth): void
{
    global $startTime, $hasSoftDelete;

    // Cek permission
    $access = $apiAuth->checkTableAccess($tableName, 'read');
    if (!$access['success']) {
        ApiResponse::forbidden($access['message']);
    }

    $pdo = Database::getInstance();
    $pagination = Helpers::getPagination();
    $sorting = Helpers::getSorting();

    // Build query
    $whereClause = '';
    $params = [];

    // Soft delete filter - sembunyikan record yang sudah dihapus
    if ($hasSoftDelete) {
        $whereClause = 'WHERE deleted_at IS NULL';
    }

    // Filter berdasarkan record_filters dari api_key_settings
    $recordFilters = $apiAuth->getRecordFilters($tableName);
    if ($recordFilters) {
        $filterParts = [];
        foreach ($recordFilters as $col => $val) {
            if (Security::validateColumnName($col)) {
                $filterParts[] = "`{$col}` = :filter_{$col}";
                $params[":filter_{$col}"] = $val;
            }
        }
        if (!empty($filterParts)) {
            $whereClause = 'WHERE ' . implode(' AND ', $filterParts);
        }
    }

    // Search/filter dari query params
    $search = $_GET['search'] ?? null;
    $searchField = Security::sanitize($_GET['search_field'] ?? '', 'tablename');
    if ($search && $searchField && Security::validateColumnName($searchField)) {
        $whereClause .= ($whereClause ? ' AND ' : 'WHERE ') . "`{$searchField}` LIKE :search";
        $params[':search'] = '%' . $search . '%';
    }

    // Field selection berdasarkan field_filters
    $selectFields = '*';
    $fieldFilters = $apiAuth->getFieldFilters($tableName);
    if ($fieldFilters && is_array($fieldFilters)) {
        $safeFields = array_filter($fieldFilters, function ($f) {
            return Security::validateColumnName($f);
        });
        if (!empty($safeFields)) {
            $selectFields = implode(', ', array_map(function ($f) {
                return "`{$f}`";
            }, $safeFields));
        }
    }

    // Validate sort column exists
    $validSort = Security::validateColumnName($sorting['sort_by']) ? $sorting['sort_by'] : 'id';

    try {
        // Count total
        $countSql = "SELECT COUNT(*) FROM `{$tableName}` {$whereClause}";
        $countStmt = $pdo->prepare($countSql);
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        // Fetch data
        $dataSql = "SELECT {$selectFields} FROM `{$tableName}` {$whereClause} ORDER BY `{$validSort}` {$sorting['sort_order']} LIMIT :limit OFFSET :offset";
        $dataStmt = $pdo->prepare($dataSql);

        foreach ($params as $key => $value) {
            $dataStmt->bindValue($key, $value);
        }
        $dataStmt->bindValue(':limit', $pagination['per_page'], PDO::PARAM_INT);
        $dataStmt->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $dataStmt->execute();
        $records = $dataStmt->fetchAll();

        $responseTime = round(microtime(true) - $startTime, 4);
        Helpers::logApiActivity(
            $apiAuth->getApiKeyId(), $apiAuth->getUserId(),
            "/api/v1/data/{$tableName}", 'GET', null, 200, $responseTime
        );

        $data = ApiResponse::paginate($records, $total, $pagination['page'], $pagination['per_page']);
        ApiResponse::success($data);
    } catch (PDOException $e) {
        error_log("Read records error: " . $e->getMessage());
        ApiResponse::serverError('Gagal membaca data.');
    }
}

/**
 * Baca satu record berdasarkan ID
 */
function readRecord(string $tableName, int $id, ApiAuth $apiAuth): void
{
    global $startTime, $hasSoftDelete;

    $access = $apiAuth->checkTableAccess($tableName, 'read');
    if (!$access['success']) {
        ApiResponse::forbidden($access['message']);
    }

    $pdo = Database::getInstance();

    // Field selection
    $selectFields = '*';
    $fieldFilters = $apiAuth->getFieldFilters($tableName);
    if ($fieldFilters && is_array($fieldFilters)) {
        $safeFields = array_filter($fieldFilters, function ($f) {
            return Security::validateColumnName($f);
        });
        if (!empty($safeFields)) {
            $selectFields = implode(', ', array_map(function ($f) {
                return "`{$f}`";
            }, $safeFields));
        }
    }

    try {
        $softDeleteFilter = $hasSoftDelete ? ' AND deleted_at IS NULL' : '';
        $stmt = $pdo->prepare("SELECT {$selectFields} FROM `{$tableName}` WHERE id = :id{$softDeleteFilter} LIMIT 1");
        $stmt->execute([':id' => $id]);
        $record = $stmt->fetch();

        if (!$record) {
            ApiResponse::notFound('Record tidak ditemukan.');
        }

        $responseTime = round(microtime(true) - $startTime, 4);
        Helpers::logApiActivity(
            $apiAuth->getApiKeyId(), $apiAuth->getUserId(),
            "/api/v1/data/{$tableName}/{$id}", 'GET', null, 200, $responseTime
        );

        ApiResponse::success($record);
    } catch (PDOException $e) {
        error_log("Read record error: " . $e->getMessage());
        ApiResponse::serverError('Gagal membaca data.');
    }
}

/**
 * Tambah record baru
 */
function createRecord(string $tableName, ApiAuth $apiAuth): void
{
    global $startTime;

    $access = $apiAuth->checkTableAccess($tableName, 'create');
    if (!$access['success']) {
        ApiResponse::forbidden($access['message']);
    }

    $input = Helpers::getJsonInput();
    if (empty($input)) {
        $input = $_POST;
    }

    if (empty($input)) {
        ApiResponse::validationError(['data' => 'Data harus diisi.']);
    }

    // Deteksi input berbahaya
    foreach ($input as $key => $value) {
        if (is_string($value)) {
            if (Security::detectSqlInjection($value) || Security::detectXss($value)) {
                Helpers::logSecurityEvent('malicious_input_data', 'high',
                    $apiAuth->getApiKeyId(), $apiAuth->getUserId(),
                    "Input mencurigakan pada field '{$key}' tabel '{$tableName}'"
                );
                ApiResponse::error("Input pada field '{$key}' mengandung konten yang tidak diizinkan.", 400);
            }
        }
    }

    // Filter field berdasarkan field_filters
    $fieldFilters = $apiAuth->getFieldFilters($tableName);
    if ($fieldFilters && is_array($fieldFilters)) {
        $input = array_intersect_key($input, array_flip($fieldFilters));
    }

    // Hapus field yang tidak valid
    $safeInput = [];
    foreach ($input as $key => $value) {
        if (Security::validateColumnName($key)) {
            $safeInput[$key] = $value;
        }
    }

    if (empty($safeInput)) {
        ApiResponse::validationError(['data' => 'Tidak ada data valid yang dikirim.']);
    }

    // Build INSERT query dengan prepared statements
    $columns = array_keys($safeInput);
    $placeholders = array_map(function ($col) {
        return ":{$col}";
    }, $columns);

    $columnList = implode(', ', array_map(function ($c) {
        return "`{$c}`";
    }, $columns));
    $placeholderList = implode(', ', $placeholders);

    try {
        $pdo = Database::getInstance();
        $sql = "INSERT INTO `{$tableName}` ({$columnList}) VALUES ({$placeholderList})";
        $stmt = $pdo->prepare($sql);

        // Bind values
        foreach ($safeInput as $key => $value) {
            $stmt->bindValue(":{$key}", $value);
        }

        $stmt->execute();
        $newId = (int)$pdo->lastInsertId();

        $responseTime = round(microtime(true) - $startTime, 4);
        Helpers::logApiActivity(
            $apiAuth->getApiKeyId(), $apiAuth->getUserId(),
            "/api/v1/data/{$tableName}", 'POST',
            json_encode(array_keys($safeInput)), 201, $responseTime
        );

        // Fetch created record
        $fetchStmt = $pdo->prepare("SELECT * FROM `{$tableName}` WHERE id = :id");
        $fetchStmt->execute([':id' => $newId]);
        $newRecord = $fetchStmt->fetch();

        ApiResponse::success($newRecord, 'Data berhasil ditambahkan.', 201);
    } catch (PDOException $e) {
        error_log("Create record error: " . $e->getMessage());
        ApiResponse::error('Gagal menambahkan data: ' . $e->getMessage(), 400);
    }
}

/**
 * Update record
 */
function updateRecord(string $tableName, int $id, ApiAuth $apiAuth): void
{
    global $startTime;

    $access = $apiAuth->checkTableAccess($tableName, 'update');
    if (!$access['success']) {
        ApiResponse::forbidden($access['message']);
    }

    // Cek record ada
    $pdo = Database::getInstance();
    $checkStmt = $pdo->prepare("SELECT id FROM `{$tableName}` WHERE id = :id");
    $checkStmt->execute([':id' => $id]);
    if (!$checkStmt->fetch()) {
        ApiResponse::notFound('Record tidak ditemukan.');
    }

    $input = Helpers::getJsonInput();
    if (empty($input)) {
        $input = $_POST;
        if (isset($input['_method'])) unset($input['_method']);
    }

    if (empty($input)) {
        ApiResponse::validationError(['data' => 'Data update harus diisi.']);
    }

    // Deteksi input berbahaya
    foreach ($input as $key => $value) {
        if (is_string($value)) {
            if (Security::detectSqlInjection($value) || Security::detectXss($value)) {
                Helpers::logSecurityEvent('malicious_input_update', 'high',
                    $apiAuth->getApiKeyId(), $apiAuth->getUserId(),
                    "Input mencurigakan pada UPDATE field '{$key}' tabel '{$tableName}'"
                );
                ApiResponse::error("Input pada field '{$key}' mengandung konten yang tidak diizinkan.", 400);
            }
        }
    }

    // Filter field
    $fieldFilters = $apiAuth->getFieldFilters($tableName);
    if ($fieldFilters && is_array($fieldFilters)) {
        $input = array_intersect_key($input, array_flip($fieldFilters));
    }

    // Jangan update id
    unset($input['id']);

    $safeInput = [];
    foreach ($input as $key => $value) {
        if (Security::validateColumnName($key)) {
            $safeInput[$key] = $value;
        }
    }

    if (empty($safeInput)) {
        ApiResponse::validationError(['data' => 'Tidak ada data valid untuk diupdate.']);
    }

    // Build UPDATE query
    $setParts = array_map(function ($col) {
        return "`{$col}` = :set_{$col}";
    }, array_keys($safeInput));

    try {
        $sql = "UPDATE `{$tableName}` SET " . implode(', ', $setParts) . " WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        foreach ($safeInput as $key => $value) {
            $stmt->bindValue(":set_{$key}", $value);
        }

        $stmt->execute();

        $responseTime = round(microtime(true) - $startTime, 4);
        Helpers::logApiActivity(
            $apiAuth->getApiKeyId(), $apiAuth->getUserId(),
            "/api/v1/data/{$tableName}/{$id}", 'PUT',
            json_encode(array_keys($safeInput)), 200, $responseTime
        );

        // Fetch updated record
        $fetchStmt = $pdo->prepare("SELECT * FROM `{$tableName}` WHERE id = :id");
        $fetchStmt->execute([':id' => $id]);
        $updatedRecord = $fetchStmt->fetch();

        ApiResponse::success($updatedRecord, 'Data berhasil diupdate.');
    } catch (PDOException $e) {
        error_log("Update record error: " . $e->getMessage());
        ApiResponse::error('Gagal mengupdate data: ' . $e->getMessage(), 400);
    }
}

/**
 * Hapus record
 */
function deleteRecord(string $tableName, int $id, ApiAuth $apiAuth): void
{
    global $startTime, $hasSoftDelete;

    $access = $apiAuth->checkTableAccess($tableName, 'delete');
    if (!$access['success']) {
        ApiResponse::forbidden($access['message']);
    }

    $pdo = Database::getInstance();

    // Cek record ada
    $softDeleteFilter = $hasSoftDelete ? ' AND deleted_at IS NULL' : '';
    $checkStmt = $pdo->prepare("SELECT * FROM `{$tableName}` WHERE id = :id{$softDeleteFilter}");
    $checkStmt->execute([':id' => $id]);
    $record = $checkStmt->fetch();

    if (!$record) {
        ApiResponse::notFound('Record tidak ditemukan.');
    }

    try {
        if ($hasSoftDelete) {
            // Soft delete
            $stmt = $pdo->prepare("UPDATE `{$tableName}` SET deleted_at = NOW() WHERE id = :id");
            $stmt->execute([':id' => $id]);
        } else {
            // Hard delete
            $stmt = $pdo->prepare("DELETE FROM `{$tableName}` WHERE id = :id");
            $stmt->execute([':id' => $id]);
        }

        $responseTime = round(microtime(true) - $startTime, 4);
        Helpers::logApiActivity(
            $apiAuth->getApiKeyId(), $apiAuth->getUserId(),
            "/api/v1/data/{$tableName}/{$id}", 'DELETE', null, 200, $responseTime
        );

        ApiResponse::success(null, 'Data berhasil dihapus.');
    } catch (PDOException $e) {
        error_log("Delete record error: " . $e->getMessage());
        ApiResponse::error('Gagal menghapus data: ' . $e->getMessage(), 400);
    }
}
