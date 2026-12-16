<?php

declare(strict_types=1);

namespace Tests\Integration;

use AuthService;
use LaporanRepository;
use LaporanService;
use LaporanWorkflowService;
use Tests\Support\DatabaseTestCase;
use userController;

final class TicketingTest extends DatabaseTestCase
{
    protected function tearDown(): void
    {
        $_SESSION = [];
        parent::tearDown();
    }

    private function ticketData(int $unitId, array $overrides = []): array
    {
        return array_merge([
            'barang_id' => 0,
            'unit_id' => $unitId,
            'jenis_poli' => '',
            'tanggal' => '2038-02-01',
            'waktu_kejadian' => '',
            'aset_id' => 0,
            'no_seri' => '',
            'tipe_barang' => '',
            'rincian_kerusakan' => 'Tiket uji ' . $this->unique('T'),
            'uraian_kegiatan' => '',
            'status' => 'Pending',
            'prioritas' => 'Sedang',
            'kategori' => 'Hardware',
        ], $overrides);
    }

    public function testTicketWithoutAssetGetsNomorKategoriPelaporAndSurat(): void
    {
        $unitId = $this->createRuangan('Ruangan Tiket Uji');
        $pelaporId = $this->createUser('pelapor', null, 'Pelapor Uji', $unitId);
        $workflow = new LaporanWorkflowService($this->conn);
        $repo = new LaporanRepository($this->conn);
        $keyword = $this->unique('KELUHAN');

        $input = $this->ticketData($unitId, [
            'kategori' => 'Aplikasi / SIMRS',
            'rincian_kerusakan' => $keyword . ' login SIMRS gagal',
        ]);
        [$data, $errors] = validateLaporanInput($this->conn, $input);
        self::assertSame([], $errors);

        $id = $workflow->buatLaporan($data, $pelaporId, 'Pelapor Uji', $pelaporId);

        $row = $repo->getById($id);
        self::assertNotNull($row);
        self::assertMatchesRegularExpression('/^TKT-\d{4}-\d{4,}$/', (string) $row['nomor_tiket']);
        self::assertSame('Aplikasi / SIMRS', $row['kategori']);
        self::assertSame($pelaporId, (int) $row['id_pelapor']);
        self::assertSame('Pelapor Uji', $row['nama_pelapor_tiket']);
        self::assertNull($row['id_barang']);
        self::assertNull($row['barang']);
        self::assertNull($row['id_teknisi']);
        self::assertNotEmpty($row['verify_token']);

        $listing = $repo->getListing(['search' => $keyword], 10, 0);
        self::assertCount(1, $listing);
        self::assertSame($row['nomor_tiket'], $listing[0]['nomor_tiket']);
        self::assertSame('Aplikasi / SIMRS', $listing[0]['kategori']);
        self::assertNull($listing[0]['barang']);
        self::assertFalse($listing[0]['sering_rusak']);

        $stats = new \StatistikRepository($this->conn);
        self::assertSame([['nama' => 'Non-Perangkat', 'jumlah' => 1]], $stats->countByBarang(2038, null));

        self::assertSame([], $workflow->getKomentar($id));
        $history = (new \LaporanHistoryRepository($this->conn))->getHistory($id);
        self::assertCount(1, $history);
        self::assertSame('Laporan dibuat', $history[0]['aksi']);
    }

    public function testUpdateNoAssetTicketKeepsNullBarang(): void
    {
        $unitId = $this->createRuangan('Ruangan Update Tiket');
        $pelaporId = $this->createUser('pelapor', null, 'Pelapor Update', $unitId);
        $workflow = new LaporanWorkflowService($this->conn);
        $repo = new LaporanRepository($this->conn);

        [$data, $errors] = validateLaporanInput($this->conn, $this->ticketData($unitId, [
            'kategori' => 'Jaringan',
        ]));
        self::assertSame([], $errors);
        $id = $workflow->buatLaporan($data, $pelaporId, 'Pelapor Update', $pelaporId);
        $existing = $repo->getById($id);

        [$updateData, $updateErrors] = validateLaporanInput($this->conn, $this->ticketData($unitId, [
            'kategori' => 'Akun & Akses',
            'rincian_kerusakan' => 'Update tiket tanpa aset',
            'status' => 'Proses',
            'prioritas' => 'Tinggi',
        ]));
        self::assertSame([], $updateErrors);
        self::assertTrue($workflow->perbaruiLaporan($id, $updateData, $existing, $pelaporId, 'Pelapor Update'));

        $row = $repo->getById($id);
        self::assertNull($row['id_barang']);
        self::assertSame('Akun & Akses', $row['kategori']);
        self::assertSame('Proses', $row['status_penanganan']);
        self::assertSame('Tinggi', $row['prioritas']);
    }

    public function testAssignmentAndCommentsAreRecorded(): void
    {
        $unitId = $this->createRuangan('Ruangan Tiket Uji');
        $barangId = $this->createBarang('Barang Tiket Uji');
        $pelaporId = $this->createUser('pelapor', null, 'Pelapor Uji', $unitId);
        $teknisiId = $this->createUser('teknisi', null, 'Teknisi Uji');
        $adminId = $this->createUser('admin', null, 'Admin Uji');
        $workflow = new LaporanWorkflowService($this->conn);
        $repo = new LaporanRepository($this->conn);

        [$data, $errors] = validateLaporanInput($this->conn, $this->ticketData($unitId, [
            'barang_id' => $barangId,
            'kategori' => 'Hardware',
        ]));
        self::assertSame([], $errors);
        $id = $workflow->buatLaporan($data, $pelaporId, 'Pelapor Uji', $pelaporId);

        self::assertTrue($workflow->tetapkanTeknisi($id, $teknisiId, 'Teknisi Uji', $adminId, 'Admin Uji'));
        $row = $repo->getById($id);
        self::assertSame($teknisiId, (int) $row['id_teknisi']);
        self::assertSame('Teknisi Uji', $row['nama_teknisi']);

        $history = (new \LaporanHistoryRepository($this->conn))->getHistory($id);
        self::assertSame('Teknisi ditugaskan', $history[0]['aksi']);
        self::assertStringContainsString('Teknisi Uji', $history[0]['detail']);

        // Lepas penugasan teknisi.
        self::assertTrue($workflow->tetapkanTeknisi($id, null, null, $adminId, 'Admin Uji'));
        self::assertNull($repo->getById($id)['id_teknisi']);
        $history = (new \LaporanHistoryRepository($this->conn))->getHistory($id);
        self::assertSame('Penugasan teknisi dilepas.', $history[0]['detail']);

        // Komentar.
        self::assertFalse($workflow->tambahKomentar($id, $pelaporId, 'Pelapor Uji', '   '));
        self::assertTrue($workflow->tambahKomentar($id, $pelaporId, 'Pelapor Uji', 'Tolong dicek segera.'));
        self::assertTrue($workflow->tambahKomentar($id, $teknisiId, 'Teknisi Uji', 'Sedang ditangani.'));

        $comments = $workflow->getKomentar($id);
        self::assertCount(2, $comments);
        self::assertSame('Pelapor Uji', $comments[0]['actor_name']);
        self::assertSame('Tolong dicek segera.', $comments[0]['isi']);
        self::assertSame('Teknisi Uji', $comments[1]['actor_name']);

        // Hapus tiket ikut menghapus komentar (cascade).
        self::assertTrue($workflow->hapus($id));
        self::assertSame([], $workflow->getKomentar($id));
    }

    public function testUnitScopingAndTicketFilters(): void
    {
        $unitA = $this->createRuangan('Unit Scoping A');
        $unitB = $this->createRuangan('Unit Scoping B');
        $barangId = $this->createBarang('Barang Scoping');
        $pelaporA = $this->createUser('pelapor', null, 'Pelapor A', $unitA);
        $teknisiId = $this->createUser('teknisi', null, 'Teknisi Scoping');
        $workflow = new LaporanWorkflowService($this->conn);
        $repo = new LaporanRepository($this->conn);
        $service = new LaporanService($this->conn);
        $keyword = $this->unique('SCOPE');

        [$dataA, $errA] = validateLaporanInput($this->conn, $this->ticketData($unitA, [
            'barang_id' => $barangId,
            'tanggal' => '2039-01-02',
            'kategori' => 'Hardware',
            'rincian_kerusakan' => $keyword . ' unit A',
        ]));
        self::assertSame([], $errA);
        $idA = $workflow->buatLaporan($dataA, $pelaporA, 'Pelapor A', $pelaporA);

        [$dataB, $errB] = validateLaporanInput($this->conn, $this->ticketData($unitB, [
            'tanggal' => '2039-01-03',
            'kategori' => 'Jaringan',
            'rincian_kerusakan' => $keyword . ' unit B',
        ]));
        self::assertSame([], $errB);
        $idB = $workflow->buatLaporan($dataB, $pelaporA, 'Pelapor A', $pelaporA);

        // Scope unit: hanya tiket unit A.
        $scoped = $repo->getListing(['search' => $keyword, 'unit_scope' => $unitA], 10, 0);
        self::assertCount(1, $scoped);
        self::assertSame($idA, (int) $scoped[0]['id']);
        self::assertSame(1, $repo->countFiltered(['search' => $keyword, 'unit_scope' => $unitA]));
        self::assertSame(1, $repo->statsByPeriode('2039-01', $unitA)['total']);
        self::assertSame(0, $repo->countFiltered(['search' => $keyword, 'unit_scope' => -1]));

        // Filter kategori & teknisi.
        $jaringan = $repo->getListing(['search' => $keyword, 'kategori' => 'Jaringan'], 10, 0);
        self::assertCount(1, $jaringan);
        self::assertSame($idB, (int) $jaringan[0]['id']);

        $workflow->tetapkanTeknisi($idA, $teknisiId, 'Teknisi Scoping', $pelaporA, 'Pelapor A');
        $byTeknisi = $repo->getListing(['search' => $keyword, 'teknisi' => $teknisiId], 10, 0);
        self::assertCount(1, $byTeknisi);
        self::assertSame($idA, (int) $byTeknisi[0]['id']);

        // Layanan turut membawa scope unit ke daftar + kartu statistik.
        $listing = $service->getListing([
            'search' => $keyword,
            'unit_scope' => $unitA,
            'per_page' => 10,
            'page' => 1,
        ]);
        self::assertSame(1, $listing['totalRows']);
        self::assertSame(1, $listing['stats']['total']);
        self::assertCount(1, $listing['rows']);
    }

    public function testUserUnitAndPelaporLoginSession(): void
    {
        $unitId = $this->createRuangan('Unit Login Pelapor');
        $unitId2 = $this->createRuangan('Unit Login Pelapor 2');
        $controller = new userController($this->conn);
        $username = $this->unique('pel');

        $controller->store('Pelapor Baru', 'Staf Unit', $username, 'password123', 'pelapor', $unitId);
        $stmt = $this->conn->prepare('SELECT id, role, id_ruangan FROM users WHERE username = ?');
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $created = $stmt->get_result()->fetch_assoc();
        self::assertNotNull($created);
        self::assertSame('pelapor', $created['role']);
        self::assertSame($unitId, (int) $created['id_ruangan']);

        $controller->update((int) $created['id'], 'Pelapor Baru', 'Staf Unit', $username, 'pelapor', $unitId2);
        $updated = $controller->show((int) $created['id']);
        self::assertSame($unitId2, (int) $updated['id_ruangan']);

        $_SESSION = [];
        $auth = new AuthService($this->conn);
        self::assertTrue($auth->login($username, 'password123'));
        self::assertSame('pelapor', $_SESSION['role']);
        self::assertSame($unitId2, $_SESSION['id_ruangan']);
    }
}
