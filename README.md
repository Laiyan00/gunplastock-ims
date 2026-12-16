# GunplaStock IMS

Aplikasi web manajemen stok model kit Gunpla dengan **Native PHP 8+**, **MySQL (PDO)**, dan **Vanilla CSS** tanpa framework eksternal. Aplikasi mencatat master kit, mutasi stok yang tidak dapat dihapus, peringatan stok menipis, akun berbasis peran (RBAC), dan audit log aktivitas.

## Fitur Utama

- **Login aman** dengan `password_verify()`, proteksi CSRF, `session_regenerate_id(true)`, dan pesan galat generik.
- **Dashboard** berisi Total SKU, Total Unit Fisik, jumlah SKU Low Stock, serta valuasi modal dan potensi nilai jual yang hanya tampil untuk admin.
- **Katalog kit** dengan pencarian SKU/nama, filter kombinasi Grade + Skala + Status Stok, dan CRUD master kit khusus admin.
- **Box art** diunggah ke `uploads/` dengan validasi ekstensi, MIME type (`finfo_file`), ukuran maksimal 2 MB, dan nama acak `bin2hex(random_bytes(16))`.
- **Mutasi stok** IN, OUT, dan ADJUSTMENT yang diproses dalam transaksi `PDO::beginTransaction()` + `SELECT ... FOR UPDATE`.
- **Manajemen akun** khusus admin: tambah pengguna, ubah role, aktif/nonaktifkan akun.
- **Audit log** untuk login, logout, perubahan master kit, mutasi stok, dan pengelolaan akun.

## Struktur Repositori

```text
gunplastock-ims/
├── docs/
│   ├── rkpl.md               # Dokumentasi lengkap 6 tahap RKPL GunplaStock
│   └── pentest.md            # Checklist skenario uji penetrasi (OWASP Top 10)
├── uploads/                  # Direktori penyimpanan foto box art Gunpla
│   └── .gitkeep
├── config.php                # Koneksi PDO MySQL, sesi, RBAC, & helper keamanan
├── database.sql              # DDL seluruh tabel + data awal
├── index.php                 # Halaman login & autentikasi
├── dashboard.php             # Ringkasan inventaris & Low Stock Alert
├── kits.php                  # Katalog, pencarian, filter, & CRUD master kit
├── mutations.php             # Form & riwayat mutasi stok
├── admin.php                 # Manajemen akun & audit log
├── logout.php                # Penghancur sesi & redirect ke index.php
├── style.css                 # Stylesheet responsif
├── .gitignore
└── README.md
```

## Persyaratan

- PHP **8.0 atau lebih baru** dengan ekstensi `pdo_mysql` dan `fileinfo` aktif.
- MySQL **8.0+** atau MariaDB **10.4+**.
- Web server Apache/Nginx (XAMPP, Laragon, MAMP) atau PHP built-in server.
- Folder `uploads/` dapat ditulis oleh proses PHP.

## Instalasi Lokal

### 1. Siapkan folder proyek

Letakkan folder `gunplastock-ims` di dalam document root web server. Contoh untuk XAMPP: `C:\xampp\htdocs\gunplastock-ims`. Untuk Laragon: `C:\laragon\www\gunplastock-ims`.

### 2. Jalankan MySQL dan impor database

> **Peringatan:** `database.sql` menghapus lalu membuat ulang tabel `audit_logs`, `stock_mutations`, `gunpla_kits`, dan `users` di database `gunplastock_db`. Jangan impor berkas ini di atas database yang datanya ingin dipertahankan.

Pilih salah satu cara:

**A. Command line (MySQL CLI):**

```bash
# Jika user root tanpa kata sandi (default XAMPP)
mysql -u root < database.sql

# Jika root memakai kata sandi
mysql -u root -p < database.sql
```

**B. phpMyAdmin:**

1. Buka `http://localhost/phpmyadmin`.
2. Pilih tab **Import**.
3. Pilih berkas `database.sql`, lalu klik **Go/Kirim**.
4. Database `gunplastock_db` beserta 4 tabel dan data awal akan dibuat otomatis.

### 3. Sesuaikan konfigurasi database

Buka `config.php` dan sesuaikan konstanta berikut bila perlu:

```php
const DB_HOST = 'localhost';
const DB_NAME = 'gunplastock_db';
const DB_USER = 'root';
const DB_PASS = '';
```

Nilai di atas adalah bawaan untuk XAMPP/Laragon. Jika MySQL memakai port lain, gunakan `DB_HOST = 'localhost;port=3307'` atau sesuaikan DSN di `config.php`.

### 4. Pastikan folder uploads dapat ditulis

- **Windows (XAMPP/Laragon):** umumnya langsung dapat ditulis.
- **Linux/macOS:**

```bash
chmod -R 775 uploads
```

Pastikan ekstensi PHP `fileinfo` aktif. Di Windows, buka `php.ini` lalu pastikan baris berikut tidak diawali titik koma:

```ini
extension=fileinfo
extension=pdo_mysql
extension=mbstring
```

`mbstring` bersifat opsional; aplikasi memakai fallback `strlen()` bila ekstensi tersebut tidak aktif.

### 5. Jalankan aplikasi

**Dengan XAMPP/Laragon:** buka `http://localhost/gunplastock-ims/` di browser.

**Dengan PHP built-in server (dari folder proyek):**

```bash
cd gunplastock-ims
php -S 127.0.0.1:8000
```

Lalu buka `http://127.0.0.1:8000`. Untuk pengujian race condition (permintaan paralel), gunakan Apache/Nginx multi-worker atau PHP built-in server di Linux/macOS dengan `PHP_CLI_SERVER_WORKERS=4`; built-in server di Windows hanya melayani satu permintaan sekaligus.

## Akun Uji Coba Bawaan

Semua akun memakai kata sandi yang sama: **`password123`**.

| Username | Kata Sandi | Role | Hak Akses |
|---|---|---|---|
| `admin_gunpla` | `password123` | `admin` | Semua fitur, termasuk CRUD kit, ADJUSTMENT, manajemen akun, audit log, dan valuasi modal |
| `staff_gudang` | `password123` | `staff` | Dashboard, katalog, riwayat mutasi, serta input mutasi IN dan OUT |
| `viewer_tamu` | `password123` | `viewer` | Hanya melihat dashboard, katalog, dan riwayat mutasi |

> **Penting:** akun di atas hanya untuk pengembangan dan pengujian. Sebelum dipakai di lingkungan nyata, buat akun admin baru melalui menu **Akun & Audit**, login dengan akun baru tersebut, lalu nonaktifkan akun bawaan.

## Matriks Hak Akses

| Fitur | Admin | Staff | Viewer |
|---|:---:|:---:|:---:|
| Dashboard & Low Stock Alert | Ya | Ya | Ya |
| Lihat katalog & filter | Ya | Ya | Ya |
| Lihat kolom harga modal | Ya | Tidak | Tidak |
| Tambah / edit / hapus master kit | Ya | Tidak (403) | Tidak (403) |
| Unggah / ganti / hapus box art | Ya | Tidak | Tidak |
| Lihat riwayat mutasi | Ya | Ya | Ya |
| Input mutasi IN dan OUT | Ya | Ya | Tidak (403) |
| Input mutasi ADJUSTMENT | Ya | Tidak (403) | Tidak (403) |
| Manajemen akun & audit log | Ya | Tidak (403) | Tidak (403) |

## Skema Basis Data

Database: `gunplastock_db` (InnoDB, `utf8mb4_unicode_ci`). Relasi utama: `gunpla_kits` 1—N `stock_mutations` N—1 `users`; `users` 1—N `audit_logs` (opsional).

| Tabel | Kolom Penting | Keterangan |
|---|---|---|
| `users` | `id_user`, `username` (UNIQUE), `password_hash`, `role` (`admin`/`staff`/`viewer`), `is_active`, `created_at` | Akun pengguna dan role RBAC |
| `gunpla_kits` | `id_kit`, `sku` (UNIQUE), `nama_kit`, `grade`, `skala`, `seri`, `harga_modal`, `harga_jual`, `stok_saat_ini`, `stok_minimum`, `box_art_path`, `updated_at` | Master data kit Gunpla |
| `stock_mutations` | `id_mutasi`, `id_kit`, `id_user`, `tipe_mutasi` (`IN`/`OUT`/`ADJUSTMENT`), `jumlah`, `stok_sebelum`, `stok_sesudah`, `keterangan`, `created_at` | Kartu stok append-only; FK `ON DELETE RESTRICT` |
| `audit_logs` | `id_log`, `id_user` (NULLABLE), `aksi`, `detail`, `ip_address`, `created_at` | Jejak audit; FK `ON DELETE SET NULL` |

### Aturan Stok

- **Status stok:** `Out of Stock` bila `stok_saat_ini <= 0`; `Low Stock` bila `0 < stok_saat_ini <= stok_minimum`; `Ready` bila `stok_saat_ini > stok_minimum`.
- **IN:** `jumlah` positif, `stok_sesudah = stok_sebelum + jumlah`.
- **OUT:** `jumlah` positif, `stok_sesudah = stok_sebelum - jumlah`. Ditolak bila `stok_sesudah < 0`.
- **ADJUSTMENT:** `jumlah` bertanda (positif menambah, negatif mengurangi), `stok_sesudah = stok_sebelum + jumlah`, alasan wajib. Ditolak bila `stok_sesudah < 0`.
- **Master kit:** stok tidak dapat diubah dari form tambah/edit. Kit baru selalu mulai dari stok `0`. Perubahan stok hanya melalui mutasi agar riwayat tetap lengkap.
- **Hapus kit:** hanya berhasil bila kit belum memiliki riwayat mutasi. Riwayat mutasi tidak dapat dihapus dari aplikasi.
- **Hapus box art:** box art lama dihapus dari `uploads/` saat diganti atau dihapus melalui form edit kit.

## Keamanan yang Diterapkan

- **SQL Injection:** seluruh query yang memakai input pengguna menggunakan prepared statement PDO dengan `PDO::ATTR_EMULATE_PREPARES => false`.
- **XSS:** semua output dinamis dilewatkan helper `e()` (`htmlspecialchars` dengan `ENT_QUOTES`, `UTF-8`). Atribut `onsubmit` hanya memakai pesan konfirmasi statis.
- **CSRF:** setiap form POST menyertakan token 256-bit per sesi yang diverifikasi dengan `hash_equals()`. Token tidak valid menghasilkan HTTP 403.
- **RBAC:** `require_login()` memeriksa ulang akun dan status aktifnya ke database; `require_role()` menolak akses tidak sah dengan HTTP 403. Role yang diubah admin langsung berlaku pada permintaan berikutnya.
- **Session:** cookie `HttpOnly`, `SameSite=Lax`, `Secure` saat HTTPS, strict mode, dan regenerasi ID setelah login.
- **Upload:** validasi ekstensi + MIME `finfo_file` + `getimagesize()`, ukuran maksimal 2 MB, nama acak 32 karakter heksadesimal, dan hanya nama berkas dasar yang dipakai saat menghapus.
- **Transaksi stok:** `beginTransaction()`, `SELECT ... FOR UPDATE`, commit/rollback, dan audit log dalam transaksi yang sama.
- **Audit:** login berhasil/gagal, logout, perubahan kit, mutasi, dan perubahan akun dicatat beserta `REMOTE_ADDR`.
- **Header:** `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: same-origin`.

Hardening server yang disarankan untuk produksi: aktifkan HTTPS, nonaktifkan eksekusi skrip di folder `uploads/`, aktifkan directory listing protection, dan atur retensi log. Checklist pengujian tersedia di [`docs/pentest.md`](docs/pentest.md).

## Pemecahan Masalah

| Gejala | Penyebab umum | Solusi |
|---|---|---|
| "Koneksi database gagal" | MySQL belum berjalan, database belum diimpor, atau kredensial salah | Jalankan MySQL, impor `database.sql`, periksa konstanta DB di `config.php` |
| "Token keamanan (CSRF) tidak valid" | Halaman terlalu lama terbuka atau sesi berakhir | Muat ulang halaman lalu kirim form kembali |
| Box art gagal diunggah | Ekstensi `fileinfo` nonaktif, folder tidak dapat ditulis, atau berkas > 2 MB | Aktifkan `fileinfo`, atur izin `uploads/`, kompres gambar |
| Kit tidak dapat dihapus | Kit sudah memiliki riwayat mutasi | Biarkan kit di katalog; riwayat mutasi memang tidak dapat dihapus |
| Login selalu gagal | Akun nonaktif atau kata sandi salah | Minta admin mengaktifkan akun dan memeriksa kredensial |
| Tampilan tanpa warna | `style.css` tidak termuat | Pastikan aplikasi diakses melalui web server di folder proyek, bukan membuka file PHP langsung |

## Dokumentasi Lain

- [`docs/rkpl.md`](docs/rkpl.md) — dokumentasi enam tahap RKPL: analisis kebutuhan, perancangan, antarmuka, implementasi, pengujian, serta deployment dan pemeliharaan.
- [`docs/pentest.md`](docs/pentest.md) — checklist uji penetrasi berbasis OWASP Top 10, termasuk SQLi, XSS, CSRF, IDOR/Broken Access Control, Unrestricted File Upload, dan Race Condition pada Stock Out.
