<?php
/**
 * Admin Dashboard
 */
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/Security.php';
require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Helpers.php';
require_once __DIR__ . '/../includes/TableManager.php';

Auth::requireLogin();
$user = Auth::getCurrentUser();

// Dashboard Statistics
$stats = [
    'total_api_keys' => 0,
    'active_api_keys' => 0,
    'total_users' => 0,
    'total_requests_today' => 0,
    'total_tables' => 0,
    'security_events_today' => 0,
];

try {
    $pdo = Database::getInstance();

    // Total API Keys
    $stmt = $pdo->query("SELECT COUNT(*) FROM api_keys");
    $stats['total_api_keys'] = (int)$stmt->fetchColumn();

    // Active API Keys
    $stmt = $pdo->query("SELECT COUNT(*) FROM api_keys WHERE is_active = 1");
    $stats['active_api_keys'] = (int)$stmt->fetchColumn();

    // Total Users
    $stmt = $pdo->query("SELECT COUNT(*) FROM api_users");
    $stats['total_users'] = (int)$stmt->fetchColumn();

    // Total Requests Today
    $stmt = $pdo->query("SELECT COUNT(*) FROM api_log_aktivitas WHERE DATE(created_at) = CURDATE()");
    $stats['total_requests_today'] = (int)$stmt->fetchColumn();

    // Total User Tables
    $tableManager = new TableManager();
    $userTables = $tableManager->getUserTables();
    $stats['total_tables'] = count($userTables);

    // Security Events Today
    $stmt = $pdo->query("SELECT COUNT(*) FROM api_security WHERE DATE(created_at) = CURDATE()");
    $stats['security_events_today'] = (int)$stmt->fetchColumn();

} catch (Exception $e) {
    error_log("Dashboard stats error: " . $e->getMessage());
}

// Recent Activity
$recentLogs = [];
$recentSecurity = [];
try {
    $pdo = Database::getInstance();
    $stmt = $pdo->prepare("
        SELECT al.*, au.username, ak.app_name
        FROM api_log_aktivitas al
        LEFT JOIN api_users au ON al.user_id = au.id
        LEFT JOIN api_keys ak ON al.api_key_id = ak.id
        ORDER BY al.created_at DESC
        LIMIT 10
    ");
    $stmt->execute();
    $recentLogs = $stmt->fetchAll();

    $stmt = $pdo->prepare("
        SELECT * FROM api_security 
        ORDER BY created_at DESC 
        LIMIT 5
    ");
    $stmt->execute();
    $recentSecurity = $stmt->fetchAll();
} catch (Exception $e) {
    // Ignore
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?= Security::escape(APP_NAME) ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>
<div class="layout">
    <!-- Sidebar -->
    <?php include '_sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main">
        <!-- Top Bar -->
        <div class="topbar">
            <div class="topbar-left">
                <button class="menu-toggle">&#9776;</button>
                <h2 style="font-size:1.125rem;font-weight:600;">Dashboard</h2>
            </div>
            <div class="topbar-right">
                <span class="badge badge-primary"><?= Security::escape(ucfirst($user['role'])) ?></span>
            </div>
        </div>

        <div class="content">
            <!-- Flash Message -->
            <?php
            $flash = Helpers::getFlash();
            if ($flash):
            ?>
                <div class="alert alert-<?= Security::escape($flash['type']) ?>" data-auto-dismiss>
                    <span class="alert-icon"><?= $flash['type'] === 'success' ? '&#10003;' : '&#9888;' ?></span>
                    <span><?= Security::escape($flash['message']) ?></span>
                </div>
            <?php endif; ?>

            <!-- Welcome -->
            <div class="mb-2">
                <h2 style="font-size:1.5rem;font-weight:700;">Selamat Datang, <?= Security::escape($user['nama_lengkap'] ?? $user['username']) ?>! 👋</h2>
                <p class="text-muted">Ringkasan aktivitas API Anda hari ini.</p>
            </div>

            <!-- Stats Grid -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon primary">🔑</div>
                    <div class="stat-info">
                        <h4><?= $stats['total_api_keys'] ?></h4>
                        <p>Total API Keys</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon success">✅</div>
                    <div class="stat-info">
                        <h4><?= $stats['active_api_keys'] ?></h4>
                        <p>API Keys Aktif</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon info">📊</div>
                    <div class="stat-info">
                        <h4><?= Helpers::formatNumber($stats['total_requests_today']) ?></h4>
                        <p>Request Hari Ini</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon warning">🗂️</div>
                    <div class="stat-info">
                        <h4><?= $stats['total_tables'] ?></h4>
                        <p>Tabel Data</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon danger">🛡️</div>
                    <div class="stat-info">
                        <h4><?= $stats['security_events_today'] ?></h4>
                        <p>Event Keamanan</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon secondary">👥</div>
                    <div class="stat-info">
                        <h4><?= $stats['total_users'] ?></h4>
                        <p>Total Pengguna</p>
                    </div>
                </div>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
                <!-- Recent API Activity -->
                <div class="card">
                    <div class="card-header">
                        <h3>📋 Aktivitas API Terbaru</h3>
                    </div>
                    <div class="card-body" style="padding:0;">
                        <?php if (empty($recentLogs)): ?>
                            <div class="empty-state" style="padding:2rem;">
                                <p class="text-muted">Belum ada aktivitas API.</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Waktu</th>
                                            <th>Method</th>
                                            <th>Endpoint</th>
                                            <th>Status</th>
                                            <th>User</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recentLogs as $log): ?>
                                        <tr>
                                            <td style="font-size:.75rem;white-space:nowrap;"><?= Security::escape(date('H:i', strtotime($log['created_at']))) ?></td>
                                            <td><span class="badge badge-<?= $log['method'] === 'GET' ? 'info' : ($log['method'] === 'POST' ? 'success' : 'warning') ?>"><?= Security::escape($log['method']) ?></span></td>
                                            <td class="truncate" style="max-width:150px;"><?= Security::escape($log['endpoint']) ?></td>
                                            <td><span class="badge <?= $log['response_status'] < 400 ? 'badge-success' : 'badge-danger' ?>"><?= (int)$log['response_status'] ?></span></td>
                                            <td><?= Security::escape($log['username'] ?? '-') ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Security Events -->
                <div class="card">
                    <div class="card-header">
                        <h3>🛡️ Event Keamanan</h3>
                    </div>
                    <div class="card-body" style="padding:0;">
                        <?php if (empty($recentSecurity)): ?>
                            <div class="empty-state" style="padding:2rem;">
                                <p class="text-muted">Tidak ada event keamanan terbaru.</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Waktu</th>
                                            <th>Tipe</th>
                                            <th>Severity</th>
                                            <th>Detail</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recentSecurity as $sec): ?>
                                        <tr>
                                            <td style="font-size:.75rem;white-space:nowrap;"><?= Security::escape(date('H:i', strtotime($sec['created_at']))) ?></td>
                                            <td><span class="badge badge-secondary"><?= Security::escape($sec['event_type']) ?></span></td>
                                            <td><span class="badge badge-<?= $sec['severity'] === 'critical' ? 'danger' : ($sec['severity'] === 'high' ? 'warning' : 'info') ?>"><?= Security::escape($sec['severity']) ?></span></td>
                                            <td class="truncate" style="max-width:200px;"><?= Security::escape(Helpers::truncate($sec['details'] ?? '-', 50)) ?></td>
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
</div>
<script src="../assets/js/app.js"></script>
</body>
</html>
