<?php
/**
 * Layout header untuk halaman terautentikasi (dengan Navbar).
 *
 * Variabel yang bisa di-set view sebelum include:
 *   $pageTitle         judul halaman (string)
 *   $activeMenu        key menu Navbar yang aktif
 *   $layoutStyles      daftar path CSS relatif thd public/assets, mis. ['css/theme.css']
 *   $layoutHeadScripts daftar URL script yang dimuat di <head> (mis. Chart.js CDN)
 */
$pageTitle  = $pageTitle ?? 'SIM-Perbaikan';
$activeMenu = $activeMenu ?? '';
$layoutStyles = $layoutStyles ?? [];
$layoutHeadScripts = $layoutHeadScripts ?? [];
?>
<!DOCTYPE html>
<html lang="id" data-theme="<?= ($_COOKIE['theme'] ?? 'light') === 'dark' ? 'dark' : 'light' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="icon" href="<?= htmlspecialchars(BASE_URL . '/favicon.svg', ENT_QUOTES, 'UTF-8') ?>" type="image/svg+xml">
    <meta name="theme-color" content="#00288e">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20,400,0,0" rel="stylesheet">
    <?php foreach ($layoutHeadScripts as $scriptUrl): ?>
        <script src="<?= htmlspecialchars((string) $scriptUrl, ENT_QUOTES, 'UTF-8') ?>"></script>
    <?php endforeach; ?>
    <?php foreach ($layoutStyles as $style): ?>
        <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl((string) $style), ENT_QUOTES, 'UTF-8') ?>">
    <?php endforeach; ?>
    <script>
        window.BASE_URL = <?= json_encode(BASE_URL) ?>;
        window.CSRF_TOKEN = <?= json_encode(csrfToken()) ?>;
        window.CURRENT_USER_ROLE = <?= json_encode($_SESSION['role'] ?? '') ?>;
        window.CURRENT_USER_ID = <?= json_encode(isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0) ?>;
        window.CURRENT_USER_UNIT_ID = <?= json_encode(isset($_SESSION['id_ruangan']) ? (int) $_SESSION['id_ruangan'] : 0) ?>;
    </script>
</head>
<body>
    <?php include BASE_PATH . '/components/shared/Navbar.php'; ?>
