<?php

/**
 * Riwayat/audit perubahan laporan kerusakan.
 */
class LaporanHistoryRepository
{
    private mysqli $conn;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
    }

    public function recordHistory(
        int $reportId,
        ?int $userId,
        string $actorName,
        string $action,
        string $detail,
        ?string $statusLama = null,
        ?string $statusBaru = null
    ): bool {
        $stmt = $this->conn->prepare(
            "INSERT INTO laporan_riwayat
                (laporan_id, user_id, actor_name, aksi, detail, status_lama, status_baru)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param(
            "iisssss",
            $reportId,
            $userId,
            $actorName,
            $action,
            $detail,
            $statusLama,
            $statusBaru
        );

        return $stmt->execute();
    }

    /** @return array<int, array{aksi:string, detail:string, actor_name:string, created_at:string}> */
    public function getHistory(int $reportId): array
    {
        $stmt = $this->conn->prepare(
            "SELECT aksi, detail, actor_name, created_at
             FROM laporan_riwayat
             WHERE laporan_id = ?
             ORDER BY created_at DESC, id DESC"
        );
        $stmt->bind_param("i", $reportId);
        $stmt->execute();

        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}
