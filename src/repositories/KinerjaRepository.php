<?php

/**
 * Query data tiket untuk dashboard Kinerja Layanan IT.
 */
class KinerjaRepository
{
    private mysqli $conn;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
    }

    /**
     * Ambil tiket dalam rentang tanggal laporan [start, endExclusive).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getTicketsForRange(string $start, string $endExclusive): array
    {
        $stmt = $this->conn->prepare(
            "SELECT lk.id,
                    lk.nomor_tiket,
                    lk.tanggal,
                    lk.created_at,
                    lk.waktu_kejadian,
                    lk.first_response_at,
                    lk.resolved_at,
                    lk.status_penanganan,
                    lk.prioritas,
                    lk.kategori,
                    lk.id_ruangan,
                    r.nama_ruangan,
                    lk.id_teknisi,
                    u.nama AS nama_teknisi,
                    lk.id_pelapor,
                    lk.rincian_kerusakan,
                    lk.tgl_kirim,
                    lk.kirim_status
             FROM laporan_kerusakan lk
             INNER JOIN ruangan r ON r.id = lk.id_ruangan
             LEFT JOIN users u ON u.id = lk.id_teknisi
             WHERE lk.tanggal >= ? AND lk.tanggal < ?
             ORDER BY lk.tanggal ASC, lk.id ASC"
        );
        $stmt->bind_param('ss', $start, $endExclusive);
        $stmt->execute();

        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        return array_map(static function (array $row): array {
            $row['id']         = (int) $row['id'];
            $row['id_ruangan'] = (int) $row['id_ruangan'];
            $row['id_teknisi'] = $row['id_teknisi'] !== null ? (int) $row['id_teknisi'] : null;
            $row['id_pelapor'] = $row['id_pelapor'] !== null ? (int) $row['id_pelapor'] : null;
            return $row;
        }, $rows);
    }
}
