<?php

declare(strict_types=1);

namespace Tests\Integration;

use Tests\Support\DatabaseTestCase;

final class LaporanValidatorTest extends DatabaseTestCase
{
    private int $ruanganId;
    private int $barangId;
    private int $asetId;
    private string $serial;
    private string $tipe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->serial = strtoupper($this->unique('SN'));
        $this->tipe = 'HP ProDesk Uji';
        $this->ruanganId = $this->createRuangan('Ruangan Uji');
        $this->barangId = $this->createBarang('Komputer Uji');
        $this->asetId = $this->createAset($this->ruanganId, $this->barangId, $this->serial, $this->tipe);
    }

    private function validInput(array $overrides = []): array
    {
        return array_merge([
            'barang_id' => $this->barangId,
            'unit_id' => $this->ruanganId,
            'jenis_poli' => '',
            'tanggal' => '2026-03-10',
            'waktu_kejadian' => '',
            'aset_id' => $this->asetId,
            'no_seri' => 'SN-KIRIMAN-SALAH',
            'tipe_barang' => 'TIPE-KIRIMAN-SALAH',
            'rincian_kerusakan' => 'Rusak ringan',
            'uraian_kegiatan' => '',
            'status' => 'Pending',
        ], $overrides);
    }

    public function testValidInputReturnsCleanDataAndTrustsAssetFields(): void
    {
        [$data, $errors] = validateLaporanInput($this->conn, $this->validInput());

        self::assertSame([], $errors);
        self::assertSame($this->barangId, $data['barang_id']);
        self::assertSame($this->ruanganId, $data['unit_id']);
        self::assertSame($this->asetId, $data['aset_id']);
        self::assertSame($this->serial, $data['no_seri']);
        self::assertSame($this->tipe, $data['tipe']);
        self::assertSame('2026-03-10', $data['tanggal']);
        self::assertNull($data['waktu_kejadian']);
        self::assertSame('', $data['jenis_poli']);
        self::assertSame('Hardware', $data['kategori']);
    }

    public function testCategoryIsValidatedAndDefaultsToHardware(): void
    {
        $jaringanBarang = $this->createBarang('Jaringan Uji', null, 'Jaringan');
        [$data, $errors] = validateLaporanInput($this->conn, $this->validInput([
            'kategori' => 'Jaringan',
            'barang_id' => $jaringanBarang,
            'aset_id' => 0,
            'no_seri' => '',
            'tipe_barang' => '',
        ]));
        self::assertSame([], $errors);
        self::assertSame('Jaringan', $data['kategori']);
        self::assertSame($jaringanBarang, $data['barang_id']);

        [, $invalidErrors] = validateLaporanInput($this->conn, $this->validInput([
            'kategori' => 'Kategori Ngawur',
        ]));
        self::assertContains('Kategori tiket tidak valid.', $invalidErrors);
    }

    public function testBarangCategoryMustMatchKategoriMasalah(): void
    {
        // Barang default kategori Hardware tidak cocok dengan Aplikasi / SIMRS.
        [, $errors] = validateLaporanInput($this->conn, $this->validInput([
            'kategori' => 'Aplikasi / SIMRS',
        ]));
        self::assertContains('Jenis barang tidak sesuai dengan kategori masalah.', $errors);

        // Boleh tanpa aset selama master barangnya berkategori Aplikasi.
        $appBarang = $this->createBarang('SIMRS Uji', null, 'Aplikasi');
        [$data, $appErrors] = validateLaporanInput($this->conn, $this->validInput([
            'kategori' => 'Aplikasi / SIMRS',
            'barang_id' => $appBarang,
            'aset_id' => 0,
            'no_seri' => '',
            'tipe_barang' => '',
        ]));
        self::assertSame([], $appErrors);
        self::assertSame($appBarang, $data['barang_id']);
        self::assertSame('Aplikasi / SIMRS', $data['kategori']);

        // Akun & Akses juga menerima barang kategori Aplikasi/Lainnya.
        $lainBarang = $this->createBarang('Lainnya Uji', null, 'Lainnya');
        [$akunData, $akunErrors] = validateLaporanInput($this->conn, $this->validInput([
            'kategori' => 'Akun & Akses',
            'barang_id' => $lainBarang,
            'aset_id' => 0,
            'no_seri' => '',
            'tipe_barang' => '',
        ]));
        self::assertSame([], $akunErrors);
        self::assertSame($lainBarang, $akunData['barang_id']);

        // Pasangan lama yang tidak berubah tetap boleh disimpan saat edit.
        $legacyRow = ['id_barang' => $this->barangId, 'kategori' => 'Aplikasi / SIMRS'];
        [$legacyData, $legacyErrors] = validateLaporanInput(
            $this->conn,
            $this->validInput(['kategori' => 'Aplikasi / SIMRS']),
            null,
            false,
            $legacyRow
        );
        self::assertSame([], $legacyErrors);
        self::assertSame($this->barangId, $legacyData['barang_id']);
    }

    public function testAssetIsOptionalForNonPerangkatTicket(): void
    {
        [$data, $errors] = validateLaporanInput($this->conn, $this->validInput([
            'barang_id' => 0,
            'aset_id' => 0,
            'no_seri' => '',
            'tipe_barang' => '',
            'kategori' => 'Aplikasi / SIMRS',
            'rincian_kerusakan' => 'Login SIMRS gagal',
        ]));

        self::assertSame([], $errors);
        self::assertNull($data['barang_id']);
        self::assertNull($data['aset_id']);
        self::assertNull($data['no_seri']);
        self::assertSame('', $data['tipe']);
        self::assertSame('Aplikasi / SIMRS', $data['kategori']);
    }

    public function testRejectsUnknownUnitAndBarang(): void
    {
        [$data, $errors] = validateLaporanInput($this->conn, $this->validInput([
            'barang_id' => 999999,
            'unit_id' => 999999,
            'aset_id' => 0,
        ]));

        self::assertContains('Jenis barang tidak valid.', $errors);
        self::assertContains('Unit/ruangan tidak valid.', $errors);
        self::assertNotSame($this->barangId, $data['barang_id']);
    }

    public function testRejectsAssetThatDoesNotMatchUnitOrBarang(): void
    {
        $otherRuangan = $this->createRuangan('Ruangan Lain');
        $otherBarang = $this->createBarang('Barang Lain');
        $otherAset = $this->createAset($otherRuangan, $otherBarang, null, 'Lain');

        [$data, $errors] = validateLaporanInput($this->conn, $this->validInput([
            'aset_id' => $otherAset,
        ]));

        self::assertContains('Aset terpilih tidak sesuai unit/ruangan dan jenis barang.', $errors);
        self::assertNull($data['aset_id']);
    }

    public function testTicketWithBarangButWithoutAssetIsAllowed(): void
    {
        [$data, $errors] = validateLaporanInput($this->conn, $this->validInput([
            'aset_id' => 0,
            'no_seri' => '',
            'tipe_barang' => '',
        ]));

        self::assertSame([], $errors);
        self::assertSame($this->barangId, $data['barang_id']);
        self::assertNull($data['aset_id']);
    }

    public function testPoliRequiresKnownJenisPoli(): void
    {
        $poliId = $this->createRuangan('POLI');
        $poliAset = $this->createAset($poliId, $this->barangId, $this->serial . '-P', $this->tipe);

        [, $errors] = validateLaporanInput($this->conn, $this->validInput([
            'unit_id' => $poliId,
            'aset_id' => $poliAset,
            'jenis_poli' => '',
        ]));
        self::assertContains('Jenis poli wajib dipilih.', $errors);

        [$data, $validErrors] = validateLaporanInput($this->conn, $this->validInput([
            'unit_id' => $poliId,
            'aset_id' => $poliAset,
            'jenis_poli' => 'Poli Anak',
        ]));
        self::assertSame([], $validErrors);
        self::assertSame('Poli Anak', $data['jenis_poli']);

        [$legacyData, $legacyErrors] = validateLaporanInput(
            $this->conn,
            $this->validInput([
                'unit_id' => $poliId,
                'aset_id' => $poliAset,
                'jenis_poli' => 'Poli Lama',
            ]),
            'Poli Lama'
        );
        self::assertSame([], $legacyErrors);
        self::assertSame('Poli Lama', $legacyData['jenis_poli']);

        // Unit non-POLI: jenis_poli dari input diabaikan.
        [$nonPoliData, $nonPoliErrors] = validateLaporanInput($this->conn, $this->validInput([
            'jenis_poli' => 'Poli Anak',
        ]));
        self::assertSame([], $nonPoliErrors);
        self::assertSame('', $nonPoliData['jenis_poli']);
    }

    public function testRejectsTooLongTextAndInvalidEnums(): void
    {
        [, $errors] = validateLaporanInput($this->conn, $this->validInput([
            'aset_id' => 0,
            'no_seri' => str_repeat('S', 51),
            'tipe_barang' => str_repeat('T', 81),
            'rincian_kerusakan' => str_repeat('R', 301),
            'uraian_kegiatan' => str_repeat('U', 501),
            'status' => 'Status Aneh',
        ]), null, true);

        self::assertContains('Rincian kerusakan maksimal 300 karakter.', $errors);
        self::assertContains('Uraian kegiatan maksimal 500 karakter.', $errors);
        self::assertContains('No seri maksimal 50 karakter.', $errors);
        self::assertContains('Tipe barang maksimal 80 karakter.', $errors);
        self::assertContains('Status penanganan tidak valid.', $errors);
    }

    public function testWaktuKejadianOverridesTanggalAndRejectsInvalidValue(): void
    {
        [$data, $errors] = validateLaporanInput($this->conn, $this->validInput([
            'tanggal' => '2026-03-10',
            'waktu_kejadian' => '2026-03-15T14:30',
        ]));
        self::assertSame([], $errors);
        self::assertSame('2026-03-15', $data['tanggal']);
        self::assertSame('2026-03-15 14:30:00', $data['waktu_kejadian']);

        [, $invalidErrors] = validateLaporanInput($this->conn, $this->validInput([
            'waktu_kejadian' => '2026-02-30T10:00',
        ]));
        self::assertContains('Waktu kejadian/laporan diterima tidak valid.', $invalidErrors);
    }

    public function testRejectsInvalidTanggalAndMissingRincian(): void
    {
        [, $errors] = validateLaporanInput($this->conn, $this->validInput([
            'tanggal' => '10-03-2026',
            'rincian_kerusakan' => '   ',
        ]));

        self::assertContains('Format tanggal tidak valid.', $errors);
        self::assertContains('Rincian kerusakan wajib diisi.', $errors);
    }
}
