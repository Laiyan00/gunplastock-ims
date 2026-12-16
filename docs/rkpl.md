# Dokumen RKPL — GunplaStock Inventory Management System

## Identitas Dokumen

| Atribut | Keterangan |
|---|---|
| Produk | GunplaStock Inventory Management System (IMS) |
| Repositori | `gunplastock-ims` |
| Teknologi | Native PHP 8+, MySQL (PDO), HTML5, Vanilla CSS |
| Jenis aplikasi | Aplikasi web manajemen stok model kit Gunpla |
| Cakupan dokumen | Enam tahap RKPL: analisis kebutuhan, perancangan, antarmuka, implementasi, pengujian, serta deployment dan pemeliharaan |
| Dokumen terkait | [`README.md`](../README.md), [`docs/pentest.md`](pentest.md), [`database.sql`](../database.sql) |

Dokumen ini menjadi acuan tunggal untuk memahami **apa** yang dibangun, **mengapa** dibangun, **bagaimana** dirancang dan diimplementasikan, **bagaimana** diuji, dan **bagaimana** dioperasikan. Isi dokumen mengikuti implementasi nyata di repositori; fitur yang belum tersedia ditempatkan secara eksplisit di rencana pengembangan Tahap 6.

---

## Tahap 1 — Analisis Kebutuhan

### 1.1 Latar Belakang dan Masalah

Penjual dan kolektor model kit Gunpla umumnya mengelola stok dengan pencatatan manual atau spreadsheet. Cara ini menimbulkan beberapa masalah:

1. Stok fisik sering berbeda dengan catatan karena barang keluar tidak langsung dicatat.
2. Kit populer kehabisan stok tanpa peringatan, sementara kit lain menumpuk terlalu lama.
3. Pemilik sulit mengetahui nilai modal yang tertanam dan potensi nilai jual inventaris.
4. Tidak ada pemisahan hak akses antara pemilik, petugas gudang, dan pengunjung yang hanya ingin melihat katalog.
5. Perubahan data stok tidak memiliki jejak audit, sehingga sulit ditelusuri bila terjadi selisih.

GunplaStock hadir sebagai aplikasi web ringan yang dapat dijalankan di server lokal (XAMPP, Laragon, atau PHP built-in server) untuk menjawab kelima masalah tersebut.

### 1.2 Tujuan dan Indikator Keberhasilan

| Tujuan | Indikator keberhasilan |
|---|---|
| Mencatat stok secara terpercaya | Setiap perubahan stok memiliki baris mutasi dengan stok sebelum dan sesudah yang konsisten |
| Mencegah stok minus | Transaksi OUT atau ADJUSTMENT negatif yang melebihi stok selalu ditolak, termasuk saat ada permintaan bersamaan |
| Memberi peringatan dini | Dashboard menampilkan seluruh kit dengan `stok_saat_ini <= stok_minimum` |
| Menjaga kerahasiaan data sensitif | Harga modal, valuasi, manajemen akun, dan audit log hanya dapat diakses admin |
| Menyediakan jejak audit | Login, logout, perubahan kit, mutasi, dan perubahan akun tercatat dengan waktu, pengguna, dan IP |
| Menyediakan katalog yang mudah ditelusuri | Pencarian SKU/nama dan kombinasi filter Grade, Skala, dan Status Stok bekerja pada satu halaman |

### 1.3 Ruang Lingkup

**Termasuk dalam lingkup:**

- Autentikasi username dan kata sandi, sesi aman, dan logout.
- Otorisasi berbasis peran: `admin`, `staff`, dan `viewer`.
- Dashboard ringkasan inventaris dan Low Stock Alert.
- Katalog kit dengan pencarian, filter, serta CRUD master kit dan unggah box art khusus admin.
- Mutasi stok IN, OUT, dan ADJUSTMENT dengan riwayat permanen.
- Manajemen akun pengguna dan pemantauan audit log khusus admin.
- Dokumentasi instalasi, RKPL, dan checklist uji penetrasi.

**Di luar lingkup versi ini:**

- Registrasi mandiri, lupa kata sandi, verifikasi email, dan autentikasi dua faktor.
- Ekspor laporan (PDF/Excel), cetak faktur, dan integrasi pembayaran.
- Multi-gudang, multi-cabang, dan transfer antar-lokasi.
- REST API publik, aplikasi mobile native, dan notifikasi push/WhatsApp.
- Keranjang belanja atau toko online untuk pelanggan.

### 1.4 Pemangku Kepentingan dan Peran

| Peran | Deskripsi | Kebutuhan utama |
|---|---|---|
| Admin (pemilik toko) | Pemilik atau manajer yang bertanggung jawab atas inventaris dan akun | Kontrol penuh, valuasi modal, koreksi stok, audit aktivitas |
| Staff Gudang | Petugas yang menerima dan mengeluarkan barang | Input barang masuk/keluar yang cepat dan aman |
| Viewer | Kolektor, calon pembeli, atau tamu | Melihat katalog, ketersediaan, dan riwayat tanpa dapat mengubah data |
| Pengembang/pengelola server | Pihak yang memasang dan memelihara aplikasi | Instalasi sederhana, dokumentasi skema, checklist keamanan |

### 1.5 Kebutuhan Fungsional

| ID | Kebutuhan | Peran terkait | Prioritas |
|---|---|---|---|
| RF-01 | Pengguna dapat login dengan username dan kata sandi; kredensial salah menghasilkan pesan generik "Username atau password salah" | Semua | Wajib |
| RF-02 | Sistem membatasi akses halaman dan aksi berdasarkan role; akses tidak sah mendapat HTTP 403 | Semua | Wajib |
| RF-03 | Pengguna dapat logout; sesi dihancurkan dan pengguna diarahkan ke halaman login | Semua | Wajib |
| RF-04 | Dashboard menampilkan Total SKU, Total Unit Fisik, dan jumlah SKU Low Stock | Semua | Wajib |
| RF-05 | Dashboard menampilkan Total Valuasi Modal dan Potensi Nilai Jual hanya untuk admin | Admin | Wajib |
| RF-06 | Dashboard menampilkan tabel Low Stock Alert berisi kit dengan `stok_saat_ini <= stok_minimum` | Semua | Wajib |
| RF-07 | Katalog dapat dicari berdasarkan SKU atau nama kit | Semua | Wajib |
| RF-08 | Katalog dapat difilter kombinasi Grade, Skala, dan Status Stok (Semua, Ready, Low Stock, Out of Stock) | Semua | Wajib |
| RF-09 | Kolom harga modal hanya ditampilkan untuk admin | Admin | Wajib |
| RF-10 | Admin dapat menambah, mengedit, dan menghapus master kit | Admin | Wajib |
| RF-11 | Admin dapat mengunggah, mengganti, dan menghapus box art kit | Admin | Wajib |
| RF-12 | Semua peran dapat melihat riwayat mutasi stok terbaru; riwayat tidak dapat dihapus | Semua | Wajib |
| RF-13 | Admin dan staff dapat mencatat mutasi IN (menambah stok) dan OUT (mengurangi stok) | Admin, staff | Wajib |
| RF-14 | Admin dapat mencatat mutasi ADJUSTMENT dengan jumlah bertanda dan alasan wajib | Admin | Wajib |
| RF-15 | Sistem menolak OUT atau pengurangan ADJUSTMENT yang membuat `stok_sesudah < 0` | Admin, staff | Wajib |
| RF-16 | Admin dapat menambah pengguna baru dengan username, kata sandi, dan role | Admin | Wajib |
| RF-17 | Admin dapat mengubah role dan mengaktifkan/menonaktifkan akun pengguna lain | Admin | Wajib |
| RF-18 | Admin dapat memantau audit log terbaru | Admin | Wajib |

### 1.6 Kebutuhan Nonfungsional

| ID | Kategori | Kebutuhan | Cara pemenuhan |
|---|---|---|---|
| RNF-01 | Keamanan | Mengurangi risiko OWASP Top 10: SQLi, XSS, CSRF, broken access control, unrestricted upload | Prepared statement, `e()`, token CSRF, `require_role()`, validasi MIME + nama acak |
| RNF-02 | Integritas data | Stok tidak boleh negatif dan tidak boleh salah hitung karena permintaan bersamaan | Transaksi + `SELECT ... FOR UPDATE`, rollback saat gagal |
| RNF-03 | Auditabilitas | Aktivitas penting dapat ditelusuri hingga pengguna, waktu, dan alamat IP | Tabel `audit_logs` dan helper `log_audit()` |
| RNF-04 | Kegunaan | Antarmuka bersih, konsisten, dan dapat dipakai di desktop maupun ponsel | Grid/flexbox responsif, navigasi konsisten, lencana status berwarna |
| RNF-05 | Kompatibilitas | Berjalan di PHP 8.0+ dan MySQL 8+/MariaDB 10.4+ tanpa framework atau CDN | Sintaks PHP 8.0, PDO, CSS murni, font sistem |
| RNF-06 | Portabilitas | Mudah dipasang di XAMPP, Laragon, atau server Linux | Satu berkas SQL, konfigurasi konstanta di `config.php`, README langkah demi langkah |
| RNF-07 | Pemeliharaan | Kode mudah dibaca dan diubah | Pemisahan halaman per fitur, helper bersama di `config.php`, penamaan konsisten |
| RNF-08 | Kinerja | Halaman merespons cepat untuk skala ratusan hingga ribuan kit | Indeks pada `sku`, `grade`, `skala`, `created_at`; batas 200 mutasi dan 150 log terbaru |

### 1.7 Aturan Bisnis

| ID | Aturan |
|---|---|
| RB-01 | Status stok: **Out of Stock** bila `stok_saat_ini <= 0`; **Low Stock** bila `0 < stok_saat_ini <= stok_minimum`; **Ready** bila `stok_saat_ini > stok_minimum`. |
| RB-02 | SKU bersifat unik dan wajib diisi (maksimal 30 karakter). Nama kit, grade, skala, seri, harga modal, harga jual, dan stok minimum wajib valid. |
| RB-03 | Grade yang diizinkan: `EG`, `HG`, `RG`, `MG`, `MGEX`, `PG`, `SD`, `FM`. |
| RB-04 | Kit baru selalu dibuat dengan `stok_saat_ini = 0`. Form tambah/edit tidak boleh mengubah stok. |
| RB-05 | Setiap perubahan stok wajib melalui mutasi IN, OUT, atau ADJUSTMENT. |
| RB-06 | IN: `jumlah > 0`, `stok_sesudah = stok_sebelum + jumlah`. |
| RB-07 | OUT: `jumlah > 0`, `stok_sesudah = stok_sebelum - jumlah`; ditolak bila `stok_sesudah < 0`. |
| RB-08 | ADJUSTMENT: `jumlah` bilangan bulat bukan nol dan bertanda; `stok_sesudah = stok_sebelum + jumlah`; alasan wajib; ditolak bila `stok_sesudah < 0`. Hanya admin. |
| RB-09 | Keterangan wajib diisi untuk semua mutasi dan maksimal 500 karakter. |
| RB-10 | Riwayat mutasi bersifat append-only: tidak ada fitur edit atau hapus. Kit yang sudah memiliki mutasi tidak dapat dihapus (FK `ON DELETE RESTRICT`). |
| RB-11 | Akun nonaktif (`is_active = 0`) tidak dapat login dan sesi aktifnya berakhir pada pemeriksaan berikutnya. |
| RB-12 | Admin tidak dapat mengubah role akun sendiri dan tidak dapat menonaktifkan akun sendiri, sehingga selalu ada minimal satu admin aktif. |
| RB-13 | Box art harus berformat JPG, JPEG, PNG, atau WEBP; ekstensi harus cocok dengan MIME `image/jpeg`, `image/png`, atau `image/webp`; ukuran maksimal 2 MB; nama berkas diacak 32 karakter heksadesimal. |
| RB-14 | File box art hanya dapat diunggah oleh admin melalui form kit. |
| RB-15 | Pesan gagal login selalu generik untuk mencegah enumerasi username. |

### 1.8 Asumsi dan Batasan

- Aplikasi dijalankan sebagai layanan tunggal dengan satu database MySQL.
- Satu kit memiliki satu box art dan satu nilai stok.
- Waktu aplikasi memakai zona `Asia/Jakarta`; `database.sql` menyetel zona sesi `+07:00`.
- Pengelolaan pengguna dilakukan oleh admin; tidak ada alur reset kata sandi mandiri pada versi ini.
- Perlindungan tambahan seperti HTTPS, WAF, rate limiting, dan pembatasan eksekusi skrip di `uploads/` merupakan tanggung jawab konfigurasi server.

---

## Tahap 2 — Perancangan Sistem dan Basis Data

### 2.1 Arsitektur Aplikasi

GunplaStock memakai arsitektur **monolit modular berbasis halaman** (page-based native PHP). Tidak ada router framework; setiap URL langsung dipetakan ke satu berkas PHP di root repositori.

```text
Browser
   │  HTTP (GET/POST + cookie sesi)
   ▼
[ style.css ]  ◄── aset statis
   │
   ▼
index.php / dashboard.php / kits.php / mutations.php / admin.php / logout.php
   │  require_once config.php
   ▼
config.php
   ├── Koneksi PDO (errormode exception, emulated prepares = false)
   ├── Sesi aman, require_login(), require_role()
   ├── CSRF, e(), flash, log_audit()
   ├── Validasi & upload box art
   └── render_header() / render_footer() / render_abort_page()
   │
   ▼
MySQL gunplastock_db (InnoDB)
   ├── users
   ├── gunpla_kits
   ├── stock_mutations
   └── audit_logs
   │
   └── uploads/ (berkas box art dengan nama acak)
```

**Pola alur setiap halaman:**

1. `require_once config.php` lalu `start_secure_session()` (bila belum dimulai oleh helper).
2. Autentikasi dan otorisasi dengan `require_login()` atau `require_role()`.
3. Jika metode POST: verifikasi CSRF, validasi input, jalankan transaksi database, catat audit, lalu **redirect** (pola Post/Redirect/Get) atau tampilkan kembali form dengan galat.
4. Ambil data tampilan dengan prepared statement.
5. Render header/navbar bersama, konten halaman, lalu footer.

### 2.2 Rancangan Basis Data

Database `gunplastock_db` menggunakan engine InnoDB, charset `utf8mb4`, dan collation `utf8mb4_unicode_ci`.

```mermaid
erDiagram
    USERS ||--o{ STOCK_MUTATIONS : "mencatat"
    GUNPLA_KITS ||--o{ STOCK_MUTATIONS : "mengalami"
    USERS |o--o{ AUDIT_LOGS : "menghasilkan"

    USERS {
        int id_user PK
        varchar username UK
        varchar password_hash
        enum role
        tinyint is_active
        timestamp created_at
    }

    GUNPLA_KITS {
        int id_kit PK
        varchar sku UK
        varchar nama_kit
        enum grade
        varchar skala
        varchar seri
        int harga_modal
        int harga_jual
        int stok_saat_ini
        int stok_minimum
        varchar box_art_path
        timestamp updated_at
    }

    STOCK_MUTATIONS {
        int id_mutasi PK
        int id_kit FK
        int id_user FK
        enum tipe_mutasi
        int jumlah
        int stok_sebelum
        int stok_sesudah
        text keterangan
        timestamp created_at
    }

    AUDIT_LOGS {
        int id_log PK
        int id_user FK
        varchar aksi
        text detail
        varchar ip_address
        timestamp created_at
    }
```

**Keputusan desain utama:**

| Keputusan | Alasan |
|---|---|
| `stock_mutations.id_kit` memakai `ON DELETE RESTRICT` | Master kit yang punya riwayat tidak boleh hilang dan meninggalkan mutasi yatim |
| `stock_mutations.id_user` memakai `ON DELETE RESTRICT` | Nama petugas yang mencatat mutasi harus tetap dapat ditelusuri |
| `audit_logs.id_user` memakai `ON DELETE SET NULL` | Log tetap ada meskipun pengguna dihapus pada masa depan; percobaan login gagal dicatat dengan `id_user = NULL` |
| `jumlah` bertipe `INT` bertanda | ADJUSTMENT membutuhkan selisih positif maupun negatif |
| `sku` dan `username` memakai `UNIQUE KEY` | Mencegah duplikasi di level database, bukan hanya validasi aplikasi |
| `stok_saat_ini` dan `stok_sesudah` disimpan eksplisit | Memudahkan audit dan penelusuran selisih tanpa menghitung ulang seluruh kartu stok |
| `box_art_path` menyimpan path relatif `uploads/<hex>.<ext>` | Mudah dipindahkan dan hanya nama berkas dasar yang dipakai saat akses/hapus |
| `updated_at` otomatis `ON UPDATE CURRENT_TIMESTAMP` | Menandai perubahan terakhir master kit |

**Indeks pendukung:**

- `users`: `uq_users_username (username)`.
- `gunpla_kits`: `uq_gunpla_kits_sku (sku)`, `idx_gunpla_kits_grade (grade)`, `idx_gunpla_kits_skala (skala)`.
- `stock_mutations`: `idx_mutasi_kit (id_kit)`, `idx_mutasi_user (id_user)`, `idx_mutasi_created_at (created_at)`.
- `audit_logs`: `idx_audit_user (id_user)`, `idx_audit_created_at (created_at)`.

### 2.3 Matriks Otorisasi (RBAC)

| Kemampuan | Admin | Staff | Viewer | Penegakan |
|---|:---:|:---:|:---:|---|
| Login dan logout | Ya | Ya | Ya | `index.php`, `logout.php` |
| Lihat dashboard dan Low Stock Alert | Ya | Ya | Ya | `require_login()` |
| Lihat katalog, cari, filter | Ya | Ya | Ya | `require_login()` |
| Lihat harga modal dan valuasi | Ya | Tidak | Tidak | Kondisi `$is_admin` pada query dan tampilan |
| Tambah/edit/hapus kit, unggah box art | Ya | Tidak | Tidak | `require_role($pdo, ['admin'])` pada POST dan mode edit |
| Lihat riwayat mutasi | Ya | Ya | Ya | `require_login()` |
| Catat mutasi IN/OUT | Ya | Ya | Tidak | `require_role($pdo, ['admin', 'staff'])` |
| Catat mutasi ADJUSTMENT | Ya | Tidak | Tidak | Pemeriksaan role pada POST; radio hanya dirender untuk admin |
| Kelola pengguna dan lihat audit log | Ya | Tidak | Tidak | `require_role($pdo, ['admin'])` di awal `admin.php` |

Penegakan dilakukan di **server** sebelum output dan sebelum query perubahan data. Penyembunyian tombol atau kolom di tampilan hanya lapisan tambahan, bukan satu-satunya kontrol.

### 2.4 Rancangan Alur Proses Utama

#### A. Login

```text
GET index.php ──► tampilkan form + token CSRF
POST index.php
  1. require_csrf()                                   (403 bila token salah)
  2. SELECT user berdasarkan username                 (prepared statement)
  3. password_verify(password, hash)                  (hash dummy bila user tidak ada)
  4. jika gagal / nonaktif → log_audit(LOGIN_FAILED) → pesan generik
  5. jika sukses → session_regenerate_id(true)
                 → isi $_SESSION (id_user, username, role)
                 → hapus csrf_token lama
                 → log_audit(LOGIN_SUCCESS)
                 → redirect dashboard.php
```

#### B. Mutasi Stok (Integritas Transaksi)

```text
POST mutations.php
  1. require_csrf()
  2. require_role(['admin', 'staff'])
  3. Tolak ADJUSTMENT oleh non-admin dengan 403
  4. Validasi tipe, kit, jumlah, keterangan
     - IN/OUT     : bilangan bulat > 0
     - ADJUSTMENT : bilangan bulat ≠ 0, boleh negatif
  5. BEGIN TRANSACTION
  6. SELECT id_kit, sku, stok_saat_ini ... FOR UPDATE   ← mengunci baris kit
  7. Hitung stok_sesudah sesuai tipe
  8. Jika OUT / ADJUSTMENT negatif menghasilkan stok_sesudah < 0 → ROLLBACK + galat
  9. INSERT stock_mutations (tipe, jumlah, stok_sebelum, stok_sesudah, keterangan)
 10. UPDATE gunpla_kits SET stok_saat_ini = stok_sesudah
 11. log_audit(MUTATION_<TIPE>, detail)
 12. COMMIT
 13. redirect mutations.php + flash sukses
     (Exception/Throwable → ROLLBACK + pesan galat umum)
```

Karena baris kit dikunci dengan `FOR UPDATE`, permintaan OUT bersamaan untuk kit yang sama diproses berurutan. Permintaan kedua membaca stok terbaru setelah permintaan pertama commit.

#### C. Unggah Box Art

```text
POST kits.php (action=save_kit, admin)
  1. Validasi field teks & angka; cek SKU unik
  2. Jika tidak ada galat teks → handle_box_art_upload()
       a. Kode galat PHP upload harus UPLOAD_ERR_OK
       b. is_uploaded_file() dan ukuran 0 < size <= 2 MB
       c. Ekstensi asli ∈ {jpg, jpeg, png, webp}
       d. finfo_file() → MIME harus image/jpeg, image/png, atau image/webp
       e. Ekstensi harus cocok dengan MIME
       f. getimagesize() memastikan gambar dapat dibaca
       g. Nama baru = bin2hex(random_bytes(16)) + ekstensi kanonik
       h. move_uploaded_file() ke uploads/
  3. BEGIN TRANSACTION → INSERT/UPDATE gunpla_kits → log_audit → COMMIT
  4. Gagal database → ROLLBACK + hapus berkas baru
  5. Ganti/hapus box art → hapus berkas lama setelah COMMIT berhasil
```

---

## Tahap 3 — Perancangan Antarmuka dan Pengalaman Pengguna

### 3.1 Prinsip Desain

1. **Satu bahasa visual.** Semua halaman setelah login memakai topbar gelap, navigasi pill, kartu putih, dan latar abu kebiruan yang konsisten melalui `render_header()`.
2. **Fokus pada stok.** Angka penting (Total SKU, unit fisik, low stock, valuasi) tampil lebih besar sebelum tabel detail.
3. **Warna sebagai status.** Hijau, kuning, dan merah hanya dipakai untuk status yang mudah dikenali; teks tetap disertakan agar tidak bergantung pada warna semata.
4. **Aksi utama jelas.** Tombol primer berwarna biru; aksi berisiko seperti hapus/nonaktifkan memakai gaya bahaya dan konfirmasi.
5. **Umpan balik langsung.** Keberhasilan aksi ditampilkan sebagai flash message setelah redirect; galat validasi tampil di dekat form tanpa menghilangkan isian pengguna.
6. **Tanpa dependensi eksternal.** Tidak ada font, ikon, atau pustaka CSS dari CDN sehingga tampilan tetap utuh saat offline.

### 3.2 Peta Halaman

| Berkas | Akses | Komponen utama | Aksi |
|---|---|---|---|
| `index.php` | Publik | Panel branding + kartu login | Login dengan CSRF |
| `dashboard.php` | Semua role | Grid kartu statistik, kartu Low Stock Alert, tabel | Lihat ringkasan; tautan ke mutasi/katalog |
| `kits.php` | Semua role (CRUD khusus admin) | Heading, form master kit (admin), bar filter GET, tabel katalog | Cari/filter; admin: tambah, edit, hapus, unggah box art |
| `mutations.php` | Semua role (input admin/staff) | Heading, form mutasi (admin/staff), tabel riwayat | Input IN/OUT; admin: ADJUSTMENT; semua: lihat riwayat |
| `admin.php` | Admin | Grid form tambah akun + tabel pengguna, tabel audit log | Tambah pengguna, ubah role, aktif/nonaktifkan akun |
| `logout.php` | Pengguna login | Tidak merender halaman | Hancurkan sesi lalu redirect ke login |

Navigasi topbar menampilkan tautan berbeda menurut role:

- **Semua role:** Dashboard, Katalog Kit, Mutasi Stok.
- **Admin saja:** Akun & Audit.
- **Semua role:** nama pengguna, lencana role, tombol Keluar.

### 3.3 Semantik Warna Lencana

| Status | Kelas CSS | Warna | Makna |
|---|---|---|---|
| Ready | `.badge-ready` | Hijau | `stok_saat_ini > stok_minimum` |
| Low Stock | `.badge-low` | Kuning | `0 < stok_saat_ini <= stok_minimum` |
| Out of Stock | `.badge-out` | Merah | `stok_saat_ini <= 0` |

Lencana lain:

- **Role:** admin (oranye lembut), staff (biru lembut), viewer (abu kebiruan).
- **Tipe mutasi:** Stock In (hijau), Stock Out (merah), Adjustment (biru).
- **Valuasi:** aksen hijau pada kartu modal dan potensi jual agar berbeda dari kartu jumlah unit.

### 3.4 Tata Letak Responsif dan Aksesibilitas

- **Breakpoint utama:** 1120 px (filter dan grid admin menjadi satu kolom), 980 px (navigasi pindah ke baris sendiri dan dapat digeser horizontal; login menjadi satu kolom), 720 px (form dua kolom menjadi satu kolom), 540 px (padding dan tipografi diperkecil).
- **Tabel:** dibungkus `.table-wrap` dengan `overflow-x: auto`, sehingga di layar sempit tabel dapat digeser tanpa memotong halaman.
- **Form:** label selalu terhubung ke input melalui `for`/`id`; field wajib memakai atribut `required`; input angka memakai `min`, `step`, dan `inputmode` yang sesuai.
- **Aksesibilitas:** navigasi memakai `aria-label`, tautan aktif memakai `aria-current="page"`, pesan flash memakai `aria-live="polite"`/`role="alert"`, tombol ikon memiliki teks, dan fokus keyboard terlihat melalui `:focus-visible`.
- **Media:** `@media (prefers-reduced-motion: reduce)` mematikan transisi bagi pengguna yang memintanya.
- **Pencarian dan filter:** memakai metode GET sehingga hasil dapat dibagikan melalui URL dan tombol kembali browser tetap berfungsi.

### 3.5 Wireframe Ringkas

```text
┌──────────────────────────────────────────────────────────────────────┐
│ [G] GunplaStock   Dashboard  Katalog Kit  Mutasi Stok  Akun&Audit   │
│                                               admin_gunpla [Admin] Keluar │
├──────────────────────────────────────────────────────────────────────┤
│ Eyebrow                                                              │
│ Judul Halaman                               [Aksi utama]             │
│ Lead singkat                                                         │
│                                                                      │
│ [ Total SKU ] [ Total Unit ] [ SKU Low Stock ] [ Modal ] [ Jual ]    │
│                                                                      │
│ ┌ Kartu ───────────────────────────────────────────────────────────┐ │
│ │ Judul kartu + subjudul                              [count pill] │ │
│ │ ┌ tabel / form / empty state ──────────────────────────────────┐ │ │
│ │ └───────────────────────────────────────────────────────────────┘ │ │
│ └───────────────────────────────────────────────────────────────────┘ │
└──────────────────────────────────────────────────────────────────────┘
```

Halaman login memakai dua panel: panel kiri bergaya gelap berisi identitas produk dan nilai utama; panel kanan berisi form login yang ringkas. Pada layar di bawah 980 px kedua panel disusun vertikal.

---

## Tahap 4 — Implementasi

### 4.1 Pemetaan Berkas

| Berkas | Tanggung jawab |
|---|---|
| `database.sql` | DDL 4 tabel, indeks, foreign key, 3 akun, 8 kit, 12 mutasi awal, 1 log instalasi |
| `config.php` | Koneksi PDO, header keamanan, sesi, RBAC, error page, CSRF, `e()`, flash, audit, helper format/validasi, upload, header/footer |
| `index.php` | Login, verifikasi kredensial, regenerasi sesi, audit login |
| `logout.php` | Audit logout, penghancuran sesi dan cookie, redirect |
| `dashboard.php` | Query agregat, kartu statistik, query Low Stock Alert, render tabel |
| `kits.php` | CRUD kit, upload/hapus box art, pencarian, filter kombinasi, tabel katalog |
| `mutations.php` | Validasi mutasi, transaksi stok, riwayat 200 mutasi terbaru |
| `admin.php` | Tambah pengguna, ubah role, aktif/nonaktifkan akun, 150 audit log terbaru |
| `style.css` | Design token, komponen, halaman login, tabel, form, responsif |
| `docs/rkpl.md` | Dokumen enam tahap ini |
| `docs/pentest.md` | Checklist uji penetrasi OWASP Top 10 |
| `README.md` | Panduan instalasi, akun, skema, pemecahan masalah |
| `.gitignore` | Mengabaikan `uploads/*` kecuali `.gitkeep` serta log/editor |

### 4.2 Detail Implementasi per Modul

#### `config.php`

- **Koneksi:** `new PDO('mysql:host=localhost;dbname=gunplastock_db;charset=utf8mb4', 'root', '', [...])` dengan `ERRMODE_EXCEPTION`, `DEFAULT_FETCH_MODE => FETCH_ASSOC`, dan `EMULATE_PREPARES => false`. Kegagalan koneksi dicatat ke `error_log` dan pengguna melihat halaman 500 generik tanpa detail kredensial.
- **Sesi:** `start_secure_session()` menyetel `session.use_strict_mode`, `use_only_cookies`, `cookie_httponly`, nama sesi `gunplastock_session`, serta parameter cookie `httponly`, `samesite=Lax`, dan `secure` bila permintaan HTTPS.
- **Autentikasi ulang:** `get_authenticated_user()` selalu membaca ulang `users` dari database. Jika akun dihapus atau `is_active = 0`, sesi dihancurkan. Role di `$_SESSION` disegarkan dari database sehingga perubahan role oleh admin langsung berlaku.
- **RBAC:** `require_login()` mengarahkan pengguna tanpa sesi ke `index.php`; sesi tidak valid diarahkan ke `index.php?expired=1`. `require_role()` memanggil `render_abort_page(403, ...)` bila role tidak diizinkan.
- **CSRF:** token 32 byte acak per sesi (`bin2hex(random_bytes(32))`), dibandingkan dengan `hash_equals()`. `require_csrf()` menghentikan permintaan dengan HTTP 403 bila token tidak ada atau salah.
- **Escaping:** `e($string)` mengembalikan `htmlspecialchars((string) $string, ENT_QUOTES, 'UTF-8')`. Seluruh nilai dinamis di template dicetak melalui `e()`, termasuk nilai `value` atribut, opsi `<option>`, dan pesan flash.
- **Audit:** `log_audit(PDO $pdo, ?int $id_user, string $aksi, string $detail)` memotong `aksi` maksimal 100 karakter, `ip_address` maksimal 45 karakter dari `$_SERVER['REMOTE_ADDR']`, dan menyimpan detail apa adanya. Saat dipanggil di dalam transaksi, log ikut ter-commit atau ter-rollback bersama perubahan.
- **Upload:** lihat Tahap 2.4.C. Fungsi `delete_box_art_file()` hanya memakai `basename()` dan selalu mengarah ke `__DIR__ . '/uploads/'`.
- **Tampilan:** `render_header($title, $user, $active)` mencetak doctype, `<head>`, topbar, navigasi berbasis role, area pengguna, `<main>`, dan flash. `render_footer()` menutup `<main>` dan dokumen.

#### `index.php` dan `logout.php`

- Pemeriksaan CSRF dilakukan sebelum membaca kredensial.
- Query user memakai named placeholder. Bila username tidak ditemukan, `password_verify()` tetap dijalankan terhadap hash dummy agar waktu respons tidak membedakan username ada atau tidak.
- Akun nonaktif dengan kata sandi benar dicatat sebagai `LOGIN_FAILED` dengan alasan "akun nonaktif"; pengguna tetap melihat pesan generik.
- Login sukses memanggil `session_regenerate_id(true)`, mengisi sesi, menghapus token CSRF lama, mencatat `LOGIN_SUCCESS`, lalu redirect ke dashboard.
- Logout mencatat `LOGOUT` (kegagalan audit tidak menghalangi logout), menghapus array sesi, meng-expire cookie dengan atribut yang sama, memanggil `session_destroy()`, dan redirect ke `index.php?logged_out=1`.

#### `dashboard.php`

- Query ringkasan: `COUNT(*)`, `SUM(stok_saat_ini)`, dan `SUM(CASE WHEN stok_saat_ini <= stok_minimum THEN 1 ELSE 0 END)`.
- Query valuasi hanya dijalankan bila `$user['role'] === 'admin'`: `SUM(stok_saat_ini * harga_modal)` dan `SUM(stok_saat_ini * harga_jual)`.
- Low Stock Alert mengambil kit dengan `stok_saat_ini <= stok_minimum`, diurutkan dari stok terendah lalu nama kit. Status tiap baris dihitung dengan `get_stock_status()` sehingga kit berstok 0 tampil sebagai Out of Stock dan tetap masuk daftar peringatan.

#### `kits.php`

- Semua query katalog memakai positional placeholder. Pola pencarian dibuat oleh `like_pattern()` yang meng-escape `%`, `_`, dan `!`, lalu dipakai dengan `LIKE ? ESCAPE '!'`.
- Filter disusun dinamis: `(sku LIKE ? OR nama_kit LIKE ?)`, `grade = ?`, `skala = ?`, dan kondisi status (`stok_saat_ini > stok_minimum`, `stok_saat_ini > 0 AND stok_saat_ini <= stok_minimum`, atau `stok_saat_ini <= 0`).
- Daftar skala pada dropdown diambil dari `SELECT DISTINCT skala FROM gunpla_kits`.
- Aksi `delete_kit` dan `save_kit` diawali `require_csrf()` lalu `require_role($pdo, ['admin'])`.
- Mode edit melalui GET (`?edit=<id>`) juga menolak non-admin dengan 403. ID divalidasi sebagai bilangan bulat positif.
- Validasi server mencakup field wajib, panjang karakter (`text_length()` memakai `mb_strlen` bila ada), grade terhadap konstanta `GRADES`, bilangan bulat non-negatif dengan batas atas 2.000.000.000, dan keunikan SKU.
- Operasi INSERT/UPDATE/DELETE beserta audit dibungkus transaksi. Jika INSERT/UPDATE gagal setelah berkas terunggah, berkas baru dihapus. Jika penggantian box art berhasil, berkas lama dihapus setelah commit.
- Penghapusan kit memeriksa jumlah mutasi terlebih dahulu. Bila ada mutasi, transaksi di-rollback dan pengguna mendapat pesan bahwa kit tidak dapat dihapus. Foreign key `ON DELETE RESTRICT` menjadi pengaman terakhir.
- Tabel katalog hanya merender kolom Harga Modal dan kolom Aksi bila `$is_admin` bernilai benar.

#### `mutations.php`

- Tipe mutasi yang diizinkan ditentukan di server: `IN`, `OUT`, `ADJUSTMENT`. Staff yang mengirim `ADJUSTMENT` ditolak 403.
- IN/OUT divalidasi dengan `parse_non_negative_int()` dan harus lebih dari 0. ADJUSTMENT divalidasi dengan `parse_signed_int()` dan tidak boleh 0. Nilai dibatasi 1.000.000.000 per transaksi untuk mencegah overflow.
- Transaksi memakai `SELECT ... FOR UPDATE`. Pemeriksaan `stok_sesudah < 0` dilakukan sebelum INSERT/UPDATE. Batas atas stok 2.000.000.000 juga diperiksa.
- Jika stok tidak mencukupi, pesan galat menyebut SKU, stok saat ini, dan jumlah yang diminta tanpa mengubah data.
- Riwayat diambil dengan `INNER JOIN` ke `gunpla_kits` dan `users`, diurutkan `created_at DESC, id_mutasi DESC`, dibatasi 200 baris. Tidak ada aksi edit/hapus pada riwayat.
- Tampilan jumlah: IN `+n`, OUT `-n`, ADJUSTMENT memakai tanda selisih asli (`+n`, `-n`).

#### `admin.php`

- Halaman diawali `require_role($pdo, ['admin'])`; role lain mendapat 403 sebelum konten dirender.
- **Tambah pengguna:** username divalidasi dengan regex `^[A-Za-z0-9._-]{3,50}$`, kata sandi 8–72 byte, role harus salah satu dari `ROLES`. Password di-hash dengan `password_hash($password, PASSWORD_DEFAULT)`. Duplikasi username dicegah di aplikasi dan unique key database.
- **Ubah role:** target dikunci `FOR UPDATE`; admin tidak dapat mengubah role sendiri. Audit mencatat role lama dan baru.
- **Aktif/nonaktif:** nilai `is_active` hanya `0` atau `1`; admin tidak dapat menonaktifkan diri sendiri. Menonaktifkan pengguna membuat sesi pengguna tersebut tidak valid pada permintaan berikutnya.
- Ketiga aksi memakai transaksi untuk perubahan data + audit, lalu redirect dengan flash.
- Audit log diambil dengan `LEFT JOIN` agar baris dengan `id_user = NULL` tetap tampil, dibatasi 150 baris terbaru, dengan binding `PDO::PARAM_INT` untuk `LIMIT`.

### 4.3 Ringkasan Kontrol Keamanan

| Ancaman | Kontrol implementasi |
|---|---|
| SQL Injection | Prepared statement native (`EMULATE_PREPARES => false`) untuk semua input; `LIMIT` di-bind sebagai integer; tidak ada konkatenasi input ke SQL |
| Reflected/Stored XSS | `e()` pada semua output; konfirmasi hapus/nonaktif memakai teks statis, bukan data pengguna; tidak ada `innerHTML` atau eval |
| CSRF | Token per sesi + `hash_equals()` + `require_csrf()` pada seluruh POST; cookie `SameSite=Lax` |
| Broken Access Control / IDOR | `require_role()` di server; admin.php, aksi kit, dan ADJUSTMENT diperiksa ulang; ID target selalu dicari di database; admin tidak bisa mengunci diri sendiri |
| Session fixation/hijacking | `session_regenerate_id(true)` setelah login, strict mode, cookie HttpOnly + SameSite + Secure di HTTPS, sesi dihancurkan saat logout/nonaktif |
| Unrestricted File Upload | Whitelist ekstensi, MIME `finfo_file()`, kecocokan ekstensi–MIME, `getimagesize()`, batas 2 MB, nama acak, hanya admin |
| Path traversal | Path box art dibentuk dari `basename()` dan folder tetap `__DIR__ . '/uploads/'` |
| Race condition stok | `FOR UPDATE` + transaksi + validasi stok di dalam transaksi |
| Overflow / input tidak wajar | Validasi bilangan bulat, batas nilai, validasi panjang teks, regex username |
| User enumeration | Pesan login generik, hash dummy, log internal untuk admin |
| Error disclosure | Exception database dicatat ke `error_log`; pengguna melihat pesan umum; mode produksi disarankan mematikan `display_errors` |

### 4.4 Standar Kode

- `declare(strict_types=1)` di semua berkas PHP.
- Fungsi dan variabel memakai `snake_case`; konstanta memakai `UPPER_SNAKE_CASE`.
- Setiap berkas halaman diawali docblock singkat yang menjelaskan peran dan hak aksesnya.
- Seluruh aksi POST mengikuti pola validasi → transaksi → audit → redirect.
- Tidak ada kode placeholder, `TODO`, atau fungsi kosong.

---

## Tahap 5 — Pengujian dan Penjaminan Mutu

### 5.1 Strategi Pengujian

1. **Pemeriksaan sintaks:** `php -l` pada setiap berkas PHP.
2. **Pengujian fungsional (black-box):** setiap kebutuhan fungsional RF-01 hingga RF-18 diuji melalui browser atau klien HTTP.
3. **Pengujian keamanan:** checklist OWASP Top 10 di `docs/pentest.md` mencakup SQLi, XSS, CSRF, IDOR/Broken Access Control, unrestricted file upload, dan race condition.
4. **Pengujian konkurensi:** beberapa permintaan OUT dikirim bersamaan ke kit dengan stok terbatas; hanya sejumlah stok tersedia yang boleh berhasil.
5. **Pengujian integritas data:** setelah setiap mutasi, `stok_sesudah` baris terakhir harus sama dengan `gunpla_kits.stok_saat_ini`, dan `stok_sebelum` baris baru harus sama dengan `stok_sesudah` baris sebelumnya untuk kit yang sama.

### 5.2 Kasus Uji Fungsional

| ID | Skenario | Langkah ringkas | Hasil yang diharapkan |
|---|---|---|---|
| TC-01 | Login valid | Login `admin_gunpla` / `password123` | Redirect ke dashboard; audit `LOGIN_SUCCESS`; ID sesi berubah |
| TC-02 | Login salah | Login username benar, sandi salah | Tetap di halaman login; pesan generik; audit `LOGIN_FAILED`; tidak ada sesi login |
| TC-03 | Akun nonaktif | Admin menonaktifkan staff, lalu staff mencoba login | Login ditolak dengan pesan generik; audit mencatat akun nonaktif |
| TC-04 | Akses tanpa login | Buka `dashboard.php` tanpa sesi | Redirect ke `index.php` |
| TC-05 | RBAC halaman admin | Login staff/viewer lalu buka `admin.php` | HTTP 403 |
| TC-06 | RBAC aksi kit | Staff mengirim POST `save_kit` dengan token valid | HTTP 403; data tidak berubah |
| TC-07 | RBAC ADJUSTMENT | Staff mengirim POST `tipe_mutasi=ADJUSTMENT` | HTTP 403; stok tidak berubah |
| TC-08 | Dashboard staff/viewer | Login staff lalu buka dashboard | Kartu Total SKU, Unit, Low Stock tampil; kartu valuasi modal/jual tidak ada di HTML |
| TC-09 | Dashboard admin | Login admin | Lima kartu tampil; nilai valuasi = `SUM(stok_saat_ini × harga)` |
| TC-10 | Low Stock Alert | Amati tabel dashboard dengan data seed | HG-002 dan PG-006 (Low Stock), RG-004 dan MG-008 (Out of Stock) tampil |
| TC-11 | Pencarian katalog | Cari `unicorn` dan `HG-003` | Hanya kit yang cocok pada SKU atau nama |
| TC-12 | Filter kombinasi | Grade `HG`, Skala `1/144`, Status `Low Stock` | Hanya HG-002 yang tampil |
| TC-13 | Filter wildcard | Cari `%` atau `_` | Diperlakukan sebagai karakter literal, bukan wildcard |
| TC-14 | Harga modal staff/viewer | Lihat sumber HTML katalog sebagai staff | Teks "Harga Modal" dan nilai modal tidak muncul |
| TC-15 | Tambah kit | Admin mengisi form valid | Kit tersimpan dengan stok 0 dan kolom harga sesuai; audit `KIT_CREATE` |
| TC-16 | SKU duplikat | Tambah kit dengan SKU yang sudah ada | Ditolak dengan pesan SKU sudah digunakan; data lama tidak berubah |
| TC-17 | Edit kit | Admin mengubah nama/harga | Data berubah; stok tidak berubah; audit `KIT_UPDATE` |
| TC-18 | Hapus kit tanpa mutasi | Admin menghapus kit baru yang belum bermutasi | Kit terhapus; box art ikut dihapus; audit `KIT_DELETE` |
| TC-19 | Hapus kit bermutasi | Admin mencoba menghapus kit seed | Ditolak dengan pesan riwayat mutasi; kit tetap ada |
| TC-20 | Upload box art valid | Admin mengunggah PNG/JPG/WEBP ≤ 2 MB | Tersimpan di `uploads/` dengan nama 32 heksadesimal + ekstensi; tampil di katalog |
| TC-21 | Ganti/hapus box art | Admin mengganti lalu mencentang hapus box art | Berkas lama hilang; path database sesuai; berkas baru tetap ada |
| TC-22 | Mutasi IN | Staff mencatat IN 5 untuk kit stok 10 | Stok menjadi 15; baris mutasi 10 → 15; audit `MUTATION_IN` |
| TC-23 | Mutasi OUT valid | Staff mencatat OUT 3 untuk kit stok 10 | Stok menjadi 7; baris mutasi 10 → 7; audit `MUTATION_OUT` |
| TC-24 | Mutasi OUT melebihi stok | OUT 11 untuk kit stok 10 | Ditolak; stok tetap 10; tidak ada baris mutasi baru |
| TC-25 | ADJUSTMENT positif | Admin mencatat +4 dengan alasan | Stok bertambah 4; `jumlah = 4`; audit `MUTATION_ADJUSTMENT` |
| TC-26 | ADJUSTMENT negatif valid | Admin mencatat -2 untuk stok 5 | Stok menjadi 3; `jumlah = -2` |
| TC-27 | ADJUSTMENT negatif berlebih | Admin mencatat -6 untuk stok 5 | Ditolak; stok tetap 5; tidak ada mutasi |
| TC-28 | ADJUSTMENT tanpa alasan | Admin mengirim ADJUSTMENT dengan keterangan kosong | Ditolak dengan pesan alasan wajib |
| TC-29 | Keterangan kosong | IN/OUT tanpa keterangan | Ditolak dengan pesan keterangan wajib |
| TC-30 | Tambah pengguna | Admin menambah `staff_baru` sandi 8+ karakter | Akun aktif dibuat; dapat login; audit `USER_CREATE` |
| TC-31 | Ubah role | Admin mengubah viewer menjadi staff | Role berubah; audit `USER_ROLE_UPDATE` mencatat role lama dan baru |
| TC-32 | Nonaktif/aktifkan akun | Admin menonaktifkan lalu mengaktifkan kembali staff | Status berubah; audit `USER_STATUS_UPDATE`; staff tidak dapat login saat nonaktif |
| TC-33 | Kunci diri sendiri | Admin mencoba menonaktifkan akunnya atau mengubah role sendiri | Aksi ditolak dengan pesan; data tidak berubah |
| TC-34 | Audit log | Lakukan login, mutasi, dan perubahan kit lalu buka `admin.php` | Aktivitas terbaru tampil di atas dengan pengguna, aksi, detail, dan IP |
| TC-35 | Logout | Klik Keluar lalu tekan tombol kembali browser | Sesi tidak valid; membuka halaman terproteksi mengarah ke login |
| TC-36 | Responsif | Buka halaman pada lebar 375 px, 768 px, dan 1366 px | Tidak ada konten terpotong permanen; tabel dapat digeser; form dapat digunakan |

### 5.3 Kasus Uji Keamanan dan Konkurensi

Detail langkah, payload, dan kriteria lulus ada di [`docs/pentest.md`](pentest.md). Ringkasan cakupan:

| Area | Contoh kasus | Rujukan checklist |
|---|---|---|
| SQL Injection | Payload `' OR '1'='1` pada login, `q`, filter, dan parameter ID | PT-A03-01 s.d. PT-A03-04 |
| XSS | `<script>` dan `onerror` pada nama kit, username, keterangan, serta parameter pencarian | PT-A03-05 s.d. PT-A03-08 |
| CSRF | POST tanpa token, token diubah, token dari sesi lain | PT-CSRF-01 s.d. PT-CSRF-04 |
| IDOR / Broken Access Control | Staff mengubah role, viewer mengirim mutasi, akses langsung `?edit=`, akses `admin.php` | PT-A01-01 s.d. PT-A01-08 |
| Unrestricted File Upload | PHP berekstensi `.jpg`, SVG, polyglot, file > 2 MB, path traversal pada nama file | PT-UPL-01 s.d. PT-UPL-08 |
| Race Condition Stock Out | Dua permintaan OUT bersamaan untuk stok 1 | PT-RACE-01 s.d. PT-RACE-03 |

### 5.4 Kriteria Penerimaan

Rilis dianggap memenuhi syarat bila:

1. Seluruh berkas PHP lolos `php -l`.
2. Seluruh kasus uji fungsional menghasilkan perilaku sesuai kolom "Hasil yang diharapkan".
3. Tidak ada kasus keamanan berkategori **Kritis** atau **Tinggi** yang terbuka pada checklist pentest.
4. Setelah pengujian mutasi dan konkurensi, tidak ada stok negatif dan tidak ada selisih antara `stok_saat_ini` dengan `stok_sesudah` mutasi terakhir tiap kit.
5. Database dapat diimpor ulang dari `database.sql` dan aplikasi langsung dapat digunakan dengan akun bawaan.

### 5.5 Matriks Ketertelusuran

| Kebutuhan | Implementasi utama | Kasus uji |
|---|---|---|
| RF-01, RF-02, RF-03 | `index.php`, `logout.php`, `config.php` | TC-01 s.d. TC-04, TC-35 |
| RF-04, RF-05, RF-06 | `dashboard.php` | TC-08 s.d. TC-10 |
| RF-07, RF-08, RF-09 | `kits.php` | TC-11 s.d. TC-14 |
| RF-10, RF-11 | `kits.php`, `handle_box_art_upload()` | TC-15 s.d. TC-21 |
| RF-12, RF-13, RF-14, RF-15 | `mutations.php` | TC-22 s.d. TC-29, PT-RACE |
| RF-16, RF-17, RF-18 | `admin.php` | TC-30 s.d. TC-34 |
| RNF-01 | `config.php` dan seluruh halaman | `docs/pentest.md` |
| RNF-02 | Transaksi `FOR UPDATE` | TC-22 s.d. TC-27, PT-RACE |
| RNF-03 | `log_audit()` | TC-01, TC-02, TC-15, TC-22, TC-30, TC-34 |

---

## Tahap 6 — Deployment, Operasional, dan Pemeliharaan

### 6.1 Lingkungan Target

| Komponen | Lingkungan pengembangan | Lingkungan produksi yang disarankan |
|---|---|---|
| PHP | 8.0+ (XAMPP/Laragon/built-in) | 8.2+ atau versi stabil terbaru yang didukung |
| Database | MySQL/MariaDB lokal | MySQL 8+ dengan user khusus aplikasi (bukan `root`) dan kata sandi kuat |
| Web server | Apache/Laragon atau `php -S 127.0.0.1:8000` | Apache/Nginx dengan HTTPS, multi-worker, dan header keamanan |
| Izin folder | `uploads/` dapat ditulis | `uploads/` writable oleh user web, eksekusi skrip dimatikan |
| Tampilan error | Boleh menampilkan galat saat pengembangan | `display_errors = Off`, `log_errors = On`, error masuk log server |

### 6.2 Prosedur Rilis Lokal

1. Salin repositori ke document root atau folder kerja.
2. Jalankan MySQL, lalu impor `database.sql` (ingat: skrip ini mengatur ulang keempat tabel).
3. Sesuaikan konstanta database di `config.php`.
4. Pastikan `uploads/` ada dan dapat ditulis; pastikan ekstensi `pdo_mysql` dan `fileinfo` aktif.
5. Buka aplikasi, login dengan akun bawaan, lalu buat akun admin baru dan nonaktifkan akun bawaan sebelum dipakai nyata.
6. Lakukan uji asap: login, lihat dashboard, tambah kit, catat mutasi IN/OUT, cek audit log, logout.

Untuk produksi, langkah tambahan:

- Arahkan document root hanya ke folder aplikasi; jangan ekspos berkas dokumentasi bila tidak perlu.
- Aktifkan HTTPS agar cookie sesi memperoleh atribut `Secure`.
- Di Apache, tambahkan aturan pada konfigurasi virtual host atau `.htaccess` di `uploads/` untuk mematikan eksekusi PHP di folder unggahan, misalnya:

```apache
<Directory "/path/ke/gunplastock-ims/uploads">
    php_flag engine off
    Options -Indexes
    <FilesMatch "\.(?i:php|phtml|phar|cgi|pl)$">
        Require all denied
    </FilesMatch>
</Directory>
```

- Di Nginx, blokir eksekusi skrip di lokasi `/uploads/` dan arahkan ke 403.
- Ganti user database `root` dengan user khusus yang hanya memiliki hak `SELECT, INSERT, UPDATE, DELETE` pada `gunplastock_db`.
- Aktifkan pencadangan berkala untuk database dan folder `uploads/`.
- Pertimbangkan rate limiting login di web server/reverse proxy.

### 6.3 Pencadangan dan Pemulihan

**Cadangan database:**

```bash
mysqldump -u root -p --single-transaction --routines gunplastock_db > backup_gunplastock_$(date +%Y%m%d_%H%M%S).sql
```

**Cadangan box art:** arsipkan folder `uploads/` bersama berkas cadangan database pada waktu yang sama agar path dan berkas tetap sinkron.

**Pemulihan:**

```bash
mysql -u root -p gunplastock_db < backup_gunplastock_YYYYMMDD_HHMMSS.sql
# lalu salin kembali isi arsip uploads/ ke folder uploads/
```

Karena `stock_mutations` dan `audit_logs` bersifat append-only dari aplikasi, pencadangan rutin adalah satu-satunya cara memulihkan riwayat bila terjadi kerusakan disk atau penghapusan tidak sengaja di level database.

### 6.4 Operasional dan Pemantauan

| Aktivitas | Frekuensi | Cara |
|---|---|---|
| Pemeriksaan stok menipis | Harian | Dashboard Low Stock Alert |
| Peninjauan audit log | Mingguan atau setelah insiden | Menu Akun & Audit (admin) |
| Pencadangan database + uploads | Harian (otomatis bila memungkinkan) | `mysqldump` + arsip folder |
| Pemeriksaan ukuran folder uploads | Bulanan | Pastikan tidak ada berkas asing/orphan |
| Pembaruan PHP dan MySQL | Mengikuti rilis keamanan | Uji di lingkungan staging lebih dahulu |
| Rotasi akun bawaan | Sebelum go-live dan berkala | Buat akun baru, nonaktifkan akun tidak terpakai |
| Pemeriksaan log server | Mingguan | Cari 403 berulang, percobaan login gagal, dan error 500 |

**Indikator operasional yang perlu dipantau:**

- Jumlah `LOGIN_FAILED` per IP per hari (indikasi brute force).
- Perubahan role/status akun yang tidak terduga.
- Mutasi ADJUSTMENT dengan alasan tidak jelas.
- Error 500 pada log PHP (koneksi database, kegagalan upload, overflow).

### 6.5 Pemeliharaan dan Rencana Pengembangan

**Pemeliharaan korektif:**

- Perbaiki bug yang ditemukan melalui laporan pengguna atau log server; tambahkan kasus uji baru bila bug terkait aturan bisnis.
- Bila struktur tabel berubah, perbarui `database.sql`, README, dan dokumen ini secara bersamaan.

**Rencana pengembangan (belum diimplementasikan pada versi ini):**

| Prioritas | Rencana | Nilai yang diharapkan |
|---|---|---|
| Tinggi | Fitur ubah kata sandi sendiri dan reset oleh admin | Tidak perlu akun bawaan atau perubahan manual di database |
| Tinggi | Rate limiting login dan kebijakan kata sandi lebih kuat | Mengurangi risiko brute force dan credential stuffing |
| Tinggi | CSP ketat setelah memindahkan konfirmasi inline ke berkas JavaScript eksternal | Lapisan mitigasi XSS tambahan |
| Menengah | Paginasi katalog, riwayat mutasi, dan audit log | Menjaga kinerja saat data tumbuh besar |
| Menengah | Ekspor CSV/PDF laporan stok dan mutasi | Memudahkan pelaporan ke pemilik |
| Menengah | Filter riwayat mutasi berdasarkan tanggal, kit, dan tipe | Mempercepat investigasi selisih |
| Rendah | Foto box art berganda per kit atau galeri | Katalog visual lebih lengkap |
| Rendah | Notifikasi email/WhatsApp saat stok mencapai minimum | Respons lebih cepat terhadap stok habis |

Setiap pengembangan baru harus mempertahankan aturan bisnis inti: stok hanya berubah melalui mutasi, riwayat tidak dihapus, dan perubahan stok diproses dalam transaksi terkunci.

---

## Lampiran — Akun Uji Coba Bawaan

| Username | Kata Sandi | Role |
|---|---|---|
| `admin_gunpla` | `password123` | admin |
| `staff_gudang` | `password123` | staff |
| `viewer_tamu` | `password123` | viewer |

Data awal mencakup 8 kit lintas grade (EG, HG, RG, MG, PG, SD) dengan sebaran status Ready Stock, Low Stock, dan Out of Stock, serta 12 mutasi awal yang konsisten dengan stok pada tabel `gunpla_kits`.
