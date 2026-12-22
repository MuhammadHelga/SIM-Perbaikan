<?php

class DashboardService
{
    private StatistikRepository $statistik;

    public function __construct(mysqli $conn)
    {
        $this->statistik = new StatistikRepository($conn);
    }

    /**
     * Daftar tahun yang tersedia (dari data + tahun berjalan).
     *
     * @return int[]
     */
    public function getTahunTersedia(): array
    {
        return $this->statistik->tahunTersedia();
    }

    /**
     * Kumpulkan semua angka & data grafik untuk halaman Dashboard pada tahun tertentu.
     *
     * @param int $tahun Tahun yang dipilih (default tahun berjalan)
     */
    public function getData(int $tahun): array
    {
        $total     = $this->statistik->countAll($tahun);
        $selesai   = $this->statistik->countSelesai($tahun);
        $totalLalu = $this->statistik->countAll($tahun - 1);

        $delta = $totalLalu > 0
            ? (int) round(($total - $totalLalu) / $totalLalu * 100)
            : null;

        // Grafik lintas tahun: 5 tahun terakhir sampai tahun yang dipilih (tahun-4 .. tahun).
        $tahunNaik = range($tahun - 4, $tahun);

        return [
            'total'           => $total,
            'dalam'           => $this->statistik->countDalamPenanganan($tahun),
            'selesai'         => $selesai,
            'pending'         => $this->statistik->countPending($tahun),
            'solveRate'       => $total > 0 ? (int) round($selesai / $total * 100) : 0,
            'delta'           => $delta,
            'tahun'           => $tahun,
            'tahunLalu'       => $tahun - 1,
            'monthly'         => $this->statistik->monthlyRecap($tahun),
            'byBarang'        => $this->statistik->countByBarang($tahun, null),
            'monthlyByBarang' => $this->statistik->monthlyByBarang($tahun),
            'byBarangPerTahun' => $this->statistik->countByBarangPerTahun($tahunNaik),
            'kirimVendor'     => $this->statistik->monthlyKirimVendor($tahun),
        ];
    }
}
