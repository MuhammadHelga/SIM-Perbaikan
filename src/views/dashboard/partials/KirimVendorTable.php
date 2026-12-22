<?php
/**
 * Tabel rekap bulanan pengiriman perangkat ke vendor berdasarkan kategori barang.
 * Kolom kategori mengikuti master kategori barang yang aktif.
 * Dipakai bersama oleh DashboardView.php dan DashboardCetakView.php.
 *
 * @var int   $vendorTahun
 * @var array $kirimVendor hasil StatistikRepository::monthlyKirimVendor()
 */
$vendorTahun = (int) ($vendorTahun ?? date('Y'));
$kirimVendor = $kirimVendor ?? [
    'columns' => [],
    'rows'    => [],
    'totals'  => ['by_category' => [], 'total' => 0],
];
$vendorColumns = $kirimVendor['columns'] ?? [];
$vendorRows    = $kirimVendor['rows'] ?? [];
$vendorTotals  = $kirimVendor['totals'] ?? ['by_category' => [], 'total' => 0];
$vendorTotByCat = $vendorTotals['by_category'] ?? [];
$grandTotal    = (int) ($vendorTotals['total'] ?? 0);
$categoryCount = count($vendorColumns);
$totalColumns  = max(1, $categoryCount) + 3; // BULAN + kategori + TOTAL + PROSENTASE
?>
<div class="vendor-report-wrap">
    <table class="vendor-table">
        <thead>
            <tr class="vendor-table__banner">
                <th colspan="<?= $totalColumns ?>">PERBAIKAN PERANGKAT IT RS AL-HUDA TAHUN <?= $vendorTahun ?> KIRIM VENDOR</th>
            </tr>
            <tr class="vendor-table__head">
                <th rowspan="2" class="vendor-col-bulan">BULAN</th>
                <th colspan="<?= max(1, $categoryCount) ?>">JUMLAH PERBAIKAN</th>
                <th rowspan="2" class="vendor-col-total">TOTAL</th>
                <th rowspan="2" class="vendor-col-persen">PROSENTASE</th>
            </tr>
            <tr class="vendor-table__subhead">
                <?php if ($vendorColumns): ?>
                    <?php foreach ($vendorColumns as $col): ?>
                        <?php $colNama = (string) ($col['nama'] ?? ''); ?>
                        <th><?= htmlspecialchars(function_exists('mb_strtoupper') ? mb_strtoupper($colNama, 'UTF-8') : strtoupper($colNama), ENT_QUOTES, 'UTF-8') ?></th>
                    <?php endforeach; ?>
                <?php else: ?>
                    <th>TANPA KATEGORI</th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($vendorRows as $vRow): ?>
                <?php
                    $rank = (int) ($vRow['rank'] ?? 0);
                    $rowClass = match ($rank) {
                        1 => 'vendor-row--rank1',
                        2 => 'vendor-row--rank2',
                        3 => 'vendor-row--rank3',
                        default => '',
                    };
                    $persen = number_format((float) ($vRow['persen'] ?? 0), 1, ',', '.') . '%';
                    $counts = $vRow['counts'] ?? [];
                ?>
                <tr class="<?= $rowClass ?>">
                    <td class="vendor-cell-bulan"><?= htmlspecialchars((string) ($vRow['nama'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                    <?php foreach ($vendorColumns as $col): ?>
                        <?php $cid = (int) ($col['id'] ?? 0); ?>
                        <td><?= (int) ($counts[$cid] ?? 0) ?></td>
                    <?php endforeach; ?>
                    <?php if (!$vendorColumns): ?>
                        <td><?= (int) ($vRow['total'] ?? 0) ?></td>
                    <?php endif; ?>
                    <td class="vendor-cell-summary"><?= (int) ($vRow['total'] ?? 0) ?></td>
                    <td class="vendor-cell-summary"><?= $persen ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr class="vendor-table__foot">
                <td>JUMLAH</td>
                <?php foreach ($vendorColumns as $col): ?>
                    <?php $cid = (int) ($col['id'] ?? 0); ?>
                    <td><?= (int) ($vendorTotByCat[$cid] ?? 0) ?></td>
                <?php endforeach; ?>
                <?php if (!$vendorColumns): ?>
                    <td><?= $grandTotal ?></td>
                <?php endif; ?>
                <td><?= $grandTotal ?></td>
                <td><?= $grandTotal > 0 ? '100,0%' : '0,0%' ?></td>
            </tr>
        </tfoot>
    </table>
</div>
<div class="vendor-legend" aria-label="Keterangan warna peringkat bulanan">
    <span class="vendor-legend__item"><span class="vendor-legend__swatch vendor-legend__swatch--1"></span> Tertinggi ke-1</span>
    <span class="vendor-legend__item"><span class="vendor-legend__swatch vendor-legend__swatch--2"></span> Tertinggi ke-2</span>
    <span class="vendor-legend__item"><span class="vendor-legend__swatch vendor-legend__swatch--3"></span> Tertinggi ke-3</span>
</div>
