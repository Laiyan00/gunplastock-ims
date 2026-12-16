<?php
declare(strict_types=1);

/**
 * GunplaStock IMS - Mutasi Stok
 * - Semua peran : melihat riwayat mutasi terbaru (append-only, tanpa hapus).
 * - Admin/staff : mencatat Stock In (IN) dan Stock Out (OUT).
 * - Admin       : mencatat ADJUSTMENT (selisih bertanda, alasan wajib).
 *
 * Integritas stok dijaga dengan transaksi + SELECT ... FOR UPDATE sehingga
 * dua permintaan bersamaan tidak dapat memakai stok yang sama.
 */

require_once __DIR__ . '/config.php';

$user = require_login($pdo);
$is_admin = $user['role'] === 'admin';
$can_mutate = in_array($user['role'], ['admin', 'staff'], true);

$mutation_errors = [];
$form = [
    'id_kit'       => '',
    'tipe_mutasi'  => 'IN',
    'jumlah'       => '',
    'keterangan'   => '',
];

// -----------------------------------------------------------------------------
// Proses POST mutasi stok
// -----------------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    require_role($pdo, ['admin', 'staff']);

    $tipe_mutasi = post_string('tipe_mutasi');

    // ADJUSTMENT khusus admin: selain admin langsung ditolak 403.
    if ($tipe_mutasi === 'ADJUSTMENT' && !$is_admin) {
        render_abort_page(403, 'Akses ditolak', 'Hanya admin yang dapat mencatat mutasi Adjustment.');
    }

    $kit_id = parse_non_negative_int(post_string('id_kit')) ?? 0;
    $jumlah_input = post_string('jumlah');
    $keterangan = post_string('keterangan');

    $form = [
        'id_kit'      => $kit_id > 0 ? (string) $kit_id : '',
        'tipe_mutasi' => in_array($tipe_mutasi, ['IN', 'OUT', 'ADJUSTMENT'], true) ? $tipe_mutasi : 'IN',
        'jumlah'      => $jumlah_input,
        'keterangan'  => $keterangan,
    ];

    if ($kit_id <= 0) {
        $mutation_errors[] = 'Pilih kit yang akan dimutasi.';
    }

    if (!in_array($tipe_mutasi, ['IN', 'OUT', 'ADJUSTMENT'], true)) {
        $mutation_errors[] = 'Tipe mutasi tidak valid.';
    }

    $jumlah = null;

    if (in_array($tipe_mutasi, ['IN', 'OUT'], true)) {
        $jumlah = parse_non_negative_int($jumlah_input, 1000000000);
        if ($jumlah === null || $jumlah <= 0) {
            $mutation_errors[] = 'Jumlah untuk Stock In / Stock Out harus bilangan bulat lebih dari 0.';
        }
    } elseif ($tipe_mutasi === 'ADJUSTMENT') {
        $jumlah = parse_signed_int($jumlah_input, 1000000000);
        if ($jumlah === null) {
            $mutation_errors[] = 'Jumlah Adjustment harus berupa bilangan bulat (contoh: 3 atau -2).';
        } elseif ($jumlah === 0) {
            $mutation_errors[] = 'Jumlah Adjustment tidak boleh 0 karena tidak mengubah stok.';
        }
    }

    if ($keterangan === '') {
        $mutation_errors[] = $tipe_mutasi === 'ADJUSTMENT'
            ? 'Alasan penyesuaian (Adjustment) wajib diisi.'
            : 'Keterangan mutasi wajib diisi.';
    } elseif (text_length($keterangan) > 500) {
        $mutation_errors[] = 'Keterangan maksimal 500 karakter.';
    }

    // Proses hanya bila validasi dasar lolos.
    if ($mutation_errors === [] && $jumlah !== null) {
        try {
            $pdo->beginTransaction();

            // Kunci baris kit sampai transaksi selesai (mencegah race condition).
            $kit_stmt = $pdo->prepare(
                'SELECT id_kit, sku, nama_kit, stok_saat_ini
                 FROM gunpla_kits
                 WHERE id_kit = :id_kit
                 FOR UPDATE'
            );
            $kit_stmt->execute([':id_kit' => $kit_id]);
            $kit = $kit_stmt->fetch();

            if (!$kit) {
                $pdo->rollBack();
                $mutation_errors[] = 'Kit yang dipilih tidak ditemukan.';
            } else {
                $stok_sebelum = (int) $kit['stok_saat_ini'];

                if ($tipe_mutasi === 'IN') {
                    $stok_sesudah = $stok_sebelum + $jumlah;
                } elseif ($tipe_mutasi === 'OUT') {
                    $stok_sesudah = $stok_sebelum - $jumlah;
                } else {
                    // ADJUSTMENT: jumlah bertanda (+ menambah, - mengurangi).
                    $stok_sesudah = $stok_sebelum + $jumlah;
                }

                if ($tipe_mutasi === 'OUT' && $stok_sesudah < 0) {
                    $pdo->rollBack();
                    $mutation_errors[] = 'Stok tidak mencukupi. Stok ' . $kit['sku'] . ' saat ini '
                        . $stok_sebelum . ' unit, sedangkan jumlah keluar ' . $jumlah . ' unit.';
                } elseif ($tipe_mutasi === 'ADJUSTMENT' && $jumlah < 0 && $stok_sesudah < 0) {
                    $pdo->rollBack();
                    $mutation_errors[] = 'Penyesuaian ditolak karena stok ' . $kit['sku']
                        . ' akan menjadi ' . $stok_sesudah . ' unit (tidak boleh kurang dari 0).';
                } elseif ($stok_sesudah < 0) {
                    $pdo->rollBack();
                    $mutation_errors[] = 'Mutasi ditolak karena stok sesudah mutasi tidak boleh kurang dari 0.';
                } elseif ($stok_sesudah > 2000000000) {
                    $pdo->rollBack();
                    $mutation_errors[] = 'Mutasi ditolak karena stok sesudah mutasi melebihi batas maksimum sistem.';
                } else {
                    $insert_stmt = $pdo->prepare(
                        'INSERT INTO stock_mutations
                            (id_kit, id_user, tipe_mutasi, jumlah, stok_sebelum, stok_sesudah, keterangan)
                         VALUES
                            (:id_kit, :id_user, :tipe_mutasi, :jumlah, :stok_sebelum, :stok_sesudah, :keterangan)'
                    );
                    $insert_stmt->execute([
                        ':id_kit'       => $kit_id,
                        ':id_user'      => (int) $user['id_user'],
                        ':tipe_mutasi'  => $tipe_mutasi,
                        ':jumlah'       => $jumlah,
                        ':stok_sebelum' => $stok_sebelum,
                        ':stok_sesudah' => $stok_sesudah,
                        ':keterangan'   => $keterangan,
                    ]);

                    $update_stmt = $pdo->prepare(
                        'UPDATE gunpla_kits SET stok_saat_ini = :stok_saat_ini WHERE id_kit = :id_kit'
                    );
                    $update_stmt->execute([
                        ':stok_saat_ini' => $stok_sesudah,
                        ':id_kit'        => $kit_id,
                    ]);

                    log_audit(
                        $pdo,
                        (int) $user['id_user'],
                        'MUTATION_' . $tipe_mutasi,
                        'Mutasi ' . mutation_type_label($tipe_mutasi) . ' kit ' . $kit['sku']
                            . ' (' . mutation_amount_label($tipe_mutasi, $jumlah) . '): stok '
                            . $stok_sebelum . ' -> ' . $stok_sesudah . '. Keterangan: ' . $keterangan
                    );

                    $pdo->commit();

                    set_flash(
                        'success',
                        'Mutasi ' . mutation_type_label($tipe_mutasi) . ' untuk ' . $kit['sku']
                            . ' berhasil dicatat. Stok ' . $stok_sebelum . ' menjadi ' . $stok_sesudah . ' unit.'
                    );
                    redirect('mutations.php');
                }
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[GunplaStock] Mutasi stok gagal: ' . $exception->getMessage());
            $mutation_errors[] = 'Mutasi stok gagal diproses karena kesalahan server. Tidak ada perubahan yang disimpan.';
        }
    }
}

// -----------------------------------------------------------------------------
// Data untuk form dan riwayat
// -----------------------------------------------------------------------------
$kits_for_select = $pdo->query(
    'SELECT id_kit, sku, nama_kit, stok_saat_ini
     FROM gunpla_kits
     ORDER BY nama_kit ASC, sku ASC'
)->fetchAll();

$total_mutations = (int) $pdo->query('SELECT COUNT(*) FROM stock_mutations')->fetchColumn();

$history_stmt = $pdo->query(
    'SELECT
        m.id_mutasi,
        m.tipe_mutasi,
        m.jumlah,
        m.stok_sebelum,
        m.stok_sesudah,
        m.keterangan,
        m.created_at,
        k.sku,
        k.nama_kit,
        u.username
     FROM stock_mutations m
     INNER JOIN gunpla_kits k ON k.id_kit = m.id_kit
     INNER JOIN users u ON u.id_user = m.id_user
     ORDER BY m.created_at DESC, m.id_mutasi DESC
     LIMIT 200'
);
$mutations = $history_stmt->fetchAll();

$type_descriptions = [
    'IN'         => 'Barang masuk: jumlah positif menambah stok.',
    'OUT'        => 'Barang keluar: jumlah positif mengurangi stok.',
    'ADJUSTMENT' => 'Penyesuaian stok fisik: angka positif menambah, angka negatif mengurangi. Alasan wajib.',
];

render_header('Mutasi Stok', $user, 'mutations');
?>

<section class="page-heading">
    <div>
        <p class="eyebrow">Kartu Stok</p>
        <h1>Mutasi Stok</h1>
        <p class="page-lead">Catat setiap barang masuk, keluar, dan penyesuaian stok. Riwayat mutasi bersifat permanen dan tidak dapat dihapus.</p>
    </div>
</section>

<?php if ($can_mutate): ?>
    <section class="card form-card" id="form-mutasi">
        <div class="card-header">
            <div>
                <p class="eyebrow">Input Mutasi</p>
                <h2>Catat Mutasi Baru</h2>
                <p class="card-subtitle">
                    Stok dihitung ulang di dalam transaksi terkunci agar aman dari permintaan bersamaan.
                    <?php if (!$is_admin): ?><br>Anda masuk sebagai Staff Gudang: hanya Stock In dan Stock Out yang tersedia.<?php endif; ?>
                </p>
            </div>
        </div>

        <?php if ($mutation_errors !== []): ?>
            <div class="alert alert-error" role="alert">
                <strong>Mutasi belum dapat disimpan. Periksa isian berikut:</strong>
                <ul class="error-list">
                    <?php foreach ($mutation_errors as $error_message): ?>
                        <li><?= e($error_message) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($kits_for_select === []): ?>
            <div class="empty-state">
                <h3>Belum ada kit untuk dimutasi</h3>
                <p>Tambahkan master kit terlebih dahulu di katalog sebelum mencatat mutasi stok.</p>
                <a class="btn btn-primary" href="kits.php#form-kit">Buka Katalog Kit</a>
            </div>
        <?php else: ?>
            <form method="post" action="mutations.php" class="mutation-form">
                <?= csrf_field() ?>

                <div class="form-grid">
                    <div class="form-field form-field-wide">
                        <label for="id_kit">Kit Gunpla</label>
                        <select id="id_kit" name="id_kit" required>
                            <option value="">-- Pilih kit --</option>
                            <?php foreach ($kits_for_select as $kit_option): ?>
                                <option
                                    value="<?= (int) $kit_option['id_kit'] ?>"
                                    <?= $form['id_kit'] === (string) $kit_option['id_kit'] ? 'selected' : '' ?>
                                >
                                    <?= e($kit_option['sku']) ?> &mdash; <?= e($kit_option['nama_kit']) ?>
                                    (stok: <?= number_format((int) $kit_option['stok_saat_ini'], 0, ',', '.') ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <fieldset class="form-field form-field-full type-fieldset">
                        <legend>Tipe Mutasi</legend>
                        <div class="type-options">
                            <?php foreach (['IN', 'OUT'] as $type_value): ?>
                                <label class="type-option" for="tipe-<?= strtolower($type_value) ?>">
                                    <input
                                        type="radio"
                                        id="tipe-<?= strtolower($type_value) ?>"
                                        name="tipe_mutasi"
                                        value="<?= e($type_value) ?>"
                                        <?= $form['tipe_mutasi'] === $type_value ? 'checked' : '' ?>
                                    >
                                    <span class="type-option-body">
                                        <strong><?= e(mutation_type_label($type_value)) ?></strong>
                                        <small><?= e($type_descriptions[$type_value]) ?></small>
                                    </span>
                                </label>
                            <?php endforeach; ?>

                            <?php if ($is_admin): ?>
                                <label class="type-option" for="tipe-adjustment">
                                    <input
                                        type="radio"
                                        id="tipe-adjustment"
                                        name="tipe_mutasi"
                                        value="ADJUSTMENT"
                                        <?= $form['tipe_mutasi'] === 'ADJUSTMENT' ? 'checked' : '' ?>
                                    >
                                    <span class="type-option-body">
                                        <strong><?= e(mutation_type_label('ADJUSTMENT')) ?></strong>
                                        <small><?= e($type_descriptions['ADJUSTMENT']) ?></small>
                                    </span>
                                </label>
                            <?php endif; ?>
                        </div>
                    </fieldset>

                    <div class="form-field">
                        <label for="jumlah">Jumlah</label>
                        <input
                            type="number"
                            id="jumlah"
                            name="jumlah"
                            step="1"
                            value="<?= e($form['jumlah']) ?>"
                            placeholder="contoh: 5"
                            required
                        >
                        <small class="form-hint">
                            IN/OUT: isi angka positif. ADJUSTMENT: boleh negatif untuk mengurangi stok (contoh: -2).
                        </small>
                    </div>

                    <div class="form-field form-field-wide">
                        <label for="keterangan">Keterangan / Alasan</label>
                        <textarea
                            id="keterangan"
                            name="keterangan"
                            rows="3"
                            maxlength="500"
                            placeholder="contoh: Penerimaan dari pemasok, penjualan ritel, atau hasil stock opname"
                            required
                        ><?= e($form['keterangan']) ?></textarea>
                        <small class="form-hint">Wajib diisi. Untuk ADJUSTMENT, tuliskan alasan penyesuaian secara jelas.</small>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Simpan Mutasi</button>
                </div>
            </form>
        <?php endif; ?>
    </section>
<?php else: ?>
    <div class="alert alert-info" role="status">
        Anda masuk sebagai Viewer. Anda dapat melihat riwayat mutasi, tetapi tidak dapat mencatat mutasi stok.
    </div>
<?php endif; ?>

<section class="card">
    <div class="card-header">
        <div>
            <p class="eyebrow">Jejak Permanen</p>
            <h2>Riwayat Mutasi Stok</h2>
            <p class="card-subtitle">
                Menampilkan <?= number_format(count($mutations), 0, ',', '.') ?> dari
                <?= number_format($total_mutations, 0, ',', '.') ?> mutasi terbaru. Riwayat tidak dapat diedit atau dihapus.
            </p>
        </div>
    </div>

    <?php if ($mutations === []): ?>
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true">&#128203;</span>
            <h3>Belum ada mutasi stok</h3>
            <p>Mutasi yang dicatat akan muncul di sini sebagai riwayat permanen.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table mutation-table">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Tipe</th>
                        <th>SKU</th>
                        <th>Nama Kit</th>
                        <th class="text-right">Jumlah</th>
                        <th class="text-right">Sebelum</th>
                        <th class="text-right">Sesudah</th>
                        <th>Keterangan</th>
                        <th>Oleh</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($mutations as $mutation): ?>
                        <?php
                        $type = (string) $mutation['tipe_mutasi'];
                        $amount = (int) $mutation['jumlah'];
                        ?>
                        <tr>
                            <td class="text-nowrap text-muted"><?= e(format_datetime($mutation['created_at'])) ?></td>
                            <td>
                                <span class="badge mutation-badge <?= e(mutation_type_class($type)) ?>">
                                    <?= e(mutation_type_label($type)) ?>
                                </span>
                            </td>
                            <td><span class="sku"><?= e($mutation['sku']) ?></span></td>
                            <td><strong class="kit-name"><?= e($mutation['nama_kit']) ?></strong></td>
                            <td class="text-right text-nowrap">
                                <strong class="mutation-amount <?= e(mutation_type_class($type)) ?>-text">
                                    <?= e(mutation_amount_label($type, $amount)) ?>
                                </strong>
                            </td>
                            <td class="text-right"><?= number_format((int) $mutation['stok_sebelum'], 0, ',', '.') ?></td>
                            <td class="text-right"><strong><?= number_format((int) $mutation['stok_sesudah'], 0, ',', '.') ?></strong></td>
                            <td class="note-cell"><?= e($mutation['keterangan']) ?></td>
                            <td><span class="user-chip"><?= e($mutation['username']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php render_footer(); ?>
