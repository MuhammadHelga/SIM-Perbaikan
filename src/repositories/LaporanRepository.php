<?php

/**
 * Akses data laporan kerusakan: listing/filter, CRUD, status kirim/terima.
 * Tidak mengurus surat, riwayat, atau agregat statistik.
 */
class LaporanRepository
{
    private mysqli $conn;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
    }

    /**
     * Bangun klausa WHERE + tipe/param untuk filter listing laporan.
     *
     * @param array{periode?:string, status?:string, search?:string, acc?:string} $filters
     * @return array{0:string, 1:string, 2:array<int,mixed>} [whereSql, types, params]
     */
    private function buildFilters(array $filters): array
    {
        $where  = ' WHERE 1=1';
        $types  = '';
        $params = [];

        // Periode 'YYYY-MM' -> rentang tanggal (ramah index idx_lap_tanggal).
        $periode = (string) ($filters['periode'] ?? '');
        if ($periode !== '' && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode) === 1) {
            $start = $periode . '-01';
            $end   = date('Y-m-d', strtotime($start . ' +1 month'));

            $where   .= ' AND lk.tanggal >= ? AND lk.tanggal < ?';
            $types   .= 'ss';
            $params[] = $start;
            $params[] = $end;
        }

        $status = (string) ($filters['status'] ?? '');
        if ($status !== '') {
            $where   .= ' AND lk.status_penanganan = ?';
            $types   .= 's';
            $params[] = $status;
        }

        $search = (string) ($filters['search'] ?? '');
        if ($search !== '') {
            // Netralkan wildcard LIKE agar dicari sebagai teks biasa.
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';

            $where .= ' AND (r.nama_ruangan LIKE ? OR lk.jenis_poli LIKE ? OR b.nama_barang LIKE ?'
                    . ' OR lk.rincian_kerusakan LIKE ? OR lk.serial_number LIKE ?'
                    . ' OR lk.nomor_tiket LIKE ? OR lk.kategori LIKE ?)';
            $types .= 'sssssss';
            for ($i = 0; $i < 7; $i++) {
                $params[] = $like;
            }
        }

        $kategori = (string) ($filters['kategori'] ?? '');
        if ($kategori !== '') {
            $where   .= ' AND lk.kategori = ?';
            $types   .= 's';
            $params[] = $kategori;
        }

        $teknisi = (int) ($filters['teknisi'] ?? 0);
        if ($teknisi > 0) {
            $where   .= ' AND lk.id_teknisi = ?';
            $types   .= 'i';
            $params[] = $teknisi;
        }

        // Batas unit untuk role pelapor (server-side scoping).
        if (array_key_exists('unit_scope', $filters)) {
            $where   .= ' AND lk.id_ruangan = ?';
            $types   .= 'i';
            $params[] = (int) $filters['unit_scope'];
        }

        // Riwayat laporan untuk satu aset fisik.
        $idAset = (int) ($filters['id_aset'] ?? 0);
        if ($idAset > 0) {
            $where   .= ' AND lk.id_aset = ?';
            $types   .= 'i';
            $params[] = $idAset;
        }

        // Filter status ACC surat (untuk panel kabag) — hanya tiket Hardware.
        $acc = (string) ($filters['acc'] ?? '');
        if ($acc === 'menunggu' || $acc === 'diacc') {
            $where   .= " AND lk.kategori = 'Hardware' AND s.acc_status = ?";
            $types   .= 's';
            $params[] = $acc;
            if ($acc === 'menunggu') {
                $where .= " AND lk.kirim_status IN ('dikirim', 'diterima')";
            }
        }

        return [$where, $types, $params];
    }

    /**
     * SELECT dasar untuk listing laporan (tanpa WHERE/ORDER).
     */
    private function listingSelect(): string
    {
        return "SELECT
                    lk.id,
                    lk.nomor_tiket,
                    lk.kategori,
                    lk.tanggal,
                    lk.waktu_kejadian,
                    lk.first_response_at,
                    lk.resolved_at,
                    lk.created_at,
                    r.nama_ruangan       AS urusan,
                    lk.jenis_poli,
                    b.nama_barang        AS barang,
                    b.id                 AS barang_id,
                    lk.id_aset,
                    lk.tipe_barang,
                    lk.serial_number,
                    lk.rincian_kerusakan AS kerusakan,
                    lk.uraian_kegiatan   AS uraian,
                    lk.status_penanganan,
                    lk.prioritas,
                    lk.kirim_status,
                    lk.tgl_kirim,
                    lk.tgl_terima,
                    lk.id_pelapor,
                    lk.id_teknisi,
                    pl.nama            AS nama_pelapor_tiket,
                    tk.nama            AS nama_teknisi,
                    s.verify_uid,
                    s.nama_pelapor,
                    s.jabatan_pelapor,
                    s.keterangan_tambahan,
                    s.jenis_pekerjaan,
                    s.tindak_lanjut,
                    s.nomor_surat,
                    s.tgl_surat,
                    s.acc_status,
                    s.acc_oleh,
                    s.tgl_acc,
                    u.nama             AS nama_kabag,
                    u.jabatan          AS jabatan_kabag,
                    u.username         AS username_kabag,
                    CASE WHEN lk.status_penanganan = 'Selesai' THEN 'selesai' ELSE 'pending' END AS hasil
                FROM laporan_kerusakan lk
                LEFT JOIN barang  b ON lk.id_barang  = b.id
                INNER JOIN ruangan r ON lk.id_ruangan = r.id
                LEFT JOIN surat_kerusakan s ON s.id_laporan = lk.id
                LEFT JOIN users u ON u.id = s.acc_oleh
                LEFT JOIN users pl ON pl.id = lk.id_pelapor
                LEFT JOIN users tk ON tk.id = lk.id_teknisi";
    }

    /**
     * Ambil satu halaman laporan sesuai filter (LIMIT/OFFSET).
     *
     * @param array{periode?:string, status?:string, search?:string, acc?:string} $filters
     * @return array<int, array<string,mixed>>
     */
    public function getListing(array $filters, int $limit, int $offset): array
    {
        [$where, $types, $params] = $this->buildFilters($filters);

        $sql = $this->listingSelect()
             . $where
             . " ORDER BY lk.tanggal DESC, lk.id DESC LIMIT ? OFFSET ?";

        $types   .= 'ii';
        $params[] = $limit;
        $params[] = $offset;

        $stmt = $this->conn->prepare($sql);
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();

        $rows = array_map([$this, 'attachVerifyToken'], $stmt->get_result()->fetch_all(MYSQLI_ASSOC));

        return $this->attachSeringRusak($rows);
    }

    /**
     * Semua baris sesuai filter, tanpa LIMIT — dipakai untuk cetak rekap/export.
     *
     * @param array{periode?:string, status?:string, search?:string, acc?:string} $filters
     * @return array<int, array<string,mixed>>
     */
    public function getAllFiltered(array $filters): array
    {
        [$where, $types, $params] = $this->buildFilters($filters);

        $sql = $this->listingSelect()
             . $where
             . " ORDER BY lk.tanggal DESC, lk.id DESC";

        $stmt = $this->conn->prepare($sql);
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();

        $rows = array_map([$this, 'attachVerifyToken'], $stmt->get_result()->fetch_all(MYSQLI_ASSOC));

        return $this->attachSeringRusak($rows);
    }

    /**
     * Peta id_aset => jumlah laporan dalam N hari terakhir untuk aset yang
     * jumlahnya mencapai ambang "sering rusak".
     *
     * @return array<int,int>
     */
    private function seringRusakMap(): array
    {
        $hari = defined('SERING_RUSAK_HARI') ? (int) SERING_RUSAK_HARI : 90;
        $min  = defined('SERING_RUSAK_MIN') ? (int) SERING_RUSAK_MIN : 3;
        $hari = max(1, $hari);
        $min  = max(1, $min);

        $sql = "SELECT id_aset, COUNT(*) AS jumlah
                FROM laporan_kerusakan
                WHERE id_aset IS NOT NULL
                  AND tanggal >= DATE_SUB(CURDATE(), INTERVAL {$hari} DAY)
                GROUP BY id_aset
                HAVING COUNT(*) >= {$min}";

        $res = $this->conn->query($sql);
        $map = [];
        while ($row = $res->fetch_assoc()) {
            $map[(int) $row['id_aset']] = (int) $row['jumlah'];
        }

        return $map;
    }

    /**
     * Lengkapi baris listing dengan indikator "sering rusak" (per aset fisik).
     *
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    private function attachSeringRusak(array $rows): array
    {
        if (!$rows) {
            return $rows;
        }

        $map = $this->seringRusakMap();

        foreach ($rows as &$row) {
            $idAset = (int) ($row['id_aset'] ?? 0);
            $row['sering_rusak'] = $idAset > 0 && isset($map[$idAset]);
            $row['kerusakan_90h'] = $idAset > 0 ? ($map[$idAset] ?? 0) : 0;
        }
        unset($row);

        return $rows;
    }

    /**
     * Hitung jumlah baris sesuai filter (untuk paginasi).
     *
     * @param array{periode?:string, status?:string, search?:string, acc?:string} $filters
     */
    public function countFiltered(array $filters): int
    {
        [$where, $types, $params] = $this->buildFilters($filters);

        $sql = "SELECT COUNT(*) AS j
                FROM laporan_kerusakan lk
                LEFT JOIN barang  b ON lk.id_barang  = b.id
                INNER JOIN ruangan r ON lk.id_ruangan = r.id
                LEFT JOIN surat_kerusakan s ON s.id_laporan = lk.id"
                . $where;

        $stmt = $this->conn->prepare($sql);
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();

        return (int) $stmt->get_result()->fetch_assoc()['j'];
    }

    /**
     * Statistik kartu, hanya dibatasi periode (bukan status/cari).
     *
     * @return array{total:int, pending:int, selesai:int}
     */
    public function statsByPeriode(string $periode, ?int $unitScope = null): array
    {
        $filters = ['periode' => $periode];
        if ($unitScope !== null) {
            $filters['unit_scope'] = $unitScope;
        }
        [$where, $types, $params] = $this->buildFilters($filters);

        $sql = "SELECT
                    COUNT(*) AS total,
                    SUM(CASE WHEN status_penanganan = 'Pending' THEN 1 ELSE 0 END) AS pending,
                    SUM(CASE WHEN status_penanganan = 'Selesai' THEN 1 ELSE 0 END) AS selesai
                FROM laporan_kerusakan lk"
                . $where;

        $stmt = $this->conn->prepare($sql);
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();

        $row     = $stmt->get_result()->fetch_assoc();
        $total   = (int) $row['total'];
        $pending = (int) $row['pending'];
        $selesai = (int) $row['selesai'];

        return [
            'total'   => $total,
            'pending' => $pending,
            'selesai' => $selesai,
        ];
    }

    /**
     * Ringkasan laporan untuk satu aset (KPI halaman detail aset).
     *
     * @return array{total:int, pending:int, proses:int, selesai:int, terakhir_90h:int, sering_rusak:bool, terakhir_tanggal:string|null}
     */
    public function getAsetSummary(int $asetId): array
    {
        $hari = defined('SERING_RUSAK_HARI') ? max(1, (int) SERING_RUSAK_HARI) : 90;
        $min  = defined('SERING_RUSAK_MIN') ? max(1, (int) SERING_RUSAK_MIN) : 3;

        $stmt = $this->conn->prepare(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status_penanganan = 'Pending' THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN status_penanganan = 'Proses' THEN 1 ELSE 0 END) AS proses,
                SUM(CASE WHEN status_penanganan = 'Selesai' THEN 1 ELSE 0 END) AS selesai,
                SUM(CASE WHEN tanggal >= DATE_SUB(CURDATE(), INTERVAL {$hari} DAY) THEN 1 ELSE 0 END) AS terakhir_90h,
                MAX(tanggal) AS terakhir_tanggal
             FROM laporan_kerusakan
             WHERE id_aset = ?"
        );
        $stmt->bind_param('i', $asetId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        $recent = (int) ($row['terakhir_90h'] ?? 0);

        return [
            'total'            => (int) ($row['total'] ?? 0),
            'pending'          => (int) ($row['pending'] ?? 0),
            'proses'           => (int) ($row['proses'] ?? 0),
            'selesai'          => (int) ($row['selesai'] ?? 0),
            'terakhir_90h'     => $recent,
            'sering_rusak'     => $recent >= $min,
            'terakhir_tanggal' => isset($row['terakhir_tanggal']) ? (string) $row['terakhir_tanggal'] : null,
        ];
    }

    // READ BY ID
    public function getById($id)
    {
        $stmt = $this->conn->prepare(
            "SELECT
                lk.*,
                b.nama_barang        AS barang,
                r.nama_ruangan       AS urusan,
                pl.nama            AS nama_pelapor_tiket,
                tk.nama            AS nama_teknisi,
                s.verify_uid,
                s.nama_pelapor,
                s.jabatan_pelapor,
                s.keterangan_tambahan,
                s.jenis_pekerjaan,
                s.tindak_lanjut,
                s.nomor_surat,
                s.tgl_surat,
                s.acc_status,
                s.acc_oleh,
                s.tgl_acc,
                u.nama             AS nama_kabag,
                u.jabatan          AS jabatan_kabag,
                u.username         AS username_kabag,
                CASE WHEN lk.status_penanganan = 'Selesai' THEN 'selesai' ELSE 'pending' END AS hasil
             FROM laporan_kerusakan lk
             LEFT JOIN barang  b ON lk.id_barang  = b.id
             INNER JOIN ruangan r ON lk.id_ruangan = r.id
             LEFT JOIN surat_kerusakan s ON s.id_laporan = lk.id
             LEFT JOIN users u ON u.id = s.acc_oleh
             LEFT JOIN users pl ON pl.id = lk.id_pelapor
             LEFT JOIN users tk ON tk.id = lk.id_teknisi
             WHERE lk.id = ?"
        );

        $stmt->bind_param("i", $id);
        $stmt->execute();

        $row = $stmt->get_result()->fetch_assoc();
        return $row ? $this->attachVerifyToken($row) : null;
    }

    // CREATE (baris laporan saja; pembuatan surat diurus workflow/surat)
    public function create(
        $id_barang,
        $id_ruangan,
        $jenis_poli,
        $tanggal,
        $waktu_kejadian,
        $serial_number,
        $rincian_kerusakan,
        $uraian_kegiatan,
        $status_penanganan,
        $prioritas = 'Sedang',
        $id_user = null,
        $tipe_barang = null,
        $id_aset = null,
        $kategori = 'Hardware',
        $id_pelapor = null
    ) {
        $id_barang = ($id_barang !== null && (int) $id_barang > 0) ? (int) $id_barang : null;
        $id_aset = ($id_aset !== null && (int) $id_aset > 0) ? (int) $id_aset : null;
        $tipe_barang = $tipe_barang !== null && $tipe_barang !== '' ? $tipe_barang : null;
        $kategori = ($kategori !== null && trim((string) $kategori) !== '') ? trim((string) $kategori) : 'Hardware';
        $id_pelapor = ($id_pelapor !== null && (int) $id_pelapor > 0) ? (int) $id_pelapor : null;

        $stmt = $this->conn->prepare(
            "INSERT INTO laporan_kerusakan
            (
                id_barang,
                id_ruangan,
                id_aset,
                jenis_poli,
                tanggal,
                waktu_kejadian,
                serial_number,
                tipe_barang,
                rincian_kerusakan,
                uraian_kegiatan,
                status_penanganan,
                prioritas,
                kategori,
                id_user,
                id_pelapor
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );

        $types = 'iii' . str_repeat('s', 10) . 'ii';
        $stmt->bind_param(
            $types,
            $id_barang,
            $id_ruangan,
            $id_aset,
            $jenis_poli,
            $tanggal,
            $waktu_kejadian,
            $serial_number,
            $tipe_barang,
            $rincian_kerusakan,
            $uraian_kegiatan,
            $status_penanganan,
            $prioritas,
            $kategori,
            $id_user,
            $id_pelapor
        );

        if ($stmt->execute()) {
            return (int) $this->conn->insert_id;
        }

        return false;
    }

    // UPDATE
    public function update(
        $id,
        $id_barang,
        $id_ruangan,
        $jenis_poli,
        $tanggal,
        $waktu_kejadian,
        $serial_number,
        $rincian_kerusakan,
        $uraian_kegiatan,
        $status_penanganan,
        $prioritas = 'Sedang',
        $tipe_barang = null,
        $id_aset = null,
        $kategori = 'Hardware'
    ) {
        $id_barang = ($id_barang !== null && (int) $id_barang > 0) ? (int) $id_barang : null;
        $id_aset = ($id_aset !== null && (int) $id_aset > 0) ? (int) $id_aset : null;
        $tipe_barang = $tipe_barang !== null && $tipe_barang !== '' ? $tipe_barang : null;
        $kategori = ($kategori !== null && trim((string) $kategori) !== '') ? trim((string) $kategori) : 'Hardware';

        $stmt = $this->conn->prepare(
            "UPDATE laporan_kerusakan
             SET
                id_barang = ?,
                id_ruangan = ?,
                id_aset = ?,
                jenis_poli = ?,
                tanggal = ?,
                waktu_kejadian = ?,
                serial_number = ?,
                tipe_barang = ?,
                rincian_kerusakan = ?,
                uraian_kegiatan = ?,
                status_penanganan = ?,
                prioritas = ?,
                kategori = ?
             WHERE id = ?"
        );

        $types = 'iii' . str_repeat('s', 10) . 'i';
        $stmt->bind_param(
            $types,
            $id_barang,
            $id_ruangan,
            $id_aset,
            $jenis_poli,
            $tanggal,
            $waktu_kejadian,
            $serial_number,
            $tipe_barang,
            $rincian_kerusakan,
            $uraian_kegiatan,
            $status_penanganan,
            $prioritas,
            $kategori,
            $id
        );

        return $stmt->execute();
    }

    /** Simpan nomor tiket resmi (format TKT-YYYY-NNNN). */
    public function setNomorTiket(int $id, string $nomor): bool
    {
        $stmt = $this->conn->prepare('UPDATE laporan_kerusakan SET nomor_tiket = ? WHERE id = ?');
        $stmt->bind_param('si', $nomor, $id);

        return $stmt->execute();
    }

    /** Tetapkan/lepas teknisi penanggung jawab tiket. */
    public function setTeknisi(int $id, ?int $idTeknisi): bool
    {
        $stmt = $this->conn->prepare('UPDATE laporan_kerusakan SET id_teknisi = ? WHERE id = ?');
        $stmt->bind_param('ii', $idTeknisi, $id);

        return $stmt->execute();
    }

    /** Ubah status secara atomik dari status lama ke status baru. */
    public function transisiStatus(int $id, string $dari, string $ke): bool
    {
        $stmt = $this->conn->prepare(
            'UPDATE laporan_kerusakan
             SET status_penanganan = ?
             WHERE id = ? AND status_penanganan = ?'
        );
        $stmt->bind_param('sis', $ke, $id, $dari);

        return $stmt->execute() && $stmt->affected_rows === 1;
    }

    /** Ubah prioritas tiket. */
    public function setPrioritas(int $id, string $prioritas): bool
    {
        $stmt = $this->conn->prepare('UPDATE laporan_kerusakan SET prioritas = ? WHERE id = ?');
        $stmt->bind_param('si', $prioritas, $id);

        return $stmt->execute();
    }

    /** Catat respons pertama petugas IT bila belum ada. */
    public function markFirstResponse(int $id): bool
    {
        $stmt = $this->conn->prepare(
            'UPDATE laporan_kerusakan
             SET first_response_at = COALESCE(first_response_at, NOW())
             WHERE id = ?'
        );
        $stmt->bind_param('i', $id);

        return $stmt->execute();
    }

    /** Catat waktu penyelesaian tiket. */
    public function markResolved(int $id): bool
    {
        $stmt = $this->conn->prepare('UPDATE laporan_kerusakan SET resolved_at = NOW() WHERE id = ?');
        $stmt->bind_param('i', $id);

        return $stmt->execute();
    }

    /** Hapus waktu penyelesaian bila tiket dibuka kembali (bukan Selesai). */
    public function clearResolved(int $id): bool
    {
        $stmt = $this->conn->prepare('UPDATE laporan_kerusakan SET resolved_at = NULL WHERE id = ?');
        $stmt->bind_param('i', $id);

        return $stmt->execute();
    }

    public function getUserRole(?int $userId): ?string
    {
        if ($userId === null || $userId <= 0) {
            return null;
        }

        $stmt = $this->conn->prepare('SELECT role FROM users WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        return $row ? (string) $row['role'] : null;
    }

    // DELETE
    public function delete($id)
    {
        $stmt = $this->conn->prepare(
            "DELETE FROM laporan_kerusakan
             WHERE id = ?"
        );

        $stmt->bind_param("i", $id);

        return $stmt->execute();
    }

    /**
     * Tandai barang sudah dikirim.
     * Set kirim_status='dikirim' + tgl_kirim, dan naikkan status Pending -> Proses.
     */
    public function kirim($id, $tgl)
    {
        $stmt = $this->conn->prepare(
            "UPDATE laporan_kerusakan
             SET
                kirim_status = 'dikirim',
                tgl_kirim = ?,
                status_penanganan = IF(status_penanganan = 'Pending', 'Proses', status_penanganan)
             WHERE id = ?
               AND kirim_status = 'belum'
               AND status_penanganan IN ('Pending', 'Proses')"
        );

        $stmt->bind_param("si", $tgl, $id);

        return $stmt->execute() && $stmt->affected_rows === 1;
    }

    /**
     * Tandai barang sudah diterima kembali.
     * Hanya mengisi tgl_terima + kirim_status; tgl_kirim dibiarkan utuh.
     */
    public function terima($id, $tgl)
    {
        $stmt = $this->conn->prepare(
            "UPDATE laporan_kerusakan
             SET
                kirim_status = 'diterima',
                tgl_terima = ?
             WHERE id = ? AND kirim_status = 'dikirim'"
        );

        $stmt->bind_param("si", $tgl, $id);

        return $stmt->execute() && $stmt->affected_rows === 1;
    }

    // DATA BARANG UNTUK DROPDOWN
    public function getBarang()
    {
        $stmt = $this->conn->prepare(
            "SELECT id, nama_barang
             FROM barang
             WHERE aktif = 1
             ORDER BY nama_barang ASC"
        );

        $stmt->execute();

        return $stmt->get_result();
    }

    // DATA RUANGAN UNTUK DROPDOWN
    public function getRuangan()
    {
        $stmt = $this->conn->prepare(
            "SELECT id, nama_ruangan
             FROM ruangan
             WHERE aktif = 1
             ORDER BY nama_ruangan ASC"
        );

        $stmt->execute();

        return $stmt->get_result();
    }

    /**
     * Lengkapi satu baris dengan token tampilan (untuk QR) dari verify_uid.
     */
    private function attachVerifyToken(array $row): array
    {
        $row['verify_token'] = !empty($row['verify_uid'])
            ? VerifyToken::forUid((string) $row['verify_uid'])
            : null;

        return $row;
    }
}
