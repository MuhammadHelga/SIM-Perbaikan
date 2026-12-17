<?php

declare(strict_types=1);

namespace Tests\Integration;

use KinerjaService;
use LaporanRepository;
use Tests\Support\DatabaseTestCase;

final class KinerjaServiceTest extends DatabaseTestCase
{
    private int $ruanganId;
    private int $barangId;
    private int $asetId;
    private int $teknisiA;
    private int $teknisiB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ruanganId = $this->createRuangan('Ruangan Kinerja');
        $this->barangId = $this->createBarang('Barang Kinerja');
        $this->asetId = $this->createAset($this->ruanganId, $this->barangId, strtoupper($this->unique('SN')), 'Tipe Kinerja');
        $this->teknisiA = $this->createUser('teknisi', null, 'Teknisi Alpha');
        $this->teknisiB = $this->createUser('teknisi', null, 'Teknisi Beta');
    }

    private function buatTiket(
        string $nomor,
        string $kategori,
        string $prioritas,
        string $status,
        int $createdTs,
        ?int $firstResponseTs,
        ?int $resolvedTs,
        ?int $teknisiId
    ): int {
        $repo = new LaporanRepository($this->conn);
        $createdAt = date('Y-m-d H:i:s', $createdTs);
        $tanggal = date('Y-m-d', $createdTs);

        $id = $repo->create(
            $this->barangId,
            $this->ruanganId,
            '',
            $tanggal,
            null,
            'SN-KIN',
            'Keluhan kinerja ' . $nomor,
            '',
            $status,
            $prioritas,
            null,
            'Tipe Kinerja',
            $this->asetId,
            $kategori,
            null
        );
        self::assertIsInt($id);
        $id = (int) $id;

        $first = $firstResponseTs !== null ? date('Y-m-d H:i:s', $firstResponseTs) : null;
        $resolved = $resolvedTs !== null ? date('Y-m-d H:i:s', $resolvedTs) : null;
        $stmt = $this->conn->prepare(
            'UPDATE laporan_kerusakan
             SET tanggal = ?, created_at = ?, first_response_at = ?, resolved_at = ?,
                 id_teknisi = ?, nomor_tiket = ?
             WHERE id = ?'
        );
        $stmt->bind_param('ssssisi', $tanggal, $createdAt, $first, $resolved, $teknisiId, $nomor, $id);
        $stmt->execute();

        return $id;
    }

    public function testKinerjaMetricsFor30Days(): void
    {
        // Isolasi: keluarkan data seed dari semua rentang periode uji.
        $this->conn->query("UPDATE laporan_kerusakan SET tanggal = '1999-01-01'");

        $now = time();

        // T1: Selesai, Tinggi, Hardware, teknisi A; respons 1 jam, selesai 20 jam.
        $c1 = $now - 30 * 3600;
        $t1 = $this->buatTiket('TKT-KIN-01', 'Hardware', 'Tinggi', 'Selesai', $c1, $c1 + 3600, $c1 + 20 * 3600, $this->teknisiA);

        // T2: Selesai, Rendah, Jaringan, teknisi A; respons 10 jam, selesai 6 hari.
        $c2 = $now - 8 * 86400;
        $this->buatTiket('TKT-KIN-02', 'Jaringan', 'Rendah', 'Selesai', $c2, $c2 + 10 * 3600, $c2 + 144 * 3600, $this->teknisiA);

        // T3: Selesai, Sedang, Aplikasi / SIMRS, teknisi B; respons 10 jam (terlambat target 8 jam), selesai 4 hari.
        $c3 = $now - 6 * 86400;
        $this->buatTiket('TKT-KIN-03', 'Aplikasi / SIMRS', 'Sedang', 'Selesai', $c3, $c3 + 10 * 3600, $c3 + 96 * 3600, $this->teknisiB);

        // T4: Proses, Tinggi, Hardware, teknisi A, belum ada respons & selesai -> overdue SLA.
        $c4 = $now - 5 * 86400;
        $t4 = $this->buatTiket('TKT-KIN-04', 'Hardware', 'Tinggi', 'Proses', $c4, null, null, $this->teknisiA);

        // T5: Pending, Rendah, Akun & Akses, belum ditugaskan, belum overdue.
        $c5 = $now - 3600;
        $t5 = $this->buatTiket('TKT-KIN-05', 'Akun & Akses', 'Rendah', 'Pending', $c5, null, null, null);

        // T6: data lama 60 hari lalu -> di luar periode 30 hari, masuk periode 90 hari.
        $c6 = $now - 60 * 86400;
        $this->buatTiket('TKT-KIN-06', 'Hardware', 'Rendah', 'Selesai', $c6, $c6 + 3600, $c6 + 48 * 3600, $this->teknisiB);

        $service = new KinerjaService($this->conn);
        $data = $service->getData('30');

        self::assertSame('30', $data['periode']);
        self::assertSame($t1 > 0, true);

        $summary = $data['summary'];
        self::assertSame(5, $summary['total']);
        self::assertSame(1, $summary['pending']);
        self::assertSame(1, $summary['proses']);
        self::assertSame(3, $summary['selesai']);
        self::assertSame(2, $summary['aktif']);
        self::assertSame(60, $summary['completion_rate']);
        self::assertSame(3, $summary['respons_terukur']);
        self::assertSame(3, $summary['resolusi_terukur']);
        self::assertEqualsWithDelta(7.0, $summary['avg_respons_jam'], 0.01);
        self::assertEqualsWithDelta(260 / 3, $summary['avg_resolusi_jam'], 0.01);

        self::assertSame(67, $data['sla']['response_persen']);
        self::assertSame(100, $data['sla']['resolution_persen']);
        self::assertSame(1, $data['sla']['overdue_aktif']);

        self::assertSame(['Hardware', 'Jaringan', 'Aplikasi / SIMRS', 'Akun & Akses'], $data['kategori']['labels']);
        self::assertSame([2, 1, 1, 1], $data['kategori']['data']);

        self::assertCount(30, $data['trend']['labels']);
        self::assertSame(5, array_sum($data['trend']['masuk']));
        self::assertSame(3, array_sum($data['trend']['selesai']));

        $teknisi = [];
        foreach ($data['teknisi'] as $row) {
            $teknisi[$row['id']] = $row;
        }
        self::assertSame(3, $teknisi[$this->teknisiA]['total']);
        self::assertSame(1, $teknisi[$this->teknisiA]['aktif']);
        self::assertSame(2, $teknisi[$this->teknisiA]['selesai']);
        self::assertEqualsWithDelta(82.0, $teknisi[$this->teknisiA]['avg_resolusi_jam'], 0.01);
        self::assertSame(100, $teknisi[$this->teknisiA]['sla_resolusi_persen']);

        self::assertSame(1, $teknisi[$this->teknisiB]['total']);
        self::assertSame(1, $teknisi[$this->teknisiB]['selesai']);
        self::assertEqualsWithDelta(96.0, $teknisi[$this->teknisiB]['avg_resolusi_jam'], 0.01);

        self::assertArrayHasKey(0, $teknisi);
        self::assertSame('Belum ditugaskan', $teknisi[0]['nama']);
        self::assertSame(1, $teknisi[0]['total']);
        self::assertSame(1, $teknisi[0]['aktif']);
        self::assertNull($teknisi[0]['avg_resolusi_jam']);
        self::assertNull($teknisi[0]['sla_resolusi_persen']);

        // Perlu perhatian: T4 (overdue + prioritas tinggi) dan T5 (belum ditugaskan).
        self::assertCount(2, $data['perhatian']);
        self::assertSame($t4, $data['perhatian'][0]['id']);
        self::assertContains('Terlambat SLA', $data['perhatian'][0]['flags']);
        self::assertContains('Prioritas Tinggi', $data['perhatian'][0]['flags']);
        self::assertSame($t5, $data['perhatian'][1]['id']);
        self::assertContains('Belum ditugaskan', $data['perhatian'][1]['flags']);

        // Target SLA default dari config.
        self::assertSame(2, $data['target']['response_jam']['Tinggi']);
        self::assertSame(8, $data['target']['response_jam']['Sedang']);
        self::assertSame(24, $data['target']['response_jam']['Rendah']);
        self::assertSame(2, $data['target']['resolusi_hari']['Tinggi']);
        self::assertSame(5, $data['target']['resolusi_hari']['Sedang']);
        self::assertSame(7, $data['target']['resolusi_hari']['Rendah']);

        // Periode 90 hari memasukkan tiket lama (60 hari), 30 hari tidak.
        $data90 = $service->getData('90');
        self::assertSame(6, $data90['summary']['total']);
        self::assertCount(13, $data90['trend']['labels']);

        // Periode 365 hari juga tersedia; periode tidak dikenal fallback ke 30.
        $data365 = $service->getData('365');
        self::assertSame(6, $data365['summary']['total']);
        self::assertNotEmpty($data365['trend']['labels']);

        $fallback = $service->getData('tidak-ada');
        self::assertSame('30', $fallback['periode']);
        self::assertSame(5, $fallback['summary']['total']);
    }
}
