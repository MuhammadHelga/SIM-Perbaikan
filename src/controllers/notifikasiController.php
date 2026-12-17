<?php

/**
 * Controller halaman notifikasi in-app milik user yang login.
 */
class notifikasiController
{
    private NotifikasiRepository $notifikasi;

    public function __construct(mysqli $conn)
    {
        $this->notifikasi = new NotifikasiRepository($conn);
    }

    public function index(): void
    {
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $notifikasiList = $userId > 0 ? $this->notifikasi->getForUser($userId) : [];
        $unreadCount = $userId > 0 ? $this->notifikasi->countUnread($userId) : 0;

        require __DIR__ . '/../views/notifikasi/screens/NotifikasiView.php';
    }

    public function tandaiSemuaDibaca(string $basePath): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrfValid()) {
            flash('error', 'Permintaan tidak valid. Silakan coba lagi.');
            redirect($basePath . '/notifikasi');
        }

        $userId = (int) ($_SESSION['user_id'] ?? 0);
        if ($userId > 0) {
            $this->notifikasi->markAllRead($userId);
        }

        flash('success', 'Semua notifikasi ditandai sudah dibaca.');
        redirect($basePath . '/notifikasi');
    }
}
