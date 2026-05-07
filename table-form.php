<?php
/**
 * Table Data Form - Modern UI
 * Form dinamis untuk mengisi data ke tabel berdasarkan definisi atribut
 * Menampilkan petunjuk pengisian yang jelas untuk setiap field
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
$editId = (int)($_GET['edit'] ?? 0);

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
$errors = [];
$editRecord = null;

// Jika edit mode, ambil data record
if ($editId > 0) {
    $pdo = Database::getInstance();
    $stmt = $pdo->prepare("SELECT * FROM `{$tableName}` WHERE id = :id");
    $stmt->execute([':id' => $editId]);
    $editRecord = $stmt->fetch();
    if (!$editRecord) {
        Helpers::setFlash('danger', 'Record tidak ditemukan.');
        header("Location: table-data.php?table=" . urlencode($tableName));
        exit;
    }
}

// Proses form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formAction = $_POST['form_action'] ?? '';

    if ($formAction === 'insert' || $formAction === 'update') {
        $pdo = Database::getInstance();

        // Ambil data dari POST (kecuali field sistem)
        $data = [];
        foreach ($tableInfo['columns'] as $col) {
            $fieldName = $col['Field'];
            if (in_array($fieldName, ['id', 'created_at', 'updated_at', 'deleted_at'])) continue;

            if (isset($_POST[$fieldName])) {
                $value = $_POST[$fieldName];

                // Sanitasi berdasarkan tipe
                $type = strtoupper($col['Type']);
                if ($type === 'BOOLEAN' || $type === 'TINYINT(1)') {
                    $data[$fieldName] = 1;
                } elseif (str_starts_with($type, 'INT') || str_starts_with($type, 'BIGINT') || str_starts_with($type, 'TINYINT') || str_starts_with($type, 'SMALLINT') || str_starts_with($type, 'MEDIUMINT')) {
                    $data[$fieldName] = $value !== '' ? (int)$value : null;
                } elseif (str_starts_with($type, 'DECIMAL') || str_starts_with($type, 'FLOAT') || str_starts_with($type, 'DOUBLE')) {
                    $data[$fieldName] = $value !== '' ? (float)$value : null;
                } else {
                    $data[$fieldName] = $value !== '' ? $value : null;
                }
            } elseif ($col['Type'] === 'BOOLEAN' || $col['Type'] === 'TINYINT(1)') {
                // Checkbox tidak tercentang = false
                $data[$fieldName] = 0;
            }
        }

        // Validasi required fields
        foreach ($tableInfo['columns'] as $col) {
            $fieldName = $col['Field'];
            if (in_array($fieldName, ['id', 'created_at', 'updated_at', 'deleted_at'])) continue;
            if ($col['Null'] === 'NO' && !isset($data[$fieldName]) && $col['Default'] === null && $col['Extra'] !== 'auto_increment') {
                $errors[$fieldName] = "Kolom '{$fieldName}' wajib diisi.";
            }
        }

        if (empty($errors)) {
            try {
                if ($formAction === 'insert') {
                    $columns = array_keys($data);
                    $placeholders = array_map(function($c) { return ":{$c}"; }, $columns);

                    $sql = "INSERT INTO `{$tableName}` (" . implode(', ', array_map(function($c) { return "`{$c}`"; }, $columns)) . ") VALUES (" . implode(', ', $placeholders) . ")";
                    $stmt = $pdo->prepare($sql);

                    foreach ($data as $key => $value) {
                        $stmt->bindValue(":{$key}", $value);
                    }

                    $stmt->execute();
                    $newId = (int)$pdo->lastInsertId();

                    Helpers::setFlash('success', "Data berhasil ditambahkan! (ID: #{$newId})");
                    header("Location: table-data.php?table=" . urlencode($tableName));
                    exit;

                } elseif ($formAction === 'update') {
                    $setParts = array_map(function($c) { return "`{$c}` = :set_{$c}"; }, array_keys($data));
                    $sql = "UPDATE `{$tableName}` SET " . implode(', ', $setParts) . " WHERE id = :id";
                    $stmt = $pdo->prepare($sql);
                    $stmt->bindValue(':id', $editId, PDO::PARAM_INT);

                    foreach ($data as $key => $value) {
                        $stmt->bindValue(":set_{$key}", $value);
                    }

                    $stmt->execute();
                    Helpers::setFlash('success', 'Data berhasil diupdate!');
                    header("Location: table-data.php?table=" . urlencode($tableName));
                    exit;
                }
            } catch (PDOException $e) {
                $errors[] = 'Gagal menyimpan data: ' . $e->getMessage();
            }
        }
    }
}

// Build form fields dari info kolom
function renderFormField(array $col, ?array $editRecord = null, ?array $errors = []): string
{
    $name = $col['Field'];
    $type = strtoupper($col['Type']);
    $isRequired = $col['Null'] === 'NO' && $col['Default'] === null && $col['Extra'] !== 'auto_increment';
    $value = $editRecord[$name] ?? '';

    // Cari attribute metadata untuk display_name dan description
    global $attributes;
    $attrMeta = null;
    foreach ($attributes as $a) {
        if ($a['attribute_key'] === $name) {
            $attrMeta = $a;
            break;
        }
    }

    $displayName = $attrMeta ? $attrMeta['display_name'] : ucwords(str_replace('_', ' ', $name));
    $description = $attrMeta ? $attrMeta['description'] : '';
    $error = $errors[$name] ?? '';

    $html = '<div class="form-group">';
    $html .= '<label class="form-label">' . Security::escape($displayName);
    if ($isRequired) $html .= ' <span class="required">*</span>';
    $html .= '</label>';

    // Render berdasarkan tipe data
    if ($type === 'BOOLEAN' || $type === 'TINYINT(1)') {
        $checked = $value ? 'checked' : '';
        $html .= '<label class="toggle-switch">';
        $html .= '<input type="checkbox" name="' . Security::escapeAttr($name) . '" value="1" ' . $checked . '>';
        $html .= '<span class="slider"></span>';
        $html .= '<span class="toggle-label">' . ($value ? 'Ya' : 'Tidak') . '</span>';
        $html .= '</label>';

    } elseif (str_starts_with($type, 'TEXT') || str_starts_with($type, 'MEDIUMTEXT') || str_starts_with($type, 'LONGTEXT')) {
        $html .= '<textarea name="' . Security::escapeAttr($name) . '" class="form-control" rows="4"';
        if ($isRequired) $html .= ' required';
        $html .= '>' . Security::escape((string)$value) . '</textarea>';

    } elseif (str_starts_with($type, 'ENUM')) {
        // Parse enum values
        preg_match_all("/'([^']+)'/", $type, $matches);
        $enumValues = $matches[1] ?? [];
        $html .= '<select name="' . Security::escapeAttr($name) . '" class="form-control"';
        if ($isRequired) $html .= ' required';
        $html .= '>';
        $html .= '<option value="">Pilih...</option>';
        foreach ($enumValues as $ev) {
            $selected = ((string)$value === $ev) ? 'selected' : '';
            $html .= '<option value="' . Security::escapeAttr($ev) . '" ' . $selected . '>' . Security::escape($ev) . '</option>';
        }
        $html .= '</select>';

    } elseif (str_starts_with($type, 'DATE') && !str_contains($type, 'TIME')) {
        $dateVal = $value ? date('Y-m-d', strtotime($value)) : '';
        $html .= '<input type="date" name="' . Security::escapeAttr($name) . '" class="form-control" value="' . Security::escapeAttr($dateVal) . '"';
        if ($isRequired) $html .= ' required';
        $html .= '>';

    } elseif (str_starts_with($type, 'DATETIME') || str_starts_with($type, 'TIMESTAMP')) {
        $dateVal = $value ? date('Y-m-d\TH:i', strtotime($value)) : '';
        $html .= '<input type="datetime-local" name="' . Security::escapeAttr($name) . '" class="form-control" value="' . Security::escapeAttr($dateVal) . '"';
        if ($isRequired) $html .= ' required';
        $html .= '>';

    } elseif (str_starts_with($type, 'INT') || str_starts_with($type, 'BIGINT') || str_starts_with($type, 'TINYINT') || str_starts_with($type, 'SMALLINT')) {
        $html .= '<input type="number" name="' . Security::escapeAttr($name) . '" class="form-control" value="' . Security::escapeAttr((string)$value) . '"';
        if ($isRequired) $html .= ' required';
        $html .= ' step="1"';

        // Max length info
        $html .= ' placeholder="Masukkan angka bulat"';

        $html .= '>';

    } elseif (str_starts_with($type, 'DECIMAL') || str_starts_with($type, 'FLOAT') || str_starts_with($type, 'DOUBLE')) {
        $html .= '<input type="number" name="' . Security::escapeAttr($name) . '" class="form-control" value="' . Security::escapeAttr((string)$value) . '"';
        if ($isRequired) $html .= ' required';
        $html .= ' step="0.01" placeholder="Masukkan angka desimal"';

        $html .= '>';

    } else {
        // Default: VARCHAR, CHAR
        $maxlength = '';
        if (preg_match('/\((\d+)\)/', $type, $m)) {
            $maxlength = ' maxlength="' . (int)$m[1] . '"';
        }
        $html .= '<input type="text" name="' . Security::escapeAttr($name) . '" class="form-control" value="' . Security::escapeAttr((string)$value) . '"' . $maxlength;
        if ($isRequired) $html .= ' required';
        $html .= ' placeholder="Masukkan ' . strtolower($displayName) . '">';
    }

    // Description / hint
    if ($description) {
        $html .= '<span class="form-hint">' . Security::escape($description) . '</span>';
    } elseif (str_starts_with($type, 'VARCHAR') || str_starts_with($type, 'CHAR')) {
        if (preg_match('/\((\d+)\)/', $type, $m)) {
            $html .= '<span class="form-hint">Maksimal ' . (int)$m[1] . ' karakter</span>';
        }
    }

    // Error message
    if ($error) {
        $html .= '<div class="invalid-feedback">' . Security::escape($error) . '</div>';
    }

    $html .= '</div>';
    return $html;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $editId ? 'Edit' : 'Isi' ?> Data - <?= Security::escape($tableName) ?> - <?= Security::escape(APP_NAME) ?></title>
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
                <h2 style="font-size:1.125rem;font-weight:600;">✏️ <?= $editId ? 'Edit' : 'Isi' ?> Data: <code><?= Security::escape($tableName) ?></code></h2>
            </div>
            <div class="topbar-right">
                <a href="table-data.php?table=<?= Security::escapeAttr($tableName) ?>" class="btn btn-outline btn-sm">👁️ Lihat Data</a>
                <a href="table-edit.php?table=<?= Security::escapeAttr($tableName) ?>" class="btn btn-ghost btn-sm">⚙️ Struktur</a>
                <a href="tables.php" class="btn btn-ghost btn-sm">← Kembali</a>
            </div>
        </div>

        <div class="content">
            <?= Helpers::breadcrumb($editId ? 'Edit Data' : 'Isi Data', [
                'Tabel Data' => 'tables.php',
                $tableName => "table-data.php?table=" . urlencode($tableName)
            ]) ?>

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
                            <?php foreach ($errors as $field => $err): ?>
                                <li><?= Security::escape($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Panduan Pengisian -->
            <div class="alert alert-info">
                <span class="alert-icon">&#8505;</span>
                <div>
                    <strong>Panduan Pengisian Form:</strong>
                    <ul style="margin:.25rem 0 0 1.25rem;font-size:.8125rem;">
                        <li>Field bertanda <span class="required">*</span> wajib diisi</li>
                        <li>Perhatikan petunjuk di bawah setiap field untuk format yang benar</li>
                        <li>Untuk field tanggal, gunakan date picker yang tersedia</li>
                        <li>Data yang diisi akan tersimpan ke tabel <code><?= Security::escape($tableName) ?></code></li>
                        <?php if ($editId): ?>
                        <li>Anda sedang mengedit data dengan ID #<?= $editId ?></li>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>

            <!-- Form -->
            <div class="card">
                <div class="card-header">
                    <h3>📝 <?= $editId ? 'Edit Data' : 'Tambah Data Baru' ?></h3>
                    <span class="badge badge-info"><?= count($tableInfo['columns']) ?> kolom</span>
                </div>
                <div class="card-body">
                    <form method="POST" data-validate>
                        <input type="hidden" name="form_action" value="<?= $editId ? 'update' : 'insert' ?>">

                        <?php
                        // Render form fields secara dinamis
                        $fieldSections = [];
                        $currentSection = '';

                        foreach ($tableInfo['columns'] as $col) {
                            $name = $col['Field'];

                            // Skip auto fields
                            if ($name === 'id' && $col['Extra'] === 'auto_increment') continue;
                            if ($name === 'created_at' || $name === 'updated_at' || $name === 'deleted_at') continue;

                            echo renderFormField($col, $editRecord, $errors);
                        }
                        ?>

                        <div class="d-flex gap-1 mt-3">
                            <button type="submit" class="btn btn-primary btn-lg">
                                💾 <?= $editId ? 'Simpan Perubahan' : 'Simpan Data' ?>
                            </button>
                            <?php if (!$editId): ?>
                            <button type="submit" name="form_action" value="insert" class="btn btn-outline btn-lg" onclick="this.form.target=''">
                                💾 + Tambah Lagi
                            </button>
                            <?php endif; ?>
                            <a href="table-data.php?table=<?= Security::escapeAttr($tableName) ?>" class="btn btn-secondary btn-lg">Batal</a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Quick API Info -->
            <div class="card mt-2">
                <div class="card-header">
                    <h3>🔌 Akses API</h3>
                </div>
                <div class="card-body">
                    <p class="text-muted" style="font-size:.875rem;">Data tabel ini juga dapat diakses melalui API:</p>
                    <div style="background:#1e293b;border-radius:var(--radius-sm);padding:1rem;font-family:var(--font-mono);font-size:.8125rem;color:#a5f3fc;">
                        <div class="mb-1" style="color:#94a3b8;"># Membaca data</div>
                        <div>GET /api/v1/data/<?= Security::escape($tableName) ?></div>
                        <div style="color:#94a3b8;">Header: X-API-Key: your_api_key_here</div>
                        <div class="mt-1" style="color:#94a3b8;"># Menambah data</div>
                        <div>POST /api/v1/data/<?= Security::escape($tableName) ?></div>
                        <div style="color:#94a3b8;">Header: X-API-Key: your_api_key_here</div>
                        <div style="color:#94a3b8;">Body: {"field1": "value1", "field2": "value2"}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="../assets/js/app.js"></script>
</body>
</html>
