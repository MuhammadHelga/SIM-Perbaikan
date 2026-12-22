<?php

/**
 * Facade kompatibilitas untuk domain laporan kerusakan.
 *
 * Implementasi sebenarnya sudah dipisah ke:
 *   - LaporanRepository          (listing/filter + CRUD + status kirim/terima)
 *   - LaporanHistoryRepository   (riwayat/audit)
 *   - SuratKerusakanRepository   (surat, ACC, verifikasi token)
 *   - StatistikRepository        (agregat dashboard + durasi servis)
 *   - RekapRuangRepository       (rekap selesai per ruangan)
 *   - LaporanWorkflowService     (transaksi + riwayat alur kerja)
 *
 * Class ini dipertahankan agar kode lama (termasuk test) tetap berjalan.
 * Kode baru sebaiknya memakai komponen di atas secara langsung.
 */
class LaporanKerusakan
{
    private mysqli $conn;
    private LaporanRepository $laporan;
    private LaporanHistoryRepository $history;
    private SuratKerusakanRepository $surat;
    private LaporanWorkflowService $workflow;
    private StatistikRepository $statistik;
    private RekapRuangRepository $rekap;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
        $this->laporan = new LaporanRepository($conn);
        $this->history = new LaporanHistoryRepository($conn);
        $this->surat = new SuratKerusakanRepository($conn);
        $this->workflow = new LaporanWorkflowService($conn);
        $this->statistik = new StatistikRepository($conn);
        $this->rekap = new RekapRuangRepository($conn);
    }

    // ===== LISTING & FILTER =====

    public function getListing(array $filters, int $limit, int $offset): array
    {
        return $this->laporan->getListing($filters, $limit, $offset);
    }

    public function getAllFiltered(array $filters): array
    {
        return $this->laporan->getAllFiltered($filters);
    }

    public function countFiltered(array $filters): int
    {
        return $this->laporan->countFiltered($filters);
    }

    public function statsByPeriode(string $periode): array
    {
        return $this->laporan->statsByPeriode($periode);
    }

    // ===== RIWAYAT =====

    public function recordHistory(
        int $reportId,
        ?int $userId,
        string $actorName,
        string $action,
        string $detail,
        ?string $statusLama = null,
        ?string $statusBaru = null
    ): bool {
        return $this->history->recordHistory(
            $reportId,
            $userId,
            $actorName,
            $action,
            $detail,
            $statusLama,
            $statusBaru
        );
    }

    public function getHistory(int $reportId): array
    {
        return $this->history->getHistory($reportId);
    }

    // ===== VERIFIKASI SURAT =====

    public function getById($id)
    {
        return $this->laporan->getById($id);
    }

    public function getByVerifyToken(string $token)
    {
        return $this->surat->getByVerifyToken($token);
    }

    public static function verifyTokenFor(string $uid): string
    {
        return VerifyToken::forUid($uid);
    }

    public static function verifyUidFromToken(string $token): ?string
    {
        return VerifyToken::uidFromToken($token);
    }

    // ===== CRUD =====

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
        return $this->workflow->createReport(
            $id_barang,
            $id_ruangan,
            $jenis_poli,
            $tanggal,
            $waktu_kejadian,
            $serial_number,
            $rincian_kerusakan,
            $uraian_kegiatan,
            $status_penanganan,
            $prioritas,
            $id_user,
            $tipe_barang,
            $id_aset,
            $kategori,
            $id_pelapor
        );
    }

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
        return $this->laporan->update(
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
            $prioritas,
            $tipe_barang,
            $id_aset,
            $kategori
        );
    }

    public function delete($id)
    {
        return $this->laporan->delete($id);
    }

    // ===== ALUR KIRIM / TERIMA =====

    public function kirim($id, $tgl)
    {
        $row = $this->laporan->getById($id);
        if (!$row || !tiketBisaDikirimVendor($row['kategori'] ?? 'Hardware')) {
            return false;
        }

        return $this->laporan->kirim($id, $tgl);
    }

    public function terima($id, $tgl)
    {
        return $this->laporan->terima($id, $tgl);
    }

    public function simpanSurat(
        $id,
        string $nama,
        string $jabatan,
        string $nomor,
        ?string $tglSurat,
        ?string $keterangan = null,
        array $jenisPekerjaan = [],
        array $tindakLanjut = []
    ) {
        return $this->surat->simpanSurat(
            $id,
            $nama,
            $jabatan,
            $nomor,
            $tglSurat,
            $keterangan,
            $jenisPekerjaan,
            $tindakLanjut
        );
    }

    public function acc(int $idLaporan, int $idUser): array
    {
        return $this->surat->acc($idLaporan, $idUser);
    }

    // ===== MASTER DROPDOWN =====

    public function getBarang()
    {
        return $this->laporan->getBarang();
    }

    public function getRuangan()
    {
        return $this->laporan->getRuangan();
    }

    // ===== AGREGAT / STATISTIK =====

    public function countAll(?int $tahun = null, ?int $bulan = null): int
    {
        return $this->statistik->countAll($tahun, $bulan);
    }

    public function countDalamPenanganan(?int $tahun = null, ?int $bulan = null): int
    {
        return $this->statistik->countDalamPenanganan($tahun, $bulan);
    }

    public function countSelesai(?int $tahun = null, ?int $bulan = null): int
    {
        return $this->statistik->countSelesai($tahun, $bulan);
    }

    public function countPending(?int $tahun = null, ?int $bulan = null): int
    {
        return $this->statistik->countPending($tahun, $bulan);
    }

    public function countPeriode(int $tahun, ?int $bulan = null): int
    {
        return $this->statistik->countPeriode($tahun, $bulan);
    }

    public function monthlyRecap(int $tahun): array
    {
        return $this->statistik->monthlyRecap($tahun);
    }

    public function countByBarang(?int $tahun = null, ?int $bulan = null): array
    {
        return $this->statistik->countByBarang($tahun, $bulan);
    }

    public function monthlyByBarang(int $tahun): array
    {
        return $this->statistik->monthlyByBarang($tahun);
    }

    public function countByBarangPerTahun(array $tahun): array
    {
        return $this->statistik->countByBarangPerTahun($tahun);
    }

    public function tahunTersedia(): array
    {
        return $this->statistik->tahunTersedia();
    }

    public function recapSelesaiByRuangan(int $tahun): array
    {
        return $this->rekap->recapSelesaiByRuangan($tahun);
    }

    public function avgServiceDurationDays(?int $tahun = null): array
    {
        return $this->statistik->avgServiceDurationDays($tahun);
    }
}
