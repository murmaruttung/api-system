<?php
/**
 * Create Table Page
 * Form builder untuk membuat tabel baru dengan pengaturan lengkap
 * Termasuk: kolom, foreign key, index, timestamps, soft delete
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

$flash = Helpers::getFlash();
$errors = [];

// Proses create table
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tableName = Security::sanitize($_POST['table_name'] ?? '', 'tablename');
    $addTimestamps = !empty($_POST['add_timestamps']);
    $addSoftDelete = !empty($_POST['add_soft_delete']);
    $attributes = $_POST['attributes'] ?? [];
    $foreignKeys = $_POST['foreign_keys'] ?? [];
    $indexes = $_POST['indexes'] ?? [];

    // Validasi
    if (empty($tableName)) {
        $errors[] = 'Nama tabel harus diisi.';
    } elseif (!Security::validateTableName($tableName)) {
        $errors[] = 'Nama tabel tidak valid. Gunakan huruf, angka, underscore. Diawali huruf/underscore.';
    }

    $protected = ['api_users', 'api_keys', 'api_domains', 'api_log_aktivitas', 'api_security', 'api_key_settings', 'api_attributes'];
    if (in_array($tableName, $protected, true)) {
        $errors[] = 'Nama tabel tidak diizinkan karena merupakan tabel sistem.';
    }

    $tableManager = new TableManager();
    if ($tableManager->tableExists($tableName)) {
        $errors[] = "Tabel '{$tableName}' sudah ada.";
    }

    if (empty($attributes)) {
        $errors[] = 'Tabel harus memiliki minimal satu kolom.';
    }

    // Process attributes - clean up
    $processedAttrs = [];
    foreach ($attributes as $attr) {
        if (empty($attr['attribute_key'])) continue;
        $processedAttrs[] = $attr;
    }

    if (empty($processedAttrs) && empty($errors)) {
        $errors[] = 'Minimal satu kolom harus diisi.';
    }

    if (empty($errors)) {
        $options = [
            'timestamps'  => $addTimestamps,
            'soft_delete' => $addSoftDelete,
            'indexes'     => [],
            'foreign_keys' => [],
        ];

        // Process indexes
        if (!empty($indexes)) {
            foreach ($indexes as $idx) {
                if (empty($idx['columns'])) continue;
                $options['indexes'][] = [
                    'name'    => $idx['name'] ?? '',
                    'type'    => $idx['type'] ?? 'INDEX',
                    'columns' => array_map('trim', explode(',', $idx['columns'])),
                ];
            }
        }

        // Process foreign keys
        if (!empty($foreignKeys)) {
            foreach ($foreignKeys as $fk) {
                if (empty($fk['column']) || empty($fk['reference_table'])) continue;
                $options['foreign_keys'][] = [
                    'name'              => $fk['name'] ?? '',
                    'column'            => $fk['column'],
                    'reference_table'   => $fk['reference_table'],
                    'reference_column'  => $fk['reference_column'] ?? 'id',
                    'on_delete'         => $fk['on_delete'] ?? 'RESTRICT',
                    'on_update'         => $fk['on_update'] ?? 'RESTRICT',
                ];
            }
        }

        $result = $tableManager->createTable($tableName, $processedAttrs, $options);

        if ($result['success']) {
            // Save attribute metadata
            $tableManager->saveAttributes($tableName, $processedAttrs);

            Helpers::logSecurityEvent('table_created', 'low', null, $user['id'], "Tabel baru dibuat: {$tableName}");
            Helpers::setFlash('success', "Tabel '{$tableName}' berhasil dibuat! Anda bisa mulai mengisi data.");
            header("Location: table-form.php?table=" . urlencode($tableName));
            exit;
        } else {
            $errors[] = $result['message'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buat Tabel Baru - <?= Security::escape(APP_NAME) ?></title>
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
                <h2 style="font-size:1.125rem;font-weight:600;">🗂️ Buat Tabel Baru</h2>
            </div>
            <div class="topbar-right">
                <a href="tables.php" class="btn btn-outline btn-sm">← Kembali</a>
            </div>
        </div>

        <div class="content">
            <?= Helpers::breadcrumb('Buat Tabel Baru', ['Tabel Data' => 'tables.php']) ?>

            <?php if ($flash): ?>
                <div class="alert alert-<?= Security::escape($flash['type']) ?>" data-auto-dismiss>
                    <span class="alert-icon"><?= $flash['type'] === 'success' ? '&#10003;' : '&#9888;' ?></span>
                    <span><?= Security::escape($flash['message']) ?></span>
                </div>
            <?php endif; ?>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <span class="alert-icon">&#10007;</span>
                    <div>
                        <strong>Terjadi kesalahan:</strong>
                        <ul style="margin:.25rem 0 0 1.25rem;">
                            <?php foreach ($errors as $err): ?>
                                <li><?= Security::escape($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Panduan -->
            <div class="alert alert-info">
                <span class="alert-icon">&#8505;</span>
                <div>
                    <strong>Panduan Membuat Tabel:</strong>
                    <ol style="margin:.5rem 0 0 1.25rem;font-size:.875rem;">
                        <li><strong>Langkah 1</strong> - Beri nama tabel (gunakan snake_case, contoh: <code>data_siswa</code>)</li>
                        <li><strong>Langkah 2</strong> - Tambahkan kolom/atribut dengan tipe data yang sesuai</li>
                        <li><strong>Langkah 3</strong> - (Opsional) Tambahkan foreign key untuk relasi antar tabel</li>
                        <li><strong>Langkah 4</strong> - (Opsional) Tambahkan index untuk optimasi query</li>
                        <li><strong>Langkah 5</strong> - Pilih opsi tambahan (timestamps, soft delete)</li>
                        <li><strong>Langkah 6</strong> - Klik "Buat Tabel" untuk generate</li>
                    </ol>
                </div>
            </div>

            <form method="POST" id="create-table-form">
                <!-- Section 1: Nama Tabel -->
                <div class="form-section mb-2">
                    <div class="form-section-header">
                        <h4>📝 Informasi Tabel</h4>
                        <span class="collapse-icon">-</span>
                    </div>
                    <div class="form-section-body">
                        <div class="field-grid">
                            <div class="form-group">
                                <label class="form-label">Nama Tabel <span class="required">*</span></label>
                                <input type="text" name="table_name" class="form-control" required
                                       placeholder="contoh: data_siswa" pattern="[a-zA-Z_][a-zA-Z0-9_]*"
                                       value="<?= Security::escapeAttr($_POST['table_name'] ?? '') ?>"
                                       title="Gunakan huruf, angka, underscore. Diawali huruf/underscore.">
                                <span class="form-hint">Nama tabel di database. Gunakan snake_case. Tidak boleh mengandung spasi atau karakter khusus.</span>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-2 mt-1">
                            <label class="form-check">
                                <input type="checkbox" name="add_timestamps" value="1" <?= !empty($_POST['add_timestamps']) || !isset($_POST['add_timestamps']) ? 'checked' : '' ?>>
                                <label>Tambahkan Timestamps (created_at, updated_at)</label>
                            </label>
                            <label class="form-check">
                                <input type="checkbox" name="add_soft_delete" value="1" <?= !empty($_POST['add_soft_delete']) ? 'checked' : '' ?>>
                                <label>Tambahkan Soft Delete (deleted_at)</label>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Section 2: Kolom/Atribut -->
                <div class="form-section mb-2">
                    <div class="form-section-header">
                        <h4>📋 Kolom / Atribut Tabel</h4>
                        <button type="button" class="btn btn-primary btn-sm" onclick="App.addField('fields-container')">+ Tambah Kolom</button>
                    </div>
                    <div class="form-section-body">
                        <div class="alert alert-warning" style="font-size:.8125rem;">
                            <span class="alert-icon">&#9888;</span>
                            <span>Jika tidak ada kolom yang ditandai PRIMARY KEY, kolom <code>id INT AUTO_INCREMENT</code> akan otomatis ditambahkan sebagai primary key.</span>
                        </div>
                        <div id="fields-container" class="form-builder">
                            <!-- Fields will be added here dynamically -->
                        </div>
                        <div class="text-center mt-2">
                            <button type="button" class="btn btn-outline" onclick="App.addField('fields-container')">+ Tambah Kolom Lainnya</button>
                        </div>
                    </div>
                </div>

                <!-- Section 3: Foreign Key -->
                <div class="form-section mb-2">
                    <div class="form-section-header">
                        <h4>🔗 Foreign Key (Opsional)</h4>
                        <button type="button" class="btn btn-outline btn-sm" onclick="App.addForeignKey('fk-container')">+ Tambah FK</button>
                    </div>
                    <div class="form-section-body">
                        <p class="text-muted" style="font-size:.875rem;">Foreign key digunakan untuk membuat relasi antar tabel. Pastikan tabel referensi sudah ada sebelum menambahkan FK.</p>
                        <div id="fk-container">
                            <!-- FK will be added here dynamically -->
                        </div>
                    </div>
                </div>

                <!-- Section 4: Index -->
                <div class="form-section mb-2">
                    <div class="form-section-header">
                        <h4>📊 Index (Opsional)</h4>
                        <button type="button" class="btn btn-outline btn-sm" onclick="App.addIndex('idx-container')">+ Tambah Index</button>
                    </div>
                    <div class="form-section-body">
                        <p class="text-muted" style="font-size:.875rem;">Index mempercepat pencarian data. Tambahkan index pada kolom yang sering digunakan dalam WHERE, JOIN, atau ORDER BY.</p>
                        <div id="idx-container">
                            <!-- Index will be added here dynamically -->
                        </div>
                    </div>
                </div>

                <!-- Submit -->
                <div class="d-flex gap-1 mt-3">
                    <button type="submit" class="btn btn-primary btn-lg">🚀 Buat Tabel</button>
                    <a href="tables.php" class="btn btn-secondary btn-lg">Batal</a>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="../assets/js/app.js"></script>
<script>
// Auto-add first field on page load
document.addEventListener('DOMContentLoaded', function() {
    App.addField('fields-container');
});
</script>
</body>
</html>
