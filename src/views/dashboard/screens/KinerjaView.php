<?php
/**
 * Dashboard Kinerja Layanan IT (SLA, MTTR, beban teknisi, tiket perlu perhatian).
 *
 * @var array<string,mixed> $kinerja hasil KinerjaService::getData()
 */
$kinerja = $kinerja ?? [];
$summary = $kinerja['summary'] ?? [
    'total' => 0, 'pending' => 0, 'proses' => 0, 'selesai' => 0, 'aktif' => 0,
    'completion_rate' => 0, 'avg_respons_jam' => null, 'avg_resolusi_jam' => null,
    'respons_terukur' => 0, 'resolusi_terukur' => 0,
];
$sla = $kinerja['sla'] ?? [
    'response_persen' => null, 'resolution_persen' => null, 'overdue_aktif' => 0,
];
$target = $kinerja['target'] ?? [
    'response_jam' => ['Tinggi' => 2, 'Sedang' => 8, 'Rendah' => 24],
    'resolusi_hari' => ['Tinggi' => 2, 'Sedang' => 5, 'Rendah' => 7],
];
$trend = $kinerja['trend'] ?? ['labels' => [], 'masuk' => [], 'selesai' => []];
$kategori = $kinerja['kategori'] ?? ['labels' => [], 'data' => []];
$teknisiList = $kinerja['teknisi'] ?? [];
$perhatian = $kinerja['perhatian'] ?? [];

$periode = (string) ($kinerja['periode'] ?? '30');
$periodeLabel = (string) ($kinerja['periode_label'] ?? '30 hari terakhir');
$tanggalMulai = (string) ($kinerja['tanggal_mulai'] ?? '');
$tanggalSelesai = (string) ($kinerja['tanggal_selesai'] ?? '');

$fmtTanggal = static function (?string $tgl): string {
    if ($tgl === null || $tgl === '') {
        return '-';
    }
    $ts = strtotime($tgl);
    return $ts ? date('d M Y', $ts) : $tgl;
};

$formatDurasi = static function (?float $jam): string {
    if ($jam === null) {
        return '—';
    }
    if ($jam < 24) {
        return number_format($jam, 1, ',', '.') . ' jam';
    }
    return number_format($jam / 24, 1, ',', '.') . ' hari';
};

$formatPersen = static function (?int $nilai): string {
    return $nilai === null ? '—' : $nilai . '%';
};

$slaClass = static function (?int $nilai): string {
    if ($nilai === null) return 'is-muted';
    if ($nilai >= 90) return 'is-green';
    if ($nilai >= 70) return 'is-orange';
    return 'is-red';
};

$pageTitle = 'SIM-Perbaikan - Kinerja Layanan IT';
$activeMenu = 'kinerja';
$layoutHeadScripts = ['https://cdn.jsdelivr.net/npm/chart.js'];
$layoutStyles = [
    'css/navbar.css',
    'css/kinerja.css',
    'css/theme.css',
];
$layoutScripts = ['js/kinerja.js'];
require BASE_PATH . '/components/layout/header.php';

$prioritasList = ['Tinggi', 'Sedang', 'Rendah'];
?>
    <main class="container kinerja-page">
        <div class="kinerja-head">
            <div>
                <span class="kinerja-eyebrow">Dashboard</span>
                <h1>Kinerja Layanan IT</h1>
                <p class="kinerja-subtitle">
                    <?= htmlspecialchars($periodeLabel, ENT_QUOTES, 'UTF-8') ?>
                    <?php if ($tanggalMulai !== '' && $tanggalSelesai !== ''): ?>
                        &middot; <?= htmlspecialchars($fmtTanggal($tanggalMulai), ENT_QUOTES, 'UTF-8') ?>
                        – <?= htmlspecialchars($fmtTanggal($tanggalSelesai), ENT_QUOTES, 'UTF-8') ?>
                    <?php endif; ?>
                </p>
            </div>
            <form method="get" action="<?= BASE_URL ?>/dashboard/kinerja" class="kinerja-filter">
                <label for="periode">Periode</label>
                <select name="periode" id="periode">
                    <option value="30" <?= $periode === '30' ? 'selected' : '' ?>>30 hari terakhir</option>
                    <option value="90" <?= $periode === '90' ? 'selected' : '' ?>>90 hari terakhir</option>
                    <option value="365" <?= $periode === '365' ? 'selected' : '' ?>>12 bulan terakhir</option>
                </select>
                <button type="submit" class="kinerja-filter-btn">Tampilkan</button>
            </form>
        </div>

        <section class="kinerja-kpi-grid" aria-label="Ringkasan kinerja">
            <div class="kinerja-kpi">
                <span class="kinerja-kpi__icon material-symbols-outlined">confirmation_number</span>
                <span class="kinerja-kpi__label">Total Tiket Masuk</span>
                <span class="kinerja-kpi__value"><?= (int) $summary['total'] ?></span>
                <span class="kinerja-kpi__hint">Periode terpilih</span>
            </div>
            <div class="kinerja-kpi kinerja-kpi--orange">
                <span class="kinerja-kpi__icon material-symbols-outlined">pending_actions</span>
                <span class="kinerja-kpi__label">Sedang Berjalan</span>
                <span class="kinerja-kpi__value"><?= (int) $summary['aktif'] ?></span>
                <span class="kinerja-kpi__hint"><?= (int) $summary['pending'] ?> baru &middot; <?= (int) $summary['proses'] ?> dikerjakan</span>
            </div>
            <div class="kinerja-kpi kinerja-kpi--green">
                <span class="kinerja-kpi__icon material-symbols-outlined">task_alt</span>
                <span class="kinerja-kpi__label">Selesai</span>
                <span class="kinerja-kpi__value"><?= (int) $summary['selesai'] ?></span>
                <span class="kinerja-kpi__hint"><?= (int) $summary['completion_rate'] ?>% completion rate</span>
            </div>
            <div class="kinerja-kpi kinerja-kpi--blue">
                <span class="kinerja-kpi__icon material-symbols-outlined">timer</span>
                <span class="kinerja-kpi__label">Rata-rata Penyelesaian</span>
                <span class="kinerja-kpi__value kinerja-kpi__value--sm"><?= htmlspecialchars($formatDurasi($summary['avg_resolusi_jam'] !== null ? (float) $summary['avg_resolusi_jam'] : null), ENT_QUOTES, 'UTF-8') ?></span>
                <span class="kinerja-kpi__hint">MTTR &middot; <?= (int) $summary['resolusi_terukur'] ?> tiket terukur</span>
            </div>
            <div class="kinerja-kpi kinerja-kpi--purple">
                <span class="kinerja-kpi__icon material-symbols-outlined">bolt</span>
                <span class="kinerja-kpi__label">Rata-rata Respons</span>
                <span class="kinerja-kpi__value kinerja-kpi__value--sm"><?= htmlspecialchars($formatDurasi($summary['avg_respons_jam'] !== null ? (float) $summary['avg_respons_jam'] : null), ENT_QUOTES, 'UTF-8') ?></span>
                <span class="kinerja-kpi__hint"><?= (int) $summary['respons_terukur'] ?> tiket terukur</span>
            </div>
            <div class="kinerja-kpi kinerja-kpi--red">
                <span class="kinerja-kpi__icon material-symbols-outlined">warning</span>
                <span class="kinerja-kpi__label">Terlambat SLA</span>
                <span class="kinerja-kpi__value"><?= (int) $sla['overdue_aktif'] ?></span>
                <span class="kinerja-kpi__hint">Tiket aktif melewati target</span>
            </div>
        </section>

        <section class="kinerja-card kinerja-sla-card">
            <div class="kinerja-card-head">
                <div>
                    <h2>Kepatuhan SLA</h2>
                    <p>Target respons &amp; penyelesaian berdasarkan prioritas tiket (jam/hari kalender).</p>
                </div>
            </div>
            <div class="kinerja-sla-grid">
                <div class="kinerja-sla-meter">
                    <div class="kinerja-sla-meter__top">
                        <span>SLA Respons</span>
                        <strong class="kinerja-sla-value <?= $slaClass($sla['response_persen']) ?>"><?= htmlspecialchars($formatPersen($sla['response_persen']), ENT_QUOTES, 'UTF-8') ?></strong>
                    </div>
                    <div class="kinerja-progress"><span style="width: <?= (int) ($sla['response_persen'] ?? 0) ?>%"></span></div>
                    <p>Dari <?= (int) $summary['respons_terukur'] ?> tiket dengan respons tercatat.</p>
                </div>
                <div class="kinerja-sla-meter">
                    <div class="kinerja-sla-meter__top">
                        <span>SLA Penyelesaian</span>
                        <strong class="kinerja-sla-value <?= $slaClass($sla['resolution_persen']) ?>"><?= htmlspecialchars($formatPersen($sla['resolution_persen']), ENT_QUOTES, 'UTF-8') ?></strong>
                    </div>
                    <div class="kinerja-progress"><span style="width: <?= (int) ($sla['resolution_persen'] ?? 0) ?>%"></span></div>
                    <p>Dari <?= (int) $summary['resolusi_terukur'] ?> tiket selesai dengan waktu penyelesaian tercatat.</p>
                </div>
                <div class="kinerja-target-list">
                    <?php foreach ($prioritasList as $pr): ?>
                        <div class="kinerja-target-item">
                            <span class="kinerja-priority kinerja-priority--<?= strtolower($pr) ?>">Prioritas <?= htmlspecialchars($pr, ENT_QUOTES, 'UTF-8') ?></span>
                            <span>Respons ≤ <?= (int) ($target['response_jam'][$pr] ?? 0) ?> jam</span>
                            <span>Penyelesaian ≤ <?= (int) ($target['resolusi_hari'][$pr] ?? 0) ?> hari</span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <div class="kinerja-charts">
            <section class="kinerja-card kinerja-chart-card">
                <div class="kinerja-card-head">
                    <div>
                        <h2>Tren Tiket</h2>
                        <p>Tiket masuk dan selesai berdasarkan tanggal laporan.</p>
                    </div>
                </div>
                <div class="kinerja-chart-wrap">
                    <canvas id="kinerjaTrendChart"></canvas>
                </div>
            </section>
            <section class="kinerja-card kinerja-chart-card kinerja-chart-card--narrow">
                <div class="kinerja-card-head">
                    <div>
                        <h2>Distribusi Kategori</h2>
                        <p>Komposisi tiket per kategori masalah.</p>
                    </div>
                </div>
                <div class="kinerja-chart-wrap kinerja-chart-wrap--doughnut">
                    <canvas id="kinerjaKategoriChart"></canvas>
                </div>
            </section>
        </div>

        <div class="kinerja-two-col">
            <section class="kinerja-card">
                <div class="kinerja-card-head">
                    <div>
                        <h2>Beban Kerja Teknisi</h2>
                        <p>Jumlah tiket dan kecepatan penyelesaian per teknisi pada periode ini.</p>
                    </div>
                </div>
                <div class="kinerja-table-wrap">
                    <table class="kinerja-table">
                        <thead>
                            <tr>
                                <th>Teknisi</th>
                                <th class="num">Total</th>
                                <th class="num">Aktif</th>
                                <th class="num">Selesai</th>
                                <th>Rata-rata Penyelesaian</th>
                                <th class="num">SLA Selesai</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$teknisiList): ?>
                                <tr><td colspan="6" class="kinerja-empty">Belum ada data tiket pada periode ini.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($teknisiList as $tk): ?>
                                <tr class="<?= (int) $tk['id'] === 0 ? 'is-unassigned' : '' ?>">
                                    <td>
                                        <?php if ((int) $tk['id'] === 0): ?>
                                            <span class="kinerja-unassigned-label"><?= htmlspecialchars((string) $tk['nama'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <?php else: ?>
                                            <?= htmlspecialchars((string) $tk['nama'], ENT_QUOTES, 'UTF-8') ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="num"><?= (int) $tk['total'] ?></td>
                                    <td class="num"><?= (int) $tk['aktif'] ?></td>
                                    <td class="num"><?= (int) $tk['selesai'] ?></td>
                                    <td><?= htmlspecialchars($formatDurasi($tk['avg_resolusi_jam'] !== null ? (float) $tk['avg_resolusi_jam'] : null), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="num">
                                        <?php if ($tk['sla_resolusi_persen'] === null): ?>
                                            <span class="kinerja-sla-pill is-muted">—</span>
                                        <?php else: ?>
                                            <span class="kinerja-sla-pill <?= $slaClass((int) $tk['sla_resolusi_persen']) ?>"><?= (int) $tk['sla_resolusi_persen'] ?>%</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="kinerja-card">
                <div class="kinerja-card-head">
                    <div>
                        <h2>Tiket Perlu Perhatian</h2>
                        <p>Prioritas tinggi, belum ditugaskan, atau melewati target SLA.</p>
                    </div>
                </div>
                <?php if (!$perhatian): ?>
                    <div class="kinerja-empty-box">
                        <span class="material-symbols-outlined">check_circle</span>
                        <p>Tidak ada tiket yang perlu perhatian khusus saat ini.</p>
                    </div>
                <?php else: ?>
                    <div class="kinerja-attention-list">
                        <?php foreach ($perhatian as $item): ?>
                            <?php
                                $nomor = trim((string) ($item['nomor_tiket'] ?? ''));
                                $nomorLabel = $nomor !== '' ? $nomor : ('#' . (int) $item['id']);
                                $statusRaw = (string) ($item['status'] ?? 'Pending');
                                $statusClass = $statusRaw === 'Proses' ? 'is-proses' : 'is-pending';
                                $linkTiket = $nomor !== ''
                                    ? BASE_URL . '/laporan?search=' . rawurlencode($nomor)
                                    : BASE_URL . '/laporan';
                                $teknisi = trim((string) ($item['nama_teknisi'] ?? ''));
                            ?>
                            <article class="kinerja-attention-item">
                                <div class="kinerja-attention-main">
                                    <div class="kinerja-attention-title">
                                        <span class="kinerja-ticket-no"><?= htmlspecialchars($nomorLabel, ENT_QUOTES, 'UTF-8') ?></span>
                                        <span class="kinerja-status <?= $statusClass ?>"><?= htmlspecialchars(tiketStatusLabel($statusRaw), ENT_QUOTES, 'UTF-8') ?></span>
                                        <?php foreach (($item['flags'] ?? []) as $flag): ?>
                                            <?php
                                                $flagClass = match ($flag) {
                                                    'Terlambat SLA' => 'is-danger',
                                                    'Prioritas Tinggi' => 'is-warning',
                                                    default => 'is-muted',
                                                };
                                            ?>
                                            <span class="kinerja-flag <?= $flagClass ?>"><?= htmlspecialchars((string) $flag, ENT_QUOTES, 'UTF-8') ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                    <p class="kinerja-attention-desc"><?= htmlspecialchars((string) ($item['kerusakan'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></p>
                                    <div class="kinerja-attention-meta">
                                        <?= htmlspecialchars((string) ($item['nama_ruangan'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>
                                        &middot; <?= htmlspecialchars((string) ($item['kategori'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>
                                        &middot; Teknisi: <?= htmlspecialchars($teknisi !== '' ? $teknisi : 'belum ditugaskan', ENT_QUOTES, 'UTF-8') ?>
                                        &middot; <?= htmlspecialchars($fmtTanggal((string) ($item['tanggal'] ?? '')), ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                </div>
                                <a class="kinerja-link" href="<?= htmlspecialchars($linkTiket, ENT_QUOTES, 'UTF-8') ?>">Lihat Tiket</a>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </main>

    <script id="kinerjaDataJson" type="application/json"><?= json_encode([
        'trend' => $trend,
        'kategori' => $kategori,
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS) ?></script>
<?php require BASE_PATH . '/components/layout/footer.php'; ?>
