<?php
declare(strict_types=1);

/**
 * GunplaStock IMS - Manajemen Akun & Audit Log (khusus admin)
 * Fitur 1: tambah pengguna, ubah role, aktif/nonaktifkan akun (is_active).
 * Fitur 2: tabel pemantauan audit_logs terbaru.
 */

require_once __DIR__ . '/config.php';

$user = require_role($pdo, ['admin']);

$user_errors = [];
$user_form = [
    'username' => '',
    'role'     => 'staff',
];
$audit_limit = 150;

// -----------------------------------------------------------------------------
// Proses aksi POST
// -----------------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    require_role($pdo, ['admin']);

    $action = post_string('action');

    // -------------------------------------------------------------------------
    // Tambah pengguna baru
    // -------------------------------------------------------------------------
    if ($action === 'create_user') {
        $username = post_string('username');
        $password = $_POST['password'] ?? '';
        $password = is_string($password) ? $password : '';
        $role = post_string('role');

        $user_form = [
            'username' => $username,
            'role'     => in_array($role, ROLES, true) ? $role : 'staff',
        ];

        if ($username === '') {
            $user_errors[] = 'Username wajib diisi.';
        } elseif (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
            $user_errors[] = 'Username harus 3-50 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.';
        }

        if (strlen($password) < 8) {
            $user_errors[] = 'Kata sandi minimal 8 karakter.';
        } elseif (strlen($password) > 72) {
            $user_errors[] = 'Kata sandi maksimal 72 karakter.';
        }

        if (!in_array($role, ROLES, true)) {
            $user_errors[] = 'Role yang dipilih tidak valid.';
        }

        if ($user_errors === []) {
            $dup_stmt = $pdo->prepare('SELECT id_user FROM users WHERE username = :username LIMIT 1');
            $dup_stmt->execute([':username' => $username]);
            if ($dup_stmt->fetch()) {
                $user_errors[] = 'Username "' . $username . '" sudah digunakan.';
            }
        }

        if ($user_errors === []) {
            $password_hash = password_hash($password, PASSWORD_DEFAULT);

            if ($password_hash === false) {
                $user_errors[] = 'Kata sandi gagal diproses. Silakan coba lagi.';
            } else {
                try {
                    $pdo->beginTransaction();

                    $insert_stmt = $pdo->prepare(
                        'INSERT INTO users (username, password_hash, role, is_active)
                         VALUES (:username, :password_hash, :role, 1)'
                    );
                    $insert_stmt->execute([
                        ':username'      => $username,
                        ':password_hash' => $password_hash,
                        ':role'          => $role,
                    ]);

                    $new_user_id = (int) $pdo->lastInsertId();

                    log_audit(
                        $pdo,
                        (int) $user['id_user'],
                        'USER_CREATE',
                        'Menambah pengguna baru "' . $username . '" (ID ' . $new_user_id . ') dengan role '
                            . role_label($role) . '.'
                    );

                    $pdo->commit();

                    set_flash('success', 'Pengguna "' . $username . '" berhasil ditambahkan dengan role ' . role_label($role) . '.');
                    redirect('admin.php');
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('[GunplaStock] Gagal menambah pengguna: ' . $exception->getMessage());

                    if ($exception instanceof PDOException && (string) $exception->getCode() === '23000') {
                        $user_errors[] = 'Username "' . $username . '" sudah digunakan.';
                    } else {
                        $user_errors[] = 'Pengguna gagal ditambahkan karena kesalahan server. Silakan coba lagi.';
                    }
                }
            }
        }
    }

    // -------------------------------------------------------------------------
    // Ubah role pengguna
    // -------------------------------------------------------------------------
    elseif ($action === 'update_role') {
        $target_id = parse_non_negative_int(post_string('id_user')) ?? 0;
        $new_role = post_string('role');

        if ($target_id <= 0 || !in_array($new_role, ROLES, true)) {
            set_flash('error', 'Data perubahan role tidak valid.');
            redirect('admin.php');
        }

        if ($target_id === (int) $user['id_user']) {
            set_flash('error', 'Anda tidak dapat mengubah role akun sendiri.');
            redirect('admin.php');
        }

        try {
            $pdo->beginTransaction();

            $target_stmt = $pdo->prepare(
                'SELECT id_user, username, role, is_active FROM users WHERE id_user = :id_user FOR UPDATE'
            );
            $target_stmt->execute([':id_user' => $target_id]);
            $target = $target_stmt->fetch();

            if (!$target) {
                $pdo->rollBack();
                set_flash('error', 'Pengguna yang ingin diubah tidak ditemukan.');
                redirect('admin.php');
            }

            if ($target['role'] === $new_role) {
                $pdo->rollBack();
                set_flash('info', 'Role pengguna "' . $target['username'] . '" tidak berubah.');
                redirect('admin.php');
            }

            $update_stmt = $pdo->prepare('UPDATE users SET role = :role WHERE id_user = :id_user');
            $update_stmt->execute([':role' => $new_role, ':id_user' => $target_id]);

            log_audit(
                $pdo,
                (int) $user['id_user'],
                'USER_ROLE_UPDATE',
                'Mengubah role pengguna "' . $target['username'] . '" (ID ' . $target_id . ') dari '
                    . role_label($target['role']) . ' menjadi ' . role_label($new_role) . '.'
            );

            $pdo->commit();

            set_flash('success', 'Role "' . $target['username'] . '" berhasil diubah menjadi ' . role_label($new_role) . '.');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[GunplaStock] Gagal mengubah role: ' . $exception->getMessage());
            set_flash('error', 'Role pengguna gagal diubah karena kesalahan server.');
        }

        redirect('admin.php');
    }

    // -------------------------------------------------------------------------
    // Aktifkan / nonaktifkan akun
    // -------------------------------------------------------------------------
    elseif ($action === 'toggle_active') {
        $target_id = parse_non_negative_int(post_string('id_user')) ?? 0;
        $new_status_raw = post_string('is_active');

        if ($target_id <= 0 || !in_array($new_status_raw, ['0', '1'], true)) {
            set_flash('error', 'Data perubahan status akun tidak valid.');
            redirect('admin.php');
        }

        $new_status = (int) $new_status_raw;

        if ($target_id === (int) $user['id_user']) {
            set_flash('error', 'Anda tidak dapat menonaktifkan akun sendiri.');
            redirect('admin.php');
        }

        try {
            $pdo->beginTransaction();

            $target_stmt = $pdo->prepare(
                'SELECT id_user, username, role, is_active FROM users WHERE id_user = :id_user FOR UPDATE'
            );
            $target_stmt->execute([':id_user' => $target_id]);
            $target = $target_stmt->fetch();

            if (!$target) {
                $pdo->rollBack();
                set_flash('error', 'Pengguna yang ingin diubah tidak ditemukan.');
                redirect('admin.php');
            }

            if ((int) $target['is_active'] === $new_status) {
                $pdo->rollBack();
                set_flash('info', 'Status akun "' . $target['username'] . '" sudah ' . ($new_status === 1 ? 'aktif' : 'nonaktif') . '.');
                redirect('admin.php');
            }

            $update_stmt = $pdo->prepare('UPDATE users SET is_active = :is_active WHERE id_user = :id_user');
            $update_stmt->execute([':is_active' => $new_status, ':id_user' => $target_id]);

            log_audit(
                $pdo,
                (int) $user['id_user'],
                'USER_STATUS_UPDATE',
                ($new_status === 1 ? 'Mengaktifkan' : 'Menonaktifkan') . ' akun "' . $target['username']
                    . '" (ID ' . $target_id . ').'
            );

            $pdo->commit();

            set_flash(
                'success',
                'Akun "' . $target['username'] . '" berhasil ' . ($new_status === 1 ? 'diaktifkan' : 'dinonaktifkan') . '.'
            );
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[GunplaStock] Gagal mengubah status akun: ' . $exception->getMessage());
            set_flash('error', 'Status akun gagal diubah karena kesalahan server.');
        }

        redirect('admin.php');
    }

    else {
        set_flash('error', 'Aksi yang diminta tidak dikenali.');
        redirect('admin.php');
    }
}

// -----------------------------------------------------------------------------
// Data tampilan: daftar pengguna & audit log terbaru
// -----------------------------------------------------------------------------
$users = $pdo->query(
    'SELECT id_user, username, role, is_active, created_at FROM users ORDER BY id_user ASC'
)->fetchAll();

$total_logs = (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();

$logs_stmt = $pdo->prepare(
    'SELECT a.id_log, a.id_user, a.aksi, a.detail, a.ip_address, a.created_at, u.username
     FROM audit_logs a
     LEFT JOIN users u ON u.id_user = a.id_user
     ORDER BY a.created_at DESC, a.id_log DESC
     LIMIT :limit'
);
$logs_stmt->bindValue(':limit', $audit_limit, PDO::PARAM_INT);
$logs_stmt->execute();
$logs = $logs_stmt->fetchAll();

render_header('Akun & Audit', $user, 'admin');
?>

<section class="page-heading">
    <div>
        <p class="eyebrow">Kontrol Akses Administrator</p>
        <h1>Manajemen Akun &amp; Audit Log</h1>
        <p class="page-lead">Kelola pengguna dan perannya, lalu pantau jejak aktivitas penting yang tercatat sistem.</p>
    </div>
</section>

<div class="admin-grid">
    <section class="card form-card" id="form-pengguna">
        <div class="card-header">
            <div>
                <p class="eyebrow">Pengguna Baru</p>
                <h2>Tambah Akun</h2>
                <p class="card-subtitle">Akun baru langsung aktif dengan kata sandi yang Anda tetapkan.</p>
            </div>
        </div>

        <?php if ($user_errors !== []): ?>
            <div class="alert alert-error" role="alert">
                <strong>Akun belum dapat ditambahkan:</strong>
                <ul class="error-list">
                    <?php foreach ($user_errors as $error_message): ?>
                        <li><?= e($error_message) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="admin.php" class="form-stack">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_user">

            <div class="form-field">
                <label for="new-username">Username</label>
                <input
                    type="text"
                    id="new-username"
                    name="username"
                    maxlength="50"
                    autocomplete="off"
                    value="<?= e($user_form['username']) ?>"
                    placeholder="contoh: staff_senin"
                    required
                >
                <small class="form-hint">3-50 karakter: huruf, angka, titik, garis bawah, atau tanda hubung.</small>
            </div>

            <div class="form-field">
                <label for="new-password">Kata Sandi</label>
                <input
                    type="password"
                    id="new-password"
                    name="password"
                    minlength="8"
                    maxlength="72"
                    autocomplete="new-password"
                    placeholder="Minimal 8 karakter"
                    required
                >
                <small class="form-hint">8-72 karakter. Sampaikan kata sandi ke pengguna melalui jalur aman.</small>
            </div>

            <div class="form-field">
                <label for="new-role">Role</label>
                <select id="new-role" name="role" required>
                    <?php foreach (ROLES as $role_option): ?>
                        <option value="<?= e($role_option) ?>"<?= $user_form['role'] === $role_option ? ' selected' : '' ?>>
                            <?= e(role_label($role_option)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <small class="form-hint">
                    Admin: akses penuh. Staff Gudang: mutasi IN/OUT. Viewer: hanya melihat.
                </small>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Tambah Pengguna</button>
        </form>
    </section>

    <section class="card">
        <div class="card-header">
            <div>
                <p class="eyebrow">Daftar Akun</p>
                <h2>Pengguna Terdaftar</h2>
                <p class="card-subtitle">Total <?= number_format(count($users), 0, ',', '.') ?> akun. Role dan status akun Anda sendiri dikunci.</p>
            </div>
        </div>

        <div class="table-wrap">
            <table class="data-table user-table">
                <thead>
                    <tr>
                        <th>Username</th>
                        <th>Dibuat</th>
                        <th>Ubah Role</th>
                        <th>Aktif / Nonaktif</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $account): ?>
                        <?php
                        $account_id = (int) $account['id_user'];
                        $is_self = $account_id === (int) $user['id_user'];
                        $is_active = (int) $account['is_active'] === 1;
                        ?>
                        <tr>
                            <td>
                                <strong class="kit-name"><?= e($account['username']) ?></strong>
                                <span class="account-badges">
                                    <span class="role-badge role-<?= e($account['role']) ?>"><?= e(role_label($account['role'])) ?></span>
                                    <span class="badge <?= $is_active ? 'badge-ready' : 'badge-out' ?>">
                                        <?= $is_active ? 'Aktif' : 'Nonaktif' ?>
                                    </span>
                                    <?php if ($is_self): ?>
                                        <span class="self-tag">Akun Anda</span>
                                    <?php endif; ?>
                                </span>
                            </td>
                            <td class="text-muted text-nowrap"><?= e(format_datetime($account['created_at'])) ?></td>
                            <td>
                                <?php if ($is_self): ?>
                                    <span class="text-muted text-small">Tidak dapat diubah sendiri</span>
                                <?php else: ?>
                                    <form method="post" action="admin.php" class="inline-form role-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update_role">
                                        <input type="hidden" name="id_user" value="<?= $account_id ?>">
                                        <label class="sr-only" for="role-<?= $account_id ?>">Role untuk <?= e($account['username']) ?></label>
                                        <select id="role-<?= $account_id ?>" name="role">
                                            <?php foreach (ROLES as $role_option): ?>
                                                <option value="<?= e($role_option) ?>"<?= $account['role'] === $role_option ? ' selected' : '' ?>>
                                                    <?= e(role_label($role_option)) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-secondary btn-sm">Simpan</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($is_self): ?>
                                    <span class="text-muted text-small">Tidak dapat dinonaktifkan</span>
                                <?php else: ?>
                                    <form
                                        method="post"
                                        action="admin.php"
                                        class="inline-form"
                                        <?= $is_active ? 'onsubmit="return confirm(\'Nonaktifkan akun ini? Pengguna tidak akan bisa login.\');"' : '' ?>
                                    >
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle_active">
                                        <input type="hidden" name="id_user" value="<?= $account_id ?>">
                                        <input type="hidden" name="is_active" value="<?= $is_active ? '0' : '1' ?>">
                                        <?php if ($is_active): ?>
                                            <button type="submit" class="btn btn-danger btn-sm">Nonaktifkan</button>
                                        <?php else: ?>
                                            <button type="submit" class="btn btn-secondary btn-sm">Aktifkan</button>
                                        <?php endif; ?>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<section class="card">
    <div class="card-header">
        <div>
            <p class="eyebrow">Jejak Audit</p>
            <h2>Audit Log Terbaru</h2>
            <p class="card-subtitle">
                Menampilkan <?= number_format(count($logs), 0, ',', '.') ?> dari
                <?= number_format($total_logs, 0, ',', '.') ?> aktivitas. Log terbaru muncul paling atas.
            </p>
        </div>
    </div>

    <?php if ($logs === []): ?>
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true">&#128220;</span>
            <h3>Belum ada aktivitas tercatat</h3>
            <p>Login, perubahan master kit, mutasi stok, dan pengelolaan akun akan muncul di sini.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table audit-table">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Pengguna</th>
                        <th>Aksi</th>
                        <th>Detail</th>
                        <th>IP Address</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td class="text-nowrap text-muted"><?= e(format_datetime($log['created_at'])) ?></td>
                            <td>
                                <?php if ($log['username'] !== null): ?>
                                    <span class="user-chip"><?= e($log['username']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted text-small">Tidak diketahui / sistem</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="action-code"><?= e($log['aksi']) ?></span></td>
                            <td class="note-cell"><?= e($log['detail']) ?></td>
                            <td class="text-nowrap"><code class="ip-code"><?= e($log['ip_address']) ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php render_footer(); ?>
