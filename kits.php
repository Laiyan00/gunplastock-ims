<?php
declare(strict_types=1);

/**
 * GunplaStock IMS - Katalog Kit
 * - Semua peran : melihat katalog, mencari, dan memfilter Grade/Skala/Status.
 * - Admin       : tambah, edit, hapus master kit, dan unggah box art.
 * - Kolom harga modal hanya ditampilkan untuk admin.
 */

require_once __DIR__ . '/config.php';

$user = require_login($pdo);
$is_admin = $user['role'] === 'admin';

$form_errors = [];
$edit_mode = false;
$editing_stock = null;
$form_data = [
    'id_kit'       => 0,
    'sku'          => '',
    'nama_kit'     => '',
    'grade'        => 'HG',
    'skala'        => '',
    'seri'         => '',
    'harga_modal'  => '',
    'harga_jual'   => '',
    'stok_minimum' => '3',
    'box_art_path' => null,
];

/**
 * Membuat URL box art dari path yang tersimpan. Hanya nama berkas dasar yang
 * dipakai agar URL tidak dapat keluar dari folder uploads/.
 */
function kit_box_art_url(?string $stored_path): ?string
{
    if ($stored_path === null || trim($stored_path) === '') {
        return null;
    }

    $basename = basename($stored_path);
    return $basename === '' ? null : 'uploads/' . rawurlencode($basename);
}

// -----------------------------------------------------------------------------
// Proses aksi POST (khusus admin)
// -----------------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    require_role($pdo, ['admin']);

    $action = post_string('action');

    // -------------------------------------------------------------------------
    // Hapus master kit (hanya bila belum memiliki riwayat mutasi)
    // -------------------------------------------------------------------------
    if ($action === 'delete_kit') {
        $kit_id = parse_non_negative_int(post_string('id_kit')) ?? 0;

        if ($kit_id <= 0) {
            set_flash('error', 'ID kit tidak valid.');
            redirect('kits.php');
        }

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'SELECT id_kit, sku, nama_kit, box_art_path FROM gunpla_kits WHERE id_kit = :id_kit FOR UPDATE'
            );
            $stmt->execute([':id_kit' => $kit_id]);
            $kit = $stmt->fetch();

            if (!$kit) {
                $pdo->rollBack();
                set_flash('error', 'Kit yang ingin dihapus tidak ditemukan.');
                redirect('kits.php');
            }

            $mutation_stmt = $pdo->prepare('SELECT COUNT(*) FROM stock_mutations WHERE id_kit = :id_kit');
            $mutation_stmt->execute([':id_kit' => $kit_id]);
            $mutation_count = (int) $mutation_stmt->fetchColumn();

            if ($mutation_count > 0) {
                $pdo->rollBack();
                set_flash(
                    'error',
                    'Kit ' . $kit['sku'] . ' tidak dapat dihapus karena sudah memiliki riwayat mutasi stok.'
                );
                redirect('kits.php');
            }

            $delete_stmt = $pdo->prepare('DELETE FROM gunpla_kits WHERE id_kit = :id_kit');
            $delete_stmt->execute([':id_kit' => $kit_id]);

            log_audit(
                $pdo,
                (int) $user['id_user'],
                'KIT_DELETE',
                'Menghapus master kit ' . $kit['sku'] . ' - ' . $kit['nama_kit'] . ' (ID ' . $kit_id . ').'
            );

            $pdo->commit();

            delete_box_art_file($kit['box_art_path']);

            set_flash('success', 'Kit ' . $kit['sku'] . ' berhasil dihapus dari katalog.');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[GunplaStock] Gagal menghapus kit: ' . $exception->getMessage());
            set_flash('error', 'Kit gagal dihapus. Kit dengan riwayat mutasi tidak dapat dihapus.');
        }

        redirect('kits.php');
    }

    // -------------------------------------------------------------------------
    // Tambah / edit master kit
    // -------------------------------------------------------------------------
    if ($action === 'save_kit') {
        $kit_id = parse_non_negative_int(post_string('id_kit')) ?? 0;
        $edit_mode = $kit_id > 0;
        $existing = null;

        if ($edit_mode) {
            $stmt = $pdo->prepare('SELECT * FROM gunpla_kits WHERE id_kit = :id_kit LIMIT 1');
            $stmt->execute([':id_kit' => $kit_id]);
            $existing = $stmt->fetch();

            if (!$existing) {
                set_flash('error', 'Kit yang ingin diedit tidak ditemukan.');
                redirect('kits.php');
            }

            $editing_stock = (int) $existing['stok_saat_ini'];
        }

        $form_data = [
            'id_kit'       => $kit_id,
            'sku'          => strtoupper(post_string('sku')),
            'nama_kit'     => post_string('nama_kit'),
            'grade'        => post_string('grade'),
            'skala'        => post_string('skala'),
            'seri'         => post_string('seri'),
            'harga_modal'  => post_string('harga_modal'),
            'harga_jual'   => post_string('harga_jual'),
            'stok_minimum' => post_string('stok_minimum'),
            'box_art_path' => $existing['box_art_path'] ?? null,
        ];

        // Validasi field teks dan angka.
        if ($form_data['sku'] === '') {
            $form_errors[] = 'SKU wajib diisi.';
        } elseif (text_length($form_data['sku']) > 30) {
            $form_errors[] = 'SKU maksimal 30 karakter.';
        }

        if ($form_data['nama_kit'] === '') {
            $form_errors[] = 'Nama kit wajib diisi.';
        } elseif (text_length($form_data['nama_kit']) > 150) {
            $form_errors[] = 'Nama kit maksimal 150 karakter.';
        }

        if (!in_array($form_data['grade'], GRADES, true)) {
            $form_errors[] = 'Grade yang dipilih tidak valid.';
        }

        if ($form_data['skala'] === '') {
            $form_errors[] = 'Skala wajib diisi.';
        } elseif (text_length($form_data['skala']) > 20) {
            $form_errors[] = 'Skala maksimal 20 karakter.';
        }

        if ($form_data['seri'] === '') {
            $form_errors[] = 'Seri wajib diisi.';
        } elseif (text_length($form_data['seri']) > 100) {
            $form_errors[] = 'Seri maksimal 100 karakter.';
        }

        $harga_modal = parse_non_negative_int($form_data['harga_modal']);
        if ($harga_modal === null) {
            $form_errors[] = 'Harga modal harus berupa bilangan bulat 0 atau lebih.';
        }

        $harga_jual = parse_non_negative_int($form_data['harga_jual']);
        if ($harga_jual === null) {
            $form_errors[] = 'Harga jual harus berupa bilangan bulat 0 atau lebih.';
        }

        $stok_minimum = parse_non_negative_int($form_data['stok_minimum']);
        if ($stok_minimum === null) {
            $form_errors[] = 'Stok minimum harus berupa bilangan bulat 0 atau lebih.';
        }

        // Cek keunikan SKU sebelum memproses berkas unggahan.
        if ($form_data['sku'] !== '' && text_length($form_data['sku']) <= 30) {
            if ($edit_mode) {
                $dup_stmt = $pdo->prepare(
                    'SELECT id_kit FROM gunpla_kits WHERE sku = :sku AND id_kit <> :id_kit LIMIT 1'
                );
                $dup_stmt->execute([':sku' => $form_data['sku'], ':id_kit' => $kit_id]);
            } else {
                $dup_stmt = $pdo->prepare('SELECT id_kit FROM gunpla_kits WHERE sku = :sku LIMIT 1');
                $dup_stmt->execute([':sku' => $form_data['sku']]);
            }

            if ($dup_stmt->fetch()) {
                $form_errors[] = 'SKU "' . $form_data['sku'] . '" sudah digunakan oleh kit lain.';
            }
        }

        $delete_art = isset($_POST['hapus_box_art']) && $_POST['hapus_box_art'] === '1';
        $new_upload_path = null;

        // Unggah box art hanya bila validasi teks sudah bersih.
        if ($form_errors === []) {
            $upload_file = $_FILES['box_art'] ?? [];
            if (!is_array($upload_file)) {
                $upload_file = [];
            }

            $upload_error = null;
            $new_upload_path = handle_box_art_upload($upload_file, $upload_error);

            if ($upload_error !== null) {
                $form_errors[] = $upload_error;
            }
        }

        // Simpan ke database bila seluruh validasi lolos.
        if ($form_errors === []) {
            try {
                $pdo->beginTransaction();

                if ($edit_mode) {
                    $final_art_path = $existing['box_art_path'];

                    if ($new_upload_path !== null) {
                        $final_art_path = $new_upload_path;
                    } elseif ($delete_art) {
                        $final_art_path = null;
                    }

                    $update_stmt = $pdo->prepare(
                        'UPDATE gunpla_kits
                         SET sku = :sku,
                             nama_kit = :nama_kit,
                             grade = :grade,
                             skala = :skala,
                             seri = :seri,
                             harga_modal = :harga_modal,
                             harga_jual = :harga_jual,
                             stok_minimum = :stok_minimum,
                             box_art_path = :box_art_path
                         WHERE id_kit = :id_kit'
                    );
                    $update_stmt->execute([
                        ':sku'          => $form_data['sku'],
                        ':nama_kit'     => $form_data['nama_kit'],
                        ':grade'        => $form_data['grade'],
                        ':skala'        => $form_data['skala'],
                        ':seri'         => $form_data['seri'],
                        ':harga_modal'  => $harga_modal,
                        ':harga_jual'   => $harga_jual,
                        ':stok_minimum' => $stok_minimum,
                        ':box_art_path' => $final_art_path,
                        ':id_kit'       => $kit_id,
                    ]);

                    $art_note = ' Box art tidak berubah.';
                    if ($new_upload_path !== null) {
                        $art_note = ' Box art diperbarui.';
                    } elseif ($delete_art) {
                        $art_note = ' Box art dihapus.';
                    }

                    log_audit(
                        $pdo,
                        (int) $user['id_user'],
                        'KIT_UPDATE',
                        'Memperbarui master kit ' . $form_data['sku'] . ' - ' . $form_data['nama_kit']
                            . ' (ID ' . $kit_id . ').' . $art_note
                    );

                    $pdo->commit();

                    if ($existing['box_art_path'] !== null && $existing['box_art_path'] !== $final_art_path) {
                        delete_box_art_file($existing['box_art_path']);
                    }

                    set_flash('success', 'Data kit ' . $form_data['sku'] . ' berhasil diperbarui.');
                } else {
                    // Kit baru selalu mulai dari stok 0; stok masuk lewat Mutasi Stok.
                    $insert_stmt = $pdo->prepare(
                        'INSERT INTO gunpla_kits
                            (sku, nama_kit, grade, skala, seri, harga_modal, harga_jual, stok_saat_ini, stok_minimum, box_art_path)
                         VALUES
                            (:sku, :nama_kit, :grade, :skala, :seri, :harga_modal, :harga_jual, 0, :stok_minimum, :box_art_path)'
                    );
                    $insert_stmt->execute([
                        ':sku'          => $form_data['sku'],
                        ':nama_kit'     => $form_data['nama_kit'],
                        ':grade'        => $form_data['grade'],
                        ':skala'        => $form_data['skala'],
                        ':seri'         => $form_data['seri'],
                        ':harga_modal'  => $harga_modal,
                        ':harga_jual'   => $harga_jual,
                        ':stok_minimum' => $stok_minimum,
                        ':box_art_path' => $new_upload_path,
                    ]);

                    $new_kit_id = (int) $pdo->lastInsertId();

                    log_audit(
                        $pdo,
                        (int) $user['id_user'],
                        'KIT_CREATE',
                        'Menambah master kit ' . $form_data['sku'] . ' - ' . $form_data['nama_kit']
                            . ' (ID ' . $new_kit_id . ', harga jual ' . format_rupiah((int) $harga_jual) . ').'
                    );

                    $pdo->commit();

                    set_flash(
                        'success',
                        'Kit ' . $form_data['sku'] . ' berhasil ditambahkan dengan stok awal 0. Catat stok masuk melalui Mutasi Stok.'
                    );
                }

                redirect('kits.php');
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                // Jangan tinggalkan berkas yatim bila penyimpanan database gagal.
                if ($new_upload_path !== null) {
                    delete_box_art_file($new_upload_path);
                }

                error_log('[GunplaStock] Gagal menyimpan kit: ' . $exception->getMessage());

                if ($exception instanceof PDOException && (string) $exception->getCode() === '23000') {
                    $form_errors[] = 'SKU sudah digunakan oleh kit lain.';
                } else {
                    $form_errors[] = 'Data kit gagal disimpan karena kesalahan server. Silakan coba lagi.';
                }
            }
        }
    } elseif ($action !== '') {
        set_flash('error', 'Aksi yang diminta tidak dikenali.');
        redirect('kits.php');
    }
}

// -----------------------------------------------------------------------------
// Mode edit melalui GET (khusus admin)
// -----------------------------------------------------------------------------
if (!$edit_mode && isset($_GET['edit'])) {
    if (!$is_admin) {
        render_abort_page(403, 'Akses ditolak', 'Hanya admin yang dapat mengedit master kit.');
    }

    $edit_id = parse_non_negative_int(query_string('edit')) ?? 0;
    if ($edit_id <= 0) {
        set_flash('error', 'ID kit yang ingin diedit tidak valid.');
        redirect('kits.php');
    }

    $stmt = $pdo->prepare('SELECT * FROM gunpla_kits WHERE id_kit = :id_kit LIMIT 1');
    $stmt->execute([':id_kit' => $edit_id]);
    $kit_to_edit = $stmt->fetch();

    if (!$kit_to_edit) {
        set_flash('error', 'Kit yang ingin diedit tidak ditemukan.');
        redirect('kits.php');
    }

    $edit_mode = true;
    $form_data = [
        'id_kit'       => (int) $kit_to_edit['id_kit'],
        'sku'          => (string) $kit_to_edit['sku'],
        'nama_kit'     => (string) $kit_to_edit['nama_kit'],
        'grade'        => (string) $kit_to_edit['grade'],
        'skala'        => (string) $kit_to_edit['skala'],
        'seri'         => (string) $kit_to_edit['seri'],
        'harga_modal'  => (string) $kit_to_edit['harga_modal'],
        'harga_jual'   => (string) $kit_to_edit['harga_jual'],
        'stok_minimum' => (string) $kit_to_edit['stok_minimum'],
        'box_art_path' => $kit_to_edit['box_art_path'],
    ];
    $editing_stock = (int) $kit_to_edit['stok_saat_ini'];
}

// -----------------------------------------------------------------------------
// Filter katalog: pencarian SKU/nama + kombinasi grade, skala, status stok
// -----------------------------------------------------------------------------
$search        = query_string('q');
$filter_grade  = query_string('grade');
$filter_skala  = query_string('skala');
$filter_status = query_string('status');

if (!in_array($filter_grade, GRADES, true)) {
    $filter_grade = '';
}

if (!in_array($filter_status, ['all', 'ready', 'low', 'out'], true)) {
    $filter_status = 'all';
}

$skala_list = $pdo->query('SELECT DISTINCT skala FROM gunpla_kits ORDER BY skala ASC')->fetchAll(PDO::FETCH_COLUMN);

if ($filter_skala !== '' && !in_array($filter_skala, $skala_list, true)) {
    $filter_skala = '';
}

$where_clauses = [];
$query_params = [];

if ($search !== '') {
    $where_clauses[] = "(sku LIKE ? ESCAPE '!' OR nama_kit LIKE ? ESCAPE '!')";
    $pattern = like_pattern($search);
    $query_params[] = $pattern;
    $query_params[] = $pattern;
}

if ($filter_grade !== '') {
    $where_clauses[] = 'grade = ?';
    $query_params[] = $filter_grade;
}

if ($filter_skala !== '') {
    $where_clauses[] = 'skala = ?';
    $query_params[] = $filter_skala;
}

if ($filter_status === 'ready') {
    $where_clauses[] = 'stok_saat_ini > stok_minimum';
} elseif ($filter_status === 'low') {
    $where_clauses[] = 'stok_saat_ini > 0 AND stok_saat_ini <= stok_minimum';
} elseif ($filter_status === 'out') {
    $where_clauses[] = 'stok_saat_ini <= 0';
}

$catalog_sql = 'SELECT id_kit, sku, nama_kit, grade, skala, seri, harga_modal, harga_jual, stok_saat_ini, stok_minimum, box_art_path, updated_at
                FROM gunpla_kits';
if ($where_clauses !== []) {
    $catalog_sql .= ' WHERE ' . implode(' AND ', $where_clauses);
}
$catalog_sql .= ' ORDER BY nama_kit ASC, sku ASC';

$catalog_stmt = $pdo->prepare($catalog_sql);
$catalog_stmt->execute($query_params);
$kits = $catalog_stmt->fetchAll();

$has_active_filter = $search !== '' || $filter_grade !== '' || $filter_skala !== '' || $filter_status !== 'all';
$status_options = [
    'all'   => 'Semua Status',
    'ready' => 'Ready',
    'low'   => 'Low Stock',
    'out'   => 'Out of Stock',
];

render_header('Katalog Kit', $user, 'kits');
?>

<section class="page-heading">
    <div>
        <p class="eyebrow">Inventaris Model Kit</p>
        <h1>Katalog Kit Gunpla</h1>
        <p class="page-lead">Cari kit berdasarkan SKU atau nama, lalu saring berdasarkan grade, skala, dan status stok.</p>
    </div>
    <?php if ($is_admin): ?>
        <div class="heading-actions">
            <a class="btn btn-primary" href="#form-kit"><?= $edit_mode ? 'Kembali ke Form Edit' : 'Tambah Kit Baru' ?></a>
        </div>
    <?php endif; ?>
</section>

<?php if ($is_admin): ?>
    <section class="card form-card" id="form-kit">
        <div class="card-header">
            <div>
                <p class="eyebrow"><?= $edit_mode ? 'Edit Master Kit' : 'Master Data' ?></p>
                <h2><?= $edit_mode ? 'Edit Kit' : 'Tambah Kit Baru' ?></h2>
                <p class="card-subtitle">
                    <?= $edit_mode
                        ? 'Perbarui identitas, harga, dan box art kit. Stok tidak diubah dari form ini.'
                        : 'Lengkapi data master kit. Stok awal kit baru adalah 0 dan diisi melalui Mutasi Stok.' ?>
                </p>
            </div>
            <?php if ($edit_mode): ?>
                <a class="btn btn-secondary btn-sm" href="kits.php">Batal Edit</a>
            <?php endif; ?>
        </div>

        <?php if ($form_errors !== []): ?>
            <div class="alert alert-error" role="alert">
                <strong>Data belum dapat disimpan. Periksa isian berikut:</strong>
                <ul class="error-list">
                    <?php foreach ($form_errors as $error_message): ?>
                        <li><?= e($error_message) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="kits.php" enctype="multipart/form-data" class="kit-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_kit">
            <input type="hidden" name="id_kit" value="<?= (int) $form_data['id_kit'] ?>">

            <div class="form-grid">
                <div class="form-field">
                    <label for="sku">SKU</label>
                    <input
                        type="text"
                        id="sku"
                        name="sku"
                        maxlength="30"
                        value="<?= e($form_data['sku']) ?>"
                        placeholder="contoh: HG-009"
                        required
                    >
                    <small class="form-hint">Kode unik kit, maksimal 30 karakter.</small>
                </div>

                <div class="form-field form-field-wide">
                    <label for="nama_kit">Nama Kit</label>
                    <input
                        type="text"
                        id="nama_kit"
                        name="nama_kit"
                        maxlength="150"
                        value="<?= e($form_data['nama_kit']) ?>"
                        placeholder="contoh: RX-93 nu Gundam"
                        required
                    >
                </div>

                <div class="form-field">
                    <label for="grade">Grade</label>
                    <select id="grade" name="grade" required>
                        <?php foreach (GRADES as $grade_option): ?>
                            <option value="<?= e($grade_option) ?>"<?= $form_data['grade'] === $grade_option ? ' selected' : '' ?>>
                                <?= e($grade_option) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-field">
                    <label for="skala">Skala</label>
                    <input
                        type="text"
                        id="skala"
                        name="skala"
                        list="skala-options"
                        maxlength="20"
                        value="<?= e($form_data['skala']) ?>"
                        placeholder="contoh: 1/144"
                        required
                    >
                    <datalist id="skala-options">
                        <?php foreach (SKALA_SUGGESTIONS as $skala_option): ?>
                            <option value="<?= e($skala_option) ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>

                <div class="form-field">
                    <label for="seri">Seri</label>
                    <input
                        type="text"
                        id="seri"
                        name="seri"
                        maxlength="100"
                        value="<?= e($form_data['seri']) ?>"
                        placeholder="contoh: Universal Century"
                        required
                    >
                </div>

                <div class="form-field">
                    <label for="harga_modal">Harga Modal (Rp)</label>
                    <input
                        type="number"
                        id="harga_modal"
                        name="harga_modal"
                        min="0"
                        step="1"
                        value="<?= e($form_data['harga_modal']) ?>"
                        placeholder="0"
                        required
                    >
                </div>

                <div class="form-field">
                    <label for="harga_jual">Harga Jual (Rp)</label>
                    <input
                        type="number"
                        id="harga_jual"
                        name="harga_jual"
                        min="0"
                        step="1"
                        value="<?= e($form_data['harga_jual']) ?>"
                        placeholder="0"
                        required
                    >
                </div>

                <div class="form-field">
                    <label for="stok_minimum">Stok Minimum</label>
                    <input
                        type="number"
                        id="stok_minimum"
                        name="stok_minimum"
                        min="0"
                        step="1"
                        value="<?= e($form_data['stok_minimum']) ?>"
                        required
                    >
                    <small class="form-hint">Peringatan muncul bila stok saat ini &le; nilai ini.</small>
                </div>

                <div class="form-field form-field-wide">
                    <label for="box_art">Box Art (opsional)</label>
                    <input
                        type="file"
                        id="box_art"
                        name="box_art"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    >
                    <small class="form-hint">
                        Format JPG, JPEG, PNG, atau WEBP. Ukuran maksimal 2 MB. Berkas divalidasi berdasarkan
                        ekstensi dan tipe MIME, lalu disimpan dengan nama acak.
                    </small>

                    <?php $current_art_url = kit_box_art_url($form_data['box_art_path']); ?>
                    <?php if ($edit_mode && $current_art_url !== null): ?>
                        <div class="art-current">
                            <img class="art-preview" src="<?= e($current_art_url) ?>" alt="Box art saat ini untuk <?= e($form_data['nama_kit']) ?>">
                            <label class="checkbox-label">
                                <input type="checkbox" name="hapus_box_art" value="1">
                                Hapus box art saat ini
                            </label>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="form-note">
                <?php if ($edit_mode): ?>
                    Stok saat ini: <strong><?= number_format((int) ($editing_stock ?? 0), 0, ',', '.') ?> unit</strong>.
                    Gunakan menu <a href="mutations.php">Mutasi Stok</a> untuk mengubah jumlah stok agar tercatat di riwayat.
                <?php else: ?>
                    Stok awal kit baru: <strong>0 unit</strong>. Setelah kit tersimpan, catat penerimaan barang melalui menu
                    <a href="mutations.php">Mutasi Stok</a>.
                <?php endif; ?>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <?= $edit_mode ? 'Simpan Perubahan' : 'Tambah Kit' ?>
                </button>
                <?php if ($edit_mode): ?>
                    <a class="btn btn-secondary" href="kits.php">Batal</a>
                <?php else: ?>
                    <button type="reset" class="btn btn-secondary">Bersihkan Form</button>
                <?php endif; ?>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="card">
    <div class="card-header">
        <div>
            <p class="eyebrow">Katalog</p>
            <h2>Daftar Kit</h2>
            <p class="card-subtitle">
                <?= number_format(count($kits), 0, ',', '.') ?> kit ditemukan<?= $has_active_filter ? ' sesuai filter yang dipilih' : '' ?>.
            </p>
        </div>
        <?php if ($has_active_filter): ?>
            <a class="btn btn-secondary btn-sm" href="kits.php">Reset Filter</a>
        <?php endif; ?>
    </div>

    <form method="get" action="kits.php" class="filter-bar" aria-label="Filter katalog kit">
        <div class="filter-field filter-search">
            <label for="q">Cari SKU atau Nama Kit</label>
            <input
                type="search"
                id="q"
                name="q"
                maxlength="100"
                value="<?= e($search) ?>"
                placeholder="contoh: Unicorn atau Aerial"
            >
        </div>

        <div class="filter-field">
            <label for="filter-grade">Grade</label>
            <select id="filter-grade" name="grade">
                <option value="">Semua Grade</option>
                <?php foreach (GRADES as $grade_option): ?>
                    <option value="<?= e($grade_option) ?>"<?= $filter_grade === $grade_option ? ' selected' : '' ?>>
                        <?= e($grade_option) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-field">
            <label for="filter-skala">Skala</label>
            <select id="filter-skala" name="skala">
                <option value="">Semua Skala</option>
                <?php foreach ($skala_list as $skala_option): ?>
                    <option value="<?= e($skala_option) ?>"<?= $filter_skala === $skala_option ? ' selected' : '' ?>>
                        <?= e($skala_option) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-field">
            <label for="filter-status">Status Stok</label>
            <select id="filter-status" name="status">
                <?php foreach ($status_options as $status_value => $status_label): ?>
                    <option value="<?= e($status_value) ?>"<?= $filter_status === $status_value ? ' selected' : '' ?>>
                        <?= e($status_label) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">Terapkan</button>
            <a class="btn btn-ghost" href="kits.php">Reset</a>
        </div>
    </form>

    <?php if ($kits === []): ?>
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true">&#128269;</span>
            <h3>Tidak ada kit yang cocok</h3>
            <p>
                <?= $has_active_filter
                    ? 'Coba ubah kata kunci atau kombinasi filter Grade, Skala, dan Status Stok.'
                    : 'Katalog masih kosong. Admin dapat menambahkan kit melalui form di atas.' ?>
            </p>
            <?php if ($has_active_filter): ?>
                <a class="btn btn-secondary" href="kits.php">Tampilkan Semua Kit</a>
            <?php elseif ($is_admin): ?>
                <a class="btn btn-primary" href="#form-kit">Tambah Kit Pertama</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table catalog-table">
                <thead>
                    <tr>
                        <th>Box Art</th>
                        <th>SKU</th>
                        <th>Nama Kit</th>
                        <th>Grade</th>
                        <th>Skala</th>
                        <?php if ($is_admin): ?>
                            <th class="text-right">Harga Modal</th>
                        <?php endif; ?>
                        <th class="text-right">Harga Jual</th>
                        <th class="text-right">Stok</th>
                        <th class="text-right">Min.</th>
                        <th>Status</th>
                        <?php if ($is_admin): ?>
                            <th class="text-right">Aksi</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($kits as $kit): ?>
                        <?php
                        $stock = (int) $kit['stok_saat_ini'];
                        $minimum = (int) $kit['stok_minimum'];
                        $status = get_stock_status($stock, $minimum);
                        $art_url = kit_box_art_url($kit['box_art_path']);
                        ?>
                        <tr>
                            <td>
                                <?php if ($art_url !== null): ?>
                                    <img class="art-thumb" src="<?= e($art_url) ?>" alt="Box art <?= e($kit['nama_kit']) ?>" loading="lazy">
                                <?php else: ?>
                                    <span class="art-thumb art-thumb-empty" aria-label="Belum ada box art">N/A</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="sku"><?= e($kit['sku']) ?></span></td>
                            <td>
                                <strong class="kit-name"><?= e($kit['nama_kit']) ?></strong>
                                <span class="kit-series"><?= e($kit['seri']) ?></span>
                            </td>
                            <td><span class="grade-badge"><?= e($kit['grade']) ?></span></td>
                            <td class="text-nowrap"><?= e($kit['skala']) ?></td>
                            <?php if ($is_admin): ?>
                                <td class="text-right text-nowrap"><?= e(format_rupiah((int) $kit['harga_modal'])) ?></td>
                            <?php endif; ?>
                            <td class="text-right text-nowrap"><?= e(format_rupiah((int) $kit['harga_jual'])) ?></td>
                            <td class="text-right"><strong><?= number_format($stock, 0, ',', '.') ?></strong></td>
                            <td class="text-right"><?= number_format($minimum, 0, ',', '.') ?></td>
                            <td><span class="badge <?= e($status['class']) ?>"><?= e($status['label']) ?></span></td>
                            <?php if ($is_admin): ?>
                                <td class="text-right">
                                    <div class="row-actions">
                                        <a class="btn btn-secondary btn-sm" href="kits.php?edit=<?= (int) $kit['id_kit'] ?>#form-kit">Edit</a>
                                        <form
                                            method="post"
                                            action="kits.php"
                                            class="inline-form"
                                            onsubmit="return confirm('Hapus kit ini dari katalog? Tindakan ini tidak dapat dibatalkan.');"
                                        >
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_kit">
                                            <input type="hidden" name="id_kit" value="<?= (int) $kit['id_kit'] ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php render_footer(); ?>
