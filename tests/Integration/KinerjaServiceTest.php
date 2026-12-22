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

    protected function setUp(): void
    {
        parent::setUp();

        $this->ruanganId = $this->createRuangan('Ruangan Kinerja');
        $this->barangId = $this->createBarang('Barang Kinerja');
        $this->asetId = $this->createAset($this->ruanganId, $this->barangId, strtoupper($this->unique('SN')), 'Tipe Kinerja');
    }

    private function buatTiket(
        string $nomor,
        string $kategori,
        string $status,
        int $createdTs,
        ?int $firstResponseTs,
        ?int $resolvedTs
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
            'Sedang',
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
                 nomor_tiket = ?
             WHERE id = ?'
        );
        $stmt->bind_param('sssssi', $tanggal, $createdAt, $first, $resolved, $nomor, $id);
        $stmt->execute();

        return $id;
    }

    public function testKinerjaMetricsWithSingleSlaTarget(): void
    {
        // Isolasi: keluarkan data seed dari semua rentang periode uji.
        $this->conn->query("UPDATE laporan_kerusakan SET tanggal = '1999-01-01'");

        $now = time();

        // T1: Selesai, Hardware; respons 1 jam, selesai 20 jam (keduanya tepat SLA).
        $c1 = $now - 30 * 3600;
        $t1 = $this->buatTiket('TKT-KIN-01', 'Hardware', 'Selesai', $c1, $c1 + 3600, $c1 + 20 * 3600);

        // T2: Selesai, Jaringan; respons 10 jam, selesai 6 hari (keduanya lewat SLA 8 jam / 5 hari).
        $c2 = $now - 8 * 86400;
        $this->buatTiket('TKT-KIN-02', 'Jaringan', 'Selesai', $c2, $c2 + 10 * 3600, $c2 + 144 * 3600);

        // T3: Selesai, Aplikasi / SIMRS; respons 10 jam (lewat SLA), selesai 4 hari (tepat SLA).
        $c3 = $now - 6 * 86400;
        $this->buatTiket('TKT-KIN-03', 'Aplikasi / SIMRS', 'Selesai', $c3, $c3 + 10 * 3600, $c3 + 96 * 3600);

        // T4: Proses, Hardware, belum ada respons & selesai -> overdue SLA.
        $c4 = $now - 6 * 86400;
        $t4 = $this->buatTiket('TKT-KIN-04', 'Hardware', 'Proses', $c4, null, null);

        // T5: Pending, Akun & Akses, baru 1 jam -> belum overdue.
        $c5 = $now - 3600;
        $this->buatTiket('TKT-KIN-05', 'Akun & Akses', 'Pending', $c5, null, null);

        // T6: data lama 60 hari lalu -> di luar periode 30 hari, masuk periode 90 hari.
        $c6 = $now - 60 * 86400;
        $this->buatTiket('TKT-KIN-06', 'Hardware', 'Selesai', $c6, $c6 + 3600, $c6 + 48 * 3600);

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

        // SLA tunggal: respons <= 8 jam (T1 tepat), selesai <= 5 hari (T1 & T3 tepat).
        self::assertSame(33, $data['sla']['response_persen']);
        self::assertSame(67, $data['sla']['resolution_persen']);
        self::assertSame(1, $data['sla']['overdue_aktif']);

        self::assertSame(['Hardware', 'Jaringan', 'Aplikasi / SIMRS', 'Akun & Akses'], $data['kategori']['labels']);
        self::assertSame([2, 1, 1, 1], $data['kategori']['data']);

        self::assertCount(30, $data['trend']['labels']);
        self::assertSame(5, array_sum($data['trend']['masuk']));
        self::assertSame(3, array_sum($data['trend']['selesai']));

        // Panel beban teknisi sudah dihapus.
        self::assertArrayNotHasKey('teknisi', $data);

        // Perlu perhatian: hanya T4 yang melewati SLA.
        self::assertCount(1, $data['perhatian']);
        self::assertSame($t4, $data['perhatian'][0]['id']);
        self::assertContains('Terlambat SLA', $data['perhatian'][0]['flags']);
        self::assertNotContains('Prioritas Tinggi', $data['perhatian'][0]['flags']);
        self::assertNotContains('Belum ditugaskan', $data['perhatian'][0]['flags']);

        // Target SLA tunggal dari config (8 jam respons, 5 hari selesai).
        self::assertSame(8, $data['target']['response_jam']);
        self::assertSame(5, $data['target']['resolusi_hari']);

        // Periode 90 hari memasukkan tiket lama (60 hari), 30 hari tidak.
        $data90 = $service->getData('90');
        self::assertSame(6, $data90['summary']['total']);
        self::assertCount(13, $data90['trend']['labels']);
        self::assertSame(50, $data90['sla']['response_persen']);   // T1 & T6 tepat dari 4 terukur
        self::assertSame(75, $data90['sla']['resolution_persen']); // T1, T3, T6 tepat dari 4 terukur

        // Periode 365 hari juga tersedia; periode tidak dikenal fallback ke 30.
        $data365 = $service->getData('365');
        self::assertSame(6, $data365['summary']['total']);
        self::assertNotEmpty($data365['trend']['labels']);

        $fallback = $service->getData('tidak-ada');
        self::assertSame('30', $fallback['periode']);
        self::assertSame(5, $fallback['summary']['total']);
    }
}
