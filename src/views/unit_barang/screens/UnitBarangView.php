<?php
$ruanganList  = $ruanganList ?? [];
$barangList   = $barangList ?? [];
$asetList     = $asetList ?? [];
$kategoriList = $kategoriList ?? [];
$ruanganAktifList = $ruanganAktifList ?? $ruanganList;
$barangAktifList  = $barangAktifList ?? $barangList;
$kategoriAktifList = array_values(array_filter(
    $kategoriList,
    static fn(array $k): bool => (int) ($k['aktif'] ?? 1) === 1
));
$kategoriUsage = [];
foreach ($barangList as $b) {
    $kid = (int) ($b['id_kategori'] ?? 0);
    if ($kid > 0) {
        $kategoriUsage[$kid] = ($kategoriUsage[$kid] ?? 0) + 1;
    }
}

$totalRuangan = 0;
foreach ($ruanganList as $r) {
    if ((int) ($r['aktif'] ?? 1) === 1) {
        $totalRuangan++;
    }
}
$totalBarang = 0;
foreach ($barangList as $b) {
    if ((int) ($b['aktif'] ?? 1) === 1) {
        $totalBarang++;
    }
}
$totalAset = 0;
foreach ($asetList as $a) {
    if ((int) ($a['aktif'] ?? 1) === 1) {
        $totalAset++;
    }
}
$totalAsetNonaktif = count($asetList) - $totalAset;
?>
<?php
$pageTitle = 'SIM-Perbaikan - Unit & Barang';
$activeMenu = 'unit_barang';
$layoutStyles = [
    'css/unit.css',
    'css/navbar.css',
    'css/modal.css',
    'css/tambah-laporan-modal.css',
    'css/theme.css',
];
$layoutScripts = ['js/unit.js'];
require BASE_PATH . '/components/layout/header.php';
?>
    <main class="container">
        <!-- Page Title -->
        <div class="page-title">
            <h1>Manajemen Data Unit/Ruang dan Barang</h1>
        </div>

        <!-- Metric Summary Cards -->
        <div class="cards-grid">
            <div class="card border-blue">
                <div class="card-body">
                    <span class="card-subtitle">TOTAL UNIT/RUANG</span>
                    <div class="card-value text-blue"><?= $totalRuangan ?> <small>Unit/Ruang</small></div>
                </div>
                <div class="card-icon bg-blue">
                    <span class="material-symbols-outlined">meeting_room</span>
                </div>
            </div>

            <div class="card border-teal">
                <div class="card-body">
                    <span class="card-subtitle">TOTAL BARANG</span>
                    <div class="card-value text-teal"><?= $totalBarang ?> <small>Barang</small></div>
                </div>
                <div class="card-icon bg-teal">
                    <span class="material-symbols-outlined">inventory_2</span>
                </div>
            </div>

            <div class="card border-purple">
                <div class="card-body">
                    <span class="card-subtitle">TOTAL ASET</span>
                    <div class="card-value text-purple"><?= $totalAset ?> <small>Unit Fisik aktif<?= $totalAsetNonaktif > 0 ? ' · ' . $totalAsetNonaktif . ' nonaktif' : '' ?></small></div>
                </div>
                <div class="card-icon bg-purple">
                    <span class="material-symbols-outlined">devices</span>
                </div>
            </div>
        </div>

        <!-- Dual Column Table Layout -->
        <div class="tables-grid">

            <!-- Left Side: Daftar Unit/Ruangan -->
            <div class="table-card">
                <div class="table-header">
                    <div class="header-title">
                        <div class="icon-badge bg-blue"><span class="material-symbols-outlined">meeting_room</span></div>
                        <h3>Daftar Unit/Ruangan</h3>
                    </div>
                    <div class="table-header__actions">
                        <label class="toggle-nonaktif" title="Tampilkan unit/ruangan yang sudah dinonaktifkan">
                            <input type="checkbox" id="toggleNonaktifRuangan">
                            <span>Tampilkan nonaktif</span>
                        </label>
                        <button class="btn btn-primary" onclick="openUnitModal('ruangan')">
                            <span class="material-symbols-outlined">add_circle</span> Tambah Unit
                        </button>
                    </div>
                </div>
                <div class="unit-head-wrap" id="ruanganHeadWrap">
                    <table class="data-table">
                        <colgroup>
                            <col style="width:10%">
                            <col style="width:25%">
                            <col style="width:45%">
                            <col style="width:20%">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Kode</th>
                                <th>Nama Ruang</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                    </table>
                </div>
                <div class="table-responsive" id="ruanganScroll">
                    <table class="data-table">
                        <colgroup>
                            <col style="width:10%">
                            <col style="width:25%">
                            <col style="width:45%">
                            <col style="width:20%">
                        </colgroup>
                        <tbody>
                            <?php if (!$ruanganList): ?>
                                <tr><td colspan="4">Belum ada data.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($ruanganList as $i => $r): $isAktif = (int) ($r['aktif'] ?? 1) === 1; ?>
                                <tr class="<?= $isAktif ? '' : 'row-inactive' ?>">
                                    <td><?= $i + 1 ?></td>
                                    <td><?= htmlspecialchars($r['kode_ruangan'] ?? '') !== '' ? htmlspecialchars($r['kode_ruangan']) : '-' ?></td>
                                    <td>
                                        <?= htmlspecialchars($r['nama_ruangan']) ?>
                                        <?php if (!$isAktif): ?><span class="aset-status aset-status--nonaktif">Nonaktif</span><?php endif; ?>
                                    </td>
                                    <td class="action-buttons">
                                        <button type="button" class="icon-action text-warning" title="Edit"
                                            data-jenis="ruangan"
                                            data-id="<?= (int)$r['id'] ?>"
                                            data-kode="<?= htmlspecialchars($r['kode_ruangan'] ?? '', ENT_QUOTES) ?>"
                                            data-nama="<?= htmlspecialchars($r['nama_ruangan'], ENT_QUOTES) ?>"
                                            onclick="openUnitEdit(this)">
                                            <span class="material-symbols-outlined">edit</span>
                                        </button>
                                        <?php if ($isAktif): ?>
                                            <button type="button" class="icon-action text-danger" title="Nonaktifkan"
                                                onclick="confirmUnitDelete('ruangan', <?= (int)$r['id'] ?>, <?= jsString($r['nama_ruangan']) ?>)">
                                                <span class="material-symbols-outlined">block</span>
                                            </button>
                                        <?php else: ?>
                                            <button type="button" class="icon-action text-success" title="Aktifkan kembali"
                                                onclick="confirmUnitRestore('ruangan', <?= (int)$r['id'] ?>, <?= jsString($r['nama_ruangan']) ?>)">
                                                <span class="material-symbols-outlined">restart_alt</span>
                                            </button>
                                            <button type="button" class="icon-action text-danger" title="Hapus permanen"
                                                onclick="confirmUnitPurge('ruangan', <?= (int)$r['id'] ?>, <?= jsString($r['nama_ruangan']) ?>)">
                                                <span class="material-symbols-outlined">delete_forever</span>
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Right Side: Daftar Barang -->
            <div class="table-card">
                <div class="table-header">
                    <div class="header-title">
                        <div class="icon-badge bg-teal"><span class="material-symbols-outlined">inventory_2</span></div>
                        <h3>Daftar Barang</h3>
                    </div>
                    <div class="table-header__actions">
                        <label class="toggle-nonaktif" title="Tampilkan barang yang sudah dinonaktifkan">
                            <input type="checkbox" id="toggleNonaktifBarang">
                            <span>Tampilkan nonaktif</span>
                        </label>
                        <button class="btn btn-outline" onclick="openKategoriModal()">
                            <span class="material-symbols-outlined">category</span> Kelola Kategori
                        </button>
                        <button class="btn btn-primary" onclick="openUnitModal('barang')">
                            <span class="material-symbols-outlined">add_circle</span> Tambah Barang
                        </button>
                    </div>
                </div>
                <div class="unit-head-wrap" id="barangHeadWrap">
                    <table class="data-table">
                        <colgroup>
                            <col style="width:8%">
                            <col style="width:18%">
                            <col style="width:30%">
                            <col style="width:22%">
                            <col style="width:22%">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Kode</th>
                                <th>Nama Barang</th>
                                <th>Kategori</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                    </table>
                </div>
                <div class="table-responsive" id="barangScroll">
                    <table class="data-table">
                        <colgroup>
                            <col style="width:8%">
                            <col style="width:18%">
                            <col style="width:30%">
                            <col style="width:22%">
                            <col style="width:22%">
                        </colgroup>
                        <tbody>
                            <?php if (!$barangList): ?>
                                <tr><td colspan="5">Belum ada data.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($barangList as $i => $b): $isAktif = (int) ($b['aktif'] ?? 1) === 1; ?>
                                <tr class="<?= $isAktif ? '' : 'row-inactive' ?>">
                                    <td><?= $i + 1 ?></td>
                                    <td><?= htmlspecialchars($b['kode_barang'] ?? '') !== '' ? htmlspecialchars($b['kode_barang']) : '-' ?></td>
                                    <td>
                                        <?= htmlspecialchars($b['nama_barang']) ?>
                                        <?php if (!$isAktif): ?><span class="aset-status aset-status--nonaktif">Nonaktif</span><?php endif; ?>
                                    </td>
                                    <td>
                                        <?php $kategoriNama = trim((string) ($b['nama_kategori'] ?? $b['kategori'] ?? '')); ?>
                                        <?= $kategoriNama !== '' ? htmlspecialchars($kategoriNama) : '-' ?>
                                    </td>
                                    <td class="action-buttons">
                                        <button type="button" class="icon-action text-warning" title="Edit"
                                            data-jenis="barang"
                                            data-id="<?= (int)$b['id'] ?>"
                                            data-kode="<?= htmlspecialchars($b['kode_barang'] ?? '', ENT_QUOTES) ?>"
                                            data-nama="<?= htmlspecialchars($b['nama_barang'], ENT_QUOTES) ?>"
                                            data-id-kategori="<?= (int) ($b['id_kategori'] ?? 0) ?>"
                                            onclick="openUnitEdit(this)">
                                            <span class="material-symbols-outlined">edit</span>
                                        </button>
                                        <?php if ($isAktif): ?>
                                            <button type="button" class="icon-action text-danger" title="Nonaktifkan"
                                                onclick="confirmUnitDelete('barang', <?= (int)$b['id'] ?>, <?= jsString($b['nama_barang']) ?>)">
                                                <span class="material-symbols-outlined">block</span>
                                            </button>
                                        <?php else: ?>
                                            <button type="button" class="icon-action text-success" title="Aktifkan kembali"
                                                onclick="confirmUnitRestore('barang', <?= (int)$b['id'] ?>, <?= jsString($b['nama_barang']) ?>)">
                                                <span class="material-symbols-outlined">restart_alt</span>
                                            </button>
                                            <button type="button" class="icon-action text-danger" title="Hapus permanen"
                                                onclick="confirmUnitPurge('barang', <?= (int)$b['id'] ?>, <?= jsString($b['nama_barang']) ?>)">
                                                <span class="material-symbols-outlined">delete_forever</span>
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <!-- Full width: Daftar Aset Barang -->
        <div class="table-card table-card--full">
            <div class="table-header">
                <div class="header-title">
                    <div class="icon-badge bg-purple"><span class="material-symbols-outlined">devices</span></div>
                    <h3>Daftar Aset Barang</h3>
                </div>
                <div class="table-header__actions">
                    <label class="toggle-nonaktif" title="Tampilkan aset yang sudah dinonaktifkan">
                        <input type="checkbox" id="toggleNonaktifAset">
                        <span>Tampilkan nonaktif</span>
                    </label>
                    <button class="btn btn-primary" onclick="openAsetModal()">
                        <span class="material-symbols-outlined">add_circle</span> Tambah Aset
                    </button>
                </div>
            </div>
            <div class="unit-head-wrap" id="asetHeadWrap">
                <table class="data-table">
                    <colgroup>
                        <col style="width:6%">
                        <col style="width:18%">
                        <col style="width:18%">
                        <col style="width:16%">
                        <col style="width:22%">
                        <col style="width:14%">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Ruang</th>
                            <th>Barang</th>
                            <th>Serial Number</th>
                            <th>Tipe / Model</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                </table>
            </div>
            <div class="table-responsive" id="asetScroll">
                <table class="data-table">
                    <colgroup>
                        <col style="width:6%">
                        <col style="width:18%">
                        <col style="width:18%">
                        <col style="width:16%">
                        <col style="width:22%">
                        <col style="width:14%">
                    </colgroup>
                    <tbody>
                        <?php if (!$asetList): ?>
                            <tr><td class="text-center" colspan="6">Belum ada aset. Tambahkan aset fisik (ruangan + barang + serial) agar pilihan di form laporan otomatis tersaring.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($asetList as $i => $a): ?>
                            <?php
                                $isAktif  = (int) ($a['aktif'] ?? 1) === 1;
                                $serial   = (string) ($a['serial_number'] ?? '');
                                $tipe     = (string) ($a['tipe'] ?? '');
                                $labelAks = $serial !== '' ? $serial : ($tipe !== '' ? $tipe : '#' . (int) $a['id']);
                            ?>
                            <tr class="<?= $isAktif ? '' : 'row-inactive' ?>">
                                <td><?= $i + 1 ?></td>
                                <td><?= htmlspecialchars($a['nama_ruangan']) ?></td>
                                <td><?= htmlspecialchars($a['nama_barang']) ?></td>
                                <td>
                                    <?= $serial !== '' ? htmlspecialchars($serial) : '-' ?>
                                    <?php if (!$isAktif): ?>
                                        <span class="aset-status aset-status--nonaktif">Nonaktif</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $tipe !== '' ? htmlspecialchars($tipe) : '-' ?></td>
                                <td class="action-buttons">
                                    <a href="<?= BASE_URL ?>/unit/aset/detail/<?= (int)$a['id'] ?>"
                                       class="icon-action text-blue" title="Detail aset &amp; riwayat">
                                        <span class="material-symbols-outlined">visibility</span>
                                    </a>
                                    <button type="button" class="icon-action text-warning" title="Edit"
                                        data-id="<?= (int)$a['id'] ?>"
                                        data-id-ruangan="<?= (int)$a['id_ruangan'] ?>"
                                        data-id-barang="<?= (int)$a['id_barang'] ?>"
                                        data-serial="<?= htmlspecialchars($serial, ENT_QUOTES) ?>"
                                        data-tipe="<?= htmlspecialchars($tipe, ENT_QUOTES) ?>"
                                        data-keterangan="<?= htmlspecialchars((string)($a['keterangan'] ?? ''), ENT_QUOTES) ?>"
                                        onclick="openAsetEdit(this)">
                                        <span class="material-symbols-outlined">edit</span>
                                    </button>
                                    <?php if ($isAktif): ?>
                                        <button type="button" class="icon-action text-danger" title="Nonaktifkan"
                                            onclick="confirmAsetDelete(<?= (int)$a['id'] ?>, <?= jsString($labelAks) ?>)">
                                            <span class="material-symbols-outlined">block</span>
                                        </button>
                                    <?php else: ?>
                                        <button type="button" class="icon-action text-success" title="Aktifkan kembali"
                                            onclick="confirmAsetRestore(<?= (int)$a['id'] ?>, <?= jsString($labelAks) ?>)">
                                            <span class="material-symbols-outlined">restart_alt</span>
                                        </button>
                                        <button type="button" class="icon-action text-danger" title="Hapus permanen"
                                            onclick="confirmAsetPurge(<?= (int)$a['id'] ?>, <?= jsString($labelAks) ?>)">
                                            <span class="material-symbols-outlined">delete_forever</span>
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <!-- Modal tambah/edit unit & barang (gaya sama seperti modal laporan) -->
    <div class="modal-overlay" id="modal-unit">
        <div class="form-card">
            <div class="form-header">
                <div class="header-icon">
                    <span class="material-symbols-outlined" id="unitModalIcon"><!-- diisi JS --></span>
                </div>
                <div class="header-text">
                    <h2 id="unitModalTitle"><!-- diisi JS --></h2>
                    <p id="unitModalDesc"><!-- diisi JS --></p>
                </div>
                <button type="button" class="modal-close" onclick="closeModal('modal-unit')" aria-label="Tutup">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>

            <form method="post" class="form-body" id="form-unit">
                <?= csrfField() ?>
                <input type="hidden" name="id" id="unit-id" value="">

                <div class="form-group">
                    <label for="unit-kode">Kode</label>
                    <div class="input-icon-wrapper">
                        <span class="material-symbols-outlined field-icon">tag</span>
                        <input type="text" id="unit-kode" name="kode" placeholder="Contoh: POLI / BRG-01" maxlength="30">
                    </div>
                </div>

                <div class="form-group">
                    <label for="unit-nama">Nama</label>
                    <div class="input-icon-wrapper">
                        <span class="material-symbols-outlined field-icon">label</span>
                        <input type="text" id="unit-nama" name="nama" placeholder="Nama unit / barang" maxlength="100" required>
                    </div>
                </div>

                <div class="form-group" id="unit-kategori-group" hidden>
                    <label for="unit-kategori">Kategori Barang</label>
                    <div class="input-icon-wrapper">
                        <span class="material-symbols-outlined field-icon">category</span>
                        <select id="unit-kategori" name="id_kategori" disabled>
                            <option value="" disabled selected>Pilih Kategori Barang</option>
                            <?php foreach ($kategoriAktifList as $k): ?>
                                <option value="<?= (int) $k['id'] ?>"><?= htmlspecialchars((string) $k['nama'], ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <small class="form-hint">Kategori ini menjadi acuan kolom pada Laporan Pengiriman Perangkat ke Vendor.</small>
                </div>

                <div class="form-actions">
                    <button type="button" class="btn btn-outline" onclick="closeModal('modal-unit')">Batal</button>
                    <button type="submit" class="btn-simpan">
                        <span class="material-symbols-outlined">save</span> Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal tambah/edit aset barang (unit fisik per ruangan) -->
    <div class="modal-overlay" id="modal-aset">
        <div class="form-card">
            <div class="form-header">
                <div class="header-icon">
                    <span class="material-symbols-outlined" id="asetModalIcon"><!-- diisi JS --></span>
                </div>
                <div class="header-text">
                    <h2 id="asetModalTitle"><!-- diisi JS --></h2>
                    <p id="asetModalDesc"><!-- diisi JS --></p>
                </div>
                <button type="button" class="modal-close" onclick="closeModal('modal-aset')" aria-label="Tutup">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>

            <form method="post" class="form-body" id="form-aset">
                <?= csrfField() ?>
                <input type="hidden" name="id" id="aset-id" value="">

                <div class="form-group">
                    <label for="aset-ruangan">Unit/Ruangan</label>
                    <div class="input-icon-wrapper">
                        <span class="material-symbols-outlined field-icon">meeting_room</span>
                        <select id="aset-ruangan" name="id_ruangan" required>
                            <option value="" disabled selected>Pilih Unit / Ruang</option>
                            <?php foreach ($ruanganAktifList as $r): ?>
                                <option value="<?= (int)$r['id'] ?>"><?= htmlspecialchars($r['nama_ruangan']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="aset-barang">Jenis Barang</label>
                    <div class="input-icon-wrapper">
                        <span class="material-symbols-outlined field-icon">inventory_2</span>
                        <select id="aset-barang" name="id_barang" required>
                            <option value="" disabled selected>Pilih Jenis Barang</option>
                            <?php foreach ($barangAktifList as $b): ?>
                                <option value="<?= (int)$b['id'] ?>"><?= htmlspecialchars($b['nama_barang']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="aset-serial">Serial Number <span class="form-label-optional">(opsional)</span></label>
                    <div class="input-icon-wrapper">
                        <span class="material-symbols-outlined field-icon">tag</span>
                        <input type="text" id="aset-serial" name="serial_number" placeholder="Contoh: SN-1234" maxlength="50" autocomplete="off">
                    </div>
                    <small class="form-hint">Unik bila diisi; kosongkan jika unit tidak punya nomor seri.</small>
                </div>

                <div class="form-group">
                    <label for="aset-tipe">Tipe / Model <span class="form-label-optional">(opsional)</span></label>
                    <div class="input-icon-wrapper">
                        <span class="material-symbols-outlined field-icon">build</span>
                        <input type="text" id="aset-tipe" name="tipe" placeholder="Contoh: Epson L3110 / Dell OptiPlex" maxlength="80">
                    </div>
                </div>

                <div class="form-group">
                    <label for="aset-keterangan">Keterangan <span class="form-label-optional">(opsional)</span></label>
                    <div class="input-icon-wrapper">
                        <span class="material-symbols-outlined field-icon">notes</span>
                        <input type="text" id="aset-keterangan" name="keterangan" placeholder="Catatan tambahan" maxlength="200">
                    </div>
                </div>

                <div class="form-actions">
                    <button type="button" class="btn btn-outline" onclick="closeModal('modal-aset')">Batal</button>
                    <button type="submit" class="btn-simpan">
                        <span class="material-symbols-outlined">save</span> Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal kelola kategori barang -->
    <div class="modal-overlay" id="modal-kategori">
        <div class="form-card form-card--kategori">
            <div class="form-header">
                <div class="header-icon">
                    <span class="material-symbols-outlined">category</span>
                </div>
                <div class="header-text">
                    <h2>Kelola Kategori Barang</h2>
                    <p>Tambah, ubah, atau nonaktifkan kategori barang</p>
                </div>
                <button type="button" class="modal-close" onclick="closeModal('modal-kategori')" aria-label="Tutup">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>

            <form method="post" class="form-body" id="form-kategori" action="<?= BASE_URL ?>/unit/kategori/simpan">
                <?= csrfField() ?>
                <input type="hidden" name="id" id="kategori-id" value="">

                <div class="form-row kategori-form-row">
                    <div class="form-group">
                        <label for="kategori-nama">Nama Kategori</label>
                        <div class="input-icon-wrapper">
                            <span class="material-symbols-outlined field-icon">category</span>
                            <input type="text" id="kategori-nama" name="nama" placeholder="Contoh: Printer / Proyektor" maxlength="80" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="kategori-urutan">Urutan</label>
                        <div class="input-icon-wrapper">
                            <span class="material-symbols-outlined field-icon">sort</span>
                            <input type="number" id="kategori-urutan" name="urutan" min="0" max="9999" placeholder="Otomatis">
                        </div>
                    </div>
                </div>

                <div class="form-actions kategori-form-actions">
                    <button type="button" class="btn btn-outline" id="kategoriCancelEdit" onclick="resetKategoriForm()" style="display:none;">Batal Edit</button>
                    <button type="submit" class="btn-simpan" id="kategoriSubmitBtn">
                        <span class="material-symbols-outlined">save</span> <span id="kategoriSubmitLabel">Simpan Kategori</span>
                    </button>
                </div>

                <div class="kategori-list-section">
                    <h3 class="form-section-title">Daftar Kategori</h3>
                    <div class="kategori-table-wrap">
                        <table class="data-table kategori-table">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Nama Kategori</th>
                                    <th>Urutan</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$kategoriList): ?>
                                    <tr><td colspan="5" class="text-center">Belum ada kategori.</td></tr>
                                <?php endif; ?>
                                <?php foreach ($kategoriList as $i => $k): ?>
                                    <?php
                                        $kid = (int) $k['id'];
                                        $isAktifKategori = (int) ($k['aktif'] ?? 1) === 1;
                                        $dipakai = (int) ($kategoriUsage[$kid] ?? 0);
                                    ?>
                                    <tr class="<?= $isAktifKategori ? '' : 'row-inactive-kategori' ?>">
                                        <td><?= $i + 1 ?></td>
                                        <td><?= htmlspecialchars((string) $k['nama'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= (int) ($k['urutan'] ?? 0) ?></td>
                                        <td>
                                            <span class="aset-status <?= $isAktifKategori ? 'aset-status--aktif' : 'aset-status--nonaktif' ?>">
                                                <?= $isAktifKategori ? 'Aktif' : 'Nonaktif' ?>
                                            </span>
                                            <?php if ($dipakai > 0): ?>
                                                <span class="kategori-usage" title="Jumlah barang yang memakai kategori ini"><?= $dipakai ?> barang</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="action-buttons">
                                            <button type="button" class="icon-action text-warning" title="Edit"
                                                data-id="<?= $kid ?>"
                                                data-nama="<?= htmlspecialchars((string) $k['nama'], ENT_QUOTES) ?>"
                                                data-urutan="<?= (int) ($k['urutan'] ?? 0) ?>"
                                                onclick="editKategori(this)">
                                                <span class="material-symbols-outlined">edit</span>
                                            </button>
                                            <?php if ($isAktifKategori): ?>
                                                <?php if ($dipakai === 0): ?>
                                                    <button type="button" class="icon-action text-danger" title="Nonaktifkan"
                                                        onclick="confirmKategoriDelete(<?= $kid ?>, <?= jsString((string) $k['nama']) ?>)">
                                                        <span class="material-symbols-outlined">block</span>
                                                    </button>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <button type="button" class="icon-action text-success" title="Aktifkan kembali"
                                                    onclick="confirmKategoriRestore(<?= $kid ?>, <?= jsString((string) $k['nama']) ?>)">
                                                    <span class="material-symbols-outlined">restart_alt</span>
                                                </button>
                                                <?php if ($dipakai === 0): ?>
                                                    <button type="button" class="icon-action text-danger" title="Hapus permanen"
                                                        onclick="confirmKategoriPurge(<?= $kid ?>, <?= jsString((string) $k['nama']) ?>)">
                                                        <span class="material-symbols-outlined">delete_forever</span>
                                                    </button>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal konfirmasi (sama seperti halaman laporan) -->
    <?php include BASE_PATH . '/components/modals/KonfirmasiModal.php'; ?>

    <?php require BASE_PATH . '/components/layout/footer.php'; ?>
