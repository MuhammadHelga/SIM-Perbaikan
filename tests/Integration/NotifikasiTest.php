<?php

declare(strict_types=1);

namespace Tests\Integration;

use LaporanRepository;
use LaporanWorkflowService;
use NotifikasiRepository;
use Tests\Support\DatabaseTestCase;

final class NotifikasiTest extends DatabaseTestCase
{
    private function ticketInput(int $unitId, array $overrides = []): array
    {
        return array_merge([
            'barang_id' => 0,
            'unit_id' => $unitId,
            'jenis_poli' => '',
            'tanggal' => '2040-03-01',
            'waktu_kejadian' => '',
            'aset_id' => 0,
            'no_seri' => '',
            'tipe_barang' => '',
            'rincian_kerusakan' => 'Keluhan uji notifikasi ' . $this->unique('N'),
            'uraian_kegiatan' => '',
            'status' => 'Pending',
            'prioritas' => 'Sedang',
            'kategori' => 'Akun & Akses',
        ], $overrides);
    }

    public function testTicketActivityCreatesReadableAndCascadeNotifications(): void
    {
        $unitId = $this->createRuangan('Ruangan Notifikasi Uji');
        $pelaporId = $this->createUser('pelapor', null, 'Pelapor Notif', $unitId);
        $teknisiId = $this->createUser('teknisi', null, 'Teknisi Notif');
        $adminId = $this->createUser('admin', null, 'Admin Notif');

        $workflow = new LaporanWorkflowService($this->conn);
        $repo = new LaporanRepository($this->conn);
        $notif = new NotifikasiRepository($this->conn);

        [$data, $errors] = validateLaporanInput($this->conn, $this->ticketInput($unitId));
        self::assertSame([], $errors);
        $id = $workflow->buatLaporan($data, $pelaporId, 'Pelapor Notif', $pelaporId);

        $row = $repo->getById($id);
        $nomor = (string) $row['nomor_tiket'];

        // Tiket baru: admin & teknisi dapat notifikasi; pelapor (pembuat) tidak.
        self::assertGreaterThanOrEqual(1, $notif->countUnread($teknisiId));
        self::assertGreaterThanOrEqual(1, $notif->countUnread($adminId));
        self::assertSame(0, $notif->countUnread($pelaporId));

        $notifTeknisi = $notif->getForUser($teknisiId);
        self::assertSame('tiket_baru', $notifTeknisi[0]['tipe']);
        self::assertSame($id, $notifTeknisi[0]['laporan_id']);
        self::assertSame($nomor, $notifTeknisi[0]['nomor_tiket']);
        self::assertStringContainsString($nomor, $notifTeknisi[0]['judul']);
        self::assertStringContainsString('Akun & Akses', $notifTeknisi[0]['pesan']);

        // Tandai dibaca.
        self::assertTrue($notif->markAllRead($teknisiId));
        self::assertSame(0, $notif->countUnread($teknisiId));
        self::assertSame(1, $notif->getForUser($teknisiId)[0]['is_read']);

        // Penugasan: teknisi + pelapor dapat notifikasi; admin (aktor) tidak.
        self::assertTrue($notif->markAllRead($adminId));
        self::assertTrue($notif->markAllRead($pelaporId));
        self::assertTrue($workflow->tetapkanTeknisi($id, $teknisiId, 'Teknisi Notif', $adminId, 'Admin Notif'));

        self::assertSame('penugasan', $notif->getForUser($teknisiId)[0]['tipe']);
        self::assertSame('penugasan', $notif->getForUser($pelaporId)[0]['tipe']);
        self::assertSame(0, $notif->countUnread($adminId));

        // Komentar pelapor -> teknisi dapat; pelapor (aktor) tidak.
        self::assertTrue($notif->markAllRead($teknisiId));
        self::assertTrue($notif->markAllRead($pelaporId));
        self::assertTrue($workflow->tambahKomentar($id, $pelaporId, 'Pelapor Notif', 'Mohon segera dicek.'));
        $komentarTeknisi = $notif->getForUser($teknisiId);
        self::assertSame('komentar', $komentarTeknisi[0]['tipe']);
        self::assertStringContainsString('Pelapor Notif: Mohon segera dicek.', $komentarTeknisi[0]['pesan']);
        self::assertSame(0, $notif->countUnread($pelaporId));

        // Komentar teknisi -> pelapor dapat; teknisi (aktor) tidak.
        self::assertTrue($notif->markAllRead($teknisiId));
        self::assertTrue($workflow->tambahKomentar($id, $teknisiId, 'Teknisi Notif', 'Sedang dicek.'));
        self::assertSame('komentar', $notif->getForUser($pelaporId)[0]['tipe']);
        self::assertSame(0, $notif->countUnread($teknisiId));

        // Perubahan status -> pelapor & teknisi dapat; admin (aktor) tidak.
        self::assertTrue($notif->markAllRead($pelaporId));
        self::assertTrue($notif->markAllRead($teknisiId));
        self::assertTrue($notif->markAllRead($adminId));
        $existing = $repo->getById($id);
        [$updateData, $updateErrors] = validateLaporanInput($this->conn, $this->ticketInput($unitId, [
            'status' => 'Proses',
            'prioritas' => 'Tinggi',
        ]));
        self::assertSame([], $updateErrors);
        self::assertTrue($workflow->perbaruiLaporan($id, $updateData, $existing, $adminId, 'Admin Notif'));

        $notifPelapor = $notif->getForUser($pelaporId);
        self::assertSame('status', $notifPelapor[0]['tipe']);
        self::assertStringContainsString('Baru menjadi Dikerjakan', $notifPelapor[0]['pesan']);
        self::assertSame('status', $notif->getForUser($teknisiId)[0]['tipe']);
        self::assertSame(0, $notif->countUnread($adminId));

        // Hapus tiket -> notifikasi ikut terhapus.
        self::assertTrue($workflow->hapus($id));
        $stmt = $this->conn->prepare('SELECT COUNT(*) AS j FROM notifikasi WHERE laporan_id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        self::assertSame(0, (int) $stmt->get_result()->fetch_assoc()['j']);
    }
}
