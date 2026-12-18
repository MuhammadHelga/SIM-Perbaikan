<?php
$dashboard = $dashboard ?? [
    'total' => 0, 'dalam' => 0, 'selesai' => 0, 'kritis' => 0,
    'solveRate' => 0, 'delta' => null, 'tahun' => (int) date('Y'), 'tahunLalu' => (int) date('Y') - 1,
    'monthly' => ['masuk' => array_fill(1, 12, 0), 'selesai' => array_fill(1, 12, 0)],
    'byBarang' => [],
    'monthlyByBarang' => [],
    'byBarangPerTahun' => ['tahun' => [], 'barang' => [], 'total' => []],
];

$tahunList = $tahunList ?? [$dashboard['tahun']];

$cetakUrl = BASE_URL . '/dashboard/cetak?tahun=' . (int) $dashboard['tahun'];

$delta      = $dashboard['delta'];
$deltaText  = $delta === null
    ? 'Belum ada pembanding'
    : ($delta >= 0 ? '+' . $delta . ' % vs tahun lalu' : $delta . ' % vs tahun lalu');
$deltaClass = ($delta !== null && $delta < 0) ? 'text-danger' : 'text-purple';

$trendYears = $dashboard['byBarangPerTahun']['tahun'] ?? [];
$trendLabel = $trendYears
    ? (int) $trendYears[0] . '–' . (int) end($trendYears)
    : '5 tahun terakhir';
?>
<?php
$pageTitle = 'SIM-Perbaikan - Dashboard';
$activeMenu = 'dashboard';
$layoutHeadScripts = ['https://cdn.jsdelivr.net/npm/chart.js'];
$layoutStyles = [
    'css/dashboard.css',
    'css/navbar.css',
    'css/theme.css',
];
$layoutScripts = ['js/dashboard.js'];
require BASE_PATH . '/components/layout/header.php';
?>

    <main class="container">
        <div class="page-header">
            <div>
                <h1>Dashboard dan Monitoring Perbaikan</h1>
                <p>Ringkasan performa pemeliharaan, tren kerusakan perangkat rumah sakit dan monitoring perbaikan real-time</p>
            </div>
            <div class="page-header__actions">
                <form method="get" action="<?= BASE_URL ?>/dashboard" class="year-filter">
                    <div class="year-stepper" data-years="<?= htmlspecialchars(implode(',', $tahunList), ENT_QUOTES, 'UTF-8') ?>">
                        <button type="button" class="year-step-btn" id="tahunPrev" aria-label="Tahun sebelumnya">
                            <span class="material-symbols-outlined">chevron_left</span>
                        </button>
                        <span class="year-step-label">Tahun <?= (int) $dashboard['tahun'] ?></span>
                        <button type="button" class="year-step-btn" id="tahunNext" aria-label="Tahun berikutnya">
                            <span class="material-symbols-outlined">chevron_right</span>
                        </button>
                        <input type="hidden" name="tahun" id="tahunValue" value="<?= (int) $dashboard['tahun'] ?>">
                    </div>
                </form>

                <a class="btn btn-print" id="btnCetakDashboard" href="<?= htmlspecialchars($cetakUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">
                    <span class="material-symbols-outlined">print</span>
                    Cetak Dashboard
                </a>
            </div>
        </div>

        <div class="cards-grid">
            <div class="card">
                <div class="card-body">
                    <span class="card-title">TOTAL LAPORAN <?= (int)$dashboard['tahun'] ?></span>
                    <div class="card-value text-purple"><?= (int)$dashboard['total'] ?> <small>KASUS</small></div>
                    <span class="card-badge <?= $deltaClass ?>"><?= htmlspecialchars($deltaText) ?></span>
                </div>
                <div class="card-icon bg-light-purple">
                    <span class="material-symbols-outlined">functions</span>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <span class="card-title">DALAM PENANGANAN</span>
                    <div class="card-value text-warning"><?= (int)$dashboard['dalam'] ?> <small>UNIT</small></div>
                    <span class="card-badge text-warning">Butuh tindakan cepat</span>
                </div>
                <div class="card-icon bg-light-yellow">
                    <span class="material-symbols-outlined">schedule</span>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <span class="card-title">SELESAI DITANGANI</span>
                    <div class="card-value text-success"><?= (int)$dashboard['selesai'] ?> <small>UNIT</small></div>
                    <span class="card-badge text-success"><?= (int)$dashboard['solveRate'] ?>% Solve Rate</span>
                </div>
                <div class="card-icon bg-light-green">
                    <span class="material-symbols-outlined">check_circle</span>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <span class="card-title">KERUSAKAN KRITIS (BELUM SELESAI)</span>
                    <div class="card-value text-danger"><?= (int)$dashboard['kritis'] ?> <small>UNIT</small></div>
                    <span class="card-badge text-danger">Prioritas tinggi perbaikan</span>
                </div>
                <div class="card-icon bg-light-red">
                    <span class="material-symbols-outlined">error</span>
                </div>
            </div>
        </div>

        <div class="charts-grid">
            <div class="chart-card">
                <div class="chart-header">
                    <h3>Tren Laporan dan Penyelesaian (<?= (int)$dashboard['tahun'] ?>)</h3>
                    <p>Perbandingan jumlah laporan masuk, pending, proses, dan selesai per bulan</p>
                </div>
                <div class="chart-wrapper">
                    <canvas id="barChart"></canvas>
                </div>
            </div>

            <div class="chart-card">
                <div class="chart-header">
                    <div class="flex-between">
                        <h3>Distribusi Perangkat</h3>
                        <span class="text-muted">Tahun <?= (int)$dashboard['tahun'] ?></span>
                    </div>
                    <p>Perangkat paling sering membutuhkan tindakan</p>
                </div>
                <div class="chart-wrapper doughnut-wrapper">
                    <canvas id="doughnutChart"></canvas>
                </div>
            </div>
            <div class="comparison-charts-grid">
                <div class="chart-card">
                    <div class="chart-header">
                        <h3>Perbandingan Kerusakan per Bulan Tahun <?= (int)$dashboard['tahun'] ?></h3>
                        <p>Jumlah laporan kerusakan setiap barang per bulan</p>
                    </div>
                    <div class="chart-wrapper monthly-items-wrapper">
                        <canvas id="monthlyItemsChart"></canvas>
                    </div>
                </div>
                <div class="chart-card">
                    <div class="chart-header">
                        <h3>Persentase Perbaikan per Bulan Tahun <?= (int)$dashboard['tahun'] ?></h3>
                        <p>Persentase laporan per bulan dari total laporan tahunan</p>
                    </div>
                    <div class="chart-wrapper monthly-pie-wrapper">
                        <canvas id="monthlyPieChart"></canvas>
                    </div>
                </div>
            </div>

            <div class="chart-card chart-card--wide">
                <div class="chart-header">
                    <div class="flex-between">
                        <h3>Tren Kerusakan per Jenis Barang</h3>
                        <span class="text-muted"><?= htmlspecialchars($trendLabel, ENT_QUOTES, 'UTF-8') ?> (5 tahun terakhir)</span>
                    </div>
                    <p>Satu garis per jenis barang; garis putus-putus = total seluruh barang (sumbu kanan). Klik legenda untuk menyembunyikan garis.</p>
                </div>
                <div class="chart-wrapper yearly-trend-wrapper">
                    <canvas id="yearlyTrendChart"></canvas>
                </div>
            </div>

            <div class="chart-card chart-card--wide">
                <div class="chart-header">
                    <div class="flex-between">
                        <h3>Laporan Pengiriman Perangkat ke Vendor</h3>
                        <span class="text-muted">Tahun <?= (int) $dashboard['tahun'] ?></span>
                    </div>
                    <p>Rekap bulanan perangkat yang dikirim ke vendor berdasarkan kategori perangkat (Hardware, Printer, Scanner, CCTV)</p>
                </div>
                <?php
                    $vendorTahun = (int) $dashboard['tahun'];
                    $kirimVendor = $dashboard['kirimVendor'] ?? [];
                    require __DIR__ . '/../partials/KirimVendorTable.php';
                ?>
            </div>
        </div>
    </main>

    <script id="dashboardDataJson" type="application/json"><?= json_encode([
        'monthly'         => $dashboard['monthly'],
        'byBarang'        => $dashboard['byBarang'],
        'monthlyByBarang' => $dashboard['monthlyByBarang'],
        'byBarangPerTahun' => $dashboard['byBarangPerTahun'],
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS) ?></script>
    <?php require BASE_PATH . '/components/layout/footer.php'; ?>