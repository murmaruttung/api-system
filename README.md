# Humas API Core - Backend API Management System

## Deskripsi
Aplikasi backend API berbasis PHP prosedural yang aman dari hacking, XSS, SQL Injection, dan memiliki keamanan yang handal. Sistem ini menyediakan manajemen API Key dan akses data tabel melalui API.

## Fitur Utama

### 🔐 Keamanan
- **SQL Injection Prevention** - Semua query menggunakan PDO Prepared Statements
- **XSS Prevention** - Semua output di-escape dengan htmlspecialchars
- **CSRF Protection** - Token CSRF pada semua form
- **Password Hashing** - Bcrypt dengan cost 12
- **API Key SHA-256 Hashing** - API Key disimpan sebagai hash
- **Rate Limiting** - Batas request per API Key per jam
- **Domain Restriction (CORS)** - Batasi akses dari domain tertentu
- **Brute Force Protection** - Lockout setelah 5x percobaan login gagal
- **Security Headers** - X-Frame-Options, X-Content-Type-Options, CSP
- **Activity & Security Logging** - Semua aktivitas dan event keamanan dicatat

### 🔑 API Key Management
- Buat, edit, hapus API Key
- Atur rate limit per API Key
- Atur domain yang diizinkan (CORS)
- Set masa berlaku API Key
- API Key hanya ditampilkan sekali saat pembuatan

### 🗂️ Tabel Dinamis
- Buat tabel dengan kolom, tipe data, dan pengaturan lengkap
- Atur Foreign Key dan Index saat membuat tabel
- Tambah/hapus kolom, FK, dan Index pada tabel yang sudah ada
- Hapus tabel (dengan proteksi tabel sistem)
- Form modern untuk pengisian data tabel
- Petunjuk pengisian yang jelas untuk setiap field

### 🔒 Table-Level Access Control
- Permission CRUD per tabel per API Key
- Field-level filtering (batasi field yang bisa diakses)
- Record-level filtering (filter data otomatis)
- Rate limit override per tabel

## Persyaratan Sistem
- PHP 8.0+
- MySQL/MariaDB 10.3+
- Apache dengan mod_rewrite
- PDO PHP Extension

## Instalasi

### 1. Upload Files
Upload semua file ke server Anda.

### 2. Buat Database
Import file `setup.sql` ke MySQL/MariaDB:
```bash
mysql -u root -p < setup.sql
```

### 3. Konfigurasi Database
Edit file `config/database.php`:
```php
define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'humas_api_core');
define('DB_USER', 'root');
define('DB_PASS', 'your_password');
```

### 4. Set Permissions
```bash
chmod 755 -R .
chmod 777 logs/  # Jika ada direktori logs
```

### 5. Aplikasi Siap
Akses: `http://your-domain.com/admin/`

## Login Default
- **Username:** `api_admin`
- **Password:** `admin123`

⚠️ **PENTING:** Segera ubah password default setelah login pertama!

## Struktur Direktori
```
humas-api/
├── config/          # Konfigurasi database & constants
├── includes/        # Class inti (Database, Security, Auth, dll)
├── api/v1/          # API endpoint (REST API)
├── admin/           # Admin panel (UI)
├── assets/          # CSS, JavaScript
├── setup.sql        # Script pembuatan database
├── .htaccess        # Keamanan & routing
└── index.php        # Entry point
```

## API Endpoints

| Method | Endpoint | Deskripsi |
|--------|----------|-----------|
| POST | /api/v1/auth/login | Login user |
| GET | /api/v1/auth/me | Info user login |
| GET | /api/v1/keys | Daftar API Keys |
| POST | /api/v1/keys | Buat API Key baru |
| PUT | /api/v1/keys/{id} | Update API Key |
| DELETE | /api/v1/keys/{id} | Hapus API Key |
| GET | /api/v1/tables | Daftar tabel |
| POST | /api/v1/tables | Buat tabel baru |
| GET | /api/v1/tables/{name} | Info tabel |
| DELETE | /api/v1/tables/{name} | Hapus tabel |
| GET | /api/v1/data/{table} | Baca data |
| POST | /api/v1/data/{table} | Tambah data |
| PUT | /api/v1/data/{table}/{id} | Update data |
| DELETE | /api/v1/data/{table}/{id} | Hapus data |

## Contoh Penggunaan API

### Membaca Data
```bash
curl -X GET https://your-domain.com/api/v1/data/nama_tabel \
  -H "X-API-Key: humas_api_your_api_key_here"
```

### Menambah Data
```bash
curl -X POST https://your-domain.com/api/v1/data/nama_tabel \
  -H "X-API-Key: humas_api_your_api_key_here" \
  -H "Content-Type: application/json" \
  -d '{"field1":"value1","field2":"value2"}'
```

### Update Data
```bash
curl -X PUT https://your-domain.com/api/v1/data/nama_tabel/1 \
  -H "X-API-Key: humas_api_your_api_key_here" \
  -H "Content-Type: application/json" \
  -d '{"field1":"new_value"}'
```

### Hapus Data
```bash
curl -X DELETE https://your-domain.com/api/v1/data/nama_tabel/1 \
  -H "X-API-Key: humas_api_your_api_key_here"
```
