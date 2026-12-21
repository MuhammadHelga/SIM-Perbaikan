<?php

declare(strict_types=1);

namespace Tests\Integration;

use LaporanHistoryRepository;
use LaporanRepository;
use LaporanWorkflowService;
use RuntimeException;
use SuratKerusakanRepository;
use Tests\Support\DatabaseTestCase;

final class LaporanWorkflowServiceTest extends DatabaseTestCase
{
    private LaporanWorkflowService $workflow;
    private LaporanRepository $laporanRepo;
    private LaporanHistoryRepository $historyRepo;
    private SuratKerusakanRepository $suratRepo;
    private int $ruanganId;
    private int $barangId;
    private int $asetId;
    private string $serial;
    private string $tipe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->laporanRepo = new LaporanRepository($this->conn);
        $this->historyRepo = new LaporanHistoryRepository($this->conn);
        $this->suratRepo = new SuratKerusakanRepository($this->conn);
        $this->workflow = new LaporanWorkflowService($this->conn);

        $this->serial = strtoupper($this->unique('SN'));
        $this->tipe = 'Tipe Workflow Uji';
        $this->ruanganId = $this->createRuangan('Ruangan Workflow Uji');
        $this->barangId = $this->createBarang('Barang Workflow Uji');
        $this->asetId = $this->createAset($this->ruanganId, $this->barangId, $this->serial, $this->tipe);
    }

    private function laporanDasar(array $overrides = []): int
    {
        $data = array_merge([
            'tanggal' => '2026-03-01',
            'waktu_kejadian' => '2026-03-01 08:00:00',
            'serial_number' => $this->serial,
            'tipe_barang' => $this->tipe,
            'rincian_kerusakan' => 'Rusak untuk uji workflow',
            'uraian_kegiatan' => '',
            'status_penanganan' => 'Pending',
            'prioritas' => 'Sedang',
            'id_user' => null,
            'jenis_poli' => '',
            'id_aset' => $this->asetId,
            'kategori' => 'Hardware',
        ], $overrides);

        $id = $this->laporanRepo->create(
            $this->barangId,
            $this->ruanganId,
            $data['jenis_poli'],
            $data['tanggal'],
            $data['waktu_kejadian'],
            $data['serial_number'],
            $data['rincian_kerusakan'],
            $data['uraian_kegiatan'],
            $data['status_penanganan'],
            $data['prioritas'],
            $data['id_user'],
            $data['tipe_barang'],
            $data['id_aset'],
            $data['kategori']
        );
        self::assertIsInt($id);
        $this->suratRepo->ensureSurat($id);

        return (int) $id;
    }

    private function dataValid(array $overrides = []): array
    {
        return array_merge([
            'barang_id' => $this->barangId,
            'unit_id' => $this->ruanganId,
            'jenis_poli' => '',
            'tanggal' => '2026-03-10',
            'waktu_kejadian' => '2026-03-10 09:00:00',
            'aset_id' => $this->asetId,
            'no_seri' => $this->serial,
            'tipe' => $this->tipe,
            'rincian' => 'Rusak untuk uji workflow',
            'uraian' => '',
            'status' => 'Pending',
            'prioritas' => 'Sedang',
        ], $overrides);
    }

    public function testBuatLaporanCreatesReportSuratAndHistory(): void
    {
        $userId = $this->createUser('admin', null, 'Admin Workflow');
        $id = $this->workflow->buatLaporan($this->dataValid(), $userId, 'Admin Workflow');

        self::assertGreaterThan(0, $id);

        $row = $this->laporanRepo->getById($id);
        self::assertNotNull($row);
        self::assertSame('Pending', $row['status_penanganan']);
        self::assertNotEmpty($row['verify_token']);

        $history = $this->historyRepo->getHistory($id);
        self::assertCount(1, $history);
        self::assertSame('Laporan dibuat', $history[0]['aksi']);
        self::assertSame('Admin Workflow', $history[0]['actor_name']);
        self::assertStringContainsString('status Pending', $history[0]['detail']);
        self::assertStringContainsString('prioritas Sedang', $history[0]['detail']);
        self::assertStringContainsString('2026-03-10 09:00:00', $history[0]['detail']);

        $stmt = $this->conn->prepare(
            'SELECT status_lama, status_baru FROM laporan_riwayat WHERE laporan_id = ?'
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $riwayat = $stmt->get_result()->fetch_assoc();
        self::assertNull($riwayat['status_lama']);
        self::assertSame('Pending', $riwayat['status_baru']);
    }

    public function testPerbaruiLaporanRecordsChangesAndStatusTransition(): void
    {
        $id = $this->laporanDasar();
        $existing = $this->laporanRepo->getById($id);
        $userId = $this->createUser('admin', null, 'Admin Workflow');

        $data = $this->dataValid([
            'status' => 'Proses',
            'prioritas' => 'Tinggi',
            'rincian' => 'Rusak setelah diperbarui',
        ]);

        self::assertTrue($this->workflow->perbaruiLaporan($id, $data, $existing, $userId, 'Admin Workflow'));

        $row = $this->laporanRepo->getById($id);
        self::assertSame('Proses', $row['status_penanganan']);
        self::assertSame('Tinggi', $row['prioritas']);
        self::assertSame('Rusak setelah diperbarui', $row['rincian_kerusakan']);

        $history = $this->historyRepo->getHistory($id);
        self::assertCount(1, $history);
        self::assertSame('Laporan diperbarui', $history[0]['aksi']);
        self::assertStringContainsString('Status penanganan: Pending → Proses', $history[0]['detail']);
        self::assertStringContainsString('Prioritas: Sedang → Tinggi', $history[0]['detail']);
        self::assertStringContainsString('Rincian kerusakan:', $history[0]['detail']);

        $stmt = $this->conn->prepare(
            'SELECT status_lama, status_baru FROM laporan_riwayat WHERE laporan_id = ?'
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $riwayat = $stmt->get_result()->fetch_assoc();
        self::assertSame('Pending', $riwayat['status_lama']);
        self::assertSame('Proses', $riwayat['status_baru']);
    }

    public function testPerbaruiTanpaPerubahanMencatatDetailDefault(): void
    {
        $id = $this->laporanDasar();
        $existing = $this->laporanRepo->getById($id);

        // Data sama persis dengan existing (waktu_kejadian ikut dipertahankan).
        $data = $this->dataValid([
            'tanggal' => $existing['tanggal'],
            'waktu_kejadian' => $existing['waktu_kejadian'],
            'no_seri' => $existing['serial_number'],
            'tipe' => $existing['tipe_barang'],
            'rincian' => $existing['rincian_kerusakan'],
            'uraian' => (string) $existing['uraian_kegiatan'],
            'status' => $existing['status_penanganan'],
            'prioritas' => $existing['prioritas'],
        ]);

        self::assertTrue($this->workflow->perbaruiLaporan($id, $data, $existing, null, 'Pengguna'));
        $history = $this->historyRepo->getHistory($id);
        self::assertSame('Laporan disimpan tanpa perubahan nilai.', $history[0]['detail']);
    }

    public function testKirimDanTerimaMencatatRiwayatDanMenolakTransisiTidakValid(): void
    {
        $id = $this->laporanDasar();
        $userId = $this->createUser('teknisi', null, 'Teknisi Workflow');

        self::assertTrue($this->workflow->kirim($id, '2026-03-02', $userId, 'Teknisi Workflow'));

        $row = $this->fetchLaporan($id);
        self::assertSame('Proses', $row['status_penanganan']);
        self::assertSame('dikirim', $row['kirim_status']);
        self::assertSame('2026-03-02', $row['tgl_kirim']);

        $actions = array_column($this->historyRepo->getHistory($id), 'aksi');
        self::assertSame(['Barang dikirim'], $actions);

        // Kirim kedua kali harus gagal dan tidak menambah riwayat.
        self::assertFalse($this->workflow->kirim($id, '2026-03-03', $userId, 'Teknisi Workflow'));
        self::assertCount(1, $this->historyRepo->getHistory($id));

        self::assertTrue($this->workflow->terima($id, '2026-03-05', $userId, 'Teknisi Workflow'));
        $row = $this->fetchLaporan($id);
        self::assertSame('diterima', $row['kirim_status']);
        self::assertSame('2026-03-05', $row['tgl_terima']);

        $actions = array_column($this->historyRepo->getHistory($id), 'aksi');
        self::assertSame(['Barang diterima', 'Barang dikirim'], $actions);

        self::assertFalse($this->workflow->terima($id, '2026-03-06', $userId, 'Teknisi Workflow'));
        self::assertCount(2, $this->historyRepo->getHistory($id));
    }

    public function testKirimRejectsNonHardwareTicket(): void
    {
        $idNonHardware = $this->laporanDasar(['kategori' => 'Aplikasi / SIMRS']);
        self::assertFalse($this->workflow->kirim($idNonHardware, '2026-03-02', null, 'Sistem'));
        self::assertSame('belum', $this->fetchLaporan($idNonHardware)['kirim_status']);

        $idJaringan = $this->laporanDasar(['kategori' => 'Jaringan']);
        self::assertFalse($this->workflow->kirim($idJaringan, '2026-03-02', null, 'Sistem'));
        self::assertSame('belum', $this->fetchLaporan($idJaringan)['kirim_status']);

        $idHardware = $this->laporanDasar(['kategori' => 'Hardware']);
        self::assertTrue($this->workflow->kirim($idHardware, '2026-03-02', null, 'Sistem'));
        self::assertSame('dikirim', $this->fetchLaporan($idHardware)['kirim_status']);
    }

    public function testProsesSuratKirimRollsBackWhenAlreadySent(): void
    {
        $id = $this->laporanDasar();
        $userId = $this->createUser('teknisi', null, 'Teknisi Workflow');

        self::assertTrue($this->workflow->prosesSurat(
            $id,
            'Budi Santoso',
            'Staf IT',
            '001/IT/III/2026',
            '2026-03-01',
            'Keterangan pertama',
            true,
            $userId,
            'Teknisi Workflow',
            '2026-03-02',
            ['Perbaikan'],
            ['Penggantian spare part']
        ));

        $row = $this->laporanRepo->getById($id);
        self::assertSame('Budi Santoso', $row['nama_pelapor']);
        self::assertSame('Keterangan pertama', $row['keterangan_tambahan']);
        self::assertSame(['Perbaikan'], json_decode($row['jenis_pekerjaan'], true));
        self::assertSame(['Penggantian spare part'], json_decode($row['tindak_lanjut'], true));
        self::assertSame('dikirim', $row['kirim_status']);
        self::assertSame(2, count($this->historyRepo->getHistory($id)));

        // Laporan sudah dikirim: simpan ulang mode kirim harus gagal dan rollback total.
        $thrown = false;
        try {
            $this->workflow->prosesSurat(
                $id,
                'Nama Baru',
                'Jabatan Baru',
                '002/IT/III/2026',
                '2026-03-03',
                'Keterangan baru',
                true,
                $userId,
                'Teknisi Workflow',
                '2026-03-04'
            );
        } catch (RuntimeException $e) {
            $thrown = true;
            self::assertSame('Status pengiriman tidak berubah.', $e->getMessage());
        }
        self::assertTrue($thrown);

        $row = $this->laporanRepo->getById($id);
        self::assertSame('Budi Santoso', $row['nama_pelapor']);
        self::assertSame('001/IT/III/2026', $row['nomor_surat']);
        self::assertSame('Keterangan pertama', $row['keterangan_tambahan']);
        self::assertCount(2, $this->historyRepo->getHistory($id));

        // Mode reprint (kirim=false) hanya menyimpan surat tanpa mengubah status kirim.
        self::assertTrue($this->workflow->prosesSurat(
            $id,
            'Budi Santoso',
            'Staf IT',
            '003/IT/III/2026',
            '2026-03-05',
            'Keterangan revisi',
            false,
            $userId,
            'Teknisi Workflow'
        ));
        $row = $this->laporanRepo->getById($id);
        self::assertSame('003/IT/III/2026', $row['nomor_surat']);
        self::assertSame('Keterangan revisi', $row['keterangan_tambahan']);
        self::assertSame('dikirim', $row['kirim_status']);
        self::assertSame(['Surat kerusakan disimpan', 'Barang dikirim', 'Surat kerusakan disimpan'], array_column($this->historyRepo->getHistory($id), 'aksi'));
    }

    public function testAccOnlyOnceAndRecordsHistory(): void
    {
        $id = $this->laporanDasar();
        $this->suratRepo->simpanSurat($id, 'Budi', 'Staf IT', '004/IT/III/2026', '2026-03-01', null);
        $kabagId = $this->createUser('kabag', null, 'Kabag Workflow');

        $first = $this->workflow->acc($id, $kabagId, 'Kabag Workflow');
        self::assertTrue($first['ok']);

        $row = $this->laporanRepo->getById($id);
        self::assertSame('diacc', $row['acc_status']);
        self::assertSame($kabagId, (int) $row['acc_oleh']);
        self::assertNotEmpty($row['tgl_acc']);

        $actions = array_column($this->historyRepo->getHistory($id), 'aksi');
        self::assertSame(['Surat di-ACC kabag'], $actions);

        $second = $this->workflow->acc($id, $kabagId, 'Kabag Workflow');
        self::assertFalse($second['ok']);
        self::assertNotEmpty($second['reason'] ?? '');
        self::assertCount(1, $this->historyRepo->getHistory($id));
    }

    public function testProsesSuratReprintEditsSavedSuratAndLocksAfterAcc(): void
    {
        $id = $this->laporanDasar();
        $userId = $this->createUser('teknisi', null, 'Teknisi Revisi');
        $kabagId = $this->createUser('kabag', null, 'Kabag Revisi');

        // Simpan & kirim pertama.
        self::assertTrue($this->workflow->prosesSurat(
            $id,
            'Budi',
            'Staf IT',
            '010/IT/III/2026',
            '2026-03-01',
            'Awal',
            true,
            $userId,
            'Teknisi Revisi',
            '2026-03-02',
            ['Instalasi'],
            ['Penggantian spare part']
        ));

        // Edit ulang setelah terkirim/dicetak (mode reprint): status kirim tetap.
        self::assertTrue($this->workflow->prosesSurat(
            $id,
            'Budi Revisi',
            'Staf IT',
            '011/IT/III/2026',
            '2026-03-03',
            'Revisi',
            false,
            $userId,
            'Teknisi Revisi',
            null,
            ['Perbaikan'],
            ['Dikirim ke vendor untuk perbaikan']
        ));
        $row = $this->laporanRepo->getById($id);
        self::assertSame('Budi Revisi', $row['nama_pelapor']);
        self::assertSame('011/IT/III/2026', $row['nomor_surat']);
        self::assertSame('Revisi', $row['keterangan_tambahan']);
        self::assertSame(['Perbaikan'], json_decode($row['jenis_pekerjaan'], true));
        self::assertSame(['Dikirim ke vendor untuk perbaikan'], json_decode($row['tindak_lanjut'], true));
        self::assertSame('dikirim', $row['kirim_status']);

        // ACC menandai dokumen final.
        $acc = $this->workflow->acc($id, $kabagId, 'Kabag Revisi');
        self::assertTrue($acc['ok']);
        $historyBefore = count($this->historyRepo->getHistory($id));

        // Setelah ACC, edit reprint harus ditolak dan tidak menambah riwayat.
        $thrown = false;
        try {
            $this->workflow->prosesSurat(
                $id,
                'Nama Lain',
                'Jabatan Lain',
                '012/IT/III/2026',
                '2026-03-04',
                'Diubah setelah ACC',
                false,
                $userId,
                'Teknisi Revisi'
            );
        } catch (RuntimeException $e) {
            $thrown = true;
            self::assertStringContainsString('di-ACC', $e->getMessage());
        }
        self::assertTrue($thrown);

        $row = $this->laporanRepo->getById($id);
        self::assertSame('Budi Revisi', $row['nama_pelapor']);
        self::assertSame('011/IT/III/2026', $row['nomor_surat']);
        self::assertSame(['Perbaikan'], json_decode($row['jenis_pekerjaan'], true));
        self::assertCount($historyBefore, $this->historyRepo->getHistory($id));
    }
}
