<?php
/**
 * Table Edit Page
 * Mengedit struktur tabel yang sudah ada (alter table)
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
$attributes = $tableManager->getAttributes($tableName);
$flash = Helpers::getFlash();

// Proses alter table
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['form_action'] ?? '';

    switch ($action) {
        case 'add_column':
            $newAttr = [
                'attribute_key'  => Security::sanitize($_POST['new_column_name'] ?? '', 'tablename'),
                'column_type'    => strtoupper($_POST['new_column_type'] ?? 'VARCHAR'),
                'column_length'  => $_POST['new_column_length'] ?? null,
                'is_required'    => !empty($_POST['new_is_required']),
                'is_unique'      => !empty($_POST['new_is_unique']),
                'is_unsigned'    => !empty($_POST['new_is_unsigned']),
                'default_value'  => $_POST['new_default_value'] ?? null,
                'description'    => $_POST['new_description'] ?? null,
                'display_name'   => $_POST['new_display_name'] ?? $_POST['new_column_name'] ?? '',
            ];

            $result = $tableManager->alterTable($tableName, [
                ['action' => 'add_column', 'column' => $newAttr]
            ]);

            if ($result['success']) {
                // Add to api_attributes
                $tableManager->saveAttributes($tableName, array_merge($attributes, [$newAttr]));
                Helpers::setFlash('success', "Kolom '{$newAttr['attribute_key']}' berhasil ditambahkan.");
            } else {
                Helpers::setFlash('danger', $result['message']);
            }
            break;

        case 'drop_column':
            $colName = Security::sanitize($_POST['column_name'] ?? '', 'tablename');
            if (!empty($colName) && Security::validateColumnName($colName)) {
                $result = $tableManager->alterTable($tableName, [
                    ['action' => 'drop_column', 'column_name' => $colName]
                ]);
                if ($result['success']) {
                    // Hapus atribut metadata yang sudah tidak valid
                    $currentAttrs = $tableManager->getAttributes($tableName);
                    $updatedAttrs = array_filter($currentAttrs, function($a) use ($colName) {
                        return $a['attribute_key'] !== $colName;
                    });
                    $tableManager->saveAttributes($tableName, array_values($updatedAttrs));
                    Helpers::setFlash('success', "Kolom '{$colName}' berhasil dihapus.");
                } else {
                    Helpers::setFlash('danger', $result['message']);
                }
            }
            break;

        case 'add_fk':
            $fk = [
                'column'           => Security::sanitize($_POST['fk_column'] ?? '', 'tablename'),
                'reference_table'  => Security::sanitize($_POST['fk_ref_table'] ?? '', 'tablename'),
                'reference_column' => Security::sanitize($_POST['fk_ref_column'] ?? 'id', 'tablename'),
                'name'             => Security::sanitize($_POST['fk_name'] ?? '', 'tablename'),
                'on_delete'        => $_POST['fk_on_delete'] ?? 'RESTRICT',
                'on_update'        => $_POST['fk_on_update'] ?? 'RESTRICT',
            ];

            if (!empty($fk['column']) && !empty($fk['reference_table'])) {
                $result = $tableManager->alterTable($tableName, [
                    ['action' => 'add_foreign_key', 'foreign_key' => $fk]
                ]);
                if ($result['success']) {
                    Helpers::setFlash('success', 'Foreign key berhasil ditambahkan.');
                } else {
                    Helpers::setFlash('danger', $result['message']);
                }
            }
            break;

        case 'drop_fk':
            $fkName = Security::sanitize($_POST['fk_name'] ?? '', 'tablename');
            if (!empty($fkName)) {
                $result = $tableManager->alterTable($tableName, [
                    ['action' => 'drop_foreign_key', 'fk_name' => $fkName]
                ]);
                if ($result['success']) {
                    Helpers::setFlash('success', 'Foreign key berhasil dihapus.');
                } else {
                    Helpers::setFlash('danger', $result['message']);
                }
            }
            break;

        case 'add_index':
            $idx = [
                'name'    => Security::sanitize($_POST['idx_name'] ?? '', 'tablename'),
                'type'    => strtoupper($_POST['idx_type'] ?? 'INDEX'),
                'columns' => array_map('trim', explode(',', $_POST['idx_columns'] ?? '')),
            ];
            if (!empty($idx['columns'][0])) {
                $result = $tableManager->alterTable($tableName, [
                    ['action' => 'add_index', 'index' => $idx]
                ]);
                if ($result['success']) {
                    Helpers::setFlash('success', 'Index berhasil ditambahkan.');
                } else {
                    Helpers::setFlash('danger', $result['message']);
                }
            }
            break;

        case 'drop_index':
            $idxName = Security::sanitize($_POST['index_name'] ?? '', 'tablename');
            if (!empty($idxName)) {
                $result = $tableManager->alterTable($tableName, [
                    ['action' => 'drop_index', 'index_name' => $idxName]
                ]);
                if ($result['success']) {
                    Helpers::setFlash('success', 'Index berhasil dihapus.');
                } else {
                    Helpers::setFlash('danger', $result['message']);
                }
            }
            break;
    }

    header("Location: table-edit.php?table=" . urlencode($tableName));
    exit;
}

// Refresh info
$tableInfo = $tableManager->getTableInfo($tableName);
$attributes = $tableManager->getAttributes($tableName);
$userTables = $tableManager->getUserTables();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Tabel <?= Security::escape($tableName) ?> - <?= Security::escape(APP_NAME) ?></title>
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
                <h2 style="font-size:1.125rem;font-weight:600;">⚙️ Edit Tabel: <code><?= Security::escape($tableName) ?></code></h2>
            </div>
            <div class="topbar-right">
                <a href="table-form.php?table=<?= Security::escapeAttr($tableName) ?>" class="btn btn-success btn-sm">✏️ Isi Data</a>
                <a href="table-data.php?table=<?= Security::escapeAttr($tableName) ?>" class="btn btn-outline btn-sm">👁️ Lihat Data</a>
                <a href="tables.php" class="btn btn-ghost btn-sm">← Kembali</a>
            </div>
        </div>

        <div class="content">
            <?= Helpers::breadcrumb("Edit: {$tableName}", ['Tabel Data' => 'tables.php']) ?>

            <?php if ($flash): ?>
                <div class="alert alert-<?= Security::escape($flash['type']) ?>" data-auto-dismiss>
                    <span class="alert-icon"><?= $flash['type'] === 'success' ? '&#10003;' : '&#9888;' ?></span>
                    <span><?= Security::escape($flash['message']) ?></span>
                </div>
            <?php endif; ?>

            <!-- Struktur Kolom -->
            <div class="card mb-2">
                <div class="card-header">
                    <h3>📋 Kolom Tabel (<?= count($tableInfo['columns']) ?> kolom)</h3>
                    <button class="btn btn-primary btn-sm" onclick="App.openModal('modal-add-column')">+ Tambah Kolom</button>
                </div>
                <div class="card-body" style="padding:0;">
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Nama</th>
                                    <th>Tipe</th>
                                    <th>Null</th>
                                    <th>Key</th>
                                    <th>Default</th>
                                    <th>Extra</th>
                                    <th>Keterangan</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($tableInfo['columns'] as $col): ?>
                                <tr>
                                    <td><code><?= Security::escape($col['Field']) ?></code></td>
                                    <td><span class="badge badge-info"><?= Security::escape($col['Type']) ?></span></td>
                                    <td><?= $col['Null'] === 'YES' ? '<span class="text-muted">YES</span>' : '<span class="badge badge-warning">NO</span>' ?></td>
                                    <td>
                                        <?php if ($col['Key'] === 'PRI'): ?><span class="badge badge-primary">PK</span>
                                        <?php elseif ($col['Key'] === 'UNI'): ?><span class="badge badge-success">UNI</span>
                                        <?php elseif ($col['Key'] === 'MUL'): ?><span class="badge badge-secondary">IDX</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="font-mono" style="font-size:.75rem;"><?= $col['Default'] !== null ? Security::escape($col['Default']) : '<em class="text-muted">NULL</em>' ?></td>
                                    <td style="font-size:.75rem;"><?= Security::escape($col['Extra']) ?></td>
                                    <td style="font-size:.75rem;"><?= Security::escape($col['Comment'] ?? '-') ?></td>
                                    <td>
                                        <?php if ($col['Key'] !== 'PRI'): ?>
                                        <form method="POST" style="display:inline;" data-confirm-delete="Yakin ingin menghapus kolom '<?= Security::escape($col['Field']) ?>'? Data pada kolom ini akan hilang!">
                                            <input type="hidden" name="form_action" value="drop_column">
                                            <input type="hidden" name="column_name" value="<?= Security::escapeAttr($col['Field']) ?>">
                                            <button type="submit" class="btn btn-ghost btn-sm text-danger" data-tooltip="Hapus Kolom">🗑️</button>
                                        </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Foreign Keys -->
            <div class="card mb-2">
                <div class="card-header">
                    <h3>🔗 Foreign Keys (<?= count($tableInfo['foreign_keys']) ?>)</h3>
                    <button class="btn btn-outline btn-sm" onclick="App.openModal('modal-add-fk')">+ Tambah FK</button>
                </div>
                <div class="card-body" style="padding:0;">
                    <?php if (empty($tableInfo['foreign_keys'])): ?>
                        <div class="empty-state" style="padding:1.5rem;">
                            <p class="text-muted">Tidak ada foreign key.</p>
                        </div>
                    <?php else: ?>
                        <table class="table">
                            <thead><tr><th>Nama</th><th>Kolom</th><th>Referensi</th><th>ON DELETE</th><th>ON UPDATE</th><th>Aksi</th></tr></thead>
                            <tbody>
                                <?php foreach ($tableInfo['foreign_keys'] as $fk): ?>
                                <tr>
                                    <td><code><?= Security::escape($fk['CONSTRAINT_NAME']) ?></code></td>
                                    <td><?= Security::escape($fk['COLUMN_NAME']) ?></td>
                                    <td><code><?= Security::escape($fk['REFERENCED_TABLE_NAME']) ?>.<?= Security::escape($fk['REFERENCED_COLUMN_NAME']) ?></code></td>
                                    <td><span class="badge badge-secondary"><?= Security::escape($fk['DELETE_RULE']) ?></span></td>
                                    <td><span class="badge badge-secondary"><?= Security::escape($fk['UPDATE_RULE']) ?></span></td>
                                    <td>
                                        <form method="POST" style="display:inline;" data-confirm-delete="Hapus foreign key ini?">
                                            <input type="hidden" name="form_action" value="drop_fk">
                                            <input type="hidden" name="fk_name" value="<?= Security::escapeAttr($fk['CONSTRAINT_NAME']) ?>">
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

            <!-- Indexes -->
            <div class="card mb-2">
                <div class="card-header">
                    <h3>📊 Index (<?= count($tableInfo['indexes']) ?>)</h3>
                    <button class="btn btn-outline btn-sm" onclick="App.openModal('modal-add-index')">+ Tambah Index</button>
                </div>
                <div class="card-body" style="padding:0;">
                    <?php if (empty($tableInfo['indexes'])): ?>
                        <div class="empty-state" style="padding:1.5rem;">
                            <p class="text-muted">Tidak ada index tambahan.</p>
                        </div>
                    <?php else: ?>
                        <table class="table">
                            <thead><tr><th>Nama</th><th>Tipe</th><th>Kolom</th><th>Unik</th><th>Aksi</th></tr></thead>
                            <tbody>
                                <?php foreach ($tableInfo['indexes'] as $idx): ?>
                                <tr>
                                    <td><code><?= Security::escape($idx['name']) ?></code></td>
                                    <td><span class="badge badge-info"><?= Security::escape($idx['type']) ?></span></td>
                                    <td><?= implode(', ', array_map(function($c) { return Security::escape($c); }, $idx['columns'])) ?></td>
                                    <td><?= $idx['unique'] ? '<span class="badge badge-success">Ya</span>' : '<span class="text-muted">Tidak</span>' ?></td>
                                    <td>
                                        <?php if ($idx['name'] !== 'PRIMARY'): ?>
                                        <form method="POST" style="display:inline;" data-confirm-delete="Hapus index ini?">
                                            <input type="hidden" name="form_action" value="drop_index">
                                            <input type="hidden" name="index_name" value="<?= Security::escapeAttr($idx['name']) ?>">
                                            <button type="submit" class="btn btn-ghost btn-sm text-danger">🗑️</button>
                                        </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Info -->
            <div class="d-flex gap-1 items-center justify-between mt-2" style="padding:.75rem;background:#f8fafc;border-radius:var(--radius-sm);font-size:.8125rem;">
                <span>Total Data: <strong><?= Helpers::formatNumber($tableInfo['row_count']) ?></strong> record</span>
                <span>Engine: <strong>InnoDB</strong></span>
                <span>Charset: <strong>utf8mb4</strong></span>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Add Column -->
<div class="modal-overlay" id="modal-add-column" style="display:none;">
    <div class="modal">
        <div class="modal-header">
            <h3>Tambah Kolom Baru</h3>
            <button class="modal-close" onclick="App.closeModal('modal-add-column')">&times;</button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <input type="hidden" name="form_action" value="add_column">
                <div class="field-grid">
                    <div class="form-group">
                        <label class="form-label">Nama Kolom <span class="required">*</span></label>
                        <input type="text" name="new_column_name" class="form-control" required pattern="[a-zA-Z_][a-zA-Z0-9_]*" placeholder="contoh: nama_lengkap">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Tipe Data <span class="required">*</span></label>
                        <select name="new_column_type" class="form-control" required>
                            <option value="INT">INT</option>
                            <option value="VARCHAR" selected>VARCHAR</option>
                            <option value="TEXT">TEXT</option>
                            <option value="DECIMAL">DECIMAL</option>
                            <option value="DATE">DATE</option>
                            <option value="DATETIME">DATETIME</option>
                            <option value="BOOLEAN">BOOLEAN</option>
                            <option value="BIGINT">BIGINT</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Panjang</label>
                        <input type="number" name="new_column_length" class="form-control" value="255" min="1">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Default Value</label>
                        <input type="text" name="new_default_value" class="form-control" placeholder="(kosong = NULL)">
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2 mt-1">
                    <label class="form-check"><input type="checkbox" name="new_is_required" value="1"><label>NOT NULL</label></label>
                    <label class="form-check"><input type="checkbox" name="new_is_unique" value="1"><label>UNIQUE</label></label>
                    <label class="form-check"><input type="checkbox" name="new_is_unsigned" value="1"><label>UNSIGNED</label></label>
                </div>
                <div class="form-group mt-1">
                    <label class="form-label">Display Name</label>
                    <input type="text" name="new_display_name" class="form-control" placeholder="Nama Lengkap">
                </div>
                <div class="form-group">
                    <label class="form-label">Keterangan</label>
                    <input type="text" name="new_description" class="form-control" placeholder="Keterangan kolom">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="App.closeModal('modal-add-column')">Batal</button>
                <button type="submit" class="btn btn-primary">Tambah Kolom</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Add FK -->
<div class="modal-overlay" id="modal-add-fk" style="display:none;">
    <div class="modal">
        <div class="modal-header">
            <h3>Tambah Foreign Key</h3>
            <button class="modal-close" onclick="App.closeModal('modal-add-fk')">&times;</button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <input type="hidden" name="form_action" value="add_fk">
                <div class="field-grid">
                    <div class="form-group">
                        <label class="form-label">Kolom <span class="required">*</span></label>
                        <select name="fk_column" class="form-control" required>
                            <option value="">Pilih Kolom...</option>
                            <?php foreach ($tableInfo['columns'] as $col): ?>
                                <option value="<?= Security::escapeAttr($col['Field']) ?>"><?= Security::escape($col['Field']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Tabel Referensi <span class="required">*</span></label>
                        <input type="text" name="fk_ref_table" class="form-control" required placeholder="nama_tabel_lain">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Kolom Referensi</label>
                        <input type="text" name="fk_ref_column" class="form-control" value="id" placeholder="id">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Nama Constraint</label>
                        <input type="text" name="fk_name" class="form-control" placeholder="fk_kolom_tabel">
                        <span class="form-hint">Opsional</span>
                    </div>
                    <div class="form-group">
                        <label class="form-label">ON DELETE</label>
                        <select name="fk_on_delete" class="form-control">
                            <option value="RESTRICT">RESTRICT</option>
                            <option value="CASCADE">CASCADE</option>
                            <option value="SET NULL">SET NULL</option>
                            <option value="NO ACTION">NO ACTION</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">ON UPDATE</label>
                        <select name="fk_on_update" class="form-control">
                            <option value="RESTRICT">RESTRICT</option>
                            <option value="CASCADE">CASCADE</option>
                            <option value="SET NULL">SET NULL</option>
                            <option value="NO ACTION">NO ACTION</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="App.closeModal('modal-add-fk')">Batal</button>
                <button type="submit" class="btn btn-primary">Tambah FK</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Add Index -->
<div class="modal-overlay" id="modal-add-index" style="display:none;">
    <div class="modal" style="max-width:450px;">
        <div class="modal-header">
            <h3>Tambah Index</h3>
            <button class="modal-close" onclick="App.closeModal('modal-add-index')">&times;</button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <input type="hidden" name="form_action" value="add_index">
                <div class="form-group">
                    <label class="form-label">Tipe Index</label>
                    <select name="idx_type" class="form-control">
                        <option value="INDEX">INDEX (Normal)</option>
                        <option value="UNIQUE">UNIQUE</option>
                        <option value="FULLTEXT">FULLTEXT</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Kolom <span class="required">*</span></label>
                    <input type="text" name="idx_columns" class="form-control" required placeholder="kolom1, kolom2">
                    <span class="form-hint">Pisahkan koma untuk composite index</span>
                </div>
                <div class="form-group">
                    <label class="form-label">Nama Index</label>
                    <input type="text" name="idx_name" class="form-control" placeholder="idx_kolom">
                    <span class="form-hint">Opsional</span>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="App.closeModal('modal-add-index')">Batal</button>
                <button type="submit" class="btn btn-primary">Tambah Index</button>
            </div>
        </form>
    </div>
</div>

<script src="../assets/js/app.js"></script>
</body>
</html>
