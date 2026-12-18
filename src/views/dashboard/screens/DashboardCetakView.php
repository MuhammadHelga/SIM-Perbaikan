<?php
/**
 * Cetak Dashboard: ringkasan KPI, keempat grafik dashboard, dan tabel rekap.
 * Keempat grafik dirender dengan konfigurasi yang sama persis dengan dashboard.
 * Dibuka dari tombol "Cetak Dashboard" (tab baru) dan otomatis memicu print.
 *
 * @var array $dashboard
 * @var int[] $tahunList
 */
$dashboard = $dashboard ?? [
    'total' => 0, 'dalam' => 0, 'selesai' => 0, 'kritis' => 0,
    'solveRate' => 0, 'delta' => null, 'tahun' => (int) date('Y'), 'tahunLalu' => (int) date('Y') - 1,
    'monthly' => ['masuk' => array_fill(1, 12, 0), 'pending' => array_fill(1, 12, 0), 'proses' => array_fill(1, 12, 0), 'selesai' => array_fill(1, 12, 0)],
    'byBarang' => [],
    'monthlyByBarang' => [],
    'byBarangPerTahun' => ['tahun' => [], 'barang' => [], 'total' => []],
];

$bulanSingkat = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des'];

$monthly     = $dashboard['monthly'];
$byBarang    = $dashboard['byBarang'];
$monthlyItem = $dashboard['monthlyByBarang'];

$totalByBarang = 0;
foreach ($byBarang as $b) {
    $totalByBarang += (int) ($b['jumlah'] ?? 0);
}

$deltaText = $dashboard['delta'] === null
    ? 'Belum ada pembanding'
    : ($dashboard['delta'] >= 0
        ? '+' . (int) $dashboard['delta'] . ' % vs tahun lalu'
        : (int) $dashboard['delta'] . ' % vs tahun lalu');

$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$trendYears = $dashboard['byBarangPerTahun']['tahun'] ?? [];
$trendLabel = $trendYears
    ? (int) $trendYears[0] . '–' . (int) end($trendYears)
    : '5 tahun terakhir';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Perbaikan <?= $esc($dashboard['tahun']) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            color: #111;
            background: #eef1f7;
            padding: 20px;
        }
        .toolbar {
            max-width: 1100px;
            margin: 0 auto 12px;
            display: flex;
            justify-content: flex-end;
            gap: 8px;
        }
        .toolbar button {
            font: inherit;
            padding: 8px 16px;
            border-radius: 8px;
            border: 1px solid #00288e;
            background: #00288e;
            color: #fff;
            cursor: pointer;
        }
        .toolbar button.ghost { background: #fff; color: #00288e; }
        .sheet {
            background: #fff;
            max-width: 1100px;
            margin: 0 auto;
            padding: 24px 28px;
            box-shadow: 0 10px 30px rgba(0, 40, 142, 0.12);
        }
        .head { text-align: center; border-bottom: 2px solid #00288e; padding-bottom: 10px; margin-bottom: 8px; }
        .head h1 { margin: 0; font-size: 18px; color: #00288e; }
        .head h2 { margin: 4px 0 0; font-size: 14px; font-weight: 600; }
        .meta { margin-top: 6px; font-size: 12px; color: #444; }
        .meta span { display: inline-block; margin: 0 8px; }

        /* Kartu ringkasan */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            margin-bottom: 10px;
        }
        .kpi {
            border: 1px solid #cfd6e6;
            border-left: 3px solid #00288e;
            border-radius: 6px;
            padding: 8px 10px;
            background: #f7f9fd;
        }
        .kpi__label { font-size: 9.5px; font-weight: 700; letter-spacing: 0.4px; color: #64748b; text-transform: uppercase; }
        .kpi__value { font-size: 20px; font-weight: 800; line-height: 1.2; }
        .kpi__value small { font-size: 10px; font-weight: 600; color: #64748b; }
        .kpi__foot { font-size: 10px; color: #64748b; }
        .kpi--purple { border-left-color: #992ac9; }
        .kpi--purple .kpi__value { color: #992ac9; }
        .kpi--amber { border-left-color: #d97706; }
        .kpi--amber .kpi__value { color: #d97706; }
        .kpi--green { border-left-color: #16a34a; }
        .kpi--green .kpi__value { color: #16a34a; }
        .kpi--red { border-left-color: #dc2626; }
        .kpi--red .kpi__value { color: #dc2626; }

        .block { margin-bottom: 18px; break-inside: avoid; }
        .block__title {
            font-size: 12px;
            font-weight: 700;
            color: #00288e;
            margin: 0 0 6px;
            padding-bottom: 4px;
            border-bottom: 1px solid #dbe2f0;
        }
        .charts-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-bottom: 12px;
        }
        .chart-box {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 10px;
            min-width: 0;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .chart-box__head { margin-bottom: 6px; }
        .chart-box__head h3 { margin: 0; font-size: 12px; font-weight: 600; color: #0f172a; }
        .chart-box__head p { margin: 2px 0 0; font-size: 10px; color: #64748b; }
        .chart-box__head-row { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
        .chart-box__year { font-size: 10px; color: #94a3b8; white-space: nowrap; }
        .chart-box__canvas { position: relative; height: 155px; min-width: 0; }
        .chart-box__canvas--tall { height: 155px; }
        .chart-box__canvas canvas { max-width: 100%; }
        .chart-box--wide { grid-column: 1 / -1; }
        .chart-box__canvas--yearly { height: 240px; }

        table { width: 100%; border-collapse: collapse; font-size: 11px; }
        th, td { border: 1px solid #b9c2d6; padding: 4px 6px; text-align: center; }
        th { background: #00288e; color: #fff; font-weight: 600; }
        th.row-label, td.row-label { text-align: left; font-weight: 600; }
        tbody tr:nth-child(even) { background: #f5f7fc; }
        tfoot td { font-weight: 700; background: #e0e4ff; }
        td.center, th.center { text-align: center; }
        .empty { text-align: center; padding: 18px; color: #666; }

        @media print {
            body { background: #fff; padding: 0; }
            .sheet { box-shadow: none; max-width: none; padding: 0; }
            .toolbar { display: none !important; }
            thead { display: table-header-group; }
            tfoot { display: table-footer-group; }
            tr { break-inside: avoid; page-break-inside: avoid; }
            .block { break-inside: avoid; page-break-inside: avoid; }
            .block--new-page { break-before: page; page-break-before: always; }
            .page-break { break-before: page; page-break-before: always; }
            /* Pastikan grid tetap 2 kolom saat cetak (jangan ikut breakpoint layar). */
            .kpi-grid { grid-template-columns: repeat(4, 1fr); }
            .charts-grid { grid-template-columns: 1fr 1fr; }
            @page { size: A4 landscape; margin: 10mm; }
            html, body { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        }

        .vendor-report-wrap { overflow-x: auto; margin-top: 8px; }
        .vendor-table { width: 100%; border-collapse: collapse; font-size: 11px; }
        .vendor-table th, .vendor-table td { border: 1px solid #334155; padding: 5px 8px; text-align: center; }
        .vendor-table__banner th { background: #fff200 !important; color: #111 !important; font-size: 12px; font-weight: 800; padding: 6px 10px; }
        .vendor-table__head th, .vendor-table__subhead th { background: #7c5814 !important; color: #fff !important; font-weight: 700; }
        .vendor-cell-bulan { text-align: left !important; font-weight: 700; }
        .vendor-table tbody tr:not(.vendor-row--rank1):not(.vendor-row--rank2):not(.vendor-row--rank3) td { background: #fff; color: #111; }
        .vendor-table tbody tr:not(.vendor-row--rank1):not(.vendor-row--rank2):not(.vendor-row--rank3) td.vendor-cell-summary { background: #fef9c3; font-weight: 600; }
        .vendor-row--rank1 td { background: #ff0000 !important; color: #fff !important; font-weight: 700; }
        .vendor-row--rank2 td { background: #ffb000 !important; color: #111 !important; font-weight: 700; }
        .vendor-row--rank3 td { background: #0000ff !important; color: #fff !important; font-weight: 700; }
        .vendor-table__foot td { background: #fef9c3 !important; color: #111 !important; font-weight: 800; }
        .vendor-legend { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 6px; font-size: 10px; color: #475569; }
        .vendor-legend__item { display: inline-flex; align-items: center; gap: 5px; }
        .vendor-legend__swatch { width: 12px; height: 12px; border: 1px solid #334155; display: inline-block; }
        .vendor-legend__swatch--1 { background: #ff0000; }
        .vendor-legend__swatch--2 { background: #ffb000; }
        .vendor-legend__swatch--3 { background: #0000ff; }

        @media screen and (max-width: 1024px) {
            .charts-grid { grid-template-columns: 1fr; }
            .kpi-grid { grid-template-columns: repeat(2, 1fr); }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" class="ghost" onclick="window.close()">Tutup</button>
        <button type="button" onclick="window.print()">Cetak</button>
    </div>

    <div class="sheet">
        <div class="head">
            <h1>SIM-Perbaikan &mdash; RS Al-Huda</h1>
            <h2>Dashboard dan Monitoring Perbaikan &mdash; Tahun <?= (int) $dashboard['tahun'] ?></h2>
            <div class="meta">
                <span><strong>Total Laporan:</strong> <?= (int) $dashboard['total'] ?></span>
                <span><strong>Solve Rate:</strong> <?= (int) $dashboard['solveRate'] ?>%</span>
                <span><strong>Perubahan:</strong> <?= $esc($deltaText) ?></span>
                <span><strong>Dicetak:</strong> <?= date('d M Y H:i') ?></span>
            </div>
        </div>

        <div class="kpi-grid">
            <div class="kpi kpi--purple">
                <div class="kpi__label">Total Laporan</div>
                <div class="kpi__value"><?= (int) $dashboard['total'] ?> <small>KASUS</small></div>
                <div class="kpi__foot"><?= $esc($deltaText) ?></div>
            </div>
            <div class="kpi kpi--amber">
                <div class="kpi__label">Dalam Penanganan</div>
                <div class="kpi__value"><?= (int) $dashboard['dalam'] ?> <small>UNIT</small></div>
                <div class="kpi__foot">Butuh tindakan cepat</div>
            </div>
            <div class="kpi kpi--green">
                <div class="kpi__label">Selesai Ditangani</div>
                <div class="kpi__value"><?= (int) $dashboard['selesai'] ?> <small>UNIT</small></div>
                <div class="kpi__foot"><?= (int) $dashboard['solveRate'] ?>% Solve Rate</div>
            </div>
            <div class="kpi kpi--red">
                <div class="kpi__label">Kerusakan Kritis</div>
                <div class="kpi__value"><?= (int) $dashboard['kritis'] ?> <small>UNIT</small></div>
                <div class="kpi__foot">Prioritas tinggi perbaikan</div>
            </div>
        </div>

        <div class="charts-grid">
            <div class="chart-box">
                <div class="chart-box__head">
                    <h3>Tren Laporan dan Penyelesaian (<?= (int) $dashboard['tahun'] ?>)</h3>
                    <p>Perbandingan jumlah laporan masuk, pending, proses, dan selesai per bulan</p>
                </div>
                <div class="chart-box__canvas"><canvas id="barChart"></canvas></div>
            </div>

            <div class="chart-box">
                <div class="chart-box__head">
                    <div class="chart-box__head-row">
                        <h3>Distribusi Perangkat</h3>
                        <span class="chart-box__year">Tahun <?= (int) $dashboard['tahun'] ?></span>
                    </div>
                    <p>Perangkat paling sering membutuhkan tindakan</p>
                </div>
                <div class="chart-box__canvas"><canvas id="doughnutChart"></canvas></div>
            </div>

            <div class="chart-box">
                <div class="chart-box__head">
                    <h3>Perbandingan Kerusakan per Bulan Tahun <?= (int) $dashboard['tahun'] ?></h3>
                    <p>Jumlah laporan kerusakan setiap barang per bulan</p>
                </div>
                <div class="chart-box__canvas"><canvas id="monthlyItemsChart"></canvas></div>
            </div>

            <div class="chart-box">
                <div class="chart-box__head">
                    <h3>Persentase Perbaikan per Bulan Tahun <?= (int) $dashboard['tahun'] ?></h3>
                    <p>Persentase laporan per bulan dari total laporan tahunan</p>
                </div>
                <div class="chart-box__canvas"><canvas id="monthlyPieChart"></canvas></div>
            </div>

            <div class="chart-box chart-box--wide">
                <div class="chart-box__head">
                    <div class="chart-box__head-row">
                        <h3>Tren Kerusakan per Jenis Barang</h3>
                        <span class="chart-box__year"><?= $esc($trendLabel) ?> (5 tahun terakhir)</span>
                    </div>
                    <p>Satu garis per jenis barang; garis putus-putus = total seluruh barang (sumbu kanan)</p>
                </div>
                <div class="chart-box__canvas chart-box__canvas--yearly"><canvas id="yearlyTrendChart"></canvas></div>
            </div>
        </div>

        <div class="block block--new-page">
            <h3 class="block__title">Rekap Bulanan Tahun <?= (int) $dashboard['tahun'] ?></h3>
            <table>
                <thead>
                    <tr>
                        <th class="row-label" style="width: 22%;">Status</th>
                        <?php foreach ($bulanSingkat as $bln): ?>
                            <th><?= $esc($bln) ?></th>
                        <?php endforeach; ?>
                        <th>TOTAL</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $baris = [
                        'masuk'   => 'Laporan Masuk',
                        'pending' => 'Pending',
                        'proses'  => 'Proses',
                        'selesai' => 'Selesai',
                    ];
                    $jumlahBulan = ['masuk' => 0, 'pending' => 0, 'proses' => 0, 'selesai' => 0];
                    ?>
                    <?php foreach ($baris as $key => $label): ?>
                        <tr>
                            <td class="row-label"><?= $esc($label) ?></td>
                            <?php for ($b = 1; $b <= 12; $b++): ?>
                                <?php $v = (int) ($monthly[$key][$b] ?? 0); $jumlahBulan[$key] += $v; ?>
                                <td><?= $v ?></td>
                            <?php endfor; ?>
                            <td><?= $jumlahBulan[$key] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td class="row-label">JUMLAH PER BULAN</td>
                        <?php for ($b = 1; $b <= 12; $b++): ?>
                            <td><?= (int) ($monthly['masuk'][$b] ?? 0) ?></td>
                        <?php endfor; ?>
                        <td><?= (int) $dashboard['total'] ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div class="block">
            <h3 class="block__title">Distribusi Perangkat (termasuk Kerusakan Terbanyak)</h3>
            <table>
                <thead>
                    <tr>
                        <th style="width: 40px;">No</th>
                        <th class="row-label">Nama Barang</th>
                        <th style="width: 90px;">Jumlah</th>
                        <th style="width: 90px;">Persentase</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$byBarang): ?>
                        <tr><td class="empty" colspan="4">Belum ada data untuk tahun ini.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($byBarang as $i => $b): ?>
                        <?php $jumlah = (int) ($b['jumlah'] ?? 0); ?>
                        <tr>
                            <td class="center"><?= $i + 1 ?></td>
                            <td class="row-label"><?= $esc($b['nama'] ?? '-') ?></td>
                            <td><?= $jumlah ?></td>
                            <td><?= $totalByBarang > 0 ? number_format($jumlah / $totalByBarang * 100, 1, ',', '.') : '0,0' ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <?php if ($byBarang): ?>
                    <tfoot>
                        <tr>
                            <td class="center"><?= count($byBarang) ?></td>
                            <td class="row-label">TOTAL</td>
                            <td><?= $totalByBarang ?></td>
                            <td>100,0%</td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>

        <div class="block block--new-page">
            <h3 class="block__title">Laporan Pengiriman Perangkat ke Vendor &mdash; Tahun <?= (int) $dashboard['tahun'] ?></h3>
            <?php
                $vendorTahun = (int) $dashboard['tahun'];
                $kirimVendor = $dashboard['kirimVendor'] ?? [];
                require __DIR__ . '/../partials/KirimVendorTable.php';
            ?>
        </div>
    </div>

    <script id="dashboardCetakDataJson" type="application/json"><?= json_encode([
        'monthly'         => $monthly,
        'byBarang'        => $byBarang,
        'monthlyByBarang' => $monthlyItem,
        'byBarangPerTahun' => $dashboard['byBarangPerTahun'],
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS) ?></script>

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/dashboard-cetak.js?v=<?= filemtime(dirname(__DIR__, 4) . '/public/assets/js/dashboard-cetak.js') ?>"></script>
</body>
</html>
