<?php

declare(strict_types=1);

namespace Tests\Integration;

use LaporanKerusakan;
use Tests\Support\DatabaseTestCase;

final class LaporanKerusakanTest extends DatabaseTestCase
{
    private LaporanKerusakan $model;
    private int $ruanganId;
    private int $barangId;
    private int $asetId;
    private string $serial;
    private string $tipe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->model = new LaporanKerusakan($this->conn);
        $this->serial = strtoupper($this->unique('SN'));
        $this->tipe = 'Dell Optiplex Uji';
        $this->ruanganId = $this->createRuangan('Ruangan Uji');
        $this->barangId = $this->createBarang('Komputer Uji');
        $this->asetId = $this->createAset($this->ruanganId, $this->barangId, $this->serial, $this->tipe);
    }

    private function buatLaporan(array $overrides = []): int
    {
        $data = array_merge([
            'jenis_poli' => '',
            'tanggal' => '2026-03-01',
            'waktu_kejadian' => '2026-03-01 08:15:00',
            'serial_number' => $this->serial,
            'rincian_kerusakan' => 'Komputer tidak mau booting',
            'uraian_kegiatan' => '',
            'status_penanganan' => 'Pending',
            'prioritas' => 'Sedang',
            'id_user' => null,
            'tipe_barang' => $this->tipe,
            'id_aset' => $this->asetId,
            'id_ruangan' => $this->ruanganId,
            'id_barang' => $this->barangId,
        ], $overrides);

        $id = $this->model->create(
            $data['id_barang'],
            $data['id_ruangan'],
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
            $data['id_aset']
        );

        self::assertIsInt($id);
        self::assertGreaterThan(0, $id);

        return $id;
    }

    public function testCreateStoresReportAndCreatesSuratWithVerifyToken(): void
    {
        $id = $this->buatLaporan();

        $row = $this->model->getById($id);
        self::assertNotNull($row);
        self::assertSame('Ruangan Uji', $row['urusan']);
        self::assertSame('Komputer Uji', $row['barang']);
        self::assertSame('Pending', $row['status_penanganan']);
        self::assertSame('Sedang', $row['prioritas']);
        self::assertSame('2026-03-01', $row['tanggal']);
        self::assertSame('2026-03-01 08:15:00', $row['waktu_kejadian']);
        self::assertSame($this->serial, $row['serial_number']);
        self::assertSame($this->tipe, $row['tipe_barang']);
        self::assertSame($this->asetId, (int) $row['id_aset']);
        self::assertNotEmpty($row['verify_uid']);
        self::assertNotEmpty($row['verify_token']);
        self::assertSame($row['verify_uid'], LaporanKerusakan::verifyUidFromToken($row['verify_token']));

        $byToken = $this->model->getByVerifyToken($row['verify_token']);
        self::assertNotNull($byToken);
        self::assertSame($id, (int) $byToken['id']);
    }

    public function testKirimPromotesPendingToProsesAndCannotBeRepeated(): void
    {
        $id = $this->buatLaporan(['status_penanganan' => 'Pending']);

        self::assertTrue($this->model->kirim($id, '2026-03-02'));

        $row = $this->fetchLaporan($id);
        self::assertSame('Proses', $row['status_penanganan']);
        self::assertSame('dikirim', $row['kirim_status']);
        self::assertSame('2026-03-02', $row['tgl_kirim']);

        self::assertFalse($this->model->kirim($id, '2026-03-03'));
        self::assertSame('2026-03-02', $this->fetchLaporan($id)['tgl_kirim']);
    }

    public function testKirimRejectsReportThatIsAlreadySelesai(): void
    {
        $id = $this->buatLaporan(['status_penanganan' => 'Selesai']);

        self::assertFalse($this->model->kirim($id, '2026-03-02'));

        $row = $this->fetchLaporan($id);
        self::assertSame('belum', $row['kirim_status']);
        self::assertNull($row['tgl_kirim']);
    }

    public function testTerimaOnlyWorksAfterKirim(): void
    {
        $id = $this->buatLaporan();

        self::assertFalse($this->model->terima($id, '2026-03-05'));

        self::assertTrue($this->model->kirim($id, '2026-03-02'));
        self::assertTrue($this->model->terima($id, '2026-03-05'));

        $row = $this->fetchLaporan($id);
        self::assertSame('diterima', $row['kirim_status']);
        self::assertSame('2026-03-02', $row['tgl_kirim']);
        self::assertSame('2026-03-05', $row['tgl_terima']);

        self::assertFalse($this->model->terima($id, '2026-03-06'));
    }

    public function testSimpanSuratStoresKeteranganTambahanAndReturnsItInQueries(): void
    {
        $id = $this->buatLaporan();

        self::assertTrue($this->model->simpanSurat(
            $id,
            'Budi Santoso',
            'Staf IT',
            '001/IT/III/2026',
            '2026-03-01',
            'Perangkat dibawa ke vendor untuk perbaikan.',
            ['Perbaikan', 'Kalibrasi'],
            ['Dikirim ke vendor untuk perbaikan']
        ));

        $row = $this->model->getById($id);
        self::assertNotNull($row);
        self::assertSame('Budi Santoso', $row['nama_pelapor']);
        self::assertSame('Staf IT', $row['jabatan_pelapor']);
        self::assertSame('001/IT/III/2026', $row['nomor_surat']);
        self::assertSame('2026-03-01', $row['tgl_surat']);
        self::assertSame('Perangkat dibawa ke vendor untuk perbaikan.', $row['keterangan_tambahan']);
        self::assertSame(['Perbaikan', 'Kalibrasi'], json_decode($row['jenis_pekerjaan'], true));
        self::assertSame(['Dikirim ke vendor untuk perbaikan'], json_decode($row['tindak_lanjut'], true));

        $listing = $this->model->getListing(['search' => 'Komputer Uji'], 10, 0);
        $found = null;
        foreach ($listing as $item) {
            if ((int) $item['id'] === $id) {
                $found = $item;
                break;
            }
        }
        self::assertNotNull($found);
        self::assertSame('Perangkat dibawa ke vendor untuk perbaikan.', $found['keterangan_tambahan']);
        self::assertSame(['Perbaikan', 'Kalibrasi'], json_decode($found['jenis_pekerjaan'], true));

        $byToken = $this->model->getByVerifyToken($row['verify_token']);
        self::assertSame('Perangkat dibawa ke vendor untuk perbaikan.', $byToken['keterangan_tambahan']);
        self::assertSame(['Dikirim ke vendor untuk perbaikan'], json_decode($byToken['tindak_lanjut'], true));
    }

    public function testUpdateChangesReportFieldsWithoutReplacingSurat(): void
    {
        $id = $this->buatLaporan();
        $before = $this->model->getById($id);

        self::assertTrue($this->model->update(
            $id,
            $this->barangId,
            $this->ruanganId,
            '',
            '2026-03-02',
            '2026-03-02 09:00:00',
            $this->serial,
            'Rusak setelah update',
            'Sudah dicek teknisi',
            'Proses',
            'Tinggi',
            $this->tipe,
            $this->asetId
        ));

        $after = $this->model->getById($id);
        self::assertSame('2026-03-02', $after['tanggal']);
        self::assertSame('2026-03-02 09:00:00', $after['waktu_kejadian']);
        self::assertSame('Rusak setelah update', $after['rincian_kerusakan']);
        self::assertSame('Sudah dicek teknisi', $after['uraian_kegiatan']);
        self::assertSame('Proses', $after['status_penanganan']);
        self::assertSame('Tinggi', $after['prioritas']);
        self::assertSame($before['verify_uid'], $after['verify_uid']);
        self::assertSame($before['verify_token'], $after['verify_token']);
    }

    public function testGetAllFilteredReturnsAllMatchesOrderedByDateDesc(): void
    {
        $keyword = $this->unique('SEMUA');
        $this->buatLaporan([
            'tanggal' => '2026-04-01',
            'waktu_kejadian' => null,
            'rincian_kerusakan' => $keyword . ' pertama',
        ]);
        $this->buatLaporan([
            'tanggal' => '2026-04-02',
            'waktu_kejadian' => null,
            'rincian_kerusakan' => $keyword . ' kedua',
        ]);

        $rows = $this->model->getAllFiltered(['search' => $keyword]);
        self::assertCount(2, $rows);
        self::assertSame('2026-04-02', $rows[0]['tanggal']);
        self::assertSame('2026-04-01', $rows[1]['tanggal']);
    }

    public function testAccMarksSuratOnceWithApprover(): void
    {
        $id = $this->buatLaporan();
        $this->model->simpanSurat($id, 'Budi', 'Staf IT', '002/IT/III/2026', '2026-03-01', null);
        $kabagId = $this->createUser('kabag', null, 'Kabag Uji');

        $first = $this->model->acc($id, $kabagId);
        self::assertTrue($first['ok']);

        $row = $this->model->getById($id);
        self::assertSame('diacc', $row['acc_status']);
        self::assertSame($kabagId, (int) $row['acc_oleh']);
        self::assertNotEmpty($row['tgl_acc']);
        self::assertSame('Kabag Uji', $row['nama_kabag']);
        self::assertNull($row['keterangan_tambahan']);

        $second = $this->model->acc($id, $kabagId);
        self::assertFalse($second['ok']);
        self::assertNotEmpty($second['reason'] ?? '');
    }

    public function testRecordHistoryStoresStructuredStatusTransitions(): void
    {
        $id = $this->buatLaporan();
        $adminId = $this->createUser('admin', null, 'Admin Uji');

        self::assertTrue($this->model->recordHistory(
            $id,
            $adminId,
            'Admin Uji',
            'Laporan dibuat',
            'Laporan dibuat dengan status Pending.',
            null,
            'Pending'
        ));
        self::assertTrue($this->model->recordHistory(
            $id,
            $adminId,
            'Admin Uji',
            'Laporan diperbarui',
            'Status penanganan: Pending → Proses',
            'Pending',
            'Proses'
        ));

        $history = $this->model->getHistory($id);
        self::assertCount(2, $history);
        self::assertSame('Laporan diperbarui', $history[0]['aksi']);
        self::assertSame('Admin Uji', $history[0]['actor_name']);
        self::assertArrayHasKey('created_at', $history[0]);
        self::assertSame('Laporan dibuat', $history[1]['aksi']);

        $stmt = $this->conn->prepare(
            'SELECT status_lama, status_baru FROM laporan_riwayat WHERE laporan_id = ? ORDER BY id ASC'
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        self::assertNull($rows[0]['status_lama']);
        self::assertSame('Pending', $rows[0]['status_baru']);
        self::assertSame('Pending', $rows[1]['status_lama']);
        self::assertSame('Proses', $rows[1]['status_baru']);
    }

    public function testDeleteCascadesSuratAndHistory(): void
    {
        $id = $this->buatLaporan();
        $this->model->recordHistory($id, null, 'Pengguna', 'Laporan dibuat', 'tes');

        self::assertTrue($this->model->delete($id));
        self::assertNull($this->fetchLaporan($id));

        $stmt = $this->conn->prepare('SELECT COUNT(*) AS j FROM surat_kerusakan WHERE id_laporan = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        self::assertSame(0, (int) $stmt->get_result()->fetch_assoc()['j']);

        $stmt = $this->conn->prepare('SELECT COUNT(*) AS j FROM laporan_riwayat WHERE laporan_id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        self::assertSame(0, (int) $stmt->get_result()->fetch_assoc()['j']);
    }

    public function testListingFiltersAndMarksFrequentlyBrokenAsset(): void
    {
        $keyword = $this->unique('UNIK');
        $today = date('Y-m-d');

        for ($i = 1; $i <= 3; $i++) {
            $this->buatLaporan([
                'tanggal' => $today,
                'rincian_kerusakan' => $keyword . ' laporan ' . $i,
                'status_penanganan' => $i === 3 ? 'Proses' : 'Pending',
            ]);
        }

        $filters = ['search' => $keyword];
        self::assertSame(3, $this->model->countFiltered($filters));

        $rows = $this->model->getListing($filters, 10, 0);
        self::assertCount(3, $rows);
        foreach ($rows as $row) {
            self::assertTrue($row['sering_rusak']);
            self::assertSame(3, (int) $row['kerusakan_90h']);
            self::assertArrayHasKey('keterangan_tambahan', $row);
        }

        $prosesRows = $this->model->getListing(['search' => $keyword, 'status' => 'Proses'], 10, 0);
        self::assertCount(1, $prosesRows);
        self::assertSame('Proses', $prosesRows[0]['status_penanganan']);
        self::assertSame(1, $this->model->countFiltered(['search' => $keyword, 'status' => 'Proses']));
    }

    public function testStatsByPeriodeCountsPendingAndSelesai(): void
    {
        $this->buatLaporan([
            'tanggal' => '2031-05-10',
            'waktu_kejadian' => null,
            'status_penanganan' => 'Pending',
        ]);
        $this->buatLaporan([
            'tanggal' => '2031-05-11',
            'waktu_kejadian' => null,
            'status_penanganan' => 'Selesai',
        ]);

        $stats = $this->model->statsByPeriode('2031-05');
        self::assertSame(2, $stats['total']);
        self::assertSame(1, $stats['pending']);
        self::assertSame(1, $stats['selesai']);
    }
}
