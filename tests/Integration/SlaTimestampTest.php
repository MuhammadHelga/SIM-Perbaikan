<?php

declare(strict_types=1);

namespace Tests\Integration;

use LaporanRepository;
use LaporanWorkflowService;
use Tests\Support\DatabaseTestCase;

final class SlaTimestampTest extends DatabaseTestCase
{
    private function ticketData(int $unitId, array $overrides = []): array
    {
        return array_merge([
            'barang_id' => 0,
            'unit_id' => $unitId,
            'jenis_poli' => '',
            'tanggal' => '2040-04-01',
            'waktu_kejadian' => '',
            'aset_id' => 0,
            'no_seri' => '',
            'tipe_barang' => '',
            'rincian_kerusakan' => 'Tiket SLA ' . $this->unique('S'),
            'uraian_kegiatan' => '',
            'status' => 'Pending',
            'prioritas' => 'Sedang',
            'kategori' => 'Hardware',
        ], $overrides);
    }

    public function testFirstResponseAndResolvedTimestampsFollowWorkflow(): void
    {
        $unitId = $this->createRuangan('Unit SLA Timestamp');
        $pelaporId = $this->createUser('pelapor', null, 'Pelapor SLA', $unitId);
        $teknisiId = $this->createUser('teknisi', null, 'Teknisi SLA');
        $adminId = $this->createUser('admin', null, 'Admin SLA');

        $workflow = new LaporanWorkflowService($this->conn);
        $repo = new LaporanRepository($this->conn);

        [$data, $errors] = validateLaporanInput($this->conn, $this->ticketData($unitId));
        self::assertSame([], $errors);
        $id = $workflow->buatLaporan($data, $pelaporId, 'Pelapor SLA', $pelaporId);

        $row = $repo->getById($id);
        self::assertNull($row['first_response_at']);
        self::assertNull($row['resolved_at']);

        // Komentar pelapor bukan respons petugas IT.
        self::assertTrue($workflow->tambahKomentar($id, $pelaporId, 'Pelapor SLA', 'Mohon dicek.'));
        self::assertNull($repo->getById($id)['first_response_at']);

        // Penugasan oleh admin menandai respons pertama.
        self::assertTrue($workflow->tetapkanTeknisi($id, $teknisiId, 'Teknisi SLA', $adminId, 'Admin SLA'));
        $row = $repo->getById($id);
        self::assertNotNull($row['first_response_at']);
        self::assertNull($row['resolved_at']);
        $firstResponse = $row['first_response_at'];

        // Status menjadi Selesai mengisi resolved_at.
        $existing = $row;
        [$selesaiData, $selesaiErrors] = validateLaporanInput($this->conn, $this->ticketData($unitId, [
            'status' => 'Selesai',
        ]));
        self::assertSame([], $selesaiErrors);
        self::assertTrue($workflow->perbaruiLaporan($id, $selesaiData, $existing, $adminId, 'Admin SLA'));
        $row = $repo->getById($id);
        self::assertSame($firstResponse, $row['first_response_at']);
        self::assertNotNull($row['resolved_at']);

        // Dibuka kembali ke Proses -> resolved_at dibersihkan.
        $existing = $row;
        [$prosesData, $prosesErrors] = validateLaporanInput($this->conn, $this->ticketData($unitId, [
            'status' => 'Proses',
        ]));
        self::assertSame([], $prosesErrors);
        self::assertTrue($workflow->perbaruiLaporan($id, $prosesData, $existing, $adminId, 'Admin SLA'));
        self::assertNull($repo->getById($id)['resolved_at']);

        // Selesai lagi -> resolved_at terisi kembali.
        $existing = $repo->getById($id);
        self::assertTrue($workflow->perbaruiLaporan($id, $selesaiData, $existing, $adminId, 'Admin SLA'));
        self::assertNotNull($repo->getById($id)['resolved_at']);

        // Komentar teknisi pada tiket baru menandai respons pertama.
        $id2 = $workflow->buatLaporan($data, $pelaporId, 'Pelapor SLA', $pelaporId);
        self::assertTrue($workflow->tambahKomentar($id2, $teknisiId, 'Teknisi SLA', 'Sedang dicek.'));
        self::assertNotNull($repo->getById($id2)['first_response_at']);

        // Kirim barang oleh admin juga menandai respons pertama.
        $id3 = $workflow->buatLaporan($data, $pelaporId, 'Pelapor SLA', $pelaporId);
        self::assertTrue($workflow->kirim($id3, '2040-04-02', $adminId, 'Admin SLA'));
        $row3 = $repo->getById($id3);
        self::assertNotNull($row3['first_response_at']);
        self::assertNull($row3['resolved_at']);

        // Admin membuat tiket langsung berstatus Selesai -> kedua timestamp terisi.
        [$adminCreateData, $adminCreateErrors] = validateLaporanInput($this->conn, $this->ticketData($unitId, [
            'status' => 'Selesai',
            'prioritas' => 'Tinggi',
        ]));
        self::assertSame([], $adminCreateErrors);
        $id4 = $workflow->buatLaporan($adminCreateData, $adminId, 'Admin SLA', $adminId);
        $row4 = $repo->getById($id4);
        self::assertNotNull($row4['first_response_at']);
        self::assertNotNull($row4['resolved_at']);
    }
}
