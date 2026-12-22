<?php
$userList = $userList ?? [];
$ruanganList = $ruanganList ?? [];
$total    = count($userList);
$totalAdmin  = count(array_filter($userList, static fn(array $u): bool => ($u['role'] ?? '') === 'admin'));
$totalTeknisi = count(array_filter($userList, static fn(array $u): bool => ($u['role'] ?? '') === 'teknisi'));
$ruanganMap = [];
foreach ($ruanganList as $r) {
    $ruanganMap[(int) $r['id']] = (string) $r['nama_ruangan'];
}
?>
<?php
$pageTitle = 'SIM-Perbaikan - Manajemen User';
$activeMenu = 'user';
$layoutStyles = [
    'css/unit.css',
    'css/navbar.css',
    'css/modal.css',
    'css/tambah-laporan-modal.css',
    'css/theme.css',
];
$layoutScripts = ['js/user.js'];
require BASE_PATH . '/components/layout/header.php';
?>
    <main class="container">
        <div class="page-title">
            <h1>Manajemen User</h1>
        </div>

        <div class="cards-grid">
            <div class="card border-blue">
                <div class="card-body">
                    <span class="card-subtitle">TOTAL USER</span>
                    <div class="card-value text-blue"><?= $total ?> <small>Akun</small></div>
                </div>
                <div class="card-icon bg-blue">
                    <span class="material-symbols-outlined">group</span>
                </div>
            </div>

            <div class="card border-teal">
                <div class="card-body">
                    <span class="card-subtitle">TOTAL IT</span>
                    <div class="card-value text-teal"><?= $totalAdmin ?> <small>Akun</small></div>
                </div>
                <div class="card-icon bg-teal">
                    <span class="material-symbols-outlined">shield_person</span>
                </div>
            </div>

            <div class="card border-purple">
                <div class="card-body">
                    <span class="card-subtitle">TOTAL TEKNISI</span>
                    <div class="card-value text-purple"><?= $totalTeknisi ?> <small>Akun</small></div>
                </div>
                <div class="card-icon bg-purple">
                    <span class="material-symbols-outlined">engineering</span>
                </div>
            </div>
        </div>

        <div class="table-card">
            <div class="table-header">
                <div class="header-title">
                    <div class="icon-badge bg-blue"><span class="material-symbols-outlined">group</span></div>
                    <h3>Daftar User</h3>
                </div>
                <button class="btn btn-primary" onclick="openUserModal()">
                    <span class="material-symbols-outlined">add_circle</span> Tambah User
                </button>
            </div>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th width="6%">No</th>
                            <th>Nama</th>
                            <th>Jabatan</th>
                            <th>Unit/Ruangan</th>
                            <th>Username</th>
                            <th>Role</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$userList): ?>
                            <tr><td colspan="7" class="text-center">Belum ada user.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($userList as $i => $u): ?>
                            <tr>
                                <td><?= $i + 1 ?></td>
                                <td><span class="font-bold"><?= htmlspecialchars($u['nama'] ?? '') ?></span></td>
                                <td><?= htmlspecialchars($u['jabatan'] ?? '') !== '' ? htmlspecialchars($u['jabatan']) : '-' ?></td>
                                <td>
                                    <?php $unitId = (int) ($u['id_ruangan'] ?? 0); ?>
                                    <?= $unitId > 0 && isset($ruanganMap[$unitId]) ? htmlspecialchars($ruanganMap[$unitId]) : '-' ?>
                                </td>
                                <td><?= htmlspecialchars($u['username']) ?></td>
                                <td>
                                    <span class="role-tag role-tag--<?= in_array($u['role'], ['admin', 'teknisi', 'kabag', 'pelapor'], true) ? $u['role'] : 'teknisi' ?>">
                                        <?= htmlspecialchars(['admin' => 'IT', 'teknisi' => 'Teknisi', 'kabag' => 'Kabag. Fasilitas dan Keselamatan', 'pelapor' => 'Pelapor'][$u['role']] ?? $u['role']) ?>
                                    </span>
                                </td>
                                <td class="action-buttons">
                                    <button type="button" class="icon-action text-warning" title="Edit"
                                        data-id="<?= (int)$u['id'] ?>"
                                        data-nama="<?= htmlspecialchars($u['nama'] ?? '', ENT_QUOTES) ?>"
                                        data-jabatan="<?= htmlspecialchars($u['jabatan'] ?? '', ENT_QUOTES) ?>"
                                        data-username="<?= htmlspecialchars($u['username'], ENT_QUOTES) ?>"
                                        data-role="<?= htmlspecialchars($u['role'], ENT_QUOTES) ?>"
                                        data-id-ruangan="<?= (int) ($u['id_ruangan'] ?? 0) ?>"
                                        onclick="openUserEdit(this)">
                                        <span class="material-symbols-outlined">edit</span>
                                    </button>
                                    <button type="button" class="icon-action text-danger" title="Hapus"
                                        onclick="confirmUserDelete(<?= (int)$u['id'] ?>, <?= jsString($u['username']) ?>)">
                                        <span class="material-symbols-outlined">delete</span>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <!-- Modal tambah/edit user -->
    <div class="modal-overlay" id="modal-user">
        <div class="form-card">
            <div class="form-header">
                <div class="header-icon">
                    <span class="material-symbols-outlined" id="userModalIcon"><!-- diisi JS --></span>
                </div>
                <div class="header-text">
                    <h2 id="userModalTitle"><!-- diisi JS --></h2>
                    <p id="userModalDesc"><!-- diisi JS --></p>
                </div>
                <button type="button" class="modal-close" onclick="closeModal('modal-user')" aria-label="Tutup">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>

            <form method="post" class="form-body" id="form-user" action="<?= BASE_URL ?>/user/simpan">
                <?= csrfField() ?>
                <input type="hidden" name="id" id="user-id" value="">

                <div class="form-row">
                    <div class="form-group">
                        <label for="user-nama">Nama Lengkap</label>
                        <div class="input-icon-wrapper">
                            <span class="material-symbols-outlined field-icon">person</span>
                            <input type="text" id="user-nama" name="nama" placeholder="Nama lengkap" maxlength="100" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="user-jabatan">Jabatan</label>
                        <div class="input-icon-wrapper">
                            <span class="material-symbols-outlined field-icon">badge</span>
                            <input type="text" id="user-jabatan" name="jabatan" placeholder="cth: Staf IT / Kepala Ruangan" maxlength="100">
                        </div>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="user-username">Username</label>
                        <div class="input-icon-wrapper">
                            <span class="material-symbols-outlined field-icon">account_circle</span>
                            <input type="text" id="user-username" name="username" placeholder="Username login" maxlength="50" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="user-role">Role</label>
                        <div class="input-icon-wrapper">
                            <span class="material-symbols-outlined field-icon">shield_person</span>
                            <select id="user-role" name="role" required>
                                <option value="teknisi">Teknisi</option>
                                <option value="admin">IT</option>
                                <option value="kabag">Kabag. Fasilitas dan Keselamatan</option>
                                <option value="pelapor">Pelapor (Staf Unit)</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label for="user-ruangan">Unit / Ruangan <span class="form-label-optional">(wajib untuk role Pelapor)</span></label>
                    <div class="input-icon-wrapper">
                        <span class="material-symbols-outlined field-icon">meeting_room</span>
                        <select id="user-ruangan" name="id_ruangan">
                            <option value="">— Tidak ada / semua unit —</option>
                            <?php foreach ($ruanganList as $r): ?>
                                <option value="<?= (int) $r['id'] ?>"><?= htmlspecialchars($r['nama_ruangan']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="user-password">Password</label>
                    <div class="input-icon-wrapper">
                        <span class="material-symbols-outlined field-icon">lock</span>
                        <input type="password" id="user-password" name="password" class="password-input" placeholder="Minimal 6 karakter" minlength="6" autocomplete="new-password">
                        <button type="button" class="password-toggle" id="toggleUserPassword" aria-label="Tampilkan password" aria-pressed="false" title="Tampilkan password">
                            <span class="material-symbols-outlined" id="toggleUserPasswordIcon">visibility</span>
                        </button>
                    </div>
                    <small id="userPasswordHint" style="display:block; margin-top:6px; color:#777; font-size:12px;"></small>
                </div>

                <div class="form-actions">
                    <button type="button" class="btn btn-outline" onclick="closeModal('modal-user')">Batal</button>
                    <button type="submit" class="btn-simpan">
                        <span class="material-symbols-outlined">save</span> Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal konfirmasi -->
    <?php include BASE_PATH . '/components/modals/KonfirmasiModal.php'; ?>

    <?php require BASE_PATH . '/components/layout/footer.php'; ?>
