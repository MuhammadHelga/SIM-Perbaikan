<?php

declare(strict_types=1);

namespace Tests\Integration;

use LaporanRepository;
use LaporanWorkflowService;
use Tests\Support\DatabaseTestCase;

final class AccSuratTest extends DatabaseTestCase
{
    private function ticketInput(int $unitId, array $overrides = []): array
    {
        return array_merge([
            'barang_id' => 0,
            'unit_id' => $unitId,
            'jenis_poli' => '',
            'tanggal' => '2042-06-01',
            'waktu_kejadian' => '',
            'aset_id' => 0,
            'no_seri' => '',
            'tipe_barang' => '',
            'rincian_kerusakan' => 'Keluhan ACC ' . $this->unique('A'),
            'uraian_kegiatan' => '',
            'status' => 'Pending',
            'prioritas' => 'Sedang',
            'kategori' => 'Hardware',
        ], $overrides);
    }

    public function testAccFilterAndActionOnlyApplyToHardwareThatWasSent(): void
    {
        $unitId = $this->createRuangan('Unit ACC Surat');
        $pelaporId = $this->createUser('pelapor', null, 'Pelapor ACC', $unitId);
        $adminId = $this->createUser('admin', null, 'Admin ACC');
        $kabagId = $this->createUser('kabag', null, 'Kabag ACC');

        $workflow = new LaporanWorkflowService($this->conn);
        $repo = new LaporanRepository($this->conn);
        $keyword = $this->unique('ACCTEST');

        // 1) Hardware yang dikirim ke vendor.
        [$hwSentData, $e1] = validateLaporanInput($this->conn, $this->ticketInput($unitId, [
            'kategori' => 'Hardware',
            'rincian_kerusakan' => $keyword . ' hardware terkirim',
        ]));
        self::assertSame([], $e1);
        $idHwSent = $workflow->buatLaporan($hwSentData, $pelaporId, 'Pelapor ACC', $pelaporId);
        self::assertTrue($workflow->kirim($idHwSent, date('Y-m-d'), $adminId, 'Admin ACC'));

        // 2) Hardware yang belum dikirim.
        [$hwUnsentData, $e2] = validateLaporanInput($this->conn, $this->ticketInput($unitId, [
            'kategori' => 'Hardware',
            'rincian_kerusakan' => $keyword . ' hardware belum',
        ]));
        self::assertSame([], $e2);
        $idHwUnsent = $workflow->buatLaporan($hwUnsentData, $pelaporId, 'Pelapor ACC', $pelaporId);

        // 3) Non-Hardware (walaupun punya baris surat default acc_status='menunggu').
        [$swData, $e3] = validateLaporanInput($this->conn, $this->ticketInput($unitId, [
            'kategori' => 'Aplikasi / SIMRS',
            'rincian_kerusakan' => $keyword . ' software',
        ]));
        self::assertSame([], $e3);
        $idSw = $workflow->buatLaporan($swData, $pelaporId, 'Pelapor ACC', $pelaporId);

        // Filter "Menunggu ACC" hanya mengambil Hardware yang sudah dikirim.
        $menunggu = $repo->getListing(['search' => $keyword, 'acc' => 'menunggu'], 10, 0);
        self::assertCount(1, $menunggu);
        self::assertSame($idHwSent, (int) $menunggu[0]['id']);
        self::assertSame(1, $repo->countFiltered(['search' => $keyword, 'acc' => 'menunggu']));
        self::assertSame('menunggu', $repo->getById($idSw)['acc_status']);

        // ACC non-Hardware ditolak server-side.
        $accSw = $workflow->acc($idSw, $kabagId, 'Kabag ACC');
        self::assertFalse($accSw['ok']);
        self::assertStringContainsString('Hardware', (string) ($accSw['reason'] ?? ''));

        // ACC Hardware terkirim berhasil; filter diacc hanya memuat Hardware tersebut.
        $accHw = $workflow->acc($idHwSent, $kabagId, 'Kabag ACC');
        self::assertTrue($accHw['ok']);
        self::assertSame('diacc', $repo->getById($idHwSent)['acc_status']);

        $diacc = $repo->getListing(['search' => $keyword, 'acc' => 'diacc'], 10, 0);
        self::assertCount(1, $diacc);
        self::assertSame($idHwSent, (int) $diacc[0]['id']);

        // Hardware belum dikirim dan non-Hardware tidak masuk sebagai menunggu.
        self::assertSame(0, $repo->countFiltered(['search' => $keyword, 'acc' => 'menunggu']));
        self::assertNotSame($idHwUnsent, $idHwSent);
    }
}
