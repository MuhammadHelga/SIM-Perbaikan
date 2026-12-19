<?php
$laporanList  = $laporanList ?? [];
$stats        = $stats ?? ['total' => 0, 'pending' => 0, 'selesai' => 0];
$periode      = $periode ?? '';
$statusFilter = $statusFilter ?? '';
$search       = $search ?? '';
$perPage      = $perPage ?? 25;
$page         = $page ?? 1;
$totalPages   = $totalPages ?? 1;
$totalRows    = $totalRows ?? count($laporanList);
$asetList     = $asetList ?? [];
$userList     = $userList ?? [];
$accFilter    = $accFilter ?? '';
$kategoriFilter = $kategoriFilter ?? '';
$teknisiFilter  = (int) ($teknisiFilter ?? 0);
$roleUser      = $_SESSION['role'] ?? '';
$isAdmin       = $roleUser === 'admin';
$isTeknisi     = $roleUser === 'teknisi';
$isKabag       = $roleUser === 'kabag';
$isPelapor     = $roleUser === 'pelapor';
$currentUserId = (int) ($_SESSION['user_id'] ?? 0);
$canViewAsset  = in_array($roleUser, ['admin', 'teknisi'], true);
$pelaporUnitId = (int) ($_SESSION['id_ruangan'] ?? 0);
$teknisiList  = array_values(array_filter(
    $userList,
    static fn(array $u): bool => in_array($u['role'] ?? '', ['admin', 'teknisi'], true)
));

$namaBulan = [
    1=>'Januari',
    2=>'Februari',
    3=>'Maret',
    4=>'April',
    5=>'Mei',
    6=>'Juni',
    7=>'Juli',
    8=>'Agustus',
    9=>'September',
    10=>'Oktober',
    11=>'November',
    12=>'Desember'
];
$periodeTahun = $periode !== '' ? (int)substr($periode, 0, 4) : (int)date('Y');
$periodeBulan = $periode !== '' ? (int)substr($periode, 5, 2) : (int)date('n');
$periodeLabel = $periode !== '' ? ($namaBulan[$periodeBulan] . ' ' . $periodeTahun) : 'Semua Periode';
$periodeValue = $periode !== '' ? sprintf('%04d-%02d', $periodeTahun, $periodeBulan) : '';

// Tanggal dari DB berformat Y-m-d -> tampilkan d M Y
$fmtTanggal = function ($tgl) {
    if (empty($tgl)) {
        return '-';
    }
    $ts = strtotime((string)$tgl);
    return $ts ? date('d M Y', $ts) : (string)$tgl;
};

// Chip "Filter Aktif" (masing-masing bisa dihapus lewat link)
$chipUrl = function (array $overrides) use ($periode, $statusFilter, $search, $perPage, $accFilter, $kategoriFilter, $teknisiFilter) {
    $params = [
        'periode'  => $periode,
        'status'   => $statusFilter,
        'search'   => $search,
        'acc'      => $accFilter,
        'kategori' => $kategoriFilter,
        'teknisi'  => $teknisiFilter > 0 ? (string) $teknisiFilter : '',
        'per_page' => $perPage,
    ];
    foreach ($overrides as $k => $v) {
        $params[$k] = $v;
    }

    $query = http_build_query(array_filter($params, fn($v) => $v !== '' && $v !== null));

    return BASE_URL . '/laporan' . ($query !== '' ? '?' . $query : '');
};

// URL navigasi halaman (mempertahankan filter aktif).
$pageUrl = function (int $target) use ($periode, $statusFilter, $search, $perPage, $accFilter, $kategoriFilter, $teknisiFilter) {
    $params = [
        'periode'  => $periode,
        'status'   => $statusFilter,
        'search'   => $search,
        'acc'      => $accFilter,
        'kategori' => $kategoriFilter,
        'teknisi'  => $teknisiFilter > 0 ? (string) $teknisiFilter : '',
        'per_page' => $perPage,
        'page'     => $target,
    ];

    $query = http_build_query(array_filter($params, fn($v) => $v !== '' && $v !== null));

    return BASE_URL . '/laporan' . ($query !== '' ? '?' . $query : '');
};

// URL halaman cetak rekap (semua baris sesuai filter).
$cetakQuery = http_build_query(array_filter([
    'periode'  => $periode,
    'status'   => $statusFilter,
    'search'   => $search,
    'acc'      => $accFilter,
    'kategori' => $kategoriFilter,
    'teknisi'  => $teknisiFilter > 0 ? (string) $teknisiFilter : '',
], fn($v) => $v !== '' && $v !== null));
$cetakUrl = BASE_URL . '/laporan/cetak' . ($cetakQuery !== '' ? '?' . $cetakQuery : '');

// URL export CSV memakai filter yang sama dengan tampilan/cetak.
$exportUrl = BASE_URL . '/laporan/export' . ($cetakQuery !== '' ? '?' . $cetakQuery : '');

// Deret nomor halaman dengan elipsis: 1 … 4 5 6 … 20
$pagerItems = function (int $current, int $total): array {
    if ($total <= 7) {
        return range(1, $total);
    }

    $items = [1];
    $start = max(2, $current - 1);
    $end   = min($total - 1, $current + 1);

    if ($start > 2) {
        $items[] = '...';
    }
    for ($i = $start; $i <= $end; $i++) {
        $items[] = $i;
    }
    if ($end < $total - 1) {
        $items[] = '...';
    }
    $items[] = $total;

    return $items;
};

$activeChips = [];
if ($periode !== '') {
    $activeChips[] = ['label' => 'Periode: ' . $periodeLabel, 'url' => $chipUrl(['periode' => ''])];
}
if ($statusFilter !== '') {
    $activeChips[] = ['label' => 'Status: ' . $statusFilter, 'url' => $chipUrl(['status' => ''])];
}
if ($search !== '') {
    $activeChips[] = ['label' => 'Cari: ' . $search, 'url' => $chipUrl(['search' => ''])];
}
if ($accFilter !== '') {
    $activeChips[] = [
        'label' => 'ACC: ' . ($accFilter === 'menunggu' ? 'Menunggu' : 'Sudah Diacc'),
        'url'   => $chipUrl(['acc' => '']),
    ];
}
if ($kategoriFilter !== '') {
    $activeChips[] = [
        'label' => 'Kategori: ' . $kategoriFilter,
        'url'   => $chipUrl(['kategori' => '']),
    ];
}
if ($teknisiFilter > 0) {
    $teknisiLabel = 'Teknisi';
    foreach ($teknisiList as $tk) {
        if ((int) $tk['id'] === $teknisiFilter) {
            $teknisiLabel = 'Teknisi: ' . (string) ($tk['nama'] !== '' ? $tk['nama'] : $tk['username']);
            break;
        }
    }
    $activeChips[] = [
        'label' => $teknisiLabel,
        'url'   => $chipUrl(['teknisi' => '']),
    ];
}
?>
<?php
$pageTitle = $isPelapor ? 'SIM-Perbaikan - Tiket Saya' : 'SIM-Perbaikan - Laporan Kegiatan';
$activeMenu = 'laporan';
$layoutStyles = [
    'css/navbar.css',
    'css/laporan.css',
    'css/modal.css',
    'css/tambah-laporan-modal.css',
    'css/theme.css',
];
$layoutScripts = [
    'js/qrcode.js',
    'js/custom-select.js',
    'js/laporan.js',
    'js/surat.js',
];
require BASE_PATH . '/components/layout/header.php';
?>

    <div class="print-only print-head">
        <h1>SIM-Perbaikan &mdash; RS Al-Huda</h1>
        <h2>Rekap Laporan Kegiatan &amp; Kerusakan</h2>
        <p>Periode: <?= htmlspecialchars($periodeLabel, ENT_QUOTES, 'UTF-8') ?> &middot; Dicetak: <?= date('d M Y') ?></p>
        <p>Total: <?= (int)$stats['total'] ?> &middot; Pending: <?= (int)$stats['pending'] ?> &middot; Selesai: <?= (int)$stats['selesai'] ?></p>
    </div>
    
    <main class="page-wrap">
        <div class="page-head">
            <h1 class="page-title"><?= $isPelapor ? 'Daftar Tiket<br>Layanan IT' : 'Daftar Laporan<br>Kegiatan &amp; Kerusakan' ?></h1>

            <div class="stat-row">
                <div class="stat-box stat-box--purple">
                    <span class="stat-box__icon material-symbols-outlined">functions</span>
                    <div>
                        <p class="stat-box__label">Total Laporan</p>
                        <p class="stat-box__value"><span class="value-blue"><?= (int)$stats['total'] ?></span> Unit</p>
                    </div>
                </div>
                <div class="stat-box stat-box--red">
                    <span class="stat-box__icon material-symbols-outlined">schedule</span>
                    <div>
                        <p class="stat-box__label">Pending/Ditunda</p>
                        <p class="stat-box__value"><span class="value-red"><?= (int)$stats['pending'] ?></span> Unit</p>
                    </div>
                </div>
                <div class="stat-box stat-box--green">
                    <span class="stat-box__icon material-symbols-outlined">check_circle</span>
                    <div>
                        <p class="stat-box__label">Selesai Ditangani</p>
                        <p class="stat-box__value"><span class="value-green"><?= (int)$stats['selesai'] ?></span> Unit</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="filter-card">
            <form method="get" class="filter-row" id="filterForm">
                <input type="hidden" name="per_page" id="perPageValue" value="<?= (int)$perPage ?>">
                <div class="filter-field month-picker" id="periodePicker">
                    <label for="periodeTrigger">Periode Bulan</label>
                    <div class="filter-input month-picker__input">
                        <span class="material-symbols-outlined">calendar_month</span>
                        <button type="button" class="month-picker__trigger" id="periodeTrigger">
                            <?= htmlspecialchars($periodeLabel, ENT_QUOTES, 'UTF-8') ?>
                        </button>
                        <span class="material-symbols-outlined month-picker__chevron">expand_more</span>
                    </div>
                    <input type="hidden" name="periode" id="periodeValue" value="<?= htmlspecialchars($periodeValue, ENT_QUOTES, 'UTF-8') ?>">

                    <div class="month-picker__panel" id="periodePanel">
                        <div class="month-picker__year-nav">
                            <button type="button" class="month-picker__nav-btn" id="periodePrevYear" aria-label="Tahun sebelumnya">
                                <span class="material-symbols-outlined">chevron_left</span>
                            </button>
                            <span class="month-picker__year-label" id="periodeYearLabel"><?= htmlspecialchars($periodeTahun, ENT_QUOTES, 'UTF-8') ?></span>
                            <button type="button" class="month-picker__nav-btn" id="periodeNextYear" aria-label="Tahun berikutnya">
                                <span class="material-symbols-outlined">chevron_right</span>
                            </button>
                        </div>
                        <div class="month-picker__grid" id="periodeGrid"></div>
                    </div>
                </div>

                <div class="filter-field">
                    <label for="filterStatus">Status</label>
                    <div class="filter-input filter-input--select">
                        <select name="status" id="filterStatus">
                            <option value="" <?= $statusFilter === '' ? 'selected' : '' ?>>Semua</option>
                            <option value="Pending" <?= $statusFilter === 'Pending' ? 'selected' : '' ?>>Baru</option>
                            <option value="Proses" <?= $statusFilter === 'Proses' ? 'selected' : '' ?>>Dikerjakan</option>
                            <option value="Selesai" <?= $statusFilter === 'Selesai' ? 'selected' : '' ?>>Selesai</option>
                        </select>
                    </div>
                </div>

                <div class="filter-field">
                    <label for="filterKategori">Kategori</label>
                    <div class="filter-input filter-input--select">
                        <select name="kategori" id="filterKategori">
                            <option value="" <?= $kategoriFilter === '' ? 'selected' : '' ?>>Semua</option>
                            <?php foreach (tiketKategoriOptions() as $kat): ?>
                                <option value="<?= htmlspecialchars($kat, ENT_QUOTES, 'UTF-8') ?>" <?= $kategoriFilter === $kat ? 'selected' : '' ?>><?= htmlspecialchars($kat, ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <?php if (!$isPelapor): ?>
                <div class="filter-field">
                    <label for="filterTeknisi">Teknisi</label>
                    <div class="filter-input filter-input--select">
                        <select name="teknisi" id="filterTeknisi">
                            <option value="0" <?= $teknisiFilter === 0 ? 'selected' : '' ?>>Semua</option>
                            <?php foreach ($teknisiList as $tk): ?>
                                <option value="<?= (int) $tk['id'] ?>" <?= $teknisiFilter === (int) $tk['id'] ? 'selected' : '' ?>><?= htmlspecialchars($tk['nama'] !== '' ? $tk['nama'] : $tk['username'], ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <?php endif; ?>

                <?php if (!$isPelapor): ?>
                <div class="filter-field">
                    <label for="filterAcc">ACC Surat</label>
                    <div class="filter-input filter-input--select">
                        <select name="acc" id="filterAcc">
                            <option value="" <?= $accFilter === '' ? 'selected' : '' ?>>Semua</option>
                            <option value="menunggu" <?= $accFilter === 'menunggu' ? 'selected' : '' ?>>Menunggu ACC</option>
                            <option value="diacc" <?= $accFilter === 'diacc' ? 'selected' : '' ?>>Sudah Diacc</option>
                        </select>
                    </div>
                </div>
                <?php endif; ?>

                <div class="filter-field filter-field--grow">
                    <label for="search">Cari</label>
                    <div class="filter-input">
                        <span class="material-symbols-outlined">search</span>
                        <input type="text" name="search" id="search" placeholder="Cari tiket, barang, kategori..."
                            value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                </div>

                <div class="filter-actions">
                    <a class="btn btn-print" id="btnCetak" href="<?= htmlspecialchars($cetakUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">
                        <span class="material-symbols-outlined">print</span>
                        Cetak Rekap Laporan
                    </a>
                    <a class="btn btn-export" id="btnExportCsv" href="<?= htmlspecialchars($exportUrl, ENT_QUOTES, 'UTF-8') ?>">
                        <span class="material-symbols-outlined">download</span>
                        Export CSV
                    </a>
                    <?php if (!$isKabag): ?>
                    <button type="button" class="btn btn-add" onclick="openTambahModal()">
                        <span class="material-symbols-outlined">add</span>
                        <?= $isPelapor ? 'Buat Tiket' : 'Tambah Laporan' ?>
                    </button>
                    <?php endif; ?>
                </div>
            </form>

            <div class="filter-active">
                <span class="filter-active__label">Filter Aktif:</span>
                <span id="activeChips">
                    <?php if (!$activeChips): ?>
                        <span class="chip chip--empty">Tidak ada</span>
                    <?php else: ?>
                        <?php foreach ($activeChips as $chip): ?>
                            <a class="chip" href="<?= htmlspecialchars($chip['url'], ENT_QUOTES, 'UTF-8') ?>">
                                <?= htmlspecialchars($chip['label'], ENT_QUOTES, 'UTF-8') ?>
                                <span class="chip__x" aria-hidden="true">&times;</span>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </span>
            </div>
        </div>

        <div class="table-card">
            <div class="table-head-wrap" id="tableHeadWrap">
                <table class="data-table data-table--head">
                    <colgroup>
                        <col class="col-tgl">
                        <col class="col-urusan">
                        <col class="col-barang">
                        <col class="col-tipe">
                        <col class="col-sn">
                        <col class="col-kerusakan">
                        <col class="col-uraian">
                        <col class="col-hasil">
                        <col class="col-acc">
                        <col class="col-tgl-kirim">
                        <col class="col-aksi">
                    </colgroup>
                    <thead>
                        <tr>
                            <th class="col-tgl">Tanggal</th>
                            <th class="col-urusan">Urusan/<wbr>Ruangan</th>
                            <th class="col-barang">Barang</th>
                            <th class="col-tipe">Tipe</th>
                            <th class="col-sn">Serial Number</th>
                            <th class="col-kerusakan">Masalah / Keluhan</th>
                            <th class="col-uraian">Uraian / Penanganan</th>
                            <th class="col-hasil">Hasil</th>
                            <th class="col-acc" title="Hanya untuk tiket Hardware yang sudah dikirim ke vendor">ACC Surat</th>
                            <th class="col-tgl-kirim">Tgl Kirim/Terima</th>
                            <th class="col-aksi">Aksi</th>
                        </tr>
                    </thead>
                </table>
            </div>

            <div class="table-scroll" id="tableScroll">
                <table class="data-table data-table--body">
                    <colgroup>
                        <col class="col-tgl">
                        <col class="col-urusan">
                        <col class="col-barang">
                        <col class="col-tipe">
                        <col class="col-sn">
                        <col class="col-kerusakan">
                        <col class="col-uraian">
                        <col class="col-hasil">
                        <col class="col-acc">
                        <col class="col-tgl-kirim">
                        <col class="col-aksi">
                    </colgroup>
                    <tbody>
                    <?php if (!$laporanList): ?>
                        <tr><td colspan="11" class="empty-row"><?= $isPelapor ? 'Belum ada tiket.' : 'Belum ada laporan.' ?></td></tr>
                    <?php endif; ?>
                    <?php foreach ($laporanList as $row): ?>
                        <tr>
                            <td class="nowrap col-tgl">
                                <?= htmlspecialchars($fmtTanggal($row['tanggal'])) ?>
                                <div class="ticket-no"><?= htmlspecialchars($row['nomor_tiket'] ?? ('#' . $row['id'])) ?></div>
                            </td>
                            <td class="col-urusan"><?= htmlspecialchars(trim($row['urusan'] . (!empty($row['jenis_poli']) ? ' - ' . $row['jenis_poli'] : ''))) ?></td>
                            <td class="col-barang">
                                <?= htmlspecialchars($row['barang'] ?? 'Non-perangkat') ?>
                                <div class="ticket-meta"><?= htmlspecialchars($row['kategori'] ?? 'Hardware') ?></div>
                                <?php if (!empty($row['sering_rusak'])): ?>
                                    <span class="badge badge--red badge--sering"
                                          title="Aset ini muncul minimal <?= (int) (defined('SERING_RUSAK_MIN') ? SERING_RUSAK_MIN : 3) ?> kali dalam <?= (int) (defined('SERING_RUSAK_HARI') ? SERING_RUSAK_HARI : 90) ?> hari terakhir">
                                        Sering rusak · <?= (int) $row['kerusakan_90h'] ?>x
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="col-tipe"><?= htmlspecialchars(!empty($row['tipe_barang']) ? $row['tipe_barang'] : '-') ?></td>
                            <td class="col-sn">
                                <?php if ($canViewAsset && !empty($row['id_aset'])): ?>
                                    <a class="asset-link" href="<?= BASE_URL ?>/unit/aset/detail/<?= (int) $row['id_aset'] ?>" title="Lihat detail aset"><?= htmlspecialchars($row['serial_number'] ?? '-') ?></a>
                                <?php else: ?>
                                    <?= htmlspecialchars($row['serial_number'] ?? '-') ?>
                                <?php endif; ?>
                            </td>
                            <td class="truncate col-kerusakan" title="<?= htmlspecialchars($row['kerusakan']) ?>"><?= htmlspecialchars($row['kerusakan']) ?></td>
                            <td class="truncate col-uraian" title="<?= htmlspecialchars($row['uraian']) ?>"><?= htmlspecialchars($row['uraian']) ?></td>
                            <td class="col-hasil">
                                <?php
                                    $statusPenanganan = $row['status_penanganan'] ?? 'Pending';
                                    $badgeClass = match ($statusPenanganan) {
                                        'Selesai' => 'badge--green',
                                        'Proses'  => 'badge--orange',
                                        default   => 'badge--red',
                                    };
                                ?>
                                <span class="badge <?= $badgeClass ?>" title="Status: <?= htmlspecialchars($statusPenanganan) ?>"><?= htmlspecialchars(tiketStatusLabel($statusPenanganan)) ?></span>
                                <?php if (!empty($row['nama_teknisi'])): ?>
                                    <div class="ticket-assignee">Teknisi: <?= htmlspecialchars($row['nama_teknisi']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="col-acc">
                                <?php
                                    $accStatus = $row['acc_status'] ?? null;
                                    $bisaAccSurat = tiketBisaDikirimVendor($row['kategori'] ?? 'Hardware');
                                    $sudahDikirimVendor = in_array($row['kirim_status'] ?? '', ['dikirim', 'diterima'], true);
                                ?>
                                <?php if (!$bisaAccSurat): ?>
                                    <span class="acc-none" title="ACC surat hanya untuk tiket kategori Hardware">—</span>
                                <?php elseif ($accStatus === 'diacc'): ?>
                                    <span class="badge badge--green badge--acc" title="Surat sudah di-ACC Kabag. Fasilitas dan Keselamatan">Diacc &#10003;</span>
                                <?php elseif ($accStatus === 'menunggu' && $sudahDikirimVendor): ?>
                                    <span class="badge badge--orange badge--acc" title="Surat menunggu ACC Kabag. Fasilitas dan Keselamatan">Menunggu</span>
                                <?php else: ?>
                                    <span class="acc-none" title="Belum dikirim ke vendor">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="col-tgl-kirim">
                                <?php
                                    $statusPenangananKirim = $row['status_penanganan'] ?? 'Pending';
                                    $isSelesai = $statusPenangananKirim === 'Selesai';
                                    $bisaDikirimVendor = tiketBisaDikirimVendor($row['kategori'] ?? 'Hardware');
                                ?>
                                <?php if (!$bisaDikirimVendor): ?>
                                    <span class="acc-none" title="Pengiriman ke vendor hanya untuk tiket kategori Hardware">—</span>
                                <?php elseif ($isPelapor): ?>
                                    <span class="acc-none">—</span>
                                <?php elseif ($isKabag): ?>
                                    <?php if ($row['kirim_status'] === 'belum'): ?>
                                        <span class="pill-text pill-text--muted">Belum dikirim</span>
                                    <?php else: ?>
                                        <div class="pill-stack pill-stack--col">
                                            <span class="pill-text pill-text--muted">
                                                <?= $row['kirim_status'] === 'diterima' ? 'Diterima' : 'Dikirim' ?>:
                                                <?= htmlspecialchars($fmtTanggal($row['kirim_status'] === 'diterima' ? ($row['tgl_terima'] ?? null) : ($row['tgl_kirim'] ?? null))) ?>
                                            </span>
                                            <?php if (!empty($row['nama_pelapor'])): ?>
                                                <button type="button" class="pill-surat-btn" title="Lihat Surat" onclick="openSuratModal(<?= (int)$row['id'] ?>, true)">
                                                    <span class="material-symbols-outlined">description</span> Lihat Surat
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                <?php elseif ($row['kirim_status'] === 'belum'): ?>
                                    <?php if ($isSelesai): ?>
                                        <span class="pill-btn pill-btn--disabled" title="Status sudah Selesai, tidak perlu dikirim">Kirim</span>
                                    <?php else: ?>
                                        <button type="button" class="pill-btn pill-btn--navy" onclick="openSuratModal(<?= (int)$row['id'] ?>)">Kirim</button>
                                    <?php endif; ?>
                                <?php elseif ($row['kirim_status'] === 'dikirim'): ?>
                                    <div class="pill-stack pill-stack--col">
                                        <div class="pill-stack">
                                            <span class="pill-text">Dikirim: <?= htmlspecialchars($fmtTanggal($row['tgl_kirim'] ?? null)) ?></span>
                                            <button type="button" class="pill-btn pill-btn--green" onclick="terimaBarang(<?= (int)$row['id'] ?>)">Terima</button>
                                        </div>
                                         <button type="button" class="pill-surat-btn" title="Lihat &amp; Cetak Surat" onclick="openSuratModal(<?= (int)$row['id'] ?>, true)">
                                             <span class="material-symbols-outlined">print</span> Lihat Surat
                                         </button>
                                    </div>
                                <?php elseif ($row['kirim_status'] === 'diterima'): ?>
                                    <div class="pill-stack pill-stack--col">
                                        <span class="pill-text">Diterima: <?= htmlspecialchars($fmtTanggal($row['tgl_terima'] ?? null)) ?></span>
                                         <button type="button" class="pill-surat-btn" title="Lihat &amp; Cetak Surat" onclick="openSuratModal(<?= (int)$row['id'] ?>, true)">
                                             <span class="material-symbols-outlined">print</span> Lihat Surat
                                         </button>
                                    </div>
                                <?php else: ?>
                                    <?php if ($isSelesai): ?>
                                        <span class="pill-btn pill-btn--disabled" title="Status sudah Selesai, tidak perlu dikirim">Kirim</span>
                                    <?php else: ?>
                                        <button type="button" class="pill-btn pill-btn--navy" onclick="openSuratModal(<?= (int)$row['id'] ?>)">Kirim</button>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>

                            <td class="col-aksi">
                                <div class="action-icons">
                                        <button type="button" class="icon-btn icon-btn--view" title="Lihat detail" onclick="openDetailModal(<?= (int)$row['id'] ?>)">
                                            <span class="material-symbols-outlined">visibility</span>
                                        </button>
                                    <?php if ($isKabag): ?>
                                        <?php if (tiketBisaDikirimVendor($row['kategori'] ?? 'Hardware')
                                            && in_array($row['kirim_status'] ?? '', ['dikirim', 'diterima'], true)
                                            && ($row['acc_status'] ?? '') === 'menunggu'
                                            && !empty($row['nama_pelapor'])): ?>
                                        <button type="button" class="pill-btn pill-btn--acc" title="ACC surat pengantar kerusakan" onclick="accSurat(<?= (int)$row['id'] ?>)">
                                            <span class="material-symbols-outlined">task_alt</span> ACC
                                        </button>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <?php
                                            $canEdit = $isAdmin || $isTeknisi
                                                || ($isPelapor && $currentUserId > 0 && (int) ($row['id_pelapor'] ?? 0) === $currentUserId);
                                        ?>
                                        <?php if ($canEdit): ?>
                                        <button type="button" class="icon-btn icon-btn--edit" title="Edit" onclick="openEditModal(<?= (int)$row['id'] ?>)">
                                            <span class="material-symbols-outlined">edit</span>
                                        </button>
                                        <?php endif; ?>
                                        <?php if ($isAdmin): ?>
                                        <button type="button" class="icon-btn icon-btn--delete" title="Hapus" onclick="confirmDelete(<?= (int)$row['id'] ?>)">
                                            <span class="material-symbols-outlined">delete</span>
                                        </button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="table-footer">
                <div class="table-footer__info">
                    <span>Menampilkan</span>
                    <select id="perPage">
                        <option value="10" <?= $perPage === 10 ? 'selected' : '' ?>>10</option>
                        <option value="25" <?= $perPage === 25 ? 'selected' : '' ?>>25</option>
                        <option value="50" <?= $perPage === 50 ? 'selected' : '' ?>>50</option>
                        <option value="100" <?= $perPage === 100 ? 'selected' : '' ?>>100</option>
                        <option value="200" <?= $perPage === 200 ? 'selected' : '' ?>>200</option>
                    </select>
                    <span>Laporan</span>
                    <?php if ($totalRows > 0): ?>
                        <span class="table-footer__range">
                            (<?= (($page - 1) * $perPage) + 1 ?>&ndash;<?= min($page * $perPage, $totalRows) ?> dari <?= (int)$totalRows ?>)
                        </span>
                    <?php endif; ?>
                </div>

                <?php if ($totalPages > 1): ?>
                    <nav class="pager" aria-label="Navigasi halaman">
                        <a class="pager__btn<?= $page <= 1 ? ' is-disabled' : '' ?>"
                           href="<?= $page <= 1 ? '#' : htmlspecialchars($pageUrl($page - 1), ENT_QUOTES, 'UTF-8') ?>"
                           <?= $page <= 1 ? 'aria-disabled="true" tabindex="-1"' : '' ?>
                           aria-label="Halaman sebelumnya">
                            <span class="material-symbols-outlined">chevron_left</span>
                        </a>

                        <?php foreach ($pagerItems($page, $totalPages) as $item): ?>
                            <?php if ($item === '...'): ?>
                                <span class="pager__ellipsis" aria-hidden="true">&hellip;</span>
                            <?php elseif ($item === $page): ?>
                                <span class="pager__page is-active" aria-current="page"><?= (int)$item ?></span>
                            <?php else: ?>
                                <a class="pager__page" href="<?= htmlspecialchars($pageUrl($item), ENT_QUOTES, 'UTF-8') ?>"><?= (int)$item ?></a>
                            <?php endif; ?>
                        <?php endforeach; ?>

                        <a class="pager__btn<?= $page >= $totalPages ? ' is-disabled' : '' ?>"
                            href="<?= $page >= $totalPages ? '#' : htmlspecialchars($pageUrl($page + 1), ENT_QUOTES, 'UTF-8') ?>"
                            <?= $page >= $totalPages ? 'aria-disabled="true" tabindex="-1"' : '' ?>
                            aria-label="Halaman berikutnya">
                            <span class="material-symbols-outlined">chevron_right</span>
                        </a>
                    </nav>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <?php include BASE_PATH . '/components/modals/KonfirmasiModal.php'; ?>
    <?php include __DIR__ . '/../../../../components/modals/TambahLaporanModal.php'; ?>
<?php include __DIR__ . '/../../../../components/modals/SuratKerusakanModal.php'; ?>
<!-- Data JSON Aset dan Laporan untuk Frontend -->
<script id="asetDataJson" type="application/json"><?= json_encode($asetList, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS) ?></script>
<script id="laporanDataJson" type="application/json"><?= json_encode($laporanList, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS) ?></script>
<script id="userDataJson" type="application/json"><?= json_encode($userList, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS) ?></script>
<script>
    window.CURRENT_USER_NAME = <?= json_encode($_SESSION['nama'] ?? $_SESSION['username'] ?? '') ?>;
    window.SURAT_SIGNER2 = <?= json_encode([
        'label'   => SURAT_SIGNER2_LABEL,
        'jabatan' => SURAT_SIGNER2_JABATAN,
        'nama'    => SURAT_SIGNER2_NAMA,
        'id'      => defined('SURAT_SIGNER2_ID') ? SURAT_SIGNER2_ID : '2012.074.001'
    ], JSON_UNESCAPED_UNICODE) ?>;
    window.SURAT_INSTANSI = <?= json_encode([
        'nama' => defined('SURAT_INSTANSI_NAMA') ? SURAT_INSTANSI_NAMA : 'RUMAH SAKIT AL- HUDA',
        'kota' => defined('SURAT_INSTANSI_KOTA') ? SURAT_INSTANSI_KOTA : 'Kabupaten/Kota BANYUWANGI'
    ], JSON_UNESCAPED_UNICODE) ?>;
</script>
<?php require BASE_PATH . '/components/layout/footer.php'; ?>