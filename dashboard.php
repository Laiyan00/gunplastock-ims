<?php
declare(strict_types=1);

/**
 * GunplaStock IMS - Dashboard
 * Ringkasan inventaris, valuasi (khusus admin), dan peringatan Low Stock.
 */

require_once __DIR__ . '/config.php';

$user = require_login($pdo);
$is_admin = $user['role'] === 'admin';

$summary = $pdo->query(
    'SELECT
        COUNT(*) AS total_sku,
        COALESCE(SUM(stok_saat_ini), 0) AS total_units,
        COALESCE(SUM(CASE WHEN stok_saat_ini <= stok_minimum THEN 1 ELSE 0 END), 0) AS low_stock_count
     FROM gunpla_kits'
)->fetch();

$total_sku       = (int) $summary['total_sku'];
$total_units     = (int) $summary['total_units'];
$low_stock_count = (int) $summary['low_stock_count'];

// Valuasi hanya dihitung dan ditampilkan untuk admin.
$total_modal = 0;
$total_jual  = 0;
if ($is_admin) {
    $valuation = $pdo->query(
        'SELECT
            COALESCE(SUM(stok_saat_ini * harga_modal), 0) AS total_modal,
            COALESCE(SUM(stok_saat_ini * harga_jual), 0) AS total_jual
         FROM gunpla_kits'
    )->fetch();

    $total_modal = (int) $valuation['total_modal'];
    $total_jual  = (int) $valuation['total_jual'];
}

$low_stmt = $pdo->query(
    'SELECT id_kit, sku, nama_kit, grade, skala, seri, stok_saat_ini, stok_minimum, updated_at
     FROM gunpla_kits
     WHERE stok_saat_ini <= stok_minimum
     ORDER BY stok_saat_ini ASC, nama_kit ASC'
);
$low_kits = $low_stmt->fetchAll();

render_header('Dashboard', $user, 'dashboard');
?>

<section class="page-heading">
    <div>
        <p class="eyebrow">Ringkasan Inventaris</p>
        <h1>Dashboard</h1>
        <p class="page-lead">Halo, <?= e($user['username']) ?>. Berikut kondisi stok GunplaStock saat ini.</p>
    </div>
    <?php if (in_array($user['role'], ['admin', 'staff'], true)): ?>
        <div class="heading-actions">
            <a class="btn btn-primary" href="mutations.php">Catat Mutasi Stok</a>
        </div>
    <?php else: ?>
        <div class="heading-actions">
            <a class="btn btn-secondary" href="kits.php">Lihat Katalog Kit</a>
        </div>
    <?php endif; ?>
</section>

<section class="stats-grid" aria-label="Kartu ringkasan inventaris">
    <article class="stat-card">
        <span class="stat-label">Total SKU</span>
        <strong class="stat-value"><?= number_format($total_sku, 0, ',', '.') ?></strong>
        <span class="stat-hint">Model kit terdaftar di katalog</span>
    </article>

    <article class="stat-card">
        <span class="stat-label">Total Unit Fisik</span>
        <strong class="stat-value"><?= number_format($total_units, 0, ',', '.') ?></strong>
        <span class="stat-hint">Jumlah seluruh stok saat ini</span>
    </article>

    <article class="stat-card stat-card-warning">
        <span class="stat-label">SKU Low Stock</span>
        <strong class="stat-value"><?= number_format($low_stock_count, 0, ',', '.') ?></strong>
        <span class="stat-hint">Stok saat ini &le; stok minimum</span>
    </article>

    <?php if ($is_admin): ?>
        <article class="stat-card stat-card-money">
            <span class="stat-label">Total Valuasi Modal</span>
            <strong class="stat-value stat-value-money"><?= e(format_rupiah($total_modal)) ?></strong>
            <span class="stat-hint">Stok saat ini &times; harga modal</span>
        </article>

        <article class="stat-card stat-card-money">
            <span class="stat-label">Potensi Nilai Jual</span>
            <strong class="stat-value stat-value-money"><?= e(format_rupiah($total_jual)) ?></strong>
            <span class="stat-hint">Stok saat ini &times; harga jual</span>
        </article>
    <?php endif; ?>
</section>

<section class="card">
    <div class="card-header">
        <div>
            <p class="eyebrow">Perlu Perhatian</p>
            <h2>Low Stock Alert</h2>
            <p class="card-subtitle">Kit dengan stok saat ini sama dengan atau di bawah stok minimum.</p>
        </div>
        <span class="count-pill<?= $low_stock_count > 0 ? ' count-pill-warning' : '' ?>">
            <?= number_format($low_stock_count, 0, ',', '.') ?> kit
        </span>
    </div>

    <?php if ($low_kits === []): ?>
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true">&#10003;</span>
            <h3>Semua stok aman</h3>
            <p>Tidak ada kit yang mencapai batas minimum stok saat ini.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>SKU</th>
                        <th>Nama Kit</th>
                        <th>Grade</th>
                        <th>Skala</th>
                        <th class="text-right">Stok</th>
                        <th class="text-right">Minimum</th>
                        <th>Status</th>
                        <th>Diperbarui</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($low_kits as $kit): ?>
                        <?php
                        $stock = (int) $kit['stok_saat_ini'];
                        $minimum = (int) $kit['stok_minimum'];
                        $status = get_stock_status($stock, $minimum);
                        ?>
                        <tr>
                            <td><span class="sku"><?= e($kit['sku']) ?></span></td>
                            <td>
                                <strong class="kit-name"><?= e($kit['nama_kit']) ?></strong>
                                <span class="kit-series"><?= e($kit['seri']) ?></span>
                            </td>
                            <td><span class="grade-badge"><?= e($kit['grade']) ?></span></td>
                            <td><?= e($kit['skala']) ?></td>
                            <td class="text-right"><strong><?= number_format($stock, 0, ',', '.') ?></strong></td>
                            <td class="text-right"><?= number_format($minimum, 0, ',', '.') ?></td>
                            <td><span class="badge <?= e($status['class']) ?>"><?= e($status['label']) ?></span></td>
                            <td class="text-muted text-nowrap"><?= e(format_datetime($kit['updated_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php render_footer(); ?>
