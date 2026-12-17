<?php
$notifikasiList = $notifikasiList ?? [];
$unreadCount = (int) ($unreadCount ?? 0);

$pageTitle = 'SIM-Perbaikan - Notifikasi';
$activeMenu = '';
$layoutStyles = [
    'css/unit.css',
    'css/navbar.css',
    'css/notifikasi.css',
    'css/theme.css',
];
$layoutScripts = [];
require BASE_PATH . '/components/layout/header.php';

$formatTanggal = static function (string $value): string {
    $ts = strtotime($value);
    return $ts ? date('d M Y H:i', $ts) : $value;
};

$ikonTipe = static function (string $tipe): string {
    return match ($tipe) {
        'tiket_baru' => 'confirmation_number',
        'penugasan'  => 'engineering',
        'status'     => 'sync',
        'komentar'   => 'chat_bubble',
        default      => 'notifications',
    };
};
?>
    <main class="container">
        <div class="notif-head">
            <div class="page-title">
                <h1>Notifikasi</h1>
                <p class="notif-subtitle">Aktivitas tiket baru, penugasan, perubahan status, dan komentar.</p>
            </div>
            <?php if ($unreadCount > 0): ?>
                <form method="post" action="<?= htmlspecialchars(BASE_URL . '/notifikasi/baca-semua', ENT_QUOTES, 'UTF-8') ?>">
                    <?= csrfField() ?>
                    <button type="submit" class="btn btn-primary">
                        <span class="material-symbols-outlined">done_all</span>
                        Tandai Semua Dibaca (<?= $unreadCount ?>)
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <div class="notif-list">
            <?php if (!$notifikasiList): ?>
                <div class="notif-empty">
                    <span class="material-symbols-outlined">notifications_off</span>
                    <p>Belum ada notifikasi.</p>
                </div>
            <?php else: ?>
                <?php foreach ($notifikasiList as $n): ?>
                    <?php $belumDibaca = (int) ($n['is_read'] ?? 0) === 0; ?>
                    <article class="notif-item<?= $belumDibaca ? ' is-unread' : '' ?>">
                        <div class="notif-icon">
                            <span class="material-symbols-outlined"><?= $ikonTipe((string) ($n['tipe'] ?? '')) ?></span>
                        </div>
                        <div class="notif-body">
                            <div class="notif-title">
                                <?= htmlspecialchars((string) ($n['judul'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                <?php if ($belumDibaca): ?><span class="notif-new">Baru</span><?php endif; ?>
                            </div>
                            <p class="notif-message"><?= htmlspecialchars((string) ($n['pesan'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                            <div class="notif-meta">
                                <?= htmlspecialchars($formatTanggal((string) ($n['created_at'] ?? ''))) ?>
                                <?php if (!empty($n['nomor_tiket'])): ?>
                                    &middot; <?= htmlspecialchars((string) $n['nomor_tiket'], ENT_QUOTES, 'UTF-8') ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if (!empty($n['nomor_tiket'])): ?>
                            <a class="notif-link"
                               href="<?= htmlspecialchars(BASE_URL . '/laporan?search=' . rawurlencode((string) $n['nomor_tiket']), ENT_QUOTES, 'UTF-8') ?>">
                                Lihat Tiket
                            </a>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </main>

<?php require BASE_PATH . '/components/layout/footer.php'; ?>
