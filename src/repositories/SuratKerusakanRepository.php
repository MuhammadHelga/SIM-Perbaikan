<?php

/**
 * Akses data tabel surat_kerusakan: token verifikasi, penandatangan, ACC.
 */
class SuratKerusakanRepository
{
    private mysqli $conn;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
    }

    /**
     * Ambil laporan berdasarkan token verifikasi (untuk halaman verifikasi QR).
     * Token diverifikasi tanda tangan HMAC-nya, lalu dicari lewat verify_uid.
     */
    public function getByVerifyToken(string $token): ?array
    {
        $uid = VerifyToken::uidFromToken($token);
        if ($uid === null) {
            return null;
        }

        $stmt = $this->conn->prepare(
            "SELECT
                lk.*,
                b.nama_barang        AS barang,
                r.nama_ruangan       AS urusan,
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
             FROM surat_kerusakan s
             INNER JOIN laporan_kerusakan lk ON lk.id = s.id_laporan
             LEFT JOIN barang  b ON lk.id_barang  = b.id
             INNER JOIN ruangan r ON lk.id_ruangan = r.id
             LEFT JOIN users u ON u.id = s.acc_oleh
             WHERE s.verify_uid = ?"
        );

        $stmt->bind_param("s", $uid);
        $stmt->execute();

        $row = $stmt->get_result()->fetch_assoc();
        return $row ? $this->attachVerifyToken($row) : null;
    }

    /**
     * Pastikan laporan punya baris surat (beserta uid). INSERT IGNORE membuat
     * pemanggilan berulang aman (UNIQUE id_laporan).
     */
    public function ensureSurat($idLaporan): void
    {
        $uid = bin2hex(random_bytes(16));
        $stmt = $this->conn->prepare(
            "INSERT IGNORE INTO surat_kerusakan (id_laporan, verify_uid) VALUES (?, ?)"
        );
        $stmt->bind_param("is", $idLaporan, $uid);
        $stmt->execute();
    }

    /**
     * Simpan data penandatangan surat agar halaman verifikasi & cetak ulang
     * menampilkan nama/nomor yang sama dengan surat tercetak.
     * $tglSurat dan $keterangan boleh null.
     */
    public function simpanSurat(
        $id,
        string $nama,
        string $jabatan,
        string $nomor,
        ?string $tglSurat,
        ?string $keterangan = null,
        array $jenisPekerjaan = [],
        array $tindakLanjut = []
    ): bool {
        // Jaga-jaga untuk laporan lama yang belum punya baris surat.
        $this->ensureSurat((int) $id);

        $jenisPekerjaanJson = json_encode($jenisPekerjaan, JSON_THROW_ON_ERROR);
        $tindakLanjutJson = json_encode($tindakLanjut, JSON_THROW_ON_ERROR);
        $stmt = $this->conn->prepare(
            "UPDATE surat_kerusakan
             SET
                nama_pelapor = ?,
                jabatan_pelapor = ?,
                keterangan_tambahan = ?,
                jenis_pekerjaan = ?,
                tindak_lanjut = ?,
                nomor_surat = ?,
                tgl_surat = ?
             WHERE id_laporan = ?"
        );

        $stmt->bind_param(
            "sssssssi",
            $nama,
            $jabatan,
            $keterangan,
            $jenisPekerjaanJson,
            $tindakLanjutJson,
            $nomor,
            $tglSurat,
            $id
        );

        return $stmt->execute();
    }

    /**
     * ACC surat oleh kabag: tandai acc_status='diacc' + pencatat siapa & kapan.
     *
     * @return array{ok:bool, reason?:string}
     */
    public function acc(int $idLaporan, int $idUser): array
    {
        $this->ensureSurat($idLaporan);

        $stmt = $this->conn->prepare(
            "SELECT acc_status FROM surat_kerusakan WHERE id_laporan = ? LIMIT 1"
        );
        $stmt->bind_param("i", $idLaporan);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        if (!$row) {
            return ['ok' => false, 'reason' => 'Surat tidak ditemukan.'];
        }
        if (($row['acc_status'] ?? '') === 'diacc') {
            return ['ok' => false, 'reason' => 'Surat sudah pernah di-ACC.'];
        }

        $stmt = $this->conn->prepare(
            "UPDATE surat_kerusakan
             SET acc_status = 'diacc',
                 acc_oleh = ?,
                 tgl_acc = NOW()
             WHERE id_laporan = ? AND acc_status = 'menunggu'"
        );
        $stmt->bind_param("ii", $idUser, $idLaporan);
        $stmt->execute();

        return $stmt->affected_rows > 0
            ? ['ok' => true]
            : ['ok' => false, 'reason' => 'Surat sudah pernah di-ACC.'];
    }

    private function attachVerifyToken(array $row): array
    {
        $row['verify_token'] = !empty($row['verify_uid'])
            ? VerifyToken::forUid((string) $row['verify_uid'])
            : null;

        return $row;
    }
}
