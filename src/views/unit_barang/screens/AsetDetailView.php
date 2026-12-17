<?php
/**
 * Halaman detail aset + riwayat laporan/kerusakan per aset.
 * Hanya untuk admin/IT & teknisi.
 *
 * @var array<string,mixed> $aset
 * @var array<string,mixed> $summary
 * @var array<int,array<string,mixed>> $laporanList
 * @var int $page
 * @var int $perPage
 * @var int $totalPages
 * @var int $totalRows
 */
$laporanList = $laporanList ?? [];
$summary = $summary ?? [
    'total' => 0, 'pending' => 0, 'proses' => 0, 'selesai' => 0,
    'terakhir_90h' => 0, 'sering_rusak' => false, 'terakhir_tanggal' => null,
];
$page = (int) ($page ?? 1);
$perPage = (int) ($perPage ?? 20);
$totalPages = (int) ($totalPages ?? 1);
$totalRows = (int) ($totalRows ?? count($laporanList));
$id = (int) ($aset['id'] ?? 0);
$isAktif = (int) ($aset['aktif'] ?? 1) === 1;

$fmtTanggal = static function (?string $tgl, bool $withTime = false): string {
    if ($tgl === null || trim($tgl) === '') {
        return '-';
    }
    $ts = strtotime($tgl);
    if ($ts === false) {
        return $tgl;
    }
    return date($withTime ? 'd M Y H:i' : 'd M Y', $ts);
};

$halamanUrl = static function (int $target) use ($id): string {
    return BASE_URL . '/unit/aset/detail/' . $id . ($target > 1 ? '?page=' . $target : '');
};

$pageTitle = 'SIM-Perbaikan - Detail Aset';
$activeMenu = 'unit_barang';
$layoutStyles = [
    'css/unit.css',
    'css/navbar.css',
    'css/aset-detail.css',
    'css/theme.css',
];
$layoutScripts = [];
require BASE_PATH . '/components/layout/header.php';

$namaBarang = (string) ($aset['nama_barang'] ?? '-');
$serial = trim((string) ($aset['serial_number'] ?? ''));
$tipe = trim((string) ($aset['tipe'] ?? ''));
$keterangan = trim((string) ($aset['keterangan'] ?? ''));
$dalamPenanganan = (int) $summary['pending'] + (int) $summary['proses'];
?>
    <main class="container aset-detail">
        <div class="aset-back-row">
            <a class="aset-back" href="<?= BASE_URL ?>/unit">
                <span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>
                Kembali ke Unit &amp; Barang
            </a>
        </div>

        <section class="aset-hero">
            <div class="aset-hero__icon">
                <span class="material-symbols-outlined" aria-hidden="true">devices</span>
            </div>
            <div class="aset-hero__text">
                <span class="aset-eyebrow">Detail Aset</span>
                <h1>
                    <?= htmlspecialchars($namaBarang, ENT_QUOTES, 'UTF-8') ?>
                    <span class="aset-status-badge <?= $isAktif ? 'is-aktif' : 'is-nonaktif' ?>">
                        <?= $isAktif ? 'Aktif' : 'Nonaktif' ?>
                    </span>
                    <?php if (!empty($summary['sering_rusak'])): ?>
                        <span class="aset-status-badge is-sering">Sering rusak</span>
                    <?php endif; ?>
                </h1>
                <p class="aset-hero__sub">
                    <?= htmlspecialchars((string) ($aset['nama_ruangan'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>
                    &middot; <?= htmlspecialchars($serial !== '' ? $serial : 'Tanpa serial number', ENT_QUOTES, 'UTF-8') ?>
                </p>
            </div>
        </section>

        <?php if (!$isAktif): ?>
            <div class="aset-alert aset-alert--muted">
                <span class="material-symbols-outlined" aria-hidden="true">info</span>
                Aset ini sedang nonaktif. Riwayat laporan tetap ditampilkan.
            </div>
        <?php endif; ?>

        <?php if (!empty($summary['sering_rusak'])): ?>
            <div class="aset-alert aset-alert--warning">
                <span class="material-symbols-outlined" aria-hidden="true">warning</span>
                Aset ini tercatat <strong><?= (int) $summary['terakhir_90h'] ?> kali</strong> dilaporkan dalam
                <?= (int) (defined('SERING_RUSAK_HARI') ? SERING_RUSAK_HARI : 90) ?> hari terakhir.
            </div>
        <?php endif; ?>

        <div class="aset-grid">
            <section class="aset-card aset-info">
                <h2>Informasi Aset</h2>
                <dl class="aset-dl">
                    <div>
                        <dt>Nama Barang</dt>
                        <dd><?= htmlspecialchars($namaBarang, ENT_QUOTES, 'UTF-8') ?></dd>
                    </div>
                    <div>
                        <dt>Kategori Barang</dt>
                        <dd><?= htmlspecialchars((string) (($aset['kategori'] ?? '') !== '' ? $aset['kategori'] : '-'), ENT_QUOTES, 'UTF-8') ?></dd>
                    </div>
                    <div>
                        <dt>Serial Number</dt>
                        <dd><?= htmlspecialchars($serial !== '' ? $serial : '-', ENT_QUOTES, 'UTF-8') ?></dd>
                    </div>
                    <div>
                        <dt>Tipe / Model</dt>
                        <dd><?= htmlspecialchars($tipe !== '' ? $tipe : '-', ENT_QUOTES, 'UTF-8') ?></dd>
                    </div>
                    <div>
                        <dt>Unit / Ruangan</dt>
                        <dd><?= htmlspecialchars((string) ($aset['nama_ruangan'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></dd>
                    </div>
                    <div>
                        <dt>Keterangan</dt>
                        <dd><?= htmlspecialchars($keterangan !== '' ? $keterangan : '-', ENT_QUOTES, 'UTF-8') ?></dd>
                    </div>
                    <div>
                        <dt>Terdaftar</dt>
                        <dd><?= htmlspecialchars($fmtTanggal(isset($aset['created_at']) ? (string) $aset['created_at'] : null, true), ENT_QUOTES, 'UTF-8') ?></dd>
                    </div>
                </dl>
            </section>

            <section class="aset-kpi-grid" aria-label="Ringkasan laporan aset">
                <div class="aset-kpi">
                    <span class="aset-kpi__label">Total Laporan</span>
                    <span class="aset-kpi__value"><?= (int) $summary['total'] ?></span>
                </div>
                <div class="aset-kpi aset-kpi--orange">
                    <span class="aset-kpi__label">Dalam Penanganan</span>
                    <span class="aset-kpi__value"><?= $dalamPenanganan ?></span>
                    <span class="aset-kpi__hint"><?= (int) $summary['pending'] ?> baru &middot; <?= (int) $summary['proses'] ?> dikerjakan</span>
                </div>
                <div class="aset-kpi aset-kpi--green">
                    <span class="aset-kpi__label">Selesai</span>
                    <span class="aset-kpi__value"><?= (int) $summary['selesai'] ?></span>
                </div>
                <div class="aset-kpi aset-kpi--blue">
                    <span class="aset-kpi__label">Terakhir Dilaporkan</span>
                    <span class="aset-kpi__value aset-kpi__value--date"><?= htmlspecialchars($fmtTanggal($summary['terakhir_tanggal'] ?? null), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            </section>
        </div>

        <section class="aset-card aset-history">
            <div class="aset-section-head">
                <div>
                    <h2>Riwayat Kerusakan &amp; Penanganan</h2>
                    <p>Semua laporan/tiket yang tercatat untuk aset ini.</p>
                </div>
                <span class="aset-count"><?= $totalRows ?> laporan</span>
            </div>

            <div class="aset-table-wrap">
                <table class="aset-table">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>No. Tiket</th>
                            <th>Tanggal</th>
                            <th>Kategori</th>
                            <th>Masalah / Keluhan</th>
                            <th>Penanganan IT</th>
                            <th>Status</th>
                            <th>Prioritas</th>
                            <th>Teknisi</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$laporanList): ?>
                            <tr>
                                <td colspan="10" class="aset-empty">Belum ada riwayat laporan untuk aset ini.</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($laporanList as $i => $row): ?>
                            <?php
                                $nomor = trim((string) ($row['nomor_tiket'] ?? ''));
                                $nomorLabel = $nomor !== '' ? $nomor : '#' . (int) $row['id'];
                                $statusRaw = (string) ($row['status_penanganan'] ?? 'Pending');
                                $statusClass = match ($statusRaw) {
                                    'Selesai' => 'is-done',
                                    'Proses'  => 'is-proses',
                                    default   => 'is-pending',
                                };
                                $linkTiket = $nomor !== ''
                                    ? BASE_URL . '/laporan?search=' . rawurlencode($nomor)
                                    : BASE_URL . '/laporan';
                                $teknisi = trim((string) ($row['nama_teknisi'] ?? ''));
                                $uraian = trim((string) ($row['uraian'] ?? ''));
                            ?>
                            <tr>
                                <td><?= (($page - 1) * $perPage) + $i + 1 ?></td>
                                <td class="nowrap"><span class="aset-ticket-no"><?= htmlspecialchars($nomorLabel, ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td class="nowrap"><?= htmlspecialchars($fmtTanggal(isset($row['tanggal']) ? (string) $row['tanggal'] : null), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars((string) (($row['kategori'] ?? '') !== '' ? $row['kategori'] : 'Hardware'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="aset-text-cell" title="<?= htmlspecialchars((string) ($row['kerusakan'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars((string) ($row['kerusakan'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>
                                </td>
                                <td class="aset-text-cell" title="<?= htmlspecialchars($uraian !== '' ? $uraian : '-', ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($uraian !== '' ? $uraian : '-', ENT_QUOTES, 'UTF-8') ?>
                                </td>
                                <td class="nowrap">
                                    <span class="aset-badge <?= $statusClass ?>"><?= htmlspecialchars(tiketStatusLabel($statusRaw), ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <td class="nowrap"><?= htmlspecialchars((string) ($row['prioritas'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($teknisi !== '' ? $teknisi : '-', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="nowrap">
                                    <a class="aset-link" href="<?= htmlspecialchars($linkTiket, ENT_QUOTES, 'UTF-8') ?>">Lihat Tiket</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <div class="aset-pager">
                    <span>Halaman <?= $page ?> dari <?= $totalPages ?></span>
                    <div class="aset-pager__btns">
                        <?php if ($page > 1): ?>
                            <a class="aset-page-btn" href="<?= htmlspecialchars($halamanUrl($page - 1), ENT_QUOTES, 'UTF-8') ?>">Sebelumnya</a>
                        <?php endif; ?>
                        <?php if ($page < $totalPages): ?>
                            <a class="aset-page-btn" href="<?= htmlspecialchars($halamanUrl($page + 1), ENT_QUOTES, 'UTF-8') ?>">Berikutnya</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    </main>

<?php require BASE_PATH . '/components/layout/footer.php'; ?>
