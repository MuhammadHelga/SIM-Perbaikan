<?php

declare(strict_types=1);

namespace Tests\Integration;

use DashboardService;
use LaporanHistoryRepository;
use LaporanRepository;
use RuangService;
use Tests\Support\DatabaseTestCase;

final class DashboardRuangServiceTest extends DatabaseTestCase
{
    private int $ruanganId;
    private int $barangId;
    private int $asetId;
    private string $ruanganName;
    private string $barangName;
    private string $serial;
    private string $tipe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ruanganName = $this->unique('Ruangan Statistik');
        $this->barangName = $this->unique('Barang Statistik');
        $this->serial = strtoupper($this->unique('SN'));
        $this->tipe = 'Tipe Statistik Uji';

        $this->ruanganId = $this->createRuangan($this->ruanganName);
        $this->barangId = $this->createBarang($this->barangName);
        $this->asetId = $this->createAset($this->ruanganId, $this->barangId, $this->serial, $this->tipe);
    }

    private function buatLaporan(int $tahun, string $tanggal, string $status, string $prioritas): int
    {
        $repo = new LaporanRepository($this->conn);
        $id = $repo->create(
            $this->barangId,
            $this->ruanganId,
            '',
            $tanggal,
            null,
            $this->serial,
            'Laporan statistik ' . $this->unique('K'),
            '',
            $status,
            $prioritas,
            null,
            $this->tipe,
            $this->asetId
        );
        self::assertIsInt($id);
        self::assertGreaterThan(0, $id);

        return (int) $id;
    }

    public function testDashboardAggregatesUseTahunTerpilih(): void
    {
        $idSelesai = $this->buatLaporan(2035, '2035-05-01', 'Selesai', 'Sedang');
        $this->buatLaporan(2035, '2035-06-02', 'Proses', 'Tinggi');
        $this->buatLaporan(2035, '2035-07-03', 'Pending', 'Rendah');

        $service = new DashboardService($this->conn);
        self::assertContains(2035, $service->getTahunTersedia());

        $data = $service->getData(2035);
        self::assertSame(3, $data['total']);
        self::assertSame(2, $data['dalam']);
        self::assertSame(1, $data['selesai']);
        self::assertSame(1, $data['pending']);
        self::assertSame(33, $data['solveRate']);
        self::assertNull($data['delta']);
        self::assertSame(2035, $data['tahun']);
        self::assertSame(2034, $data['tahunLalu']);

        self::assertSame(1, $data['monthly']['masuk'][5]);
        self::assertSame(1, $data['monthly']['masuk'][6]);
        self::assertSame(1, $data['monthly']['masuk'][7]);
        self::assertSame(1, $data['monthly']['selesai'][5]);
        self::assertSame(1, $data['monthly']['proses'][6]);
        self::assertSame(1, $data['monthly']['pending'][7]);

        self::assertSame([['nama' => $this->barangName, 'jumlah' => 3]], $data['byBarang']);

        self::assertCount(1, $data['monthlyByBarang']);
        self::assertSame($this->barangName, $data['monthlyByBarang'][0]['nama']);
        self::assertSame(1, $data['monthlyByBarang'][0]['bulanan'][5]);
        self::assertSame(1, $data['monthlyByBarang'][0]['bulanan'][6]);
        self::assertSame(1, $data['monthlyByBarang'][0]['bulanan'][7]);

        self::assertSame(range(2031, 2035), $data['byBarangPerTahun']['tahun']);
        $barisBarang = null;
        foreach ($data['byBarangPerTahun']['barang'] as $item) {
            if ($item['nama'] === $this->barangName) {
                $barisBarang = $item;
                break;
            }
        }
        self::assertNotNull($barisBarang);
        self::assertSame([0, 0, 0, 0, 3], $barisBarang['tahunan']);
        self::assertSame([0, 0, 0, 0, 3], $data['byBarangPerTahun']['total']);

        // Tahun tanpa data pada fixture ini tetap menghasilkan struktur lengkap.
        $empty = $service->getData(2034);
        self::assertSame(0, $empty['total']);
        self::assertSame(0, $empty['solveRate']);
        self::assertSame(0, $empty['monthly']['masuk'][1]);

    }

    public function testRuangServiceRecapSearchAndAverageDuration(): void
    {
        $idSelesai = $this->buatLaporan(2035, '2035-05-01', 'Selesai', 'Sedang');
        $this->buatLaporan(2035, '2035-06-02', 'Proses', 'Tinggi');

        // Atur created_at laporan & finish history agar durasi = 2 hari.
        $stmt = $this->conn->prepare('UPDATE laporan_kerusakan SET created_at = ? WHERE id = ?');
        $createdAt = '2035-05-01 00:00:00';
        $stmt->bind_param('si', $createdAt, $idSelesai);
        $stmt->execute();

        $historyRepo = new LaporanHistoryRepository($this->conn);
        $historyRepo->recordHistory($idSelesai, null, 'Tester', 'Laporan dibuat', 'Selesai', null, 'Selesai');
        $stmt = $this->conn->prepare('UPDATE laporan_riwayat SET created_at = ? WHERE laporan_id = ?');
        $finishedAt = '2035-05-03 00:00:00';
        $stmt->bind_param('si', $finishedAt, $idSelesai);
        $stmt->execute();

        $service = new RuangService($this->conn);
        self::assertContains(2035, $service->getTahunTersedia());

        $data = $service->getData(2035, '', 'desc');
        self::assertSame(2035, $data['tahun']);
        self::assertSame(['nama' => $this->ruanganName, 'total' => 1], $data['topUnit']);
        self::assertSame(1, $data['totalPerBulan'][5]);
        self::assertSame(0, $data['totalPerBulan'][6]);
        self::assertSame(1, $data['peakTotal']);
        self::assertSame(['Mei'], $data['peakMonths']);
        self::assertSame(1, $data['totalKasus']);
        self::assertSame(1, $data['unitTerdampak']);
        self::assertSame(1.0, $data['rataPerUnit']);
        self::assertSame(round(1 / $data['jumlahRuangan'] * 100, 1), $data['persenUnitTerdampak']);
        self::assertSame(['days' => 2.0, 'count' => 1], (new \StatistikRepository($this->conn))->avgServiceDurationDays(2035));

        $barisKami = null;
        foreach ($data['rows'] as $row) {
            if ($row['nama'] === $this->ruanganName) {
                $barisKami = $row;
                break;
            }
        }
        self::assertNotNull($barisKami);
        self::assertSame(1, $barisKami['total']);
        self::assertSame(1, $barisKami['bulan'][5]);

        // Pencarian nama ruangan mempersempit baris & total per bulan.
        $filtered = $service->getData(2035, $this->ruanganName, 'desc');
        self::assertCount(1, $filtered['rows']);
        self::assertSame($this->ruanganName, $filtered['rows'][0]['nama']);
        self::assertSame(1, $filtered['totalPerBulan'][5]);
    }
}
