<?php

/**
 * Notifikasi in-app per user untuk aktivitas tiket.
 */
class NotifikasiRepository
{
    private mysqli $conn;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
    }

    public function create(int $userId, ?int $laporanId, string $tipe, string $judul, string $pesan): bool
    {
        $stmt = $this->conn->prepare(
            'INSERT INTO notifikasi (user_id, laporan_id, tipe, judul, pesan)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->bind_param('iisss', $userId, $laporanId, $tipe, $judul, $pesan);

        return $stmt->execute();
    }

    /** @return array<int, array{id:int, laporan_id:int|null, nomor_tiket:string|null, tipe:string, judul:string, pesan:string, is_read:int, created_at:string}> */
    public function getForUser(int $userId, int $limit = 50): array
    {
        $stmt = $this->conn->prepare(
            'SELECT n.id, n.laporan_id, n.tipe, n.judul, n.pesan, n.is_read, n.created_at,
                    lk.nomor_tiket
             FROM notifikasi n
             LEFT JOIN laporan_kerusakan lk ON lk.id = n.laporan_id
             WHERE n.user_id = ?
             ORDER BY n.created_at DESC, n.id DESC
             LIMIT ?'
        );
        $stmt->bind_param('ii', $userId, $limit);
        $stmt->execute();

        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        return array_map(static function (array $row): array {
            return [
                'id'           => (int) $row['id'],
                'laporan_id'   => $row['laporan_id'] !== null ? (int) $row['laporan_id'] : null,
                'nomor_tiket'  => $row['nomor_tiket'] !== null ? (string) $row['nomor_tiket'] : null,
                'tipe'         => (string) $row['tipe'],
                'judul'        => (string) $row['judul'],
                'pesan'        => (string) $row['pesan'],
                'is_read'      => (int) $row['is_read'],
                'created_at'   => (string) $row['created_at'],
            ];
        }, $rows);
    }

    public function countUnread(int $userId): int
    {
        $stmt = $this->conn->prepare('SELECT COUNT(*) AS j FROM notifikasi WHERE user_id = ? AND is_read = 0');
        $stmt->bind_param('i', $userId);
        $stmt->execute();

        return (int) $stmt->get_result()->fetch_assoc()['j'];
    }

    public function markAllRead(int $userId): bool
    {
        $stmt = $this->conn->prepare(
            'UPDATE notifikasi SET is_read = 1, read_at = NOW() WHERE user_id = ? AND is_read = 0'
        );
        $stmt->bind_param('i', $userId);

        return $stmt->execute();
    }

    /**
     * ID user dengan role tertentu (untuk penerima notifikasi tiket baru/komentar).
     *
     * @param string[] $roles
     * @return int[]
     */
    public function userIdsByRoles(array $roles): array
    {
        $roles = array_values(array_intersect($roles, ['admin', 'teknisi', 'kabag', 'pelapor']));
        if (!$roles) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($roles), '?'));
        $types = str_repeat('s', count($roles));
        $stmt = $this->conn->prepare("SELECT id FROM users WHERE role IN ({$placeholders})");
        $stmt->bind_param($types, ...$roles);
        $stmt->execute();

        $res = $stmt->get_result();
        $ids = [];
        while ($row = $res->fetch_assoc()) {
            $ids[] = (int) $row['id'];
        }

        return $ids;
    }
}
