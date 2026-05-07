<?php
/**
 * Tables Management Page
 * Daftar tabel yang dibuat user, dengan opsi create/edit/delete
 */
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/Security.php';
require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Csrf.php';
require_once __DIR__ . '/../includes/Helpers.php';
require_once __DIR__ . '/../includes/TableManager.php';

Auth::requireLogin(['admin', 'developer']);
$user = Auth::getCurrentUser();

$pdo = Database::getInstance();
$tableManager = new TableManager();
$flash = Helpers::getFlash();

// Proses delete table
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_table') {
    $tableName = Security::sanitize($_POST['table_name'] ?? '', 'tablename');
    $confirm = $_POST['confirm'] ?? '';

    if ($confirm === 'yes' && !empty($tableName) && Security::validateTableName($tableName)) {
        $result = $tableManager->dropTable($tableName);
        if ($result['success']) {
            Helpers::logSecurityEvent('table_dropped', 'high', null, $user['id'], "Tabel dihapus: {$tableName}");
            Helpers::setFlash('success', $result['message']);
        } else {
            Helpers::setFlash('danger', $result['message']);
        }
    } else {
        Helpers::setFlash('danger', 'Konfirmasi penghapusan diperlukan.');
    }
    header('Location: tables.php');
    exit;
}

// Ambil daftar tabel
$userTables = $tableManager->getUserTables();

// Enrich with attribute data
foreach ($userTables as &$table) {
    $attrs = $tableManager->getAttributes($table['name']);
    $table['attributes'] = $attrs;
    $table['attributes_count'] = count($attrs);
}
unset($table);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tabel Data - <?= Security::escape(APP_NAME) ?></title>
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
                <h2 style="font-size:1.125rem;font-weight:600;">🗂️ Tabel Data</h2>
            </div>
            <div class="topbar-right">
                <a href="table-create.php" class="btn btn-primary btn-sm">+ Buat Tabel Baru</a>
            </div>
        </div>

        <div class="content">
            <?= Helpers::breadcrumb('Tabel Data') ?>

            <?php if ($flash): ?>
                <div class="alert alert-<?= Security::escape($flash['type']) ?>" data-auto-dismiss>
                    <span class="alert-icon"><?= $flash['type'] === 'success' ? '&#10003;' : '&#9888;' ?></span>
                    <span><?= Security::escape($flash['message']) ?></span>
                </div>
            <?php endif; ?>

            <div class="card">
                <div class="card-header">
                    <h3>Daftar Tabel Data (<?= count($userTables) ?>)</h3>
                </div>
                <div class="card-body" style="padding:0;">
                    <?php if (empty($userTables)): ?>
                        <div class="empty-state">
                            <div class="empty-state-icon">🗂️</div>
                            <h3>Belum Ada Tabel</h3>
                            <p>Buat tabel pertama untuk menyimpan data API Anda. Anda dapat menentukan kolom, tipe data, foreign key, dan index.</p>
                            <a href="table-create.php" class="btn btn-primary">+ Buat Tabel Baru</a>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Nama Tabel</th>
                                        <th>Jumlah Kolom</th>
                                        <th>Jumlah Data</th>
                                        <th>Dibuat</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($userTables as $table): ?>
                                    <tr>
                                        <td>
                                            <strong><code><?= Security::escape($table['name']) ?></code></strong>
                                        </td>
                                        <td><?= $table['attributes_count'] ?> kolom</td>
                                        <td><?= Helpers::formatNumber($table['row_count']) ?> record</td>
                                        <td style="font-size:.75rem;"><?= Helpers::formatDate($table['attributes'][0]['created_at'] ?? '', 'd M Y') ?></td>
                                        <td>
                                            <div class="actions">
                                                <a href="table-data.php?table=<?= Security::escapeAttr($table['name']) ?>" class="btn btn-outline btn-sm" data-tooltip="Lihat Data">👁️</a>
                                                <a href="table-form.php?table=<?= Security::escapeAttr($table['name']) ?>" class="btn btn-success btn-sm" data-tooltip="Isi Data">✏️</a>
                                                <a href="table-edit.php?table=<?= Security::escapeAttr($table['name']) ?>" class="btn btn-warning btn-sm" data-tooltip="Edit Struktur">⚙️</a>
                                                <form method="POST" style="display:inline;" data-confirm-delete="Yakin ingin menghapus tabel '<?= Security::escape($table['name']) ?>'? Semua data akan hilang permanen!">
                                                    <input type="hidden" name="action" value="delete_table">
                                                    <input type="hidden" name="table_name" value="<?= Security::escapeAttr($table['name']) ?>">
                                                    <input type="hidden" name="confirm" value="yes">
                                                    <button type="submit" class="btn btn-ghost btn-sm text-danger" data-tooltip="Hapus Tabel">🗑️</button>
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

            <!-- Info Box -->
            <div class="alert alert-info mt-2">
                <span class="alert-icon">&#8505;</span>
                <div>
                    <strong>Panduan Tabel Data:</strong>
                    <ul style="margin:.5rem 0 0 1.25rem;font-size:.875rem;">
                        <li><strong>Buat Tabel</strong> - Definisikan nama tabel, kolom, tipe data, foreign key, dan index</li>
                        <li><strong>Isi Data</strong> - Gunakan form modern untuk mengisi data ke tabel</li>
                        <li><strong>Akses via API</strong> - Semua tabel hanya bisa diakses melalui API Key yang valid</li>
                        <li><strong>Hati-hati!</strong> - Menghapus tabel akan menghapus semua data secara permanen</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="../assets/js/app.js"></script>
</body>
</html>
