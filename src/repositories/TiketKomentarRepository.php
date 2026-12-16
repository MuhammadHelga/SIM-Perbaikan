<?php

/**
 * Komentar/percakapan pada tiket (tanpa lampiran).
 */
class TiketKomentarRepository
{
    private mysqli $conn;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
    }

    /** @return array<int, array{id:int, user_id:int|null, actor_name:string, isi:string, created_at:string}> */
    public function getByLaporan(int $laporanId): array
    {
        $stmt = $this->conn->prepare(
            "SELECT id, user_id, actor_name, isi, created_at
             FROM tiket_komentar
             WHERE laporan_id = ?
             ORDER BY created_at ASC, id ASC"
        );
        $stmt->bind_param('i', $laporanId);
        $stmt->execute();

        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        return array_map(static function (array $row): array {
            return [
                'id'         => (int) $row['id'],
                'user_id'    => $row['user_id'] !== null ? (int) $row['user_id'] : null,
                'actor_name' => (string) $row['actor_name'],
                'isi'        => (string) $row['isi'],
                'created_at' => (string) $row['created_at'],
            ];
        }, $rows);
    }

    public function create(int $laporanId, ?int $userId, string $actorName, string $isi): bool
    {
        $stmt = $this->conn->prepare(
            'INSERT INTO tiket_komentar (laporan_id, user_id, actor_name, isi)
             VALUES (?, ?, ?, ?)'
        );
        $stmt->bind_param('iiss', $laporanId, $userId, $actorName, $isi);

        return $stmt->execute();
    }
}
