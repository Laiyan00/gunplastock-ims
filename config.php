<?php
declare(strict_types=1);

/**
 * GunplaStock IMS - Konfigurasi & Helper Bersama
 *
 * Berisi: koneksi PDO MySQL, manajemen sesi aman, RBAC, proteksi CSRF,
 * escaping XSS, audit log, helper format, upload box art, dan komponen
 * header/navbar yang dipakai bersama oleh seluruh halaman.
 */

date_default_timezone_set('Asia/Jakarta');

// Header keamanan dasar untuk seluruh respons dinamis.
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');

// -----------------------------------------------------------------------------
// Konfigurasi aplikasi & database
// -----------------------------------------------------------------------------
const DB_HOST = 'localhost';
const DB_NAME = 'gunplastock_db';
const DB_USER = 'root';
const DB_PASS = '';
const DB_CHARSET = 'utf8mb4';

const APP_NAME = 'GunplaStock';
const MAX_BOX_ART_BYTES = 2 * 1024 * 1024; // 2 MB

const GRADES = ['EG', 'HG', 'RG', 'MG', 'MGEX', 'PG', 'SD', 'FM'];
const ROLES = ['admin', 'staff', 'viewer'];
const SKALA_SUGGESTIONS = ['1/144', '1/100', '1/60', 'Non-Scale'];

// -----------------------------------------------------------------------------
// Koneksi PDO
// -----------------------------------------------------------------------------
try {
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $exception) {
    error_log('[GunplaStock] Koneksi database gagal: ' . $exception->getMessage());
    http_response_code(500);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>Kesalahan Server - GunplaStock</title><link rel="stylesheet" href="style.css"></head>'
        . '<body class="abort-body"><main class="abort-card"><p class="eyebrow">GunplaStock</p>'
        . '<h1>Koneksi database gagal</h1>'
        . '<p>Aplikasi tidak dapat terhubung ke basis data. Pastikan MySQL sudah berjalan, '
        . '<code>database.sql</code> sudah diimpor, dan konfigurasi di <code>config.php</code> sudah benar.</p>'
        . '</main></body></html>';
    exit;
}

// -----------------------------------------------------------------------------
// Sesi aman
// -----------------------------------------------------------------------------
function is_https_request(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }

    return isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443;
}

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    session_name('gunplastock_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => is_https_request(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

function destroy_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        start_secure_session();
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $params['path'] ?: '/',
            'domain'   => $params['domain'] ?: '',
            'secure'   => (bool) $params['secure'],
            'httponly' => (bool) $params['httponly'],
            'samesite' => $params['samesite'] ?: 'Lax',
        ]);
    }

    session_destroy();
}

// -----------------------------------------------------------------------------
// Autentikasi, RBAC, dan halaman error
// -----------------------------------------------------------------------------
function redirect(string $location): void
{
    header('Location: ' . $location);
    exit;
}

function get_authenticated_user(PDO $pdo): ?array
{
    start_secure_session();

    if (empty($_SESSION['id_user'])) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT id_user, username, role, is_active, created_at FROM users WHERE id_user = :id_user LIMIT 1'
    );
    $stmt->execute([':id_user' => (int) $_SESSION['id_user']]);
    $user = $stmt->fetch();

    if (!$user || (int) $user['is_active'] !== 1) {
        destroy_session();
        return null;
    }

    $_SESSION['id_user']  = (int) $user['id_user'];
    $_SESSION['username'] = (string) $user['username'];
    $_SESSION['role']     = (string) $user['role'];

    return $user;
}

function require_login(PDO $pdo): array
{
    start_secure_session();

    if (empty($_SESSION['id_user'])) {
        redirect('index.php');
    }

    $user = get_authenticated_user($pdo);
    if ($user === null) {
        redirect('index.php?expired=1');
    }

    return $user;
}

function require_role(PDO $pdo, array $allowed_roles): array
{
    $user = require_login($pdo);

    if (!in_array($user['role'], $allowed_roles, true)) {
        render_abort_page(
            403,
            'Akses ditolak',
            'Anda tidak memiliki izin untuk membuka halaman atau menjalankan aksi ini.'
        );
    }

    return $user;
}

function render_abort_page(int $status, string $title, string $message): void
{
    http_response_code($status);
    header('Content-Type: text/html; charset=UTF-8');

    $safeTitle   = e($title);
    $safeMessage = e($message);

    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>' . $safeTitle . ' - GunplaStock</title>'
        . '<link rel="stylesheet" href="style.css"></head>'
        . '<body class="abort-body"><main class="abort-card">'
        . '<p class="eyebrow">GunplaStock &middot; HTTP ' . $status . '</p>'
        . '<h1>' . $safeTitle . '</h1>'
        . '<p>' . $safeMessage . '</p>'
        . '<a class="btn btn-primary" href="dashboard.php">Kembali ke Dashboard</a>'
        . '</main></body></html>';
    exit;
}

// -----------------------------------------------------------------------------
// Proteksi CSRF
// -----------------------------------------------------------------------------
function generate_csrf_token(): string
{
    start_secure_session();

    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf_token($token): bool
{
    start_secure_session();

    if (!is_string($token) || $token === '') {
        return false;
    }

    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        return false;
    }

    return hash_equals($_SESSION['csrf_token'], $token);
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(generate_csrf_token()) . '">';
}

function require_csrf(): void
{
    $token = $_POST['csrf_token'] ?? null;

    if (!verify_csrf_token($token)) {
        render_abort_page(
            403,
            'Permintaan ditolak',
            'Token keamanan (CSRF) tidak valid atau sudah kedaluwarsa. Muat ulang halaman, lalu coba lagi.'
        );
    }
}

// -----------------------------------------------------------------------------
// Escaping XSS & helper flash message
// -----------------------------------------------------------------------------
function e($string): string
{
    return htmlspecialchars((string) $string, ENT_QUOTES, 'UTF-8');
}

function set_flash(string $type, string $message): void
{
    start_secure_session();

    if (!in_array($type, ['success', 'error', 'info'], true)) {
        $type = 'info';
    }

    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function pull_flashes(): array
{
    start_secure_session();

    if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return [];
    }

    $flashes = $_SESSION['flash'];
    unset($_SESSION['flash']);

    return array_values(array_filter($flashes, 'is_array'));
}

// -----------------------------------------------------------------------------
// Audit log
// -----------------------------------------------------------------------------
function log_audit(PDO $pdo, ?int $id_user, string $aksi, string $detail): void
{
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    if (!is_string($ip_address) || $ip_address === '') {
        $ip_address = 'unknown';
    }

    $stmt = $pdo->prepare(
        'INSERT INTO audit_logs (id_user, aksi, detail, ip_address) VALUES (:id_user, :aksi, :detail, :ip_address)'
    );
    $stmt->execute([
        ':id_user'    => $id_user,
        ':aksi'       => substr($aksi, 0, 100),
        ':detail'     => $detail,
        ':ip_address' => substr($ip_address, 0, 45),
    ]);
}

// -----------------------------------------------------------------------------
// Helper format & validasi data
// -----------------------------------------------------------------------------
function text_length(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function post_string(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function query_string(string $key): string
{
    $value = $_GET[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

/**
 * Mengubah input menjadi integer >= 0. Mengembalikan null bila tidak valid.
 */
function parse_non_negative_int(string $value, int $max = 2000000000): ?int
{
    if (!preg_match('/^\d+$/', $value)) {
        return null;
    }

    if (strlen($value) > 18) {
        return null;
    }

    $number = (int) $value;
    return ($number >= 0 && $number <= $max) ? $number : null;
}

/**
 * Mengubah input menjadi integer bertanda (+/-). Mengembalikan null bila tidak valid.
 */
function parse_signed_int(string $value, int $max = 2000000000): ?int
{
    if (!preg_match('/^[+-]?\d+$/', $value)) {
        return null;
    }

    if (strlen(ltrim($value, '+-')) > 18) {
        return null;
    }

    $number = (int) $value;
    return ($number >= -$max && $number <= $max) ? $number : null;
}

/**
 * Membuat pola LIKE yang aman dari wildcard pengguna. Gunakan bersama ESCAPE '!'.
 */
function like_pattern(string $value): string
{
    $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    return '%' . $escaped . '%';
}

function format_rupiah(int $amount): string
{
    return 'Rp ' . number_format($amount, 0, ',', '.');
}

function format_datetime(?string $datetime): string
{
    if ($datetime === null || $datetime === '') {
        return '-';
    }

    $timestamp = strtotime($datetime);
    return $timestamp === false ? $datetime : date('d/m/Y H:i', $timestamp);
}

function role_label(string $role): string
{
    $labels = [
        'admin'  => 'Admin',
        'staff'  => 'Staff Gudang',
        'viewer' => 'Viewer',
    ];

    return $labels[$role] ?? $role;
}

/**
 * Menentukan status stok: Ready, Low Stock, atau Out of Stock.
 *
 * @return array{label: string, class: string}
 */
function get_stock_status(int $stock, int $minimum): array
{
    if ($stock <= 0) {
        return ['label' => 'Out of Stock', 'class' => 'badge-out'];
    }

    if ($stock <= $minimum) {
        return ['label' => 'Low Stock', 'class' => 'badge-low'];
    }

    return ['label' => 'Ready', 'class' => 'badge-ready'];
}

function mutation_type_label(string $type): string
{
    return match ($type) {
        'IN'         => 'Stock In',
        'OUT'        => 'Stock Out',
        'ADJUSTMENT' => 'Adjustment',
        default      => $type,
    };
}

function mutation_type_class(string $type): string
{
    return match ($type) {
        'IN'         => 'mutation-in',
        'OUT'        => 'mutation-out',
        'ADJUSTMENT' => 'mutation-adjust',
        default      => 'mutation-adjust',
    };
}

/**
 * Format jumlah mutasi untuk tampilan riwayat.
 * IN dan OUT selalu ditampilkan dengan tanda arah; ADJUSTMENT memakai tanda selisih.
 */
function mutation_amount_label(string $type, int $amount): string
{
    if ($type === 'IN') {
        return '+' . $amount;
    }

    if ($type === 'OUT') {
        return '-' . $amount;
    }

    return ($amount > 0 ? '+' : '') . $amount;
}

// -----------------------------------------------------------------------------
// Upload box art (validasi ekstensi, MIME, ukuran, dan nama acak)
// -----------------------------------------------------------------------------
/**
 * Memproses unggahan box art. Mengembalikan path relatif ("uploads/namafile.ext")
 * bila berhasil, atau null bila tidak ada file / gagal. Pesan galat ada di $error.
 */
function handle_box_art_upload(array $file, ?string &$error = null): ?string
{
    $error = null;

    $error_code = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error_code === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($error_code !== UPLOAD_ERR_OK) {
        $messages = [
            UPLOAD_ERR_INI_SIZE   => 'Ukuran box art melebihi batas unggah server.',
            UPLOAD_ERR_FORM_SIZE  => 'Ukuran box art melebihi batas yang diizinkan.',
            UPLOAD_ERR_PARTIAL    => 'Box art hanya terunggah sebagian. Coba unggah ulang.',
            UPLOAD_ERR_NO_FILE    => 'Tidak ada berkas yang diunggah.',
            UPLOAD_ERR_NO_TMP_DIR => 'Folder sementara server tidak tersedia.',
            UPLOAD_ERR_CANT_WRITE => 'Server tidak dapat menulis berkas unggahan.',
            UPLOAD_ERR_EXTENSION  => 'Unggahan dihentikan oleh ekstensi PHP server.',
        ];
        $error = $messages[$error_code] ?? 'Box art gagal diunggah.';
        return null;
    }

    $tmp_name = (string) ($file['tmp_name'] ?? '');
    $original_name = (string) ($file['name'] ?? '');
    $size = (int) ($file['size'] ?? 0);

    if ($tmp_name === '' || !is_uploaded_file($tmp_name)) {
        $error = 'Berkas unggahan tidak valid.';
        return null;
    }

    if ($size <= 0 || $size > MAX_BOX_ART_BYTES) {
        $error = 'Ukuran box art harus lebih dari 0 dan maksimal 2 MB.';
        return null;
    }

    $allowed_extensions = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
    ];
    $mime_to_extension = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    $extension = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
    if (!isset($allowed_extensions[$extension])) {
        $error = 'Format box art tidak diizinkan. Gunakan JPG, JPEG, PNG, atau WEBP.';
        return null;
    }

    if (!class_exists('finfo')) {
        $error = 'Ekstensi PHP fileinfo belum aktif. Box art tidak dapat diverifikasi.';
        return null;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime_type = $finfo->file($tmp_name);
    if (!is_string($mime_type) || !isset($mime_to_extension[$mime_type])) {
        $error = 'Tipe MIME box art tidak dikenali. Gunakan gambar JPG, PNG, atau WEBP yang asli.';
        return null;
    }

    if ($allowed_extensions[$extension] !== $mime_type) {
        $error = 'Ekstensi berkas tidak sesuai dengan tipe MIME gambar.';
        return null;
    }

    $image_info = @getimagesize($tmp_name);
    if ($image_info === false) {
        $error = 'Berkas bukan gambar yang valid.';
        return null;
    }

    $upload_dir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads';
    if (!is_dir($upload_dir) && !@mkdir($upload_dir, 0775, true)) {
        $error = 'Folder uploads tidak tersedia dan tidak dapat dibuat.';
        return null;
    }

    if (!is_writable($upload_dir)) {
        $error = 'Folder uploads tidak dapat ditulis. Periksa izin folder.';
        return null;
    }

    try {
        $new_name = bin2hex(random_bytes(16)) . '.' . $mime_to_extension[$mime_type];
    } catch (Throwable $exception) {
        error_log('[GunplaStock] Gagal membuat nama acak: ' . $exception->getMessage());
        $error = 'Nama berkas acak gagal dibuat. Coba lagi.';
        return null;
    }

    $destination = $upload_dir . DIRECTORY_SEPARATOR . $new_name;
    if (!move_uploaded_file($tmp_name, $destination)) {
        $error = 'Box art gagal disimpan ke folder uploads.';
        return null;
    }

    @chmod($destination, 0644);

    return 'uploads/' . $new_name;
}

/**
 * Menghapus berkas box art lama berdasarkan path yang tersimpan di database.
 * Hanya nama berkas dasar yang dipakai, sehingga tidak bisa keluar dari uploads/.
 */
function delete_box_art_file(?string $stored_path): void
{
    if ($stored_path === null || trim($stored_path) === '') {
        return;
    }

    $basename = basename($stored_path);
    if ($basename === '' || $basename === '.' || $basename === '..') {
        return;
    }

    $full_path = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $basename;
    if (is_file($full_path)) {
        @unlink($full_path);
    }
}

// -----------------------------------------------------------------------------
// Komponen tampilan bersama: header, navbar, flash, footer
// -----------------------------------------------------------------------------
function render_header(string $title, array $user, string $active = ''): void
{
    $role = (string) ($user['role'] ?? 'viewer');

    $nav_items = [
        'dashboard' => ['label' => 'Dashboard',     'href' => 'dashboard.php', 'roles' => ['admin', 'staff', 'viewer']],
        'kits'      => ['label' => 'Katalog Kit',   'href' => 'kits.php',      'roles' => ['admin', 'staff', 'viewer']],
        'mutations' => ['label' => 'Mutasi Stok',   'href' => 'mutations.php', 'roles' => ['admin', 'staff', 'viewer']],
        'admin'     => ['label' => 'Akun & Audit',  'href' => 'admin.php',     'roles' => ['admin']],
    ];

    $flashes = pull_flashes();
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> &middot; GunplaStock</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<header class="topbar">
    <div class="topbar-inner">
        <a class="brand" href="dashboard.php" aria-label="GunplaStock - Dashboard">
            <span class="brand-mark" aria-hidden="true">G</span>
            <span class="brand-name">Gunpla<span>Stock</span></span>
        </a>

        <nav class="primary-nav" aria-label="Navigasi utama">
            <?php foreach ($nav_items as $key => $item): ?>
                <?php if (in_array($role, $item['roles'], true)): ?>
                    <a href="<?= e($item['href']) ?>" class="nav-link<?= $active === $key ? ' is-active' : '' ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>>
                        <?= e($item['label']) ?>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>

        <div class="user-area">
            <div class="user-meta">
                <span class="user-name"><?= e($user['username'] ?? '') ?></span>
                <span class="role-badge role-<?= e($role) ?>"><?= e(role_label($role)) ?></span>
            </div>
            <a class="btn-logout" href="logout.php">Keluar</a>
        </div>
    </div>
</header>

<main class="container">
    <?php if ($flashes !== []): ?>
        <div class="flash-stack" aria-live="polite">
            <?php foreach ($flashes as $flash): ?>
                <?php
                $flash_type = in_array($flash['type'] ?? '', ['success', 'error', 'info'], true)
                    ? $flash['type']
                    : 'info';
                ?>
                <div class="alert alert-<?= e($flash_type) ?>" role="alert">
                    <?= e($flash['message'] ?? '') ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php
}

function render_footer(): void
{
    ?>
</main>
<footer class="site-footer">
    <p>&copy; <?= date('Y') ?> GunplaStock IMS &middot; Manajemen stok model kit Gunpla</p>
</footer>
</body>
</html>
    <?php
}
