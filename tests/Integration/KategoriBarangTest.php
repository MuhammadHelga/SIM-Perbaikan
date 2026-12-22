<?php

declare(strict_types=1);

namespace Tests\Integration;

use Barang;
use KategoriBarang;
use kategoriBarangController;
use LaporanRepository;
use StatistikRepository;
use Tests\Support\DatabaseTestCase;

final class KategoriBarangTest extends DatabaseTestCase
{
    public function testMasterKategoriCrudAndBarangAssignment(): void
    {
        $controller = new kategoriBarangController($this->conn);
        $barangModel = new Barang($this->conn);

        $aktif = $controller->index()->fetch_all(MYSQLI_ASSOC);
        $namaAktif = array_column($aktif, 'nama');
        self::assertContains('Hardware', $namaAktif);
        self::assertContains('Printer', $namaAktif);
        self::assertContains('Scanner', $namaAktif);
        self::assertContains('CCTV', $namaAktif);

        $namaKategori = $this->unique('Kategori Uji');
        self::assertTrue($controller->store($namaKategori, 99));
        $kategori = null;
        foreach ($controller->indexAll()->fetch_all(MYSQLI_ASSOC) as $row) {
            if ($row['nama'] === $namaKategori) {
                $kategori = $row;
                break;
            }
        }
        self::assertNotNull($kategori);
        $idKategori = (int) $kategori['id'];
        self::assertSame(99, (int) $kategori['urutan']);
        self::assertSame(1, (int) $kategori['aktif']);
        self::assertTrue($controller->namaExists($namaKategori));
        self::assertFalse($controller->namaExists($namaKategori, $idKategori));

        $namaBaru = $namaKategori . ' Edit';
        self::assertTrue($controller->update($idKategori, $namaBaru, 5));
        self::assertSame($namaBaru, $controller->show($idKategori)['nama']);

        $kodeBarang = strtoupper($this->unique('KBR'));
        self::assertTrue($barangModel->create($kodeBarang, 'Barang Kategori Uji', $idKategori));
        $stmt = $this->conn->prepare('SELECT * FROM barang WHERE kode_barang = ? LIMIT 1');
        $stmt->bind_param('s', $kodeBarang);
        $stmt->execute();
        $barang = $stmt->get_result()->fetch_assoc();
        self::assertNotNull($barang);
        $idBarang = (int) $barang['id'];
        self::assertSame($idKategori, (int) $barang['id_kategori']);
        self::assertSame($namaBaru, $barang['kategori']);
        self::assertSame($namaBaru, $barangModel->getById($idBarang)['nama_kategori']);
        self::assertSame(1, $controller->countUsed($idKategori));

        // Kategori yang masih dipakai tidak boleh dinonaktifkan/dihapus (guard route memakai countUsed).
        self::assertSame(1, $controller->countUsed($idKategori));

        // Update barang dengan kategori tetap sinkron.
        $namaKategoriLain = $this->unique('Kategori Lain');
        self::assertTrue($controller->store($namaKategoriLain, $controller->nextUrutan()));
        $idLain = null;
        foreach ($controller->indexAll()->fetch_all(MYSQLI_ASSOC) as $row) {
            if ($row['nama'] === $namaKategoriLain) {
                $idLain = (int) $row['id'];
                break;
            }
        }
        self::assertNotNull($idLain);
        self::assertTrue($barangModel->update($idBarang, $kodeBarang, 'Barang Kategori Uji', $idLain));
        $updated = $barangModel->getById($idBarang);
        self::assertSame($idLain, (int) $updated['id_kategori']);
        self::assertSame($namaKategoriLain, $updated['nama_kategori']);
        self::assertSame($namaKategoriLain, $updated['kategori']);

        // Rename kategori ikut memperbarui tampilan barang & kolom kategori lama.
        $namaLainBaru = $namaKategoriLain . ' Edit';
        self::assertTrue($controller->update($idLain, $namaLainBaru, 7));
        $updated = $barangModel->getById($idBarang);
        self::assertSame($namaLainBaru, $updated['nama_kategori']);
        self::assertSame($namaLainBaru, $updated['kategori']);

        // Kategori yang sudah tidak dipakai bisa dinonaktifkan dan diaktifkan kembali.
        self::assertSame(1, $controller->countUsed($idLain));
        self::assertSame(0, $controller->countUsed($idKategori));
        self::assertTrue($controller->destroy($idKategori));
        self::assertSame(0, (int) $controller->show($idKategori)['aktif']);
        self::assertTrue($controller->restore($idKategori));
        self::assertSame(1, (int) $controller->show($idKategori)['aktif']);
    }

    public function testVendorReportUsesDynamicBarangCategories(): void
    {
        $model = new KategoriBarang($this->conn);
        $controller = new kategoriBarangController($this->conn);

        // Isolasi kolom: matikan kategori seed agar hanya kategori uji yang tampil.
        $this->conn->query('UPDATE kategori_barang SET aktif = 0');

        $namaA = $this->unique('Kategori A');
        $namaB = $this->unique('Kategori B');
        $namaNonaktif = $this->unique('Kategori Nonaktif');
        self::assertTrue($controller->store($namaA, 2));
        self::assertTrue($controller->store($namaB, 1));
        self::assertTrue($controller->store($namaNonaktif, 0));
        $ids = [];
        foreach ($controller->indexAll()->fetch_all(MYSQLI_ASSOC) as $row) {
            $ids[$row['nama']] = (int) $row['id'];
        }
        self::assertArrayHasKey($namaA, $ids);
        self::assertArrayHasKey($namaB, $ids);
        self::assertArrayHasKey($namaNonaktif, $ids);
        self::assertTrue($controller->destroy($ids[$namaNonaktif]));

        $unitId = $this->createRuangan('Ruangan Vendor Uji');
        // Sengaja nama barang mengandung "Printer", tetapi kategorinya A;
        // laporan harus mengikuti kategori barang, bukan tebakan nama.
        $barangA = $this->createBarang('Printer Bukan Kategori Printer', null, $namaA);
        $barangB = $this->createBarang('Barang Uji B', null, $namaB);
        $repo = new LaporanRepository($this->conn);

        $buatTiket = function (int $barangId, string $tanggal, string $tglKirim) use ($repo, $unitId): int {
            $id = $repo->create(
                $barangId,
                $unitId,
                '',
                $tanggal,
                null,
                'SN-VENDOR',
                'Keluhan vendor ' . $this->unique('V'),
                '',
                'Pending',
                'Sedang',
                null,
                'Tipe Uji',
                null,
                'Hardware',
                null
            );
            self::assertIsInt($id);
            $id = (int) $id;
            self::assertTrue($repo->kirim($id, $tglKirim));

            return $id;
        };

        $buatTiket($barangA, '2045-01-02', '2045-01-05');
        $buatTiket($barangA, '2045-01-10', '2045-01-12');
        $buatTiket($barangB, '2045-02-03', '2045-02-07');
        // Belum dikirim dan di luar tahun: tidak dihitung.
        $idBelum = (int) $repo->create(
            $barangA,
            $unitId,
            '',
            '2045-03-01',
            null,
            'SN-VENDOR',
            'Belum dikirim ' . $this->unique('V'),
            '',
            'Pending',
            'Sedang',
            null,
            'Tipe Uji',
            null,
            'Hardware',
            null
        );
        self::assertGreaterThan(0, $idBelum);
        $buatTiket($barangA, '2044-05-02', '2044-05-05');

        $stats = new StatistikRepository($this->conn);
        $data = $stats->monthlyKirimVendor(2045);

        // Kolom aktif berurutan sesuai urutan master; kategori nonaktif tanpa data tidak tampil.
        self::assertSame(
            [
                ['id' => $ids[$namaB], 'nama' => $namaB],
                ['id' => $ids[$namaA], 'nama' => $namaA],
            ],
            $data['columns']
        );
        self::assertSame(3, $data['totals']['total']);
        self::assertSame(2, $data['totals']['by_category'][$ids[$namaA]]);
        self::assertSame(1, $data['totals']['by_category'][$ids[$namaB]]);

        $jan = $data['rows'][0];
        self::assertSame('JANUARI', $jan['nama']);
        self::assertSame(2, $jan['total']);
        self::assertSame(2, $jan['counts'][$ids[$namaA]]);
        self::assertSame(0, $jan['counts'][$ids[$namaB]] ?? 0);
        self::assertSame(1, $jan['rank']);

        $feb = $data['rows'][1];
        self::assertSame('FEBRUARI', $feb['nama']);
        self::assertSame(1, $feb['total']);
        self::assertSame(1, $feb['counts'][$ids[$namaB]]);
        self::assertSame(0, $feb['counts'][$ids[$namaA]] ?? 0);
        self::assertSame(2, $feb['rank']);

        self::assertSame(0, $data['rows'][2]['total']);
    }
}
