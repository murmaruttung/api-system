<?php
/**
 * Table Data View Page
 * Melihat data dalam tabel dengan paginasi, pencarian, edit, dan hapus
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

$tableName = Security::sanitize($_GET['table'] ?? '', 'tablename');
if (empty($tableName) || !Security::validateTableName($tableName)) {
    Helpers::setFlash('danger', 'Nama tabel tidak valid.');
    header('Location: tables.php');
    exit;
}

$tableManager = new TableManager();

if (!$tableManager->tableExists($tableName)) {
    Helpers::setFlash('danger', "Tabel '{$tableName}' tidak ditemukan.");
    header('Location: tables.php');
    exit;
}

$tableInfo = $tableManager->getTableInfo($tableName);
$pdo = Database::getInstance();
$flash = Helpers::getFlash();

// Proses delete record
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_record') {
    $recordId = (int)($_POST['record_id'] ?? 0);
    if ($recordId > 0) {
        try {
            // Check soft delete
            $hasSoftDelete = false;
            foreach ($tableInfo['columns'] as $col) {
                if ($col['Field'] === 'deleted_at') { $hasSoftDelete = true; break; }
            }

            if ($hasSoftDelete) {
                $stmt = $pdo->prepare("UPDATE `{$tableName}` SET deleted_at = NOW() WHERE id = :id");
            } else {
                $stmt = $pdo->prepare("DELETE FROM `{$tableName}` WHERE id = :id");
            }
            $stmt->execute([':id' => $recordId]);
            Helpers::setFlash('success', 'Data berhasil dihapus.');
        } catch (Exception $e) {
            Helpers::setFlash('danger', 'Gagal menghapus data: ' . $e->getMessage());
        }
    }
    header("Location: table-data.php?table=" . urlencode($tableName));
    exit;
}

// Pagination
$pagination = Helpers::getPagination();

// Search
$searchWhere = '';
$searchParams = [];
$searchField = Security::sanitize($_GET['search_field'] ?? '', 'tablename');
$searchValue = $_GET['search'] ?? '';

if ($searchValue && $searchField && Security::validateColumnName($searchField)) {
    $searchWhere = "WHERE `{$searchField}` LIKE :search";
    $searchParams[':search'] = '%' . $searchValue . '%';
}

// Soft delete filter - hanya tampilkan yang belum dihapus
foreach ($tableInfo['columns'] as $col) {
    if ($col['Field'] === 'deleted_at') {
        $searchWhere .= ($searchWhere ? ' AND ' : 'WHERE ') . 'deleted_at IS NULL';
        break;
    }
}

// Count total
$countSql = "SELECT COUNT(*) FROM `{$tableName}` {$searchWhere}";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($searchParams);
$total = (int)$countStmt->fetchColumn();

// Fetch data
$orderBy = Security::validateColumnName($_GET['sort_by'] ?? 'id') ? $_GET['sort_by'] : 'id';
$orderDir = in_array(strtoupper($_GET['sort_dir'] ?? 'DESC'), ['ASC', 'DESC']) ? strtoupper($_GET['sort_dir'] ?? 'DESC') : 'DESC';

$dataSql = "SELECT * FROM `{$tableName}` {$searchWhere} ORDER BY `{$orderBy}` {$orderDir} LIMIT :limit OFFSET :offset";
$dataStmt = $pdo->prepare($dataSql);
foreach ($searchParams as $key => $value) {
    $dataStmt->bindValue($key, $value);
}
$dataStmt->bindValue(':limit', $pagination['per_page'], PDO::PARAM_INT);
$dataStmt->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
$dataStmt->execute();
$records = $dataStmt->fetchAll();

// Get searchable columns
$searchableColumns = [];
foreach ($tableInfo['columns'] as $col) {
    $type = strtoupper($col['Type']);
    if (str_contains($type, 'VARCHAR') || str_contains($type, 'TEXT') || str_contains($type, 'CHAR')) {
        $searchableColumns[] = $col['Field'];
    }
}

// Get display columns (skip system columns)
$displayColumns = [];
foreach ($tableInfo['columns'] as $col) {
    if (!in_array($col['Field'], ['created_at', 'updated_at', 'deleted_at'])) {
        $displayColumns[] = $col['Field'];
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data <?= Security::escape($tableName) ?> - <?= Security::escape(APP_NAME) ?></title>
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
                <h2 style="font-size:1.125rem;font-weight:600;">👁️ Data: <code><?= Security::escape($tableName) ?></code></h2>
            </div>
            <div class="topbar-right">
                <a href="table-form.php?table=<?= Security::escapeAttr($tableName) ?>" class="btn btn-primary btn-sm">+ Tambah Data</a>
                <a href="table-edit.php?table=<?= Security::escapeAttr($tableName) ?>" class="btn btn-ghost btn-sm">⚙️ Struktur</a>
                <a href="tables.php" class="btn btn-ghost btn-sm">← Kembali</a>
            </div>
        </div>

        <div class="content">
            <?= Helpers::breadcrumb("Data: {$tableName}", ['Tabel Data' => 'tables.php']) ?>

            <?php if ($flash): ?>
                <div class="alert alert-<?= Security::escape($flash['type']) ?>" data-auto-dismiss>
                    <span class="alert-icon"><?= $flash['type'] === 'success' ? '&#10003;' : '&#9888;' ?></span>
                    <span><?= Security::escape($flash['message']) ?></span>
                </div>
            <?php endif; ?>

            <!-- Search & Stats -->
            <div class="card mb-2">
                <div class="card-body" style="padding:.75rem 1.25rem;">
                    <div class="d-flex items-center justify-between flex-wrap gap-1">
                        <div class="d-flex items-center gap-1">
                            <span class="badge badge-primary"><?= Helpers::formatNumber($total) ?> data</span>
                            <span class="text-muted" style="font-size:.8125rem;">dari tabel <code><?= Security::escape($tableName) ?></code></span>
                        </div>
                        <form method="GET" class="d-flex gap-1">
                            <input type="hidden" name="table" value="<?= Security::escapeAttr($tableName) ?>">
                            <?php if (!empty($searchableColumns)): ?>
                            <select name="search_field" class="form-control" style="width:auto;font-size:.8125rem;padding:.375rem .5rem;">
                                <option value="">Cari di kolom...</option>
                                <?php foreach ($searchableColumns as $sc): ?>
                                    <option value="<?= Security::escapeAttr($sc) ?>" <?= $searchField === $sc ? 'selected' : '' ?>><?= Security::escape($sc) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" name="search" class="form-control" value="<?= Security::escapeAttr($searchValue) ?>" placeholder="Kata kunci..." style="font-size:.8125rem;padding:.375rem .5rem;width:200px;">
                            <button type="submit" class="btn btn-primary btn-sm">Cari</button>
                            <?php if ($searchValue): ?>
                                <a href="?table=<?= Security::escapeAttr($tableName) ?>" class="btn btn-ghost btn-sm">Reset</a>
                            <?php endif; ?>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Data Table -->
            <div class="card">
                <div class="card-body" style="padding:0;">
                    <?php if (empty($records)): ?>
                        <div class="empty-state">
                            <div class="empty-state-icon">📭</div>
                            <h3>Belum Ada Data</h3>
                            <p>Mulai isi data ke tabel <code><?= Security::escape($tableName) ?></code></p>
                            <a href="table-form.php?table=<?= Security::escapeAttr($tableName) ?>" class="btn btn-primary">+ Tambah Data</a>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <?php foreach ($displayColumns as $col): ?>
                                        <th>
                                            <a href="?table=<?= Security::escapeAttr($tableName) ?>&sort_by=<?= Security::escapeAttr($col) ?>&sort_dir=<?= $orderBy === $col && $orderDir === 'ASC' ? 'DESC' : 'ASC' ?>&search_field=<?= Security::escapeAttr($searchField) ?>&search=<?= Security::escapeAttr($searchValue) ?>" style="color:inherit;">
                                                <?= Security::escape($col) ?>
                                                <?php if ($orderBy === $col): ?>
                                                    <span style="font-size:.625rem;"><?= $orderDir === 'ASC' ? '▲' : '▼' ?></span>
                                                <?php endif; ?>
                                            </a>
                                        </th>
                                        <?php endforeach; ?>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($records as $record): ?>
                                    <tr>
                                        <?php foreach ($displayColumns as $col): ?>
                                        <td>
                                            <?php
                                            $val = $record[$col] ?? '';
                                            $type = '';
                                            foreach ($tableInfo['columns'] as $c) {
                                                if ($c['Field'] === $col) { $type = strtoupper($c['Type']); break; }
                                            }

                                            if ($col === 'id') {
                                                echo '<span class="badge badge-secondary">#' . (int)$val . '</span>';
                                            } elseif ($type === 'BOOLEAN' || $type === 'TINYINT(1)') {
                                                echo $val ? '<span class="badge badge-success">Ya</span>' : '<span class="badge badge-secondary">Tidak</span>';
                                            } elseif (str_contains($type, 'TEXT')) {
                                                echo Security::escape(Helpers::truncate((string)$val, 60));
                                            } else {
                                                echo Security::escape(Helpers::truncate((string)$val, 80));
                                            }
                                            ?>
                                        </td>
                                        <?php endforeach; ?>
                                        <td>
                                            <div class="actions">
                                                <a href="table-form.php?table=<?= Security::escapeAttr($tableName) ?>&edit=<?= (int)$record['id'] ?>" class="btn btn-outline btn-sm" data-tooltip="Edit">✏️</a>
                                                <form method="POST" style="display:inline;" data-confirm-delete="Yakin ingin menghapus data #<?= (int)$record['id'] ?>?">
                                                    <input type="hidden" name="action" value="delete_record">
                                                    <input type="hidden" name="record_id" value="<?= (int)$record['id'] ?>">
                                                    <button type="submit" class="btn btn-ghost btn-sm text-danger" data-tooltip="Hapus">🗑️</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Pagination -->
                        <?php
                        $totalPages = (int)ceil($total / $pagination['per_page']);
                        if ($totalPages > 1):
                        ?>
                        <div class="card-footer">
                            <div class="pagination" style="margin:0;">
                                <?php if ($pagination['page'] > 1): ?>
                                <a href="?table=<?= Security::escapeAttr($tableName) ?>&page=<?= $pagination['page'] - 1 ?>&search_field=<?= Security::escapeAttr($searchField) ?>&search=<?= Security::escapeAttr($searchValue) ?>">&laquo;</a>
                                <?php endif; ?>

                                <?php for ($i = max(1, $pagination['page'] - 3); $i <= min($totalPages, $pagination['page'] + 3); $i++): ?>
                                <a href="?table=<?= Security::escapeAttr($tableName) ?>&page=<?= $i ?>&search_field=<?= Security::escapeAttr($searchField) ?>&search=<?= Security::escapeAttr($searchValue) ?>" class="<?= $i === $pagination['page'] ? 'active' : '' ?>">
                                    <?= $i ?>
                                </a>
                                <?php endfor; ?>

                                <?php if ($pagination['page'] < $totalPages): ?>
                                <a href="?table=<?= Security::escapeAttr($tableName) ?>&page=<?= $pagination['page'] + 1 ?>&search_field=<?= Security::escapeAttr($searchField) ?>&search=<?= Security::escapeAttr($searchValue) ?>">&raquo;</a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="../assets/js/app.js"></script>
</body>
</html>
