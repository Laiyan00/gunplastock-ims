<?php
declare(strict_types=1);

/**
 * GunplaStock IMS - Halaman Login
 */

require_once __DIR__ . '/config.php';
start_secure_session();

// Pengguna yang sesinya masih valid langsung diarahkan ke dashboard.
if (get_authenticated_user($pdo) !== null) {
    redirect('dashboard.php');
}

$login_error = null;
$username_value = '';
$notice = null;

if (isset($_GET['expired'])) {
    $notice = ['type' => 'info', 'message' => 'Sesi Anda telah berakhir atau akun dinonaktifkan. Silakan masuk kembali.'];
} elseif (isset($_GET['logged_out'])) {
    $notice = ['type' => 'success', 'message' => 'Anda telah keluar dari aplikasi dengan aman.'];
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();

    $username_value = post_string('username');
    $password = $_POST['password'] ?? '';
    $password = is_string($password) ? $password : '';

    // Pesan gagal selalu generik agar tidak membocorkan keberadaan username.
    $generic_error = 'Username atau password salah';

    if ($username_value === '' || $password === '') {
        $login_error = $generic_error;
    } else {
        $stmt = $pdo->prepare(
            'SELECT id_user, username, password_hash, role, is_active
             FROM users
             WHERE username = :username
             LIMIT 1'
        );
        $stmt->execute([':username' => $username_value]);
        $user = $stmt->fetch();

        // Hash dummy menjaga waktu respons tetap mirip saat username tidak ditemukan.
        $dummy_hash = '$2y$10$fzpm9oKwsnmTNEFKPqociOSul6uoYBp9Qe8jP984D4rL/ugqtb3Si';
        $hash_to_check = $user ? (string) $user['password_hash'] : $dummy_hash;
        $password_ok = password_verify($password, $hash_to_check);

        if (!$user || !$password_ok) {
            log_audit(
                $pdo,
                null,
                'LOGIN_FAILED',
                'Percobaan login gagal untuk username: ' . substr($username_value, 0, 50)
            );
            $login_error = $generic_error;
        } elseif ((int) $user['is_active'] !== 1) {
            log_audit(
                $pdo,
                (int) $user['id_user'],
                'LOGIN_FAILED',
                'Percobaan login ditolak karena akun nonaktif.'
            );
            $login_error = $generic_error;
        } else {
            // Cegah session fixation.
            session_regenerate_id(true);

            $_SESSION['id_user']  = (int) $user['id_user'];
            $_SESSION['username'] = (string) $user['username'];
            $_SESSION['role']     = (string) $user['role'];
            unset($_SESSION['csrf_token']);

            log_audit(
                $pdo,
                (int) $user['id_user'],
                'LOGIN_SUCCESS',
                'Login berhasil sebagai ' . role_label((string) $user['role']) . '.'
            );

            redirect('dashboard.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk &middot; GunplaStock</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="login-page">
<main class="login-shell">
    <section class="login-showcase">
        <a class="brand brand-on-dark" href="index.php" aria-label="GunplaStock">
            <span class="brand-mark" aria-hidden="true">G</span>
            <span class="brand-name">Gunpla<span>Stock</span></span>
        </a>

        <div class="showcase-copy">
            <p class="eyebrow eyebrow-light">Inventory Management System</p>
            <h1>Stok Gunpla rapi.<br>Hobi tetap jalan.</h1>
            <p>Catat setiap kit masuk dan keluar, pantau stok menipis, dan jaga valuasi inventaris dalam satu tempat.</p>
        </div>

        <ul class="showcase-points">
            <li>Mutasi stok tercatat dan tidak dapat dihapus</li>
            <li>Peringatan otomatis untuk stok menipis</li>
            <li>Akses berbasis peran: admin, staff, dan viewer</li>
        </ul>

        <p class="showcase-foot">EG &middot; HG &middot; RG &middot; MG &middot; PG &middot; SD</p>
    </section>

    <section class="login-panel">
        <div class="login-card">
            <p class="eyebrow">Selamat datang kembali</p>
            <h2>Masuk ke akun Anda</h2>
            <p class="login-lead">Gunakan username dan kata sandi yang diberikan administrator.</p>

            <?php if ($notice !== null): ?>
                <div class="alert alert-<?= e($notice['type']) ?>" role="status">
                    <?= e($notice['message']) ?>
                </div>
            <?php endif; ?>

            <?php if ($login_error !== null): ?>
                <div class="alert alert-error" role="alert">
                    <?= e($login_error) ?>
                </div>
            <?php endif; ?>

            <form method="post" action="index.php" class="form-stack">
                <?= csrf_field() ?>

                <div class="form-field">
                    <label for="username">Username</label>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        maxlength="50"
                        autocomplete="username"
                        value="<?= e($username_value) ?>"
                        placeholder="contoh: admin_gunpla"
                        required
                        autofocus
                    >
                </div>

                <div class="form-field">
                    <label for="password">Kata Sandi</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        autocomplete="current-password"
                        placeholder="Masukkan kata sandi"
                        required
                    >
                </div>

                <button type="submit" class="btn btn-primary btn-block">Masuk</button>
            </form>

            <p class="login-footnote">Sesi dilindungi cookie aman dan token CSRF. Jangan bagikan akun Anda.</p>
        </div>
    </section>
</main>
</body>
</html>
