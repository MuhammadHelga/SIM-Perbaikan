<?php

/**
 * Controller halaman dashboard Kinerja Layanan IT.
 */
class kinerjaController
{
    private KinerjaService $service;

    public function __construct(mysqli $conn)
    {
        $this->service = new KinerjaService($conn);
    }

    public function halaman(): void
    {
        $periode = (string) ($_GET['periode'] ?? '30');
        $kinerja = $this->service->getData($periode);

        require __DIR__ . '/../views/dashboard/screens/KinerjaView.php';
    }
}
