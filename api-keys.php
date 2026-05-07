<?php
/**
 * API Keys Management Page
 */
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/Security.php';
require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Csrf.php';
require_once __DIR__ . '/../includes/Helpers.php';

Auth::requireLogin();
$user = Auth::getCurrentUser();

$pdo = Database::getInstance();
$flash = Helpers::getFlash();

// Proses form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    switch ($action) {
        case 'create_key':
            $appName = Security::sanitize($_POST['app_name'] ?? '', 'string');
            $description = Security::sanitize($_POST['description'] ?? '', 'string');
            $requestLimit = max(1, (int)($_POST['request_limit'] ?? DEFAULT_RATE_LIMIT));
            $expiresAt = $_POST['expires_at'] ?? null;
            $domains = array_filter(array_map('trim', explode("\n", $_POST['domains'] ?? '')));

            if (empty($appName)) {
                Helpers::setFlash('danger', 'Nama aplikasi harus diisi.');
            } else {
                try {
                    $apiKey = Security::generateApiKey();
                    $apiKeyHash = Security::hashApiKey($apiKey);

                    $pdo->beginTransaction();

                    $stmt = $pdo->prepare("
                        INSERT INTO api_keys (user_id, api_key_hash, app_name, description, request_limit, expires_at, created_at)
                        VALUES (:uid, :hash, :app, :desc, :limit, :expires, NOW())
                    ");
                    $stmt->execute([
                        ':uid'     => $user['id'],
                        ':hash'    => $apiKeyHash,
                        ':app'     => $appName,
                        ':desc'    => $description,
                        ':limit'   => $requestLimit,
                        ':expires' => $expiresAt ?: null,
                    ]);
                    $keyId = (int)$pdo->lastInsertId();

                    // Add domains
                    if (!empty($domains)) {
                        $domStmt = $pdo->prepare("INSERT INTO api_domains (api_key_id, domain, is_active, created_at) VALUES (:kid, :domain, 1, NOW())");
                        foreach ($domains as $domain) {
                            $domain = Security::sanitize($domain, 'string');
                            if (!empty($domain)) {
                                $domStmt->execute([':kid' => $keyId, ':domain' => $domain]);
                            }
                        }
                    }

                    $pdo->commit();

                    Helpers::logSecurityEvent('api_key_created', 'low', $keyId, $user['id'], "API Key dibuat: {$appName}");

                    // Set flash with API key (shown only once!)
                    $_SESSION['new_api_key'] = $apiKey;
                    $_SESSION['new_api_key_id'] = $keyId;
                    Helpers::setFlash('success', 'API Key berhasil dibuat!');

                } catch (Exception $e) {
                    $pdo->rollBack();
                    Helpers::setFlash('danger', 'Gagal membuat API Key: ' . $e->getMessage());
                }
            }
            break;

        case 'delete_key':
            $keyId = (int)($_POST['key_id'] ?? 0);
            if ($keyId > 0) {
                $stmt = $pdo->prepare("SELECT * FROM api_keys WHERE id = :id");
                $stmt->execute([':id' => $keyId]);
                $key = $stmt->fetch();

                if ($key && ($user['role'] === 'admin' || $key['user_id'] === $user['id'])) {
                    $stmt = $pdo->prepare("DELETE FROM api_keys WHERE id = :id");
                    $stmt->execute([':id' => $keyId]);
                    Helpers::logSecurityEvent('api_key_deleted', 'medium', $keyId, $user['id'], "API Key dihapus: {$key['app_name']}");
                    Helpers::setFlash('success', 'API Key berhasil dihapus.');
                } else {
                    Helpers::setFlash('danger', 'Tidak memiliki akses untuk menghapus API Key ini.');
                }
            }
            break;

        case 'toggle_key':
            $keyId = (int)($_POST['key_id'] ?? 0);
            $isActive = (int)($_POST['is_active'] ?? 0);
            if ($keyId > 0) {
                // Cek kepemilikan sebelum toggle
                $stmt = $pdo->prepare("SELECT user_id FROM api_keys WHERE id = :id");
                $stmt->execute([':id' => $keyId]);
                $keyOwner = $stmt->fetch();
                if ($keyOwner && ($user['role'] === 'admin' || $keyOwner['user_id'] === $user['id'])) {
                    $stmt = $pdo->prepare("UPDATE api_keys SET is_active = :active WHERE id = :id");
                    $stmt->execute([':active' => $isActive, ':id' => $keyId]);
                    Helpers::setFlash('success', 'Status API Key berhasil diubah.');
                } else {
                    Helpers::setFlash('danger', 'Tidak memiliki akses untuk mengubah API Key ini.');
                }
            }
            break;

        case 'add_domain':
            $keyId = (int)($_POST['key_id'] ?? 0);
            $domain = Security::sanitize($_POST['domain'] ?? '', 'string');
            if ($keyId > 0 && !empty($domain)) {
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
            $domainId = (int)($_POST['domain_id'] ?? 0);
            if ($domainId > 0) {
                $stmt = $pdo->prepare("DELETE FROM api_domains WHERE id = :id");
                $stmt->execute([':id' => $domainId]);
                Helpers::setFlash('success', 'Domain berhasil dihapus.');
            }
            break;
    }

    header('Location: api-keys.php');
    exit;
}

// Ambil daftar API Keys
if ($user['role'] === 'admin') {
    $stmt = $pdo->prepare("
        SELECT ak.*, au.username, au.nama_lengkap
        FROM api_keys ak
        JOIN api_users au ON ak.user_id = au.id
        ORDER BY ak.created_at DESC
    ");
} else {
    $stmt = $pdo->prepare("
        SELECT ak.*, au.username, au.nama_lengkap
        FROM api_keys ak
        JOIN api_users au ON ak.user_id = au.id
        WHERE ak.user_id = :uid
        ORDER BY ak.created_at DESC
    ");
    $stmt->bindValue(':uid', $user['id'], PDO::PARAM_INT);
}
$stmt->execute();
$apiKeys = $stmt->fetchAll();

// Cek apakah ada API Key baru yang ditampilkan
$newApiKey = $_SESSION['new_api_key'] ?? null;
$newApiKeyId = $_SESSION['new_api_key_id'] ?? null;
unset($_SESSION['new_api_key'], $_SESSION['new_api_key_id']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>API Keys - <?= Security::escape(APP_NAME) ?></title>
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
                <h2 style="font-size:1.125rem;font-weight:600;">🔑 API Keys</h2>
            </div>
            <div class="topbar-right">
                <button class="btn btn-primary btn-sm" onclick="App.openModal('modal-create-key')">
                    + Buat API Key Baru
                </button>
            </div>
        </div>

        <div class="content">
            <?= Helpers::breadcrumb('API Keys') ?>

            <?php if ($flash): ?>
                <div class="alert alert-<?= Security::escape($flash['type']) ?>" data-auto-dismiss>
                    <span class="alert-icon"><?= $flash['type'] === 'success' ? '&#10003;' : '&#9888;' ?></span>
                    <span><?= Security::escape($flash['message']) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($newApiKey): ?>
            <div class="alert alert-warning">
                <span class="alert-icon">&#9888;</span>
                <div>
                    <strong>API Key Baru (Simpan dengan aman!):</strong>
                    <div class="api-key-display mt-1">
                        <span id="new-api-key-text"><?= Security::escape($newApiKey) ?></span>
                        <button class="btn btn-sm btn-secondary copy-btn" data-copy="#new-api-key-text" style="font-size:.75rem;">Salin</button>
                    </div>
                    <p class="mt-1" style="font-size:.8125rem;color:#92400e;">
                        ⚠️ API Key ini hanya ditampilkan sekali. Simpan sekarang karena tidak akan bisa dilihat lagi.
                    </p>
                </div>
            </div>
            <?php endif; ?>

            <!-- API Keys Table -->
            <div class="card">
                <div class="card-header">
                    <h3>Daftar API Keys (<?= count($apiKeys) ?>)</h3>
                </div>
                <div class="card-body" style="padding:0;">
                    <?php if (empty($apiKeys)): ?>
                        <div class="empty-state">
                            <div class="empty-state-icon">🔑</div>
                            <h3>Belum Ada API Key</h3>
                            <p>Buat API Key pertama Anda untuk mulai mengakses data melalui API.</p>
                            <button class="btn btn-primary" onclick="App.openModal('modal-create-key')">+ Buat API Key</button>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Aplikasi</th>
                                        <?php if ($user['role'] === 'admin'): ?><th>Pemilik</th><?php endif; ?>
                                        <th>Rate Limit</th>
                                        <th>Request</th>
                                        <th>Status</th>
                                        <th>Dibuat</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($apiKeys as $key): ?>
                                    <tr>
                                        <td>#<?= $key['id'] ?></td>
                                        <td>
                                            <strong><?= Security::escape($key['app_name']) ?></strong>
                                            <?php if ($key['description']): ?>
                                                <br><span class="text-muted" style="font-size:.75rem;"><?= Security::escape(Helpers::truncate($key['description'], 50)) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <?php if ($user['role'] === 'admin'): ?>
                                        <td><?= Security::escape($key['nama_lengkap'] ?? $key['username']) ?></td>
                                        <?php endif; ?>
                                        <td><?= Helpers::formatNumber($key['request_limit']) ?>/jam</td>
                                        <td><?= Helpers::formatNumber($key['request_count']) ?></td>
                                        <td>
                                            <?php if ($key['is_active']): ?>
                                                <span class="badge badge-success">Aktif</span>
                                            <?php else: ?>
                                                <span class="badge badge-danger">Nonaktif</span>
                                            <?php endif; ?>
                                            <?php if ($key['expires_at'] && strtotime($key['expires_at']) < time()): ?>
                                                <br><span class="badge badge-warning">Expired</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="font-size:.75rem;"><?= Helpers::formatDate($key['created_at'], 'd M Y') ?></td>
                                        <td>
                                            <div class="actions">
                                                <a href="api-key-detail.php?id=<?= $key['id'] ?>" class="btn btn-outline btn-sm" data-tooltip="Detail">👁️</a>
                                                <form method="POST" style="display:inline;" data-confirm-delete="Yakin ingin menghapus API Key ini?">
                                                    <input type="hidden" name="action" value="delete_key">
                                                    <input type="hidden" name="key_id" value="<?= $key['id'] ?>">
                                                    <button type="submit" class="btn btn-ghost btn-sm text-danger" data-tooltip="Hapus">🗑️</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Buat API Key Baru -->
<div class="modal-overlay" id="modal-create-key" style="display:none;">
    <div class="modal" style="max-width:600px;">
        <div class="modal-header">
            <h3>🔑 Buat API Key Baru</h3>
            <button class="modal-close" onclick="App.closeModal('modal-create-key')">&times;</button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <input type="hidden" name="action" value="create_key">

                <div class="form-group">
                    <label class="form-label">Nama Aplikasi <span class="required">*</span></label>
                    <input type="text" name="app_name" class="form-control" required placeholder="contoh: Aplikasi Humas Sekolah">
                    <span class="form-hint">Nama aplikasi atau layanan yang akan menggunakan API Key ini</span>
                </div>

                <div class="form-group">
                    <label class="form-label">Deskripsi</label>
                    <textarea name="description" class="form-control" rows="2" placeholder="Jelaskan kegunaan API Key ini..."></textarea>
                </div>

                <div class="form-group">
                    <label class="form-label">Rate Limit (request/jam)</label>
                    <input type="number" name="request_limit" class="form-control" value="<?= DEFAULT_RATE_LIMIT ?>" min="1" max="100000">
                    <span class="form-hint">Jumlah maksimal request per jam. Default: <?= DEFAULT_RATE_LIMIT ?></span>
                </div>

                <div class="form-group">
                    <label class="form-label">Masa Berlaku</label>
                    <input type="datetime-local" name="expires_at" class="form-control">
                    <span class="form-hint">Kosongkan jika tidak ada batas waktu (recommended)</span>
                </div>

                <div class="form-group">
                    <label class="form-label">Domain yang Diizinkan</label>
                    <textarea name="domains" class="form-control" rows="3" placeholder="localhost&#10;example.com&#10;*.subdomain.com"></textarea>
                    <span class="form-hint">Satu domain per baris. Gunakan * untuk wildcard. Kosongkan untuk mengizinkan semua domain.</span>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="App.closeModal('modal-create-key')">Batal</button>
                <button type="submit" class="btn btn-primary">Buat API Key</button>
            </div>
        </form>
    </div>
</div>

<script src="../assets/js/app.js"></script>
</body>
</html>
