<?php
/**
 * API Documentation Page
 * Menampilkan dokumentasi lengkap API endpoint
 */
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../includes/Security.php';
require_once __DIR__ . '/../includes/Auth.php';

Auth::requireLogin();
$user = Auth::getCurrentUser();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dokumentasi API - <?= Security::escape(APP_NAME) ?></title>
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
                <h2 style="font-size:1.125rem;font-weight:600;">📖 Dokumentasi API</h2>
            </div>
        </div>

        <div class="content">
            <h1 style="font-size:1.75rem;font-weight:700;margin-bottom:.5rem;">📖 Dokumentasi API</h1>
            <p class="text-muted mb-2">Dokumentasi lengkap untuk menggunakan Humas API Core.</p>

            <!-- Base URL -->
            <div class="card mb-2">
                <div class="card-header"><h3>🌐 Base URL</h3></div>
                <div class="card-body">
                    <div style="background:#1e293b;border-radius:var(--radius-sm);padding:1rem;font-family:var(--font-mono);font-size:.875rem;color:#a5f3fc;">
                        https://your-domain.com/api/v1
                    </div>
                </div>
            </div>

            <!-- Authentication -->
            <div class="card mb-2">
                <div class="card-header"><h3>🔐 Autentikasi</h3></div>
                <div class="card-body">
                    <p style="font-size:.875rem;">Semua request ke endpoint data harus menyertakan API Key melalui header:</p>
                    <div style="background:#1e293b;border-radius:var(--radius-sm);padding:1rem;font-family:var(--font-mono);font-size:.8125rem;color:#a5f3fc;">
                        <div style="color:#94a3b8;"># Menggunakan header X-API-Key</div>
                        <div>X-API-Key: humas_api_your_api_key_here</div>
                        <div class="mt-1" style="color:#94a3b8;"># Atau menggunakan Authorization Bearer</div>
                        <div>Authorization: Bearer humas_api_your_api_key_here</div>
                        <div class="mt-1" style="color:#94a3b8;"># Atau menggunakan query parameter</div>
                        <div>?api_key=humas_api_your_api_key_here</div>
                    </div>
                </div>
            </div>

            <!-- Endpoints -->
            <div class="card mb-2">
                <div class="card-header"><h3>📋 Endpoint API</h3></div>
                <div class="card-body" style="padding:0;">
                    <table class="table">
                        <thead>
                            <tr><th>Method</th><th>Endpoint</th><th>Deskripsi</th><th>Auth</th></tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><span class="badge badge-success">POST</span></td>
                                <td><code>/api/v1/auth/login</code></td>
                                <td>Login user</td>
                                <td>-</td>
                            </tr>
                            <tr>
                                <td><span class="badge badge-info">GET</span></td>
                                <td><code>/api/v1/auth/me</code></td>
                                <td>Info user yang login</td>
                                <td>Session</td>
                            </tr>
                            <tr>
                                <td><span class="badge badge-info">GET</span></td>
                                <td><code>/api/v1/keys</code></td>
                                <td>Daftar API Keys</td>
                                <td>Session</td>
                            </tr>
                            <tr>
                                <td><span class="badge badge-success">POST</span></td>
                                <td><code>/api/v1/keys</code></td>
                                <td>Buat API Key baru</td>
                                <td>Session</td>
                            </tr>
                            <tr>
                                <td><span class="badge badge-warning">PUT</span></td>
                                <td><code>/api/v1/keys/{id}</code></td>
                                <td>Update API Key</td>
                                <td>Session</td>
                            </tr>
                            <tr>
                                <td><span class="badge badge-danger">DELETE</span></td>
                                <td><code>/api/v1/keys/{id}</code></td>
                                <td>Hapus API Key</td>
                                <td>Session</td>
                            </tr>
                            <tr>
                                <td><span class="badge badge-info">GET</span></td>
                                <td><code>/api/v1/tables</code></td>
                                <td>Daftar tabel</td>
                                <td>API Key</td>
                            </tr>
                            <tr>
                                <td><span class="badge badge-success">POST</span></td>
                                <td><code>/api/v1/tables</code></td>
                                <td>Buat tabel baru</td>
                                <td>Session</td>
                            </tr>
                            <tr>
                                <td><span class="badge badge-info">GET</span></td>
                                <td><code>/api/v1/tables/{name}</code></td>
                                <td>Info tabel</td>
                                <td>API Key</td>
                            </tr>
                            <tr>
                                <td><span class="badge badge-danger">DELETE</span></td>
                                <td><code>/api/v1/tables/{name}</code></td>
                                <td>Hapus tabel</td>
                                <td>Session</td>
                            </tr>
                            <tr>
                                <td><span class="badge badge-info">GET</span></td>
                                <td><code>/api/v1/data/{table}</code></td>
                                <td>Baca data tabel</td>
                                <td>API Key</td>
                            </tr>
                            <tr>
                                <td><span class="badge badge-success">POST</span></td>
                                <td><code>/api/v1/data/{table}</code></td>
                                <td>Tambah data</td>
                                <td>API Key</td>
                            </tr>
                            <tr>
                                <td><span class="badge badge-warning">PUT</span></td>
                                <td><code>/api/v1/data/{table}/{id}</code></td>
                                <td>Update data</td>
                                <td>API Key</td>
                            </tr>
                            <tr>
                                <td><span class="badge badge-danger">DELETE</span></td>
                                <td><code>/api/v1/data/{table}/{id}</code></td>
                                <td>Hapus data</td>
                                <td>API Key</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Example Request -->
            <div class="card mb-2">
                <div class="card-header"><h3>💡 Contoh Request</h3></div>
                <div class="card-body">
                    <h4 style="font-size:.875rem;font-weight:700;margin-bottom:.5rem;">Login</h4>
                    <div style="background:#1e293b;border-radius:var(--radius-sm);padding:1rem;font-family:var(--font-mono);font-size:.8125rem;color:#a5f3fc;">
                        <div>curl -X POST https://your-domain.com/api/v1/auth/login \</div>
                        <div>  -H "Content-Type: application/json" \</div>
                        <div>  -d '{"username":"api_admin","password":"your_password"}'</div>
                    </div>

                    <h4 style="font-size:.875rem;font-weight:700;margin:1rem 0 .5rem;">Membaca Data</h4>
                    <div style="background:#1e293b;border-radius:var(--radius-sm);padding:1rem;font-family:var(--font-mono);font-size:.8125rem;color:#a5f3fc;">
                        <div>curl -X GET https://your-domain.com/api/v1/data/nama_tabel \</div>
                        <div>  -H "X-API-Key: humas_api_your_api_key_here"</div>
                    </div>

                    <h4 style="font-size:.875rem;font-weight:700;margin:1rem 0 .5rem;">Menambah Data</h4>
                    <div style="background:#1e293b;border-radius:var(--radius-sm);padding:1rem;font-family:var(--font-mono);font-size:.8125rem;color:#a5f3fc;">
                        <div>curl -X POST https://your-domain.com/api/v1/data/nama_tabel \</div>
                        <div>  -H "X-API-Key: humas_api_your_api_key_here" \</div>
                        <div>  -H "Content-Type: application/json" \</div>
                        <div>  -d '{"field1":"value1","field2":"value2"}'</div>
                    </div>

                    <h4 style="font-size:.875rem;font-weight:700;margin:1rem 0 .5rem;">Query Parameters (GET)</h4>
                    <div style="font-size:.8125rem;">
                        <table class="table" style="margin-top:.5rem;">
                            <thead><tr><th>Parameter</th><th>Deskripsi</th><th>Default</th></tr></thead>
                            <tbody>
                                <tr><td><code>page</code></td><td>Nomor halaman</td><td>1</td></tr>
                                <tr><td><code>per_page</code></td><td>Jumlah data per halaman</td><td>25</td></tr>
                                <tr><td><code>sort_by</code></td><td>Kolom untuk sorting</td><td>id</td></tr>
                                <tr><td><code>sort_order</code></td><td>Arah sorting (ASC/DESC)</td><td>ASC</td></tr>
                                <tr><td><code>search</code></td><td>Kata kunci pencarian</td><td>-</td></tr>
                                <tr><td><code>search_field</code></td><td>Kolom untuk pencarian</td><td>-</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Security Info -->
            <div class="card">
                <div class="card-header"><h3>🛡️ Fitur Keamanan</h3></div>
                <div class="card-body">
                    <ul style="font-size:.875rem;line-height:2;">
                        <li>✅ <strong>SQL Injection Prevention</strong> - Semua query menggunakan PDO Prepared Statements</li>
                        <li>✅ <strong>XSS Prevention</strong> - Semua output di-escape dengan htmlspecialchars</li>
                        <li>✅ <strong>CSRF Protection</strong> - Token CSRF pada semua form</li>
                        <li>✅ <strong>Password Hashing</strong> - Bcrypt dengan cost 12</li>
                        <li>✅ <strong>API Key SHA-256 Hashing</strong> - API Key disimpan sebagai hash</li>
                        <li>✅ <strong>Rate Limiting</strong> - Batas request per API Key per jam</li>
                        <li>✅ <strong>Domain Restriction (CORS)</strong> - Batasi akses dari domain tertentu</li>
                        <li>✅ <strong>Session Security</strong> - HttpOnly, SameSite, Secure cookies</li>
                        <li>✅ <strong>Brute Force Protection</strong> - Lockout setelah 5x percobaan login gagal</li>
                        <li>✅ <strong>Input Sanitization</strong> - Validasi dan sanitasi semua input</li>
                        <li>✅ <strong>Security Headers</strong> - X-Frame-Options, X-Content-Type-Options, CSP</li>
                        <li>✅ <strong>Activity Logging</strong> - Semua aktivitas API dicatat</li>
                        <li>✅ <strong>Security Event Logging</strong> - Event mencurigakan dicatat terpisah</li>
                        <li>✅ <strong>Table-Level Access Control</strong> - CRUD permission per tabel per API Key</li>
                        <li>✅ <strong>Field-Level Filtering</strong> - Batasi field yang bisa diakses per API Key</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="../assets/js/app.js"></script>
</body>
</html>
