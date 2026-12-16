<?php

/**
 * Query rekap laporan selesai per ruangan.
 */
class RekapRuangRepository
{
    private mysqli $conn;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
    }

    /**
     * Rekap laporan status 'Selesai' per ruangan per bulan (satu tahun).
     * Semua ruangan tetap muncul walau tidak ada data (diisi 0).
     *
     * @return array<int, array{id:int, nama:string, bulan:int[], total:int}>
     */
    public function recapSelesaiByRuangan(int $tahun): array
    {
        $start = sprintf('%04d-01-01', $tahun);
        $end   = sprintf('%04d-01-01', $tahun + 1);

        $stmt = $this->conn->prepare(
            "SELECT r.id, r.nama_ruangan,
                    MONTH(lk.tanggal) AS bulan,
                    COUNT(lk.id) AS j
             FROM ruangan r
             LEFT JOIN laporan_kerusakan lk
                    ON lk.id_ruangan = r.id
                   AND lk.status_penanganan = 'Selesai'
                   AND lk.tanggal >= ? AND lk.tanggal < ?
             GROUP BY r.id, r.nama_ruangan, MONTH(lk.tanggal)
             ORDER BY r.nama_ruangan ASC"
        );
        $stmt->bind_param('ss', $start, $end);
        $stmt->execute();
        $res = $stmt->get_result();

        $index = [];
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];

            if (!isset($index[$id])) {
                $index[$id] = [
                    'id'    => $id,
                    'nama'  => $row['nama_ruangan'],
                    'bulan' => array_fill(1, 12, 0),
                    'total' => 0,
                ];
            }

            if ($row['bulan'] !== null) {
                $j = (int) $row['j'];
                $index[$id]['bulan'][(int) $row['bulan']] = $j;
                $index[$id]['total'] += $j;
            }
        }

        return array_values($index);
    }
}
