<?php
/**
 * Table Manager Class
 * Mengelola tabel dinamis: create, alter, drop, dan manajemen atribut/kolom
 * Semua operasi DDL divalidasi ketat untuk keamanan
 */

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Security.php';

class TableManager
{
    /**
     * Tipe data MySQL yang diizinkan
     */
    private const ALLOWED_TYPES = [
        'INT', 'TINYINT', 'SMALLINT', 'MEDIUMINT', 'BIGINT',
        'FLOAT', 'DOUBLE', 'DECIMAL',
        'CHAR', 'VARCHAR', 'TEXT', 'MEDIUMTEXT', 'LONGTEXT',
        'ENUM',
        'DATE', 'DATETIME', 'TIMESTAMP', 'TIME',
        'BOOLEAN',
    ];

    /**
     * Buat tabel baru di database berdasarkan definisi atribut
     */
    public function createTable(string $tableName, array $attributes, array $options = []): array
    {
        // Validasi nama tabel
        if (!Security::validateTableName($tableName)) {
            return ['success' => false, 'message' => 'Nama tabel tidak valid. Gunakan huruf, angka, dan underscore saja.'];
        }

        // Cek apakah tabel sudah ada
        if ($this->tableExists($tableName)) {
            return ['success' => false, 'message' => "Tabel '{$tableName}' sudah ada di database."];
        }

        // Validasi dan build kolom
        $columns = [];
        $primaryAdded = false;

        foreach ($attributes as $attr) {
            $colDef = $this->buildColumnDefinition($attr);
            if (!$colDef['valid']) {
                return ['success' => false, 'message' => $colDef['message']];
            }
            $columns[] = $colDef['definition'];

            if (!empty($attr['is_primary'])) {
                $primaryAdded = true;
            }
        }

        // Selalu tambahkan kolom id jika belum ada primary key
        if (!$primaryAdded) {
            array_unshift($columns, "`id` INT UNSIGNED NOT NULL AUTO_INCREMENT");
            $columns[] = "PRIMARY KEY (`id`)";
        }

        // Tambahkan timestamp columns jika diminta
        if (!empty($options['timestamps'])) {
            $columns[] = "`created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP";
            $columns[] = "`updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP";
        }

        // Tambahkan soft delete jika diminta
        if (!empty($options['soft_delete'])) {
            $columns[] = "`deleted_at` TIMESTAMP NULL DEFAULT NULL";
        }

        // Build CREATE TABLE SQL
        $sql = "CREATE TABLE `{$tableName}` (\n  " . implode(",\n  ", $columns) . "\n)";
        $sql .= " ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        try {
            $pdo = Database::getInstance();
            $pdo->exec($sql);

            // Buat index tambahan
            if (!empty($options['indexes'])) {
                foreach ($options['indexes'] as $index) {
                    $indexResult = $this->addIndex($tableName, $index);
                    if (!$indexResult['success']) {
                        // Rollback - hapus tabel jika index gagal
                        $this->dropTable($tableName);
                        return $indexResult;
                    }
                }
            }

            // Buat foreign key constraints
            if (!empty($options['foreign_keys'])) {
                foreach ($options['foreign_keys'] as $fk) {
                    $fkResult = $this->addForeignKey($tableName, $fk);
                    if (!$fkResult['success']) {
                        // Rollback - hapus tabel jika FK gagal
                        $this->dropTable($tableName);
                        return $fkResult;
                    }
                }
            }

            return [
                'success' => true,
                'message' => "Tabel '{$tableName}' berhasil dibuat.",
                'table'   => $tableName,
            ];
        } catch (PDOException $e) {
            error_log("Create table error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Gagal membuat tabel: ' . $e->getMessage()];
        }
    }

    /**
     * Edit/ubah struktur tabel
     */
    public function alterTable(string $tableName, array $changes): array
    {
        if (!Security::validateTableName($tableName)) {
            return ['success' => false, 'message' => 'Nama tabel tidak valid.'];
        }

        if (!$this->tableExists($tableName)) {
            return ['success' => false, 'message' => "Tabel '{$tableName}' tidak ditemukan."];
        }

        $alterSqls = [];

        foreach ($changes as $change) {
            switch ($change['action']) {
                case 'add_column':
                    $colDef = $this->buildColumnDefinition($change['column']);
                    if (!$colDef['valid']) {
                        return ['success' => false, 'message' => $colDef['message']];
                    }
                    $alterSqls[] = "ADD COLUMN {$colDef['definition']}";
                    break;

                case 'modify_column':
                    $colDef = $this->buildColumnDefinition($change['column']);
                    if (!$colDef['valid']) {
                        return ['success' => false, 'message' => $colDef['message']];
                    }
                    $colName = Security::sanitize($change['column']['attribute_key'], 'tablename');
                    $alterSqls[] = "MODIFY COLUMN {$colDef['definition']}";
                    break;

                case 'drop_column':
                    $colName = Security::sanitize($change['column_name'], 'tablename');
                    if (!Security::validateColumnName($colName)) {
                        return ['success' => false, 'message' => 'Nama kolom tidak valid.'];
                    }
                    $alterSqls[] = "DROP COLUMN `{$colName}`";
                    break;

                case 'rename_column':
                    $oldName = Security::sanitize($change['old_name'], 'tablename');
                    $newName = Security::sanitize($change['new_name'], 'tablename');
                    if (!Security::validateColumnName($oldName) || !Security::validateColumnName($newName)) {
                        return ['success' => false, 'message' => 'Nama kolom tidak valid.'];
                    }
                    $colDef = $this->buildColumnDefinition($change['column']);
                    if (!$colDef['valid']) {
                        return ['success' => false, 'message' => $colDef['message']];
                    }
                    $alterSqls[] = "CHANGE COLUMN `{$oldName}` {$colDef['definition']}";
                    break;

                case 'add_index':
                    $alterSqls[] = $this->buildIndexSql($change['index']);
                    break;

                case 'drop_index':
                    $indexName = Security::sanitize($change['index_name'], 'tablename');
                    $alterSqls[] = "DROP INDEX `{$indexName}`";
                    break;

                case 'add_foreign_key':
                    $fkSql = $this->buildForeignKeySql($change['foreign_key']);
                    if ($fkSql === false) {
                        return ['success' => false, 'message' => 'Definisi foreign key tidak valid.'];
                    }
                    $alterSqls[] = $fkSql;
                    break;

                case 'drop_foreign_key':
                    $fkName = Security::sanitize($change['fk_name'], 'tablename');
                    $alterSqls[] = "DROP FOREIGN KEY `{$fkName}`";
                    break;

                default:
                    return ['success' => false, 'message' => "Aksi alter tidak dikenali: {$change['action']}"];
            }
        }

        try {
            $pdo = Database::getInstance();
            foreach ($alterSqls as $sql) {
                $fullSql = "ALTER TABLE `{$tableName}` {$sql}";
                $pdo->exec($fullSql);
            }
            return ['success' => true, 'message' => "Tabel '{$tableName}' berhasil diubah."];
        } catch (PDOException $e) {
            error_log("Alter table error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Gagal mengubah tabel: ' . $e->getMessage()];
        }
    }

    /**
     * Hapus tabel dari database
     */
    public function dropTable(string $tableName): array
    {
        if (!Security::validateTableName($tableName)) {
            return ['success' => false, 'message' => 'Nama tabel tidak valid.'];
        }

        // Lindungi tabel sistem
        $protected = ['api_users', 'api_keys', 'api_domains', 'api_log_aktivitas', 'api_security', 'api_key_settings', 'api_attributes'];
        if (in_array($tableName, $protected, true)) {
            return ['success' => false, 'message' => "Tabel sistem '{$tableName}' tidak dapat dihapus."];
        }

        if (!$this->tableExists($tableName)) {
            return ['success' => false, 'message' => "Tabel '{$tableName}' tidak ditemukan."];
        }

        try {
            $pdo = Database::getInstance();

            // Hapus foreign key constraints yang merujuk ke tabel ini terlebih dahulu
            $this->dropReferencingForeignKeys($pdo, $tableName);

            // Drop tabel
            $pdo->exec("DROP TABLE IF EXISTS `{$tableName}`");

            // Hapus atribut dari api_attributes
            $stmt = $pdo->prepare("DELETE FROM api_attributes WHERE table_name = :table");
            $stmt->execute([':table' => $tableName]);

            // Hapus key settings
            $stmt = $pdo->prepare("DELETE FROM api_key_settings WHERE table_name = :table");
            $stmt->execute([':table' => $tableName]);

            return ['success' => true, 'message' => "Tabel '{$tableName}' berhasil dihapus."];
        } catch (PDOException $e) {
            error_log("Drop table error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Gagal menghapus tabel: ' . $e->getMessage()];
        }
    }

    /**
     * Rename tabel
     */
    public function renameTable(string $oldName, string $newName): array
    {
        if (!Security::validateTableName($oldName) || !Security::validateTableName($newName)) {
            return ['success' => false, 'message' => 'Nama tabel tidak valid.'];
        }

        try {
            $pdo = Database::getInstance();
            $pdo->exec("RENAME TABLE `{$oldName}` TO `{$newName}`");

            // Update referensi di api_attributes
            $stmt = $pdo->prepare("UPDATE api_attributes SET table_name = :new WHERE table_name = :old");
            $stmt->execute([':new' => $newName, ':old' => $oldName]);

            // Update referensi di api_key_settings
            $stmt = $pdo->prepare("UPDATE api_key_settings SET table_name = :new WHERE table_name = :old");
            $stmt->execute([':new' => $newName, ':old' => $oldName]);

            return ['success' => true, 'message' => "Tabel berhasil di-rename dari '{$oldName}' ke '{$newName}'."];
        } catch (PDOException $e) {
            error_log("Rename table error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Gagal me-rename tabel: ' . $e->getMessage()];
        }
    }

    /**
     * Cek apakah tabel ada
     */
    public function tableExists(string $tableName): bool
    {
        try {
            $pdo = Database::getInstance();
            $stmt = $pdo->prepare("SHOW TABLES LIKE :table");
            $stmt->execute([':table' => $tableName]);
            return $stmt->rowCount() > 0;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Dapatkan informasi struktur tabel
     */
    public function getTableInfo(string $tableName): ?array
    {
        if (!Security::validateTableName($tableName)) {
            return null;
        }

        try {
            $pdo = Database::getInstance();

            // Dapatkan kolom
            $stmt = $pdo->prepare("SHOW FULL COLUMNS FROM `{$tableName}`");
            $stmt->execute();
            $columns = $stmt->fetchAll();

            // Dapatkan index
            $stmt = $pdo->prepare("SHOW INDEX FROM `{$tableName}`");
            $stmt->execute();
            $indexes = $stmt->fetchAll();

            // Dapatkan foreign keys
            $stmt = $pdo->prepare("
                SELECT 
                    kcu.COLUMN_NAME,
                    kcu.REFERENCED_TABLE_NAME,
                    kcu.REFERENCED_COLUMN_NAME,
                    rc.CONSTRAINT_NAME,
                    rc.UPDATE_RULE,
                    rc.DELETE_RULE
                FROM information_schema.KEY_COLUMN_USAGE kcu
                JOIN information_schema.REFERENTIAL_CONSTRAINTS rc 
                    ON rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
                    AND rc.TABLE_SCHEMA = kcu.TABLE_SCHEMA
                WHERE kcu.TABLE_SCHEMA = DATABASE()
                AND kcu.TABLE_NAME = :table
                AND kcu.REFERENCED_TABLE_NAME IS NOT NULL
            ");
            $stmt->execute([':table' => $tableName]);
            $foreignKeys = $stmt->fetchAll();

            // Dapatkan row count
            $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM `{$tableName}`");
            $stmt->execute();
            $rowCount = $stmt->fetch();

            return [
                'table_name'  => $tableName,
                'columns'     => $columns,
                'indexes'     => $this->groupIndexes($indexes),
                'foreign_keys' => $foreignKeys,
                'row_count'   => (int)$rowCount['total'],
            ];
        } catch (Exception $e) {
            error_log("Get table info error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Dapatkan daftar tabel yang dibuat user (bukan tabel sistem)
     */
    public function getUserTables(): array
    {
        $systemTables = ['api_users', 'api_keys', 'api_domains', 'api_log_aktivitas', 'api_security', 'api_key_settings', 'api_attributes'];

        try {
            $pdo = Database::getInstance();
            $stmt = $pdo->query("SHOW TABLES");
            $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);

            $userTables = [];
            foreach ($tables as $table) {
                if (!in_array($table, $systemTables, true)) {
                    // Dapatkan row count
                    try {
                        $countStmt = $pdo->prepare("SELECT COUNT(*) as total FROM `{$table}`");
                        $countStmt->execute();
                        $count = $countStmt->fetch();
                        $userTables[] = [
                            'name'      => $table,
                            'row_count' => (int)$count['total'],
                        ];
                    } catch (Exception $e) {
                        $userTables[] = ['name' => $table, 'row_count' => 0];
                    }
                }
            }

            return $userTables;
        } catch (Exception $e) {
            return [];
        }
    }

    /**
     * Simpan atribut tabel ke api_attributes
     */
    public function saveAttributes(string $tableName, array $attributes): array
    {
        if (!Security::validateTableName($tableName)) {
            return ['success' => false, 'message' => 'Nama tabel tidak valid.'];
        }

        try {
            $pdo = Database::getInstance();

            // Hapus atribut lama untuk tabel ini
            $stmt = $pdo->prepare("DELETE FROM api_attributes WHERE table_name = :table");
            $stmt->execute([':table' => $tableName]);

            // Insert atribut baru
            $stmt = $pdo->prepare("
                INSERT INTO api_attributes 
                    (table_name, attribute_key, attribute_value, attribute_type, is_required, is_unique, 
                     default_value, validation_rules, display_name, description, sort_order, is_active)
                VALUES 
                    (:table_name, :attribute_key, :attribute_value, :attribute_type, :is_required, :is_unique,
                     :default_value, :validation_rules, :display_name, :description, :sort_order, :is_active)
            ");

            $sortOrder = 0;
            foreach ($attributes as $attr) {
                $attrKey = Security::sanitize($attr['attribute_key'], 'tablename');
                if (!Security::validateColumnName($attrKey)) {
                    return ['success' => false, 'message' => "Nama kolom '{$attrKey}' tidak valid."];
                }

                $stmt->execute([
                    ':table_name'       => $tableName,
                    ':attribute_key'    => $attrKey,
                    ':attribute_value'  => $attr['attribute_value'] ?? null,
                    ':attribute_type'   => $attr['attribute_type'] ?? 'string',
                    ':is_required'      => !empty($attr['is_required']) ? 1 : 0,
                    ':is_unique'        => !empty($attr['is_unique']) ? 1 : 0,
                    ':default_value'    => $attr['default_value'] ?? null,
                    ':validation_rules' => isset($attr['validation_rules']) ? json_encode($attr['validation_rules']) : null,
                    ':display_name'     => $attr['display_name'] ?? $attrKey,
                    ':description'      => $attr['description'] ?? null,
                    ':sort_order'       => $sortOrder++,
                    ':is_active'        => 1,
                ]);
            }

            return ['success' => true, 'message' => 'Atribut tabel berhasil disimpan.'];
        } catch (Exception $e) {
            error_log("Save attributes error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Gagal menyimpan atribut: ' . $e->getMessage()];
        }
    }

    /**
     * Dapatkan atribut tabel dari api_attributes
     */
    public function getAttributes(string $tableName): array
    {
        try {
            $pdo = Database::getInstance();
            $stmt = $pdo->prepare("
                SELECT * FROM api_attributes 
                WHERE table_name = :table AND is_active = 1 
                ORDER BY sort_order ASC, id ASC
            ");
            $stmt->execute([':table' => $tableName]);
            return $stmt->fetchAll();
        } catch (Exception $e) {
            return [];
        }
    }

    // ========================
    // PRIVATE HELPERS
    // ========================

    /**
     * Build definisi kolom SQL dari data atribut
     */
    private function buildColumnDefinition(array $attr): array
    {
        $name = Security::sanitize($attr['attribute_key'] ?? '', 'tablename');
        if (!Security::validateColumnName($name)) {
            return ['valid' => false, 'message' => "Nama kolom '{$name}' tidak valid."];
        }

        $type = strtoupper(trim($attr['column_type'] ?? 'VARCHAR'));
        $length = $attr['column_length'] ?? null;
        $enumValues = $attr['enum_values'] ?? null;

        // Validasi tipe data
        $baseType = preg_replace('/\(.*\)$/', '', $type);
        if (!in_array($baseType, self::ALLOWED_TYPES, true)) {
            return ['valid' => false, 'message' => "Tipe data '{$type}' tidak diizinkan."];
        }

        // Build tipe dengan panjang
        $typeStr = $type;
        if ($length && !str_contains($type, '(')) {
            $typeStr = "{$type}({$length})";
        }
        if ($baseType === 'ENUM' && $enumValues) {
            $pdo = Database::getInstance();
            $values = array_map(function ($v) use ($pdo) {
                $quoted = $pdo->quote(trim($v));
                return $quoted !== false ? $quoted : "'" . addslashes(trim($v)) . "'";
            }, explode(',', $enumValues));
            $typeStr = "ENUM(" . implode(',', $values) . ")";
        }

        $def = "`{$name}` {$typeStr}";

        // Unsigned untuk tipe integer
        if (!empty($attr['is_unsigned']) && in_array($baseType, ['INT', 'TINYINT', 'SMALLINT', 'MEDIUMINT', 'BIGINT'])) {
            $def .= " UNSIGNED";
        }

        // NOT NULL / NULL
        if (!empty($attr['is_required'])) {
            $def .= " NOT NULL";
        } else {
            $def .= " NULL";
        }

        // Default value
        if (isset($attr['default_value']) && $attr['default_value'] !== '') {
            $pdo = Database::getInstance();
            $quotedDefault = $pdo->quote($attr['default_value']);
            $def .= " DEFAULT " . ($quotedDefault !== false ? $quotedDefault : "'" . addslashes($attr['default_value']) . "'");
        } elseif (empty($attr['is_required']) && $baseType !== 'TIMESTAMP') {
            $def .= " DEFAULT NULL";
        }

        // AUTO_INCREMENT
        if (!empty($attr['is_primary']) && !empty($attr['auto_increment'])) {
            $def .= " AUTO_INCREMENT";
        }

        // COMMENT
        if (!empty($attr['description'])) {
            $pdo = Database::getInstance();
            $quotedComment = $pdo->quote(substr($attr['description'], 0, 200));
            $def .= " COMMENT " . ($quotedComment !== false ? $quotedComment : "'" . addslashes(substr($attr['description'], 0, 200)) . "'");
        }

        // PRIMARY KEY
        if (!empty($attr['is_primary'])) {
            $def .= ", PRIMARY KEY (`{$name}`)";
        }

        // UNIQUE
        if (!empty($attr['is_unique']) && empty($attr['is_primary'])) {
            $def .= ", UNIQUE KEY `uniq_{$name}` (`{$name}`)";
        }

        return ['valid' => true, 'definition' => $def];
    }

    /**
     * Tambahkan index ke tabel
     */
    private function addIndex(string $tableName, array $index): array
    {
        $sql = $this->buildIndexSql($index);
        if ($sql === false) {
            return ['success' => false, 'message' => 'Definisi index tidak valid.'];
        }

        try {
            $pdo = Database::getInstance();
            $pdo->exec("ALTER TABLE `{$tableName}` ADD {$sql}");
            return ['success' => true, 'message' => 'Index berhasil ditambahkan.'];
        } catch (PDOException $e) {
            return ['success' => false, 'message' => 'Gagal menambahkan index: ' . $e->getMessage()];
        }
    }

    /**
     * Tambahkan foreign key ke tabel
     */
    private function addForeignKey(string $tableName, array $fk): array
    {
        $sql = $this->buildForeignKeySql($fk);
        if ($sql === false) {
            return ['success' => false, 'message' => 'Definisi foreign key tidak valid.'];
        }

        try {
            $pdo = Database::getInstance();
            $pdo->exec("ALTER TABLE `{$tableName}` ADD {$sql}");
            return ['success' => true, 'message' => 'Foreign key berhasil ditambahkan.'];
        } catch (PDOException $e) {
            return ['success' => false, 'message' => 'Gagal menambahkan foreign key: ' . $e->getMessage()];
        }
    }

    /**
     * Build SQL untuk index
     */
    private function buildIndexSql(array $index): string|false
    {
        $columns = $index['columns'] ?? [];
        $name = Security::sanitize($index['name'] ?? '', 'tablename');
        $type = strtoupper($index['type'] ?? 'INDEX'); // INDEX, UNIQUE, FULLTEXT

        if (empty($columns)) return false;

        $colList = array_map(function ($c) {
            $c = Security::sanitize($c, 'tablename');
            return "`{$c}`";
        }, (array)$columns);

        if (empty($name)) {
            $name = 'idx_' . implode('_', array_map(function($c) {
                return Security::sanitize($c, 'tablename');
            }, (array)$columns));
        }

        return "{$type} `{$name}` (" . implode(', ', $colList) . ")";
    }

    /**
     * Build SQL untuk foreign key
     */
    private function buildForeignKeySql(array $fk): string|false
    {
        $column = Security::sanitize($fk['column'] ?? '', 'tablename');
        $refTable = Security::sanitize($fk['reference_table'] ?? '', 'tablename');
        $refColumn = Security::sanitize($fk['reference_column'] ?? '', 'tablename');
        $name = Security::sanitize($fk['name'] ?? '', 'tablename');
        $onDelete = strtoupper($fk['on_delete'] ?? 'RESTRICT');
        $onUpdate = strtoupper($fk['on_update'] ?? 'RESTRICT');

        if (empty($column) || empty($refTable) || empty($refColumn)) return false;

        // Validasi ON DELETE/UPDATE actions
        $allowedActions = ['RESTRICT', 'CASCADE', 'SET NULL', 'NO ACTION'];
        if (!in_array($onDelete, $allowedActions)) $onDelete = 'RESTRICT';
        if (!in_array($onUpdate, $allowedActions)) $onUpdate = 'RESTRICT';

        if (empty($name)) {
            $name = "fk_{$column}_{$refTable}";
        }

        return "CONSTRAINT `{$name}` FOREIGN KEY (`{$column}`) REFERENCES `{$refTable}` (`{$refColumn}`) ON DELETE {$onDelete} ON UPDATE {$onUpdate}";
    }

    /**
     * Group index data berdasarkan nama index
     */
    private function groupIndexes(array $indexes): array
    {
        $grouped = [];
        foreach ($indexes as $idx) {
            $name = $idx['Key_name'];
            if (!isset($grouped[$name])) {
                $grouped[$name] = [
                    'name'    => $name,
                    'type'    => $idx['Index_type'],
                    'unique'  => !$idx['Non_unique'],
                    'columns' => [],
                ];
            }
            $grouped[$name]['columns'][] = $idx['Column_name'];
        }
        return array_values($grouped);
    }

    /**
     * Hapus foreign key yang merujuk ke tabel yang akan dihapus
     */
    private function dropReferencingForeignKeys(PDO $pdo, string $tableName): void
    {
        try {
            $stmt = $pdo->prepare("
                SELECT kcu.TABLE_NAME, rc.CONSTRAINT_NAME
                FROM information_schema.KEY_COLUMN_USAGE kcu
                JOIN information_schema.REFERENTIAL_CONSTRAINTS rc 
                    ON rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
                    AND rc.TABLE_SCHEMA = kcu.TABLE_SCHEMA
                WHERE kcu.TABLE_SCHEMA = DATABASE()
                AND kcu.REFERENCED_TABLE_NAME = :table
            ");
            $stmt->execute([':table' => $tableName]);
            $refs = $stmt->fetchAll();

            foreach ($refs as $ref) {
                $refTable = $ref['TABLE_NAME'];
                $constraintName = $ref['CONSTRAINT_NAME'];
                $pdo->exec("ALTER TABLE `{$refTable}` DROP FOREIGN KEY `{$constraintName}`");
            }
        } catch (Exception $e) {
            error_log("Drop referencing FKs error: " . $e->getMessage());
        }
    }
}
