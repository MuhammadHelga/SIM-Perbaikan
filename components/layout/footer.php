<?php
/**
 * Layout footer untuk halaman terautentikasi.
 * Memuat app.js (helper global) lebih dulu, lalu script khusus halaman dari
 * $layoutScripts (daftar path JS relatif terhadap public/assets).
 */
$layoutScripts = $layoutScripts ?? [];
?>
    <script src="<?= htmlspecialchars(assetUrl('js/app.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
    <?php foreach ($layoutScripts as $script): ?>
        <script src="<?= htmlspecialchars(assetUrl((string) $script), ENT_QUOTES, 'UTF-8') ?>"></script>
    <?php endforeach; ?>
</body>
</html>
