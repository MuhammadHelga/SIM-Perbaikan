<?php

declare(strict_types=1);

namespace Tests\Integration;

use LaporanRepository;
use LaporanService;
use Tests\Support\DatabaseTestCase;

final class LaporanServiceTest extends DatabaseTestCase
{
    public function testListingFiltersPaginatesAndProvidesMasterData(): void
    {
        $ruanganName = $this->unique('Ruangan Service');
        $barangName = $this->unique('Barang Service');
        $ruanganId = $this->createRuangan($ruanganName);
        $barangId = $this->createBarang($barangName);
        $serial = strtoupper($this->unique('SN'));
        $asetId = $this->createAset($ruanganId, $barangId, $serial, 'Tipe Service');

        $repo = new LaporanRepository($this->conn);
        $keyword = $this->unique('FILTER');
        for ($i = 1; $i <= 3; $i++) {
            $id = $repo->create(
                $barangId,
                $ruanganId,
                '',
                '2036-01-0' . $i,
                null,
                $serial,
                $keyword . ' laporan ' . $i,
                '',
                'Pending',
                'Sedang',
                null,
                'Tipe Service',
                $asetId
            );
            self::assertIsInt($id);
        }

        $service = new LaporanService($this->conn);
        $listing = $service->getListing([
            'periode'  => '',
            'status'   => '',
            'search'   => $keyword,
            'acc'      => '',
            'per_page' => 10,
            'page'     => 99,
        ]);

        self::assertSame(3, $listing['totalRows']);
        self::assertSame(1, $listing['totalPages']);
        self::assertSame(1, $listing['page']);
        self::assertSame(10, $listing['perPage']);
        self::assertCount(3, $listing['rows']);
        self::assertArrayHasKey('total', $listing['stats']);
        self::assertArrayHasKey('pending', $listing['stats']);
        self::assertArrayHasKey('selesai', $listing['stats']);

        self::assertCount(3, $service->getAllFiltered(['search' => $keyword]));

        $ruanganList = $service->getRuangan();
        $barangList = $service->getBarang();
        self::assertContains($ruanganName, array_column($ruanganList, 'nama_ruangan'));
        self::assertContains($barangName, array_column($barangList, 'nama_barang'));

        // Filter status yang tidak cocok mengosongkan hasil.
        $proses = $service->getListing([
            'search'   => $keyword,
            'status'   => 'Proses',
            'per_page' => 25,
            'page'     => 1,
        ]);
        self::assertSame(0, $proses['totalRows']);
        self::assertSame([], $proses['rows']);
        self::assertSame(1, $proses['page']);
    }
}
