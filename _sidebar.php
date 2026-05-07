<?php
/**
 * Sidebar Component
 * Shared sidebar navigation untuk semua halaman admin
 */
$user = Auth::getCurrentUser();
$currentScript = basename($_SERVER['SCRIPT_NAME']);
?>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <h2>🔑 Humas API</h2>
        <p>Backend Management v<?= APP_VERSION ?></p>
    </div>

    <nav class="sidebar-nav">
        <div class="nav-section">Menu Utama</div>
        <a href="dashboard.php" class="<?= $currentScript === 'dashboard.php' ? 'active' : '' ?>">
            <span class="nav-icon">📊</span> Dashboard
        </a>
        <a href="api-keys.php" class="<?= $currentScript === 'api-keys.php' ? 'active' : '' ?>">
            <span class="nav-icon">🔑</span> API Keys
        </a>
        <a href="tables.php" class="<?= in_array($currentScript, ['tables.php', 'table-create.php', 'table-edit.php']) ? 'active' : '' ?>">
            <span class="nav-icon">🗂️</span> Tabel Data
        </a>

        <?php if ($user && in_array($user['role'], ['admin'])): ?>
        <div class="nav-section">Administrasi</div>
        <a href="users.php" class="<?= $currentScript === 'users.php' ? 'active' : '' ?>">
            <span class="nav-icon">👥</span> Pengguna
        </a>
        <a href="logs.php" class="<?= $currentScript === 'logs.php' ? 'active' : '' ?>">
            <span class="nav-icon">📋</span> Log Aktivitas
        </a>
        <a href="security.php" class="<?= $currentScript === 'security.php' ? 'active' : '' ?>">
            <span class="nav-icon">🛡️</span> Keamanan
        </a>
        <?php endif; ?>

        <div class="nav-section">Lainnya</div>
        <a href="api-docs.php" class="<?= $currentScript === 'api-docs.php' ? 'active' : '' ?>">
            <span class="nav-icon">📖</span> Dokumentasi API
        </a>
    </nav>

    <div class="sidebar-footer">
        <div class="user-info">
            <div class="user-avatar"><?= strtoupper(substr($user['username'] ?? 'U', 0, 1)) ?></div>
            <div>
                <div class="user-name"><?= Security::escape($user['nama_lengkap'] ?? $user['username'] ?? 'User') ?></div>
                <div class="user-role"><?= Security::escape($user['role'] ?? 'user') ?></div>
            </div>
        </div>
        <a href="logout.php" class="btn btn-ghost btn-sm w-100 mt-1" style="color:#f87171;border:1px solid rgba(248,113,113,.3);justify-content:center;" data-confirm-delete="Yakin ingin logout?">
            🚪 Logout
        </a>
    </div>
</aside>
