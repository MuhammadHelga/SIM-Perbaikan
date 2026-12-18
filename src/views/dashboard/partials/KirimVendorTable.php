<?php
/**
 * Tabel rekap bulanan pengiriman perangkat ke vendor (Hardware, Printer, Scanner, CCTV).
 * Dipakai bersama oleh DashboardView.php dan DashboardCetakView.php.
 *
 * @var int   $vendorTahun
 * @var array $kirimVendor hasil StatistikRepository::monthlyKirimVendor()
 */
$vendorTahun = (int) ($vendorTahun ?? date('Y'));
$kirimVendor = $kirimVendor ?? ['rows' => [], 'totals' => ['hardware' => 0, 'printer' => 0, 'scanner' => 0, 'cctv' => 0, 'total' => 0]];
$vendorRows  = $kirimVendor['rows'] ?? [];
$vendorTot   = $kirimVendor['totals'] ?? ['hardware' => 0, 'printer' => 0, 'scanner' => 0, 'cctv' => 0, 'total' => 0];
$grandTotal  = (int) ($vendorTot['total'] ?? 0);
?>
<div class="vendor-report-wrap">
    <table class="vendor-table">
        <thead>
            <tr class="vendor-table__banner">
                <th colspan="7">PERBAIKAN PERANGKAT IT RS AL-HUDA TAHUN <?= $vendorTahun ?> KIRIM VENDOR</th>
            </tr>
            <tr class="vendor-table__head">
                <th rowspan="2" class="vendor-col-bulan">BULAN</th>
                <th colspan="4">JUMLAH PERBAIKAN</th>
                <th rowspan="2" class="vendor-col-total">TOTAL</th>
                <th rowspan="2" class="vendor-col-persen">PROSENTASE</th>
            </tr>
            <tr class="vendor-table__subhead">
                <th>HARDWARE</th>
                <th>PRINTER</th>
                <th>SCANNER</th>
                <th>CCTV</th>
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
                ?>
                <tr class="<?= $rowClass ?>">
                    <td class="vendor-cell-bulan"><?= htmlspecialchars((string) ($vRow['nama'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= (int) ($vRow['hardware'] ?? 0) ?></td>
                    <td><?= (int) ($vRow['printer'] ?? 0) ?></td>
                    <td><?= (int) ($vRow['scanner'] ?? 0) ?></td>
                    <td><?= (int) ($vRow['cctv'] ?? 0) ?></td>
                    <td class="vendor-cell-summary"><?= (int) ($vRow['total'] ?? 0) ?></td>
                    <td class="vendor-cell-summary"><?= $persen ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr class="vendor-table__foot">
                <td>JUMLAH</td>
                <td><?= (int) ($vendorTot['hardware'] ?? 0) ?></td>
                <td><?= (int) ($vendorTot['printer'] ?? 0) ?></td>
                <td><?= (int) ($vendorTot['scanner'] ?? 0) ?></td>
                <td><?= (int) ($vendorTot['cctv'] ?? 0) ?></td>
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
