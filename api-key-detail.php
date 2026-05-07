<?php
/**
 * API Key Detail Page
 * Menampilkan detail API Key, domains, dan table access settings
 */
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/Security.php';
require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Csrf.php';
require_once __DIR__ . '/../includes/Helpers.php';
require_once __DIR__ . '/../includes/TableManager.php';

Auth::requireLogin();
$user = Auth::getCurrentUser();

$keyId = (int)($_GET['id'] ?? 0);
if (!$keyId) {
    Helpers::setFlash('danger', 'API Key ID tidak valid.');
    header('Location: api-keys.php');
    exit;
}

$pdo = Database::getInstance();

// Ambil data API Key
$stmt = $pdo->prepare("
    SELECT ak.*, au.username, au.nama_lengkap
    FROM api_keys ak
    JOIN api_users au ON ak.user_id = au.id
    WHERE ak.id = :id
");
$stmt->execute([':id' => $keyId]);
$apiKey = $stmt->fetch();

if (!$apiKey) {
    Helpers::setFlash('danger', 'API Key tidak ditemukan.');
    header('Location: api-keys.php');
    exit;
}

// Cek akses
if ($user['role'] !== 'admin' && $apiKey['user_id'] !== $user['id']) {
    Helpers::setFlash('danger', 'Anda tidak memiliki akses.');
    header('Location: api-keys.php');
    exit;
}

// Proses form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    switch ($action) {
        case 'add_domain':
            $domain = Security::sanitize($_POST['domain'] ?? '', 'string');
            if (!empty($domain)) {
                try {
                    $stmt = $pdo->prepare("INSERT INTO api_domains (api_key_id, domain, is_active, created_at) VALUES (:kid, :domain, 1, NOW())");
                    $stmt->execute([':kid' => $keyId, ':domain' => $domain]);
                    Helpers::setFlash('success', 'Domain berhasil ditambahkan.');
                } catch (PDOException $e) {
                    Helpers::setFlash('danger', 'Domain sudah ada atau tidak valid.');
                }
            }
            break;

        case 'delete_domain':
            $domId = (int)($_POST['domain_id'] ?? 0);
            if ($domId > 0) {
                $stmt = $pdo->prepare("DELETE FROM api_domains WHERE id = :id AND api_key_id = :kid");
                $stmt->execute([':id' => $domId, ':kid' => $keyId]);
                Helpers::setFlash('success', 'Domain berhasil dihapus.');
            }
            break;

        case 'add_table_setting':
            $tableName = Security::sanitize($_POST['table_name'] ?? '', 'tablename');
            if (!empty($tableName) && Security::validateTableName($tableName)) {
                try {
                    $stmt = $pdo->prepare("
                        INSERT INTO api_key_settings 
                            (api_key_id, table_name, can_read, can_create, can_update, can_delete, is_active, created_at, updated_at)
                        VALUES 
                            (:kid, :table, :can_read, :can_create, :can_update, :can_delete, 1, NOW(), NOW())
                    ");
                    $stmt->execute([
                        ':kid'        => $keyId,
                        ':table'      => $tableName,
                        ':can_read'   => !empty($_POST['can_read']) ? 1 : 0,
                        ':can_create' => !empty($_POST['can_create']) ? 1 : 0,
                        ':can_update' => !empty($_POST['can_update']) ? 1 : 0,
                        ':can_delete' => !empty($_POST['can_delete']) ? 1 : 0,
                    ]);
                    Helpers::setFlash('success', 'Pengaturan akses tabel berhasil ditambahkan.');
                } catch (PDOException $e) {
                    Helpers::setFlash('danger', 'Pengaturan untuk tabel ini sudah ada.');
                }
            } else {
                Helpers::setFlash('danger', 'Nama tabel tidak valid.');
            }
            break;

        case 'update_table_setting':
            $settingId = (int)($_POST['setting_id'] ?? 0);
            if ($settingId > 0) {
                $stmt = $pdo->prepare("
                    UPDATE api_key_settings 
                    SET can_read = :can_read, can_create = :can_create, can_update = :can_update, can_delete = :can_delete,
                        is_active = :is_active, updated_at = NOW()
                    WHERE id = :id AND api_key_id = :kid
                ");
                $stmt->execute([
                    ':can_read'   => !empty($_POST['can_read']) ? 1 : 0,
                    ':can_create' => !empty($_POST['can_create']) ? 1 : 0,
                    ':can_update' => !empty($_POST['can_update']) ? 1 : 0,
                    ':can_delete' => !empty($_POST['can_delete']) ? 1 : 0,
                    ':is_active'  => !empty($_POST['is_active']) ? 1 : 0,
                    ':id'         => $settingId,
                    ':kid'        => $keyId,
                ]);
                Helpers::setFlash('success', 'Pengaturan akses berhasil diupdate.');
            }
            break;

        case 'delete_table_setting':
            $settingId = (int)($_POST['setting_id'] ?? 0);
            if ($settingId > 0) {
                $stmt = $pdo->prepare("DELETE FROM api_key_settings WHERE id = :id AND api_key_id = :kid");
                $stmt->execute([':id' => $settingId, ':kid' => $keyId]);
                Helpers::setFlash('success', 'Pengaturan akses berhasil dihapus.');
            }
            break;

        case 'toggle_active':
            $isActive = (int)($_POST['is_active'] ?? 0);
            $stmt = $pdo->prepare("UPDATE api_keys SET is_active = :active WHERE id = :id");
            $stmt->execute([':active' => $isActive, ':id' => $keyId]);
            Helpers::setFlash('success', 'Status API Key berhasil diubah.');
            header("Location: api-key-detail.php?id={$keyId}");
            exit;
            break;

        case 'update_key':
            $appName = Security::sanitize($_POST['app_name'] ?? '', 'string');
            $desc = Security::sanitize($_POST['description'] ?? '', 'string');
            $limit = max(1, (int)($_POST['request_limit'] ?? DEFAULT_RATE_LIMIT));
            if (!empty($appName)) {
                $stmt = $pdo->prepare("UPDATE api_keys SET app_name = :app, description = :desc, request_limit = :limit WHERE id = :id");
                $stmt->execute([':app' => $appName, ':desc' => $desc, ':limit' => $limit, ':id' => $keyId]);
                Helpers::setFlash('success', 'API Key berhasil diupdate.');
            }
            break;
    }

    header("Location: api-key-detail.php?id={$keyId}");
    exit;
}

// Ambil data terbaru
$stmt = $pdo->prepare("SELECT * FROM api_domains WHERE api_key_id = :kid");
$stmt->execute([':kid' => $keyId]);
$domains = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT * FROM api_key_settings WHERE api_key_id = :kid ORDER BY table_name");
$stmt->execute([':kid' => $keyId]);
$tableSettings = $stmt->fetchAll();

// Dapatkan daftar tabel user
$tableManager = new TableManager();
$userTables = $tableManager->getUserTables();

$flash = Helpers::getFlash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail API Key - <?= Security::escape(APP_NAME) ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>
<div class="layout">
    <?php include '_sidebar.php'; ?>

    <div class="main">
        <div class="topbar">
            <div class="topbar-left">
                <button class="menu-toggle">&#9776;</button>
                <h2 style="font-size:1.125rem;font-weight:600;">🔑 Detail API Key</h2>
            </div>
            <div class="topbar-right">
                <a href="api-keys.php" class="btn btn-outline btn-sm">← Kembali</a>
            </div>
        </div>

        <div class="content">
            <?= Helpers::breadcrumb('Detail API Key', ['API Keys' => 'api-keys.php']) ?>

            <?php if ($flash): ?>
                <div class="alert alert-<?= Security::escape($flash['type']) ?>" data-auto-dismiss>
                    <span class="alert-icon"><?= $flash['type'] === 'success' ? '&#10003;' : '&#9888;' ?></span>
                    <span><?= Security::escape($flash['message']) ?></span>
                </div>
            <?php endif; ?>

            <!-- API Key Info -->
            <div class="card mb-2">
                <div class="card-header">
                    <h3>ℹ️ Informasi API Key</h3>
                    <div class="d-flex gap-1">
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="action" value="toggle_active">
                            <input type="hidden" name="is_active" value="<?= $apiKey['is_active'] ? 0 : 1 ?>">
                            <button type="submit" class="btn btn-sm <?= $apiKey['is_active'] ? 'btn-warning' : 'btn-success' ?>">
                                <?= $apiKey['is_active'] ? '⏸ Nonaktifkan' : '▶ Aktifkan' ?>
                            </button>
                        </form>
                    </div>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="update_key">
                        <div class="field-grid" style="grid-template-columns:repeat(auto-fill,minmax(250px,1fr));">
                            <div class="form-group">
                                <label class="form-label">ID</label>
                                <input type="text" class="form-control" value="#<?= $apiKey['id'] ?>" disabled>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Nama Aplikasi</label>
                                <input type="text" name="app_name" class="form-control" value="<?= Security::escapeAttr($apiKey['app_name']) ?>">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Pemilik</label>
                                <input type="text" class="form-control" value="<?= Security::escapeAttr($apiKey['nama_lengkap'] ?? $apiKey['username']) ?>" disabled>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Rate Limit</label>
                                <input type="number" name="request_limit" class="form-control" value="<?= $apiKey['request_limit'] ?>" min="1">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Total Request</label>
                                <input type="text" class="form-control" value="<?= Helpers::formatNumber($apiKey['request_count']) ?>" disabled>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Status</label>
                                <div>
                                    <?php if ($apiKey['is_active']): ?>
                                        <span class="badge badge-success">Aktif</span>
                                    <?php else: ?>
                                        <span class="badge badge-danger">Nonaktif</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="form-group mt-1">
                            <label class="form-label">Deskripsi</label>
                            <textarea name="description" class="form-control" rows="2"><?= Security::escape($apiKey['description'] ?? '') ?></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm mt-1">Simpan Perubahan</button>
                    </form>
                </div>
            </div>

            <!-- Domains -->
            <div class="card mb-2">
                <div class="card-header">
                    <h3>🌐 Domain yang Diizinkan</h3>
                    <button class="btn btn-outline btn-sm" onclick="App.openModal('modal-add-domain')">+ Tambah Domain</button>
                </div>
                <div class="card-body" style="padding:0;">
                    <?php if (empty($domains)): ?>
                        <div class="empty-state" style="padding:1.5rem;">
                            <p class="text-muted">Tidak ada domain yang dibatasi. Semua domain diizinkan.</p>
                        </div>
                    <?php else: ?>
                        <table class="table">
                            <thead><tr><th>Domain</th><th>Status</th><th>Dibuat</th><th>Aksi</th></tr></thead>
                            <tbody>
                                <?php foreach ($domains as $dom): ?>
                                <tr>
                                    <td><code><?= Security::escape($dom['domain']) ?></code></td>
                                    <td><span class="badge badge-success">Aktif</span></td>
                                    <td style="font-size:.75rem;"><?= Helpers::formatDate($dom['created_at'], 'd M Y') ?></td>
                                    <td>
                                        <form method="POST" style="display:inline;" data-confirm-delete="Hapus domain ini?">
                                            <input type="hidden" name="action" value="delete_domain">
                                            <input type="hidden" name="domain_id" value="<?= $dom['id'] ?>">
                                            <button type="submit" class="btn btn-ghost btn-sm text-danger">🗑️</button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Table Access Settings -->
            <div class="card">
                <div class="card-header">
                    <h3>🔒 Akses Tabel</h3>
                    <button class="btn btn-outline btn-sm" onclick="App.openModal('modal-add-table')">+ Tambah Akses Tabel</button>
                </div>
                <div class="card-body" style="padding:0;">
                    <?php if (empty($tableSettings)): ?>
                        <div class="empty-state" style="padding:1.5rem;">
                            <p class="text-muted">Belum ada pengaturan akses tabel. Semua tabel bisa diakses jika tidak dibatasi.</p>
                        </div>
                    <?php else: ?>
                        <table class="perm-matrix">
                            <thead>
                                <tr>
                                    <th style="text-align:left;">Tabel</th>
                                    <th>Read</th>
                                    <th>Create</th>
                                    <th>Update</th>
                                    <th>Delete</th>
                                    <th>Aktif</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($tableSettings as $ts): ?>
                                <tr>
                                    <form method="POST">
                                        <input type="hidden" name="action" value="update_table_setting">
                                        <input type="hidden" name="setting_id" value="<?= $ts['id'] ?>">
                                        <td><code><?= Security::escape($ts['table_name']) ?></code></td>
                                        <td><input type="checkbox" name="can_read" value="1" <?= $ts['can_read'] ? 'checked' : '' ?>></td>
                                        <td><input type="checkbox" name="can_create" value="1" <?= $ts['can_create'] ? 'checked' : '' ?>></td>
                                        <td><input type="checkbox" name="can_update" value="1" <?= $ts['can_update'] ? 'checked' : '' ?>></td>
                                        <td><input type="checkbox" name="can_delete" value="1" <?= $ts['can_delete'] ? 'checked' : '' ?>></td>
                                        <td><input type="checkbox" name="is_active" value="1" <?= $ts['is_active'] ? 'checked' : '' ?>></td>
                                        <td class="d-flex gap-1" style="justify-content:center;">
                                            <button type="submit" class="btn btn-primary btn-sm" style="font-size:.7rem;padding:.25rem .5rem;">Simpan</button>
                                        </td>
                                    </form>
                                    <td>
                                        <form method="POST" data-confirm-delete="Hapus akses tabel ini?">
                                            <input type="hidden" name="action" value="delete_table_setting">
                                            <input type="hidden" name="setting_id" value="<?= $ts['id'] ?>">
                                            <button type="submit" class="btn btn-ghost btn-sm text-danger">🗑️</button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Add Domain -->
<div class="modal-overlay" id="modal-add-domain" style="display:none;">
    <div class="modal">
        <div class="modal-header">
            <h3>Tambah Domain</h3>
            <button class="modal-close" onclick="App.closeModal('modal-add-domain')">&times;</button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <input type="hidden" name="action" value="add_domain">
                <div class="form-group">
                    <label class="form-label">Domain <span class="required">*</span></label>
                    <input type="text" name="domain" class="form-control" required placeholder="example.com atau *.example.com">
                    <span class="form-hint">Gunakan * untuk wildcard subdomain (contoh: *.example.com)</span>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="App.closeModal('modal-add-domain')">Batal</button>
                <button type="submit" class="btn btn-primary">Tambah</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Add Table Access -->
<div class="modal-overlay" id="modal-add-table" style="display:none;">
    <div class="modal">
        <div class="modal-header">
            <h3>Tambah Akses Tabel</h3>
            <button class="modal-close" onclick="App.closeModal('modal-add-table')">&times;</button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <input type="hidden" name="action" value="add_table_setting">
                <div class="form-group">
                    <label class="form-label">Nama Tabel <span class="required">*</span></label>
                    <?php if (!empty($userTables)): ?>
                        <select name="table_name" class="form-control" required>
                            <option value="">Pilih Tabel...</option>
                            <?php foreach ($userTables as $ut): ?>
                                <option value="<?= Security::escapeAttr($ut['name']) ?>"><?= Security::escape($ut['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <input type="text" name="table_name" class="form-control" required placeholder="nama_tabel">
                    <?php endif; ?>
                </div>
                <div class="d-flex flex-wrap gap-2 mt-1">
                    <label class="form-check"><input type="checkbox" name="can_read" value="1" checked><label>Read (Baca)</label></label>
                    <label class="form-check"><input type="checkbox" name="can_create" value="1"><label>Create (Buat)</label></label>
                    <label class="form-check"><input type="checkbox" name="can_update" value="1"><label>Update (Ubah)</label></label>
                    <label class="form-check"><input type="checkbox" name="can_delete" value="1"><label>Delete (Hapus)</label></label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="App.closeModal('modal-add-table')">Batal</button>
                <button type="submit" class="btn btn-primary">Tambah</button>
            </div>
        </form>
    </div>
</div>

<script src="../assets/js/app.js"></script>
</body>
</html>
