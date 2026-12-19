<?php

declare(strict_types=1);

namespace Tests\Integration;

use LaporanHistoryRepository;
use LaporanRepository;
use LaporanWorkflowService;
use NotifikasiRepository;
use Tests\Support\DatabaseTestCase;

final class TiketWorkflowTest extends DatabaseTestCase
{
    private function ticketInput(int $unitId, array $overrides = []): array
    {
        return array_merge([
            'barang_id' => 0,
            'unit_id' => $unitId,
            'jenis_poli' => '',
            'tanggal' => '2041-05-01',
            'waktu_kejadian' => '',
            'aset_id' => 0,
            'no_seri' => '',
            'tipe_barang' => '',
            'rincian_kerusakan' => 'Keluhan workflow ' . $this->unique('W'),
            'uraian_kegiatan' => '',
            'status' => 'Pending',
            'prioritas' => 'Sedang',
            'kategori' => 'Hardware',
        ], $overrides);
    }

    public function testMulaiProsesSelesaikanDanBukaKembali(): void
    {
        $unitId = $this->createRuangan('Unit Workflow Status');
        $pelaporId = $this->createUser('pelapor', null, 'Pelapor Workflow', $unitId);
        $adminId = $this->createUser('admin', null, 'Admin Workflow');
        $teknisiId = $this->createUser('teknisi', null, 'Teknisi Workflow');

        $workflow = new LaporanWorkflowService($this->conn);
        $repo = new LaporanRepository($this->conn);
        $historyRepo = new LaporanHistoryRepository($this->conn);
        $notif = new NotifikasiRepository($this->conn);

        [$data, $errors] = validateLaporanInput($this->conn, $this->ticketInput($unitId));
        self::assertSame([], $errors);
        $id = $workflow->buatLaporan($data, $pelaporId, 'Pelapor Workflow', $pelaporId);
        self::assertTrue($workflow->tetapkanTeknisi($id, $teknisiId, 'Teknisi Workflow', $adminId, 'Admin Workflow'));

        $row = $repo->getById($id);
        self::assertSame('Pending', $row['status_penanganan']);
        self::assertNotNull($row['first_response_at']); // dari aksi penugasan
        self::assertNull($row['resolved_at']);
        self::assertTrue($notif->markAllRead($pelaporId));

        // Mulai Proses
        self::assertTrue($workflow->mulaiProses($id, $adminId, 'Admin Workflow'));
        $row = $repo->getById($id);
        self::assertSame('Proses', $row['status_penanganan']);
        self::assertNull($row['resolved_at']);
        self::assertSame('Tiket mulai diproses', $historyRepo->getHistory($id)[0]['aksi']);
        self::assertStringContainsString('Pending → Proses', $historyRepo->getHistory($id)[0]['detail']);
        self::assertSame('status', $notif->getForUser($pelaporId)[0]['tipe']);
        self::assertStringContainsString('Baru menjadi Dikerjakan', $notif->getForUser($pelaporId)[0]['pesan']);

        // Tidak bisa mulai proses dua kali.
        self::assertFalse($workflow->mulaiProses($id, $adminId, 'Admin Workflow'));

        // Selesaikan
        self::assertTrue($workflow->selesaikan($id, $adminId, 'Admin Workflow'));
        $row = $repo->getById($id);
        self::assertSame('Selesai', $row['status_penanganan']);
        self::assertNotNull($row['resolved_at']);
        self::assertSame('Tiket diselesaikan', $historyRepo->getHistory($id)[0]['aksi']);
        self::assertStringContainsString('Proses → Selesai', $historyRepo->getHistory($id)[0]['detail']);
        self::assertStringContainsString('Dikerjakan menjadi Selesai', $notif->getForUser($pelaporId)[0]['pesan']);

        // Tidak bisa menyelesaikan dua kali.
        self::assertFalse($workflow->selesaikan($id, $adminId, 'Admin Workflow'));

        // Buka kembali
        self::assertTrue($workflow->bukaKembali($id, $adminId, 'Admin Workflow'));
        $row = $repo->getById($id);
        self::assertSame('Proses', $row['status_penanganan']);
        self::assertNull($row['resolved_at']);
        self::assertSame('Tiket dibuka kembali', $historyRepo->getHistory($id)[0]['aksi']);
        self::assertStringContainsString('Selesai → Proses', $historyRepo->getHistory($id)[0]['detail']);
        self::assertStringContainsString('Selesai menjadi Dikerjakan', $notif->getForUser($pelaporId)[0]['pesan']);
        self::assertFalse($workflow->bukaKembali($id, $adminId, 'Admin Workflow'));
    }

    public function testSelesaikanLangsungDariPending(): void
    {
        $unitId = $this->createRuangan('Unit Workflow Langsung');
        $pelaporId = $this->createUser('pelapor', null, 'Pelapor Langsung', $unitId);
        $adminId = $this->createUser('admin', null, 'Admin Langsung');
        $workflow = new LaporanWorkflowService($this->conn);
        $repo = new LaporanRepository($this->conn);
        $historyRepo = new LaporanHistoryRepository($this->conn);

        [$data, $errors] = validateLaporanInput($this->conn, $this->ticketInput($unitId));
        self::assertSame([], $errors);
        $id = $workflow->buatLaporan($data, $pelaporId, 'Pelapor Langsung', $pelaporId);

        self::assertTrue($workflow->selesaikan($id, $adminId, 'Admin Langsung'));
        $row = $repo->getById($id);
        self::assertSame('Selesai', $row['status_penanganan']);
        self::assertNotNull($row['first_response_at']);
        self::assertNotNull($row['resolved_at']);
        self::assertStringContainsString('Pending → Selesai', $historyRepo->getHistory($id)[0]['detail']);
    }

    public function testUbahPrioritasMencatatRiwayatDanMenolakNilaiInvalid(): void
    {
        $unitId = $this->createRuangan('Unit Workflow Prioritas');
        $pelaporId = $this->createUser('pelapor', null, 'Pelapor Prioritas', $unitId);
        $adminId = $this->createUser('admin', null, 'Admin Prioritas');
        $workflow = new LaporanWorkflowService($this->conn);
        $repo = new LaporanRepository($this->conn);
        $historyRepo = new LaporanHistoryRepository($this->conn);

        [$data, $errors] = validateLaporanInput($this->conn, $this->ticketInput($unitId));
        self::assertSame([], $errors);
        $id = $workflow->buatLaporan($data, $pelaporId, 'Pelapor Prioritas', $pelaporId);
        self::assertSame('Sedang', $repo->getById($id)['prioritas']);

        self::assertTrue($workflow->ubahPrioritas($id, 'Tinggi', $adminId, 'Admin Prioritas'));
        self::assertSame('Tinggi', $repo->getById($id)['prioritas']);
        $history = $historyRepo->getHistory($id);
        self::assertSame('Prioritas diperbarui', $history[0]['aksi']);
        self::assertSame('Prioritas: Sedang → Tinggi', $history[0]['detail']);
        self::assertNotNull($repo->getById($id)['first_response_at']);

        // Nilai sama -> no-op, tidak menambah riwayat.
        $countBefore = count($historyRepo->getHistory($id));
        self::assertTrue($workflow->ubahPrioritas($id, 'Tinggi', $adminId, 'Admin Prioritas'));
        self::assertCount($countBefore, $historyRepo->getHistory($id));

        // Nilai invalid & tiket tidak ada -> false.
        self::assertFalse($workflow->ubahPrioritas($id, 'Sangat Tinggi', $adminId, 'Admin Prioritas'));
        self::assertSame('Tinggi', $repo->getById($id)['prioritas']);
        self::assertFalse($workflow->ubahPrioritas(999999, 'Rendah', $adminId, 'Admin Prioritas'));
    }
}
