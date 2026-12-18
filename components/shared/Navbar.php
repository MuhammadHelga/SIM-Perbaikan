<?php

$activeMenu = $activeMenu ?? '';

$role = $_SESSION['role'] ?? '';

$menus = [
    'dashboard'   => ['label' => 'Dashboard',        'icon' => 'grid_view',     'url' => BASE_URL . '/dashboard'],
    'kinerja'     => ['label' => 'Kinerja IT',        'icon' => 'monitoring',    'url' => BASE_URL . '/dashboard/kinerja'],
    'laporan'     => ['label' => 'Laporan Kegiatan', 'icon' => 'assignment',    'url' => BASE_URL . '/laporan'],
    'ruang'       => ['label' => 'Rekap Ruang',      'icon' => 'meeting_room',  'url' => BASE_URL . '/ruang'],
    'unit_barang' => ['label' => 'Unit & Barang',    'icon' => 'settings',      'url' => BASE_URL . '/unit'],
    'jaringan'    => ['label' => 'Jaringan & IP',    'icon' => 'lan',         'url' => BASE_URL . '/jaringan'],
    'subnet'      => ['label' => 'Kelola Subnet',    'icon' => 'account_tree', 'url' => BASE_URL . '/subnet'],
    'user'        => ['label' => 'Manajemen User',   'icon' => 'group',        'url' => BASE_URL . '/user'],
];

if ($role === 'admin') {
    // Admin (IT): semua menu.
} elseif ($role === 'teknisi') {
    // Teknisi: Dashboard, Laporan, Unit & Barang, Rekap Ruang.
    unset($menus['jaringan'], $menus['subnet'], $menus['user']);
} elseif ($role === 'kabag') {
    // Kabag: Dashboard + Laporan (read-only + ACC surat).
    unset($menus['ruang'], $menus['jaringan'], $menus['unit_barang'], $menus['subnet'], $menus['user']);
} else {
    // Pelapor / role tak dikenal: hanya tiket milik unitnya.
    unset($menus['dashboard'], $menus['kinerja'], $menus['ruang'], $menus['jaringan'], $menus['unit_barang'], $menus['subnet'], $menus['user']);
    if (isset($menus['laporan'])) {
        $menus['laporan']['label'] = 'Tiket Saya';
    }
}

$unreadNotif = 0;
if (!empty($_SESSION['user_id']) && function_exists('db')) {
    try {
        $unreadNotif = (new NotifikasiRepository(db()))->countUnread((int) $_SESSION['user_id']);
    } catch (Throwable $e) {
        $unreadNotif = 0;
    }
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

?>
<script>
/* Terapkan status lipat sedini mungkin supaya tidak berkedip saat load */
try {
    if (localStorage.getItem('sidebarCollapsed') === '1') {
        document.body.classList.add('nav-collapsed');
    }
} catch (e) {}
</script>

<div class="nav-backdrop" id="navBackdrop"></div>

<button type="button" class="nav-toggle" id="navToggle" aria-label="Buka menu">
    <span class="material-symbols-outlined">menu</span>
</button>

<aside class="app-navbar" id="appNavbar">
    <div class="app-navbar__accent" aria-hidden="true"></div>

    <div class="app-navbar__inner">
        <div class="app-navbar__top">
            <a href="<?= BASE_URL ?>/dashboard" class="app-navbar__brand">
                <span class="material-symbols-outlined app-navbar__brand-icon">handyman</span>
                <span class="app-navbar__brand-text">SIM-Perbaikan</span>
            </a>
            <button type="button" class="nav-collapse" id="navCollapse" aria-label="Lipat menu">
                <span class="material-symbols-outlined">chevron_left</span>
            </button>
        </div>

        <div class="app-navbar__user">
            <span class="material-symbols-outlined" aria-hidden="true">account_circle</span>
            <span class="app-navbar__user-text">
                <?= htmlspecialchars($_SESSION['nama'] ?? $_SESSION['username'] ?? '') ?>
                <?php if ($role !== ''): ?><small>(<?= htmlspecialchars(['admin' => 'IT', 'teknisi' => 'Teknisi', 'kabag' => 'Kabag. Fasilitas dan Keselamatan', 'pelapor' => 'Pelapor'][$role] ?? $role) ?>)</small><?php endif; ?>
            </span>
        </div>

        <nav class="app-navbar__menu">
            <span class="nav-indicator" id="navIndicator" aria-hidden="true"></span>
            <?php foreach ($menus as $key => $menu): ?>
                <a href="<?= htmlspecialchars($menu['url']) ?>"
                   class="app-navbar__link <?= $activeMenu === $key ? 'is-active' : '' ?>"
                   title="<?= htmlspecialchars($menu['label']) ?>">
                    <span class="material-symbols-outlined" aria-hidden="true"><?= $menu['icon'] ?></span>
                    <span class="app-navbar__link-text"><?= htmlspecialchars($menu['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="app-navbar__foot">
            <a href="<?= htmlspecialchars(BASE_URL . '/notifikasi', ENT_QUOTES, 'UTF-8') ?>"
               class="nav-notif" title="Notifikasi" aria-label="Notifikasi">
                <span class="material-symbols-outlined" aria-hidden="true">notifications</span>
                <?php if ($unreadNotif > 0): ?>
                    <span class="nav-notif__badge"><?= $unreadNotif > 99 ? '99+' : (int) $unreadNotif ?></span>
                <?php endif; ?>
            </a>
            <button type="button" class="theme-toggle" aria-label="Ganti tema">
                <span class="material-symbols-outlined">dark_mode</span>
            </button>

            <form method="post" action="<?= BASE_URL ?>/logout" class="app-navbar__logout-form">
                <?= csrfField() ?>
                <button type="submit" class="btn-logout">
                    <span class="material-symbols-outlined" aria-hidden="true">logout</span>
                    <span class="btn-logout__text">Logout</span>
                </button>
            </form>
        </div>
    </div>
</aside>

<?php if ($flash): ?>
    <div class="flash flash--<?= htmlspecialchars($flash['type']) ?>">
        <span class="flash__text"><?= htmlspecialchars($flash['text']) ?></span>
        <button type="button" class="flash__close" aria-label="Tutup">&times;</button>
    </div>
<?php endif; ?>
