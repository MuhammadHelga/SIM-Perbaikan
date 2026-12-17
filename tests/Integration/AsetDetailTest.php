<?php

declare(strict_types=1);

namespace Tests\Integration;

use AsetBarang;
use LaporanRepository;
use Tests\Support\DatabaseTestCase;

final class AsetDetailTest extends DatabaseTestCase
{
    public function testAsetDetailAndHistorySummaryPerAsset(): void
    {
        $ruanganId = $this->createRuangan('Ruangan Aset Detail');
        $barangId = $this->createBarang('Printer Aset Detail');
        $serialA = strtoupper($this->unique('ASA'));
        $serialB = strtoupper($this->unique('ASB'));
        $asetA = $this->createAset($ruanganId, $barangId, $serialA, 'Epson L3110');
        $asetB = $this->createAset($ruanganId, $barangId, $serialB, 'Canon G2010');

        $repo = new LaporanRepository($this->conn);
        $hariIni = date('Y-m-d');

        $buat = function (int $asetId, string $tanggal, string $status, string $rincian) use ($repo, $ruanganId, $barangId, $serialA): int {
            $id = $repo->create(
                $barangId,
                $ruanganId,
                '',
                $tanggal,
                null,
                $serialA,
                $rincian,
                '',
                $status,
                'Sedang',
                null,
                'Tipe Uji',
                $asetId,
                'Hardware',
                null
            );
            self::assertIsInt($id);
            return (int) $id;
        };

        $idPending = $buat($asetA, $hariIni, 'Pending', 'Printer macet ' . $this->unique('R'));
        $buat($asetA, $hariIni, 'Proses', 'Printer error ' . $this->unique('R'));
        $buat($asetA, $hariIni, 'Selesai', 'Printer selesai ' . $this->unique('R'));
        $buat($asetA, '2020-01-01', 'Selesai', 'Riwayat lama ' . $this->unique('R'));
        $idB = $buat($asetB, $hariIni, 'Pending', 'Aset B ' . $this->unique('R'));

        // Identitas aset hasil join ruangan + barang.
        $aset = new AsetBarang($this->conn);
        $detail = $aset->getDetailById($asetA);
        self::assertNotNull($detail);
        self::assertSame('Printer Aset Detail', $detail['nama_barang']);
        self::assertSame('Ruangan Aset Detail', $detail['nama_ruangan']);
        self::assertSame($serialA, $detail['serial_number']);
        self::assertSame('Epson L3110', $detail['tipe']);
        self::assertSame(1, $detail['aktif']);
        self::assertNull($aset->getDetailById(999999));

        // Riwayat hanya milik aset A, terbaru lebih dulu, dan mendukung paginasi.
        $all = $repo->getListing(['id_aset' => $asetA], 10, 0);
        self::assertCount(4, $all);
        foreach ($all as $row) {
            self::assertSame($asetA, (int) $row['id_aset']);
        }
        self::assertSame(4, $repo->countFiltered(['id_aset' => $asetA]));

        $page2 = $repo->getListing(['id_aset' => $asetA], 2, 2);
        self::assertCount(2, $page2);

        $onlyB = $repo->getListing(['id_aset' => $asetB], 10, 0);
        self::assertCount(1, $onlyB);
        self::assertSame($idB, (int) $onlyB[0]['id']);

        // Ringkasan KPI aset A (3 laporan dalam 90 hari terakhir -> sering rusak).
        $summaryA = $repo->getAsetSummary($asetA);
        self::assertSame(4, $summaryA['total']);
        self::assertSame(1, $summaryA['pending']);
        self::assertSame(1, $summaryA['proses']);
        self::assertSame(2, $summaryA['selesai']);
        self::assertSame(3, $summaryA['terakhir_90h']);
        self::assertTrue($summaryA['sering_rusak']);
        self::assertSame(date('Y-m-d', strtotime($hariIni)), $summaryA['terakhir_tanggal']);

        $summaryB = $repo->getAsetSummary($asetB);
        self::assertSame(1, $summaryB['total']);
        self::assertSame(1, $summaryB['terakhir_90h']);
        self::assertFalse($summaryB['sering_rusak']);

        // Aset nonaktif tetap dapat dibuka detail & riwayatnya.
        self::assertTrue($aset->setAktif($asetA, 0));
        self::assertSame(0, $aset->getDetailById($asetA)['aktif']);
        $historyIds = array_map('intval', array_column($repo->getListing(['id_aset' => $asetA], 10, 0), 'id'));
        self::assertCount(4, $historyIds);
        self::assertContains($idPending, $historyIds);
    }
}
