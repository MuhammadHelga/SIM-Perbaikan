<?php

/**
 * Halaman detail aset + riwayat laporan/kerusakan per aset (admin & teknisi).
 */
class asetDetailController
{
    private AsetBarang $aset;
    private LaporanRepository $laporan;

    public function __construct(mysqli $conn)
    {
        $this->aset = new AsetBarang($conn);
        $this->laporan = new LaporanRepository($conn);
    }

    public function halaman(int $id): void
    {
        $aset = $this->aset->getDetailById($id);

        if (!$aset) {
            http_response_code(404);
            require __DIR__ . '/../views/errors/screens/404View.php';
            return;
        }

        $perPage = 20;
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $summary = $this->laporan->getAsetSummary($id);
        $totalRows = (int) $summary['total'];
        $totalPages = max(1, (int) ceil($totalRows / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }

        $laporanList = $this->laporan->getListing(
            ['id_aset' => $id],
            $perPage,
            ($page - 1) * $perPage
        );

        require __DIR__ . '/../views/unit_barang/screens/AsetDetailView.php';
    }
}
