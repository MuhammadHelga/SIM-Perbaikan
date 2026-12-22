<?php

/**
 * Query agregat/statistik laporan kerusakan untuk dashboard dan rekap.
 */
class StatistikRepository
{
    private mysqli $conn;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
    }

    /**
     * Bangun klausa periode berbasis rentang tanggal (ramah index idx_lap_tanggal).
     * Contoh: tahun=2026 -> " AND tanggal >= ? AND tanggal < ?" (2026-01-01 .. 2027-01-01).
     * Mengisi $types & $params untuk bind_param.
     */
    private function periodeClause(?int $tahun, ?int $bulan, array &$types, array &$params): string
    {
        if ($tahun === null) {
            if ($bulan === null) {
                return '';
            }

            // Bulan tanpa tahun tidak bisa jadi rentang tanggal.
            $types[]  = 'i';
            $params[] = $bulan;
            return ' AND MONTH(tanggal) = ?';
        }

        $start = sprintf('%04d-%02d-01', $tahun, $bulan ?? 1);
        $end   = $bulan === null
            ? sprintf('%04d-01-01', $tahun + 1)
            : date('Y-m-d', strtotime($start . ' +1 month'));

        $types[]  = 's';
        $params[] = $start;
        $types[]  = 's';
        $params[] = $end;

        return ' AND tanggal >= ? AND tanggal < ?';
    }

    private function countWhere(string $where, ?int $tahun, ?int $bulan): int
    {
        $types  = [];
        $params = [];
        $sql = "SELECT COUNT(*) AS j FROM laporan_kerusakan WHERE 1=1 " . $where
             . $this->periodeClause($tahun, $bulan, $types, $params);

        $stmt = $this->conn->prepare($sql);
        if ($types) {
            $stmt->bind_param(implode('', $types), ...$params);
        }
        $stmt->execute();
        return (int) $stmt->get_result()->fetch_assoc()['j'];
    }

    public function countAll(?int $tahun = null, ?int $bulan = null): int
    {
        return $this->countWhere('', $tahun, $bulan);
    }

    public function countDalamPenanganan(?int $tahun = null, ?int $bulan = null): int
    {
        return $this->countWhere("AND status_penanganan IN ('Pending','Proses')", $tahun, $bulan);
    }

    public function countSelesai(?int $tahun = null, ?int $bulan = null): int
    {
        return $this->countWhere("AND status_penanganan = 'Selesai'", $tahun, $bulan);
    }

    public function countPending(?int $tahun = null, ?int $bulan = null): int
    {
        return $this->countWhere("AND status_penanganan = 'Pending'", $tahun, $bulan);
    }

    public function countPeriode(int $tahun, ?int $bulan = null): int
    {
        $types  = [];
        $params = [];
        $sql = "SELECT COUNT(*) AS j FROM laporan_kerusakan WHERE 1=1"
             . $this->periodeClause($tahun, $bulan, $types, $params);

        $stmt = $this->conn->prepare($sql);
        if ($types) {
            $stmt->bind_param(implode('', $types), ...$params);
        }
        $stmt->execute();

        return (int) $stmt->get_result()->fetch_assoc()['j'];
    }

    /**
     * Rekap jumlah laporan per bulan dalam satu tahun, dipisah per status.
     * @return array{masuk:int[], selesai:int[], pending:int[], proses:int[]} indeks 1..12
     */
    public function monthlyRecap(int $tahun): array
    {
        $masuk   = array_fill(1, 12, 0);
        $selesai = array_fill(1, 12, 0);
        $pending = array_fill(1, 12, 0);
        $proses  = array_fill(1, 12, 0);

        $types  = [];
        $params = [];
        $where  = $this->periodeClause($tahun, null, $types, $params);

        $stmt = $this->conn->prepare(
            "SELECT MONTH(tanggal) AS bulan, status_penanganan AS status, COUNT(*) AS j
             FROM laporan_kerusakan
             WHERE 1=1" . $where . "
             GROUP BY MONTH(tanggal), status_penanganan"
        );
        if ($types) {
            $stmt->bind_param(implode('', $types), ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $bulan  = (int) $row['bulan'];
            $jumlah = (int) $row['j'];

            $masuk[$bulan] += $jumlah;
            if ($row['status'] === 'Selesai') {
                $selesai[$bulan] += $jumlah;
            } elseif ($row['status'] === 'Proses') {
                $proses[$bulan] += $jumlah;
            } else {
                $pending[$bulan] += $jumlah;
            }
        }

        return ['masuk' => $masuk, 'selesai' => $selesai, 'pending' => $pending, 'proses' => $proses];
    }

    /**
     * Jumlah laporan per barang, urut terbanyak.
     * Dapat dibatasi periode (tahun/bulan) agar cocok dengan label grafik.
     * @return array<int, array{nama:string, jumlah:int}>
     */
    public function countByBarang(?int $tahun = null, ?int $bulan = null): array
    {
        $types  = [];
        $params = [];
        $where  = $this->periodeClause($tahun, $bulan, $types, $params);

        $stmt = $this->conn->prepare(
            "SELECT COALESCE(b.nama_barang, 'Non-Perangkat') AS nama, COUNT(*) AS jumlah
             FROM laporan_kerusakan lk
             LEFT JOIN barang b ON lk.id_barang = b.id
             WHERE 1=1" . $where . "
             GROUP BY lk.id_barang, b.nama_barang
             ORDER BY jumlah DESC"
        );

        if ($types) {
            $stmt->bind_param(implode('', $types), ...$params);
        }
        $stmt->execute();

        $out = [];
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $out[] = ['nama' => $row['nama'], 'jumlah' => (int) $row['jumlah']];
        }
        return $out;
    }

    /**
     * Rekap jumlah laporan per barang untuk setiap bulan dalam satu tahun.
     * @return array<int, array{nama:string, bulanan:int[]}>
     */
    public function monthlyByBarang(int $tahun): array
    {
        $barang = [];
        $types  = [];
        $params = [];
        $where  = $this->periodeClause($tahun, null, $types, $params);

        $stmt = $this->conn->prepare(
            "SELECT COALESCE(b.id, 0) AS id, COALESCE(b.nama_barang, 'Non-Perangkat') AS nama,
                    MONTH(lk.tanggal) AS bulan, COUNT(*) AS jumlah
             FROM laporan_kerusakan lk
             LEFT JOIN barang b ON lk.id_barang = b.id
             WHERE 1=1" . $where . "
             GROUP BY COALESCE(b.id, 0), COALESCE(b.nama_barang, 'Non-Perangkat'), MONTH(lk.tanggal)"
        );
        if ($types) {
            $stmt->bind_param(implode('', $types), ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            if (!isset($barang[$id])) {
                $barang[$id] = [
                    'nama' => $row['nama'],
                    'bulanan' => array_fill(1, 12, 0),
                    'total' => 0,
                ];
            }

            $jumlah = (int) $row['jumlah'];
            $barang[$id]['bulanan'][(int) $row['bulan']] = $jumlah;
            $barang[$id]['total'] += $jumlah;
        }

        usort($barang, static function (array $a, array $b): int {
            return $b['total'] <=> $a['total'];
        });

        return array_map(static function (array $item): array {
            return ['nama' => $item['nama'], 'bulanan' => $item['bulanan']];
        }, $barang);
    }

    /**
     * Jumlah laporan per jenis barang untuk setiap tahun (lintas tahun).
     *
     * @param int[] $tahun daftar tahun yang ditampilkan, mis. [2024, 2025, 2026]
     * @return array{tahun:int[], barang:array<int,array{nama:string, tahunan:int[]}>, total:int[]}
     */
    public function countByBarangPerTahun(array $tahun): array
    {
        $tahun = array_values(array_unique(array_map('intval', $tahun)));
        sort($tahun);

        if (!$tahun) {
            return ['tahun' => [], 'barang' => [], 'total' => []];
        }

        $start = sprintf('%04d-01-01', $tahun[0]);
        $end   = sprintf('%04d-01-01', $tahun[count($tahun) - 1] + 1);

        $stmt = $this->conn->prepare(
            "SELECT YEAR(lk.tanggal) AS tahun, COALESCE(b.id, 0) AS id,
                    COALESCE(b.nama_barang, 'Non-Perangkat') AS nama, COUNT(*) AS jumlah
             FROM laporan_kerusakan lk
             LEFT JOIN barang b ON lk.id_barang = b.id
             WHERE lk.tanggal >= ? AND lk.tanggal < ?
             GROUP BY YEAR(lk.tanggal), COALESCE(b.id, 0), COALESCE(b.nama_barang, 'Non-Perangkat')"
        );
        $stmt->bind_param("ss", $start, $end);
        $stmt->execute();
        $res = $stmt->get_result();

        $posisi = array_flip($tahun); // tahun => indeks kolom
        $jumlah = count($tahun);
        $barang = []; // id => ['nama' => string, 'tahunan' => int[], 'total' => int]

        while ($row = $res->fetch_assoc()) {
            $th = (int) $row['tahun'];
            if (!isset($posisi[$th])) {
                continue;
            }

            $id = (int) $row['id'];
            if (!isset($barang[$id])) {
                $barang[$id] = [
                    'nama'    => $row['nama'],
                    'tahunan' => array_fill(0, $jumlah, 0),
                    'total'   => 0,
                ];
            }

            $j = (int) $row['jumlah'];
            $barang[$id]['tahunan'][$posisi[$th]] += $j;
            $barang[$id]['total'] += $j;
        }

        // Terbanyak lebih dulu agar warna/urutan garis konsisten.
        uasort($barang, static function (array $a, array $b): int {
            return $b['total'] <=> $a['total'];
        });

        $total = array_fill(0, $jumlah, 0);
        $out   = [];
        foreach ($barang as $item) {
            $out[] = ['nama' => $item['nama'], 'tahunan' => $item['tahunan']];
            foreach ($item['tahunan'] as $i => $j) {
                $total[$i] += $j;
            }
        }

        return ['tahun' => $tahun, 'barang' => $out, 'total' => $total];
    }

    /**
     * Daftar tahun yang punya data laporan (+ tahun berjalan), urut menurun.
     * @return int[]
     */
    public function tahunTersedia(): array
    {
        $years = [];
        $res = $this->conn->query(
            "SELECT DISTINCT YEAR(tanggal) AS th FROM laporan_kerusakan
             UNION
             SELECT DISTINCT YEAR(tgl_kirim) AS th FROM laporan_kerusakan WHERE tgl_kirim IS NOT NULL
             ORDER BY th DESC"
        );
        while ($row = $res->fetch_assoc()) {
            $years[] = (int) $row['th'];
        }

        $now = (int) date('Y');
        if (!in_array($now, $years, true)) {
            $years[] = $now;
        }

        $years = array_values(array_unique($years));
        rsort($years);

        return $years;
    }

    /**
     * Rata-rata durasi penyelesaian (hari) laporan yang ditangani internal.
     *
     * Cakupan: status 'Selesai' dan tidak dikirim ke vendor (tgl_kirim IS NULL).
     * Titik mulai  = waktu_kejadian, fallback created_at.
     * Waktu selesai = riwayat dengan status_baru = 'Selesai' (termasuk laporan
     *                 yang lahir berstatus 'Selesai'). Laporan tanpa baris
     *                 riwayat yang sesuai dilewati (mode ketat).
     *
     * @return array{days: float|null, count: int}
     */
    public function avgServiceDurationDays(?int $tahun = null): array
    {
        $types  = [];
        $params = [];
        $where  = $this->periodeClause($tahun, null, $types, $params);

        $stmt = $this->conn->prepare(
            "SELECT AVG(GREATEST(0, TIMESTAMPDIFF(HOUR,
                        COALESCE(lk.waktu_kejadian, lk.created_at), h.finish_at)) / 24) AS avg_days,
                    COUNT(*) AS n
             FROM laporan_kerusakan lk
             INNER JOIN (
                 SELECT laporan_id, MIN(created_at) AS finish_at
                 FROM laporan_riwayat
                 WHERE status_baru = 'Selesai'
                 GROUP BY laporan_id
             ) h ON h.laporan_id = lk.id
             WHERE lk.status_penanganan = 'Selesai'
               AND lk.tgl_kirim IS NULL
               AND h.finish_at IS NOT NULL"
            . $where
        );

        if ($types !== '') {
            $stmt->bind_param(implode('', $types), ...$params);
        }
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        $avg = $row['avg_days'] ?? null;

        return [
            'days'  => $avg === null ? null : (float) $avg,
            'count' => (int) ($row['n'] ?? 0),
        ];
    }

    /**
     * Rekap bulanan pengiriman perangkat ke vendor per kategori barang aktif.
     * Kolom mengikuti master kategori_barang (urutan ASC, id ASC); kategori
     * nonaktif yang masih memiliki data historis tetap ditambahkan agar tidak hilang.
     *
     * @return array{
     *     columns: array<int, array{id:int, nama:string}>,
     *     rows: array<int, array{bulan:int, nama:string, counts:array<int,int>, total:int, persen:float, rank:int}>,
     *     totals: array{by_category:array<int,int>, total:int}
     * }
     */
    public function monthlyKirimVendor(int $tahun): array
    {
        $namaBulan = [
            1 => 'JANUARI', 2 => 'FEBRUARI', 3 => 'MARET', 4 => 'APRIL',
            5 => 'MEI', 6 => 'JUNI', 7 => 'JULI', 8 => 'AGUSTUS',
            9 => 'SEPTEMBER', 10 => 'OKTOBER', 11 => 'NOVEMBER', 12 => 'DESEMBER',
        ];

        $start = sprintf('%04d-01-01', $tahun);
        $end   = sprintf('%04d-01-01', $tahun + 1);

        // Kolom mengikuti master kategori barang yang aktif.
        $columns = [];
        $resKategori = $this->conn->query(
            'SELECT id, nama FROM kategori_barang WHERE aktif = 1 ORDER BY urutan ASC, id ASC'
        );
        if ($resKategori) {
            while ($kat = $resKategori->fetch_assoc()) {
                $columns[(int) $kat['id']] = (string) $kat['nama'];
            }
        }

        $stmt = $this->conn->prepare(
            "SELECT MONTH(COALESCE(lk.tgl_kirim, lk.tanggal)) AS bulan,
                    kb.id AS id_kategori,
                    kb.nama AS nama_kategori,
                    COUNT(*) AS jumlah
             FROM laporan_kerusakan lk
             LEFT JOIN barang b ON lk.id_barang = b.id
             LEFT JOIN kategori_barang kb ON kb.id = b.id_kategori
             WHERE (lk.kirim_status IN ('dikirim', 'diterima') OR lk.tgl_kirim IS NOT NULL)
               AND COALESCE(lk.tgl_kirim, lk.tanggal) >= ?
               AND COALESCE(lk.tgl_kirim, lk.tanggal) < ?
             GROUP BY MONTH(COALESCE(lk.tgl_kirim, lk.tanggal)), kb.id, kb.nama"
        );
        $stmt->bind_param('ss', $start, $end);
        $stmt->execute();
        $res = $stmt->get_result();

        $monthCounts = [];
        $totalsByCategory = [];
        $grandTotal = 0;

        while ($row = $res->fetch_assoc()) {
            $bulan = (int) $row['bulan'];
            if ($bulan < 1 || $bulan > 12) {
                continue;
            }
            $jumlah = (int) $row['jumlah'];
            $idKategori = $row['id_kategori'] !== null ? (int) $row['id_kategori'] : 0;
            $namaKategori = trim((string) ($row['nama_kategori'] ?? ''));

            if ($idKategori <= 0) {
                $idKategori = 0;
                if (!isset($columns[0])) {
                    $columns[0] = 'Tanpa Kategori';
                }
            } elseif (!isset($columns[$idKategori])) {
                // Kategori nonaktif/terhapus yang masih punya data historis.
                $columns[$idKategori] = $namaKategori !== '' ? $namaKategori : 'Kategori #' . $idKategori;
            }

            $monthCounts[$bulan][$idKategori] = ($monthCounts[$bulan][$idKategori] ?? 0) + $jumlah;
            $totalsByCategory[$idKategori] = ($totalsByCategory[$idKategori] ?? 0) + $jumlah;
            $grandTotal += $jumlah;
        }

        $buckets = [];
        for ($b = 1; $b <= 12; $b++) {
            $counts = $monthCounts[$b] ?? [];
            $buckets[$b] = [
                'bulan'  => $b,
                'nama'   => $namaBulan[$b],
                'counts' => $counts,
                'total'  => array_sum($counts),
                'persen' => 0.0,
                'rank'   => 0,
            ];
        }

        $distinctTotals = [];
        foreach ($buckets as $item) {
            if ($item['total'] > 0) {
                $distinctTotals[] = $item['total'];
            }
        }
        $distinctTotals = array_values(array_unique($distinctTotals));
        rsort($distinctTotals);

        foreach ($buckets as &$item) {
            $item['persen'] = $grandTotal > 0 ? ($item['total'] / $grandTotal * 100.0) : 0.0;
            if ($item['total'] > 0) {
                $rankIndex = array_search($item['total'], $distinctTotals, true);
                if ($rankIndex !== false && $rankIndex < 3) {
                    $item['rank'] = $rankIndex + 1;
                }
            }
        }
        unset($item);

        $columnList = [];
        foreach ($columns as $id => $nama) {
            $columnList[] = ['id' => (int) $id, 'nama' => $nama];
        }

        return [
            'columns' => $columnList,
            'rows'    => array_values($buckets),
            'totals'  => [
                'by_category' => $totalsByCategory,
                'total'       => $grandTotal,
            ],
        ];
    }
}
