<?php

/**
 * Orkestrasi alur kerja laporan kerusakan yang melibatkan transaksi
 * dan pencatatan riwayat: buat/ubah, kirim/terima, surat, dan ACC kabag.
 */
class LaporanWorkflowService
{
    private mysqli $conn;
    private LaporanRepository $laporan;
    private LaporanHistoryRepository $history;
    private SuratKerusakanRepository $surat;
    private TiketKomentarRepository $komentar;
    private NotifikasiRepository $notifikasi;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
        $this->laporan = new LaporanRepository($conn);
        $this->history = new LaporanHistoryRepository($conn);
        $this->surat = new SuratKerusakanRepository($conn);
        $this->komentar = new TiketKomentarRepository($conn);
        $this->notifikasi = new NotifikasiRepository($conn);
    }

    private function ringkas(string $text, int $max = 120): string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', $text));
        if (mb_strlen($text) <= $max) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, $max - 1)) . '…';
    }

    private function actorRole(?int $userId): string
    {
        return (string) ($this->laporan->getUserRole($userId) ?? '');
    }

    /** Catat respons pertama hanya bila aktor adalah petugas IT (admin/teknisi). */
    private function catatResponsPertama(int $laporanId, ?int $userId): void
    {
        if (in_array($this->actorRole($userId), ['admin', 'teknisi'], true)) {
            $this->laporan->markFirstResponse($laporanId);
        }
    }

    /**
     * Kirim notifikasi ke banyak user (tanpa duplikat, kecuali aktor).
     *
     * @param array<int, int|null> $userIds
     */
    private function kirimNotifikasiKeBanyak(
        array $userIds,
        int $laporanId,
        string $tipe,
        string $judul,
        string $pesan,
        ?int $kecualiUserId = null
    ): void {
        $seen = [];
        foreach ($userIds as $uid) {
            $uid = (int) $uid;
            if ($uid <= 0 || $uid === $kecualiUserId || isset($seen[$uid])) {
                continue;
            }
            $seen[$uid] = true;
            $this->notifikasi->create($uid, $laporanId, $tipe, $judul, $pesan);
        }
    }

    /** Kirim notifikasi perubahan status ke pelapor + teknisi (kecuali aktor). */
    private function kirimNotifikasiPerubahanStatus(
        int $id,
        string $statusLama,
        string $statusBaru,
        ?int $kecualiUserId
    ): void {
        $row = $this->laporan->getById($id);
        if (!$row) {
            return;
        }
        $nomor = (string) ($row['nomor_tiket'] ?? ('#' . $id));
        $this->kirimNotifikasiKeBanyak(
            [
                isset($row['id_pelapor']) ? (int) $row['id_pelapor'] : 0,
                isset($row['id_teknisi']) ? (int) $row['id_teknisi'] : 0,
            ],
            $id,
            'status',
            'Status tiket ' . $nomor . ' diperbarui',
            'Status berubah dari ' . tiketStatusLabel($statusLama)
                . ' menjadi ' . tiketStatusLabel($statusBaru) . '.',
            $kecualiUserId
        );
    }

    /**
     * Buat laporan + baris surat pendamping tanpa riwayat/transaksi.
     * Dipakai oleh alur simpan (yang membungkus transaksi) dan facade lama.
     *
     * @return int|false
     */
    public function createReport(
        $id_barang,
        $id_ruangan,
        $jenis_poli,
        $tanggal,
        $waktu_kejadian,
        $serial_number,
        $rincian_kerusakan,
        $uraian_kegiatan,
        $status_penanganan,
        $prioritas = 'Sedang',
        $id_user = null,
        $tipe_barang = null,
        $id_aset = null,
        $kategori = 'Hardware',
        $id_pelapor = null
    ) {
        $newId = $this->laporan->create(
            $id_barang,
            $id_ruangan,
            $jenis_poli,
            $tanggal,
            $waktu_kejadian,
            $serial_number,
            $rincian_kerusakan,
            $uraian_kegiatan,
            $status_penanganan,
            $prioritas,
            $id_user,
            $tipe_barang,
            $id_aset,
            $kategori,
            $id_pelapor
        );

        if ($newId) {
            $this->surat->ensureSurat((int) $newId);
            $nomorTiket = sprintf('TKT-%s-%04d', date('Y'), (int) $newId);
            if (!$this->laporan->setNomorTiket((int) $newId, $nomorTiket)) {
                throw new RuntimeException('Gagal membuat nomor tiket.');
            }
        }

        return $newId;
    }

    /**
     * Buat laporan baru + riwayat dalam satu transaksi.
     *
     * @param array<string,mixed> $data hasil LaporanValidator::validate()
     */
    public function buatLaporan(
        array $data,
        ?int $userId,
        string $actorName,
        ?int $pelaporId = null
    ): int {
        $this->conn->begin_transaction();
        try {
            $newId = (int) $this->createReport(
                $data['barang_id'],
                $data['unit_id'],
                $data['jenis_poli'],
                $data['tanggal'],
                $data['waktu_kejadian'],
                $data['no_seri'],
                $data['rincian'],
                $data['uraian'],
                $data['status'],
                $data['prioritas'],
                $userId,
                $data['tipe'] ?? null,
                $data['aset_id'] ?? null,
                $data['kategori'] ?? 'Hardware',
                $pelaporId ?? $userId
            );

            $detail = 'Laporan dibuat dengan status ' . $data['status']
                . ' dan prioritas ' . $data['prioritas'] . '.'
                . ($data['waktu_kejadian'] !== null
                    ? ' Waktu kejadian/Laporan diterima: ' . $data['waktu_kejadian'] . '.'
                    : ' Waktu kejadian/Laporan diterima belum dicatat.');

            if ($newId < 1 || !$this->history->recordHistory(
                $newId,
                $userId,
                $actorName,
                'Laporan dibuat',
                $detail,
                null,
                (string) $data['status']
            )) {
                throw new RuntimeException('Gagal mencatat pembuatan laporan.');
            }

            // Notifikasi tiket baru untuk admin/teknisi (kecuali pembuat).
            $row = $this->laporan->getById($newId);
            if ($row) {
                $nomor = (string) ($row['nomor_tiket'] ?? ('#' . $newId));
                $judul = 'Tiket baru ' . $nomor;
                $pesan = 'Tiket ' . ($data['kategori'] ?? 'Hardware') . ' dari '
                    . ($row['urusan'] ?? 'Unit') . ': ' . $this->ringkas((string) ($data['rincian'] ?? ''));
                $this->kirimNotifikasiKeBanyak(
                    $this->notifikasi->userIdsByRoles(['admin', 'teknisi']),
                    $newId,
                    'tiket_baru',
                    $judul,
                    $pesan,
                    $userId
                );
            }

            $statusBaru = (string) ($data['status'] ?? 'Pending');
            if (in_array($this->actorRole($userId), ['admin', 'teknisi'], true)) {
                if ($statusBaru !== 'Pending') {
                    $this->laporan->markFirstResponse($newId);
                }
                if ($statusBaru === 'Selesai') {
                    $this->laporan->markResolved($newId);
                }
            }

            $this->conn->commit();

            return $newId;
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /**
     * Perbarui laporan + riwayat perubahan (termasuk transisi status) dalam satu transaksi.
     *
     * @param array<string,mixed> $data
     * @param array<string,mixed> $existing baris lama dari LaporanRepository::getById()
     */
    public function perbaruiLaporan(
        int $id,
        array $data,
        array $existing,
        ?int $userId,
        string $actorName
    ): bool {
        $changes = [];
        $trackedChanges = [
            'tanggal' => ['Tanggal', $existing['tanggal'] ?? '', $data['tanggal']],
            'waktu_kejadian' => [
                'Waktu kejadian/Laporan diterima',
                $existing['waktu_kejadian'] ?? '',
                $data['waktu_kejadian'] ?? '',
            ],
            'no_seri' => ['Nomor seri', $existing['serial_number'] ?? '', $data['no_seri']],
            'tipe_barang' => ['Tipe barang', $existing['tipe_barang'] ?? '', $data['tipe']],
            'rincian_kerusakan' => ['Rincian kerusakan', $existing['rincian_kerusakan'] ?? '', $data['rincian']],
            'uraian_kegiatan' => ['Uraian kegiatan', $existing['uraian_kegiatan'] ?? '', $data['uraian']],
            'status_penanganan' => ['Status penanganan', $existing['status_penanganan'] ?? '', $data['status']],
            'prioritas' => ['Prioritas', $existing['prioritas'] ?? '', $data['prioritas']],
            'kategori' => ['Kategori', $existing['kategori'] ?? '', $data['kategori'] ?? 'Hardware'],
        ];
        foreach ($trackedChanges as [$label, $before, $after]) {
            $before = trim((string) $before);
            $after = trim((string) $after);
            if ($before !== $after) {
                $changes[] = $label . ': ' . ($before === '' ? '(kosong)' : $before)
                    . ' → ' . ($after === '' ? '(kosong)' : $after);
            }
        }
        if ((int) ($existing['id_barang'] ?? 0) !== (int) ($data['barang_id'] ?? 0)) {
            $changes[] = 'Jenis barang diperbarui.';
        }
        if ((int) ($existing['id_ruangan'] ?? 0) !== $data['unit_id']
            || (string) ($existing['jenis_poli'] ?? '') !== $data['jenis_poli']) {
            $changes[] = 'Unit/ruangan atau jenis poli diperbarui.';
        }

        $statusLama = (string) ($existing['status_penanganan'] ?? '');
        $statusBaru = (string) $data['status'];
        $statusBerubah = $statusLama !== '' && $statusLama !== $statusBaru;

        $this->conn->begin_transaction();
        try {
            $updated = $this->laporan->update(
                $id,
                $data['barang_id'],
                $data['unit_id'],
                $data['jenis_poli'],
                $data['tanggal'],
                $data['waktu_kejadian'],
                $data['no_seri'],
                $data['rincian'],
                $data['uraian'],
                $data['status'],
                $data['prioritas'],
                $data['tipe'] ?? null,
                $data['aset_id'] ?? null,
                $data['kategori'] ?? 'Hardware'
            );

            if (!$updated || !$this->history->recordHistory(
                $id,
                $userId,
                $actorName,
                'Laporan diperbarui',
                $changes ? implode('; ', $changes) : 'Laporan disimpan tanpa perubahan nilai.',
                $statusBerubah ? $statusLama : null,
                $statusBerubah ? $statusBaru : null
            )) {
                throw new RuntimeException('Gagal menyimpan perubahan atau riwayat laporan.');
            }

            if ($statusBerubah) {
                $this->kirimNotifikasiPerubahanStatus($id, $statusLama, $statusBaru, $userId);
            }

            if (in_array($this->actorRole($userId), ['admin', 'teknisi'], true)) {
                $this->laporan->markFirstResponse($id);
            }

            if ($statusBerubah) {
                if ($statusBaru === 'Selesai') {
                    $this->laporan->markResolved($id);
                } elseif ($statusLama === 'Selesai') {
                    $this->laporan->clearResolved($id);
                }
            }

            $this->conn->commit();

            return true;
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /** Pending (Baru) -> Proses (Dikerjakan). */
    public function mulaiProses(int $id, ?int $userId, string $actorName): bool
    {
        $row = $this->laporan->getById($id);
        if (!$row || ($row['status_penanganan'] ?? '') !== 'Pending') {
            return false;
        }

        $this->conn->begin_transaction();
        try {
            if (!$this->laporan->transisiStatus($id, 'Pending', 'Proses')) {
                $this->conn->rollback();
                return false;
            }
            $this->catatResponsPertama($id, $userId);
            if (!$this->history->recordHistory(
                $id,
                $userId,
                $actorName,
                'Tiket mulai diproses',
                'Status penanganan: Pending → Proses',
                'Pending',
                'Proses'
            )) {
                throw new RuntimeException('Gagal mencatat perubahan status tiket.');
            }
            $this->kirimNotifikasiPerubahanStatus($id, 'Pending', 'Proses', $userId);
            $this->conn->commit();

            return true;
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /** Pending/Proses -> Selesai. */
    public function selesaikan(int $id, ?int $userId, string $actorName): bool
    {
        $row = $this->laporan->getById($id);
        $statusLama = (string) ($row['status_penanganan'] ?? '');
        if (!$row || !in_array($statusLama, ['Pending', 'Proses'], true)) {
            return false;
        }

        $this->conn->begin_transaction();
        try {
            if (!$this->laporan->transisiStatus($id, $statusLama, 'Selesai')) {
                $this->conn->rollback();
                return false;
            }
            $this->catatResponsPertama($id, $userId);
            $this->laporan->markResolved($id);
            if (!$this->history->recordHistory(
                $id,
                $userId,
                $actorName,
                'Tiket diselesaikan',
                'Status penanganan: ' . $statusLama . ' → Selesai',
                $statusLama,
                'Selesai'
            )) {
                throw new RuntimeException('Gagal mencatat penyelesaian tiket.');
            }
            $this->kirimNotifikasiPerubahanStatus($id, $statusLama, 'Selesai', $userId);
            $this->conn->commit();

            return true;
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /** Selesai -> Proses (buka kembali tiket). */
    public function bukaKembali(int $id, ?int $userId, string $actorName): bool
    {
        $row = $this->laporan->getById($id);
        if (!$row || ($row['status_penanganan'] ?? '') !== 'Selesai') {
            return false;
        }

        $this->conn->begin_transaction();
        try {
            if (!$this->laporan->transisiStatus($id, 'Selesai', 'Proses')) {
                $this->conn->rollback();
                return false;
            }
            $this->laporan->clearResolved($id);
            if (!$this->history->recordHistory(
                $id,
                $userId,
                $actorName,
                'Tiket dibuka kembali',
                'Status penanganan: Selesai → Proses',
                'Selesai',
                'Proses'
            )) {
                throw new RuntimeException('Gagal mencatat pembukaan kembali tiket.');
            }
            $this->kirimNotifikasiPerubahanStatus($id, 'Selesai', 'Proses', $userId);
            $this->conn->commit();

            return true;
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /** Ubah prioritas tiket (aksi triage petugas IT). */
    public function ubahPrioritas(int $id, string $prioritas, ?int $userId, string $actorName): bool
    {
        if (!in_array($prioritas, ['Rendah', 'Sedang', 'Tinggi'], true)) {
            return false;
        }
        $row = $this->laporan->getById($id);
        if (!$row) {
            return false;
        }
        $prioritasLama = (string) ($row['prioritas'] ?? 'Sedang');
        if ($prioritasLama === $prioritas) {
            return true;
        }

        $this->conn->begin_transaction();
        try {
            if (!$this->laporan->setPrioritas($id, $prioritas)) {
                throw new RuntimeException('Gagal mengubah prioritas tiket.');
            }
            $this->catatResponsPertama($id, $userId);
            if (!$this->history->recordHistory(
                $id,
                $userId,
                $actorName,
                'Prioritas diperbarui',
                'Prioritas: ' . $prioritasLama . ' → ' . $prioritas,
                null,
                null
            )) {
                throw new RuntimeException('Gagal mencatat perubahan prioritas.');
            }
            $this->conn->commit();

            return true;
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /**
     * Tandai barang dikirim + catat riwayat dalam satu transaksi.
     * False bila laporan tidak memenuhi syarat (bukan exception).
     */
    public function kirim(int $id, string $tanggal, ?int $userId, string $actorName): bool
    {
        $laporan = $this->laporan->getById($id);
        if (!$laporan || !tiketBisaDikirimVendor($laporan['kategori'] ?? 'Hardware')) {
            return false;
        }

        $this->conn->begin_transaction();
        try {
            if (!$this->laporan->kirim($id, $tanggal)) {
                $this->conn->rollback();
                return false;
            }

            $this->catatResponsPertama($id, $userId);

            if (!$this->history->recordHistory(
                $id,
                $userId,
                $actorName,
                'Barang dikirim',
                'Barang dikirim ke vendor/service.'
            )) {
                $this->conn->rollback();
                return false;
            }

            $this->conn->commit();

            return true;
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /**
     * Tandai barang diterima + catat riwayat dalam satu transaksi.
     */
    public function terima(int $id, string $tanggal, ?int $userId, string $actorName): bool
    {
        $this->conn->begin_transaction();
        try {
            if (!$this->laporan->terima($id, $tanggal)) {
                $this->conn->rollback();
                return false;
            }

            $this->catatResponsPertama($id, $userId);

            if (!$this->history->recordHistory(
                $id,
                $userId,
                $actorName,
                'Barang diterima',
                'Barang diterima kembali dari vendor/service; status penanganan belum otomatis diubah.'
            )) {
                $this->conn->rollback();
                return false;
            }

            $this->conn->commit();

            return true;
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    public function hapus(int $id): bool
    {
        return $this->laporan->delete($id);
    }

    /**
     * Simpan data surat (penandatangan, nomor, tanggal, keterangan).
     * Bila $kirim true, sekaligus menandai barang sudah dikirim. Semua dalam satu transaksi.
     */
    public function prosesSurat(
        int $id,
        string $nama,
        string $jabatan,
        string $nomor,
        ?string $tglSurat,
        ?string $keterangan,
        bool $kirim,
        ?int $userId,
        string $actorName,
        ?string $tanggalKirim = null,
        array $jenisPekerjaan = [],
        array $tindakLanjut = []
    ): bool {
        $laporan = $this->laporan->getById($id);
        if (!$laporan) {
            throw new RuntimeException('Laporan tidak ditemukan.');
        }
        if ($kirim && !tiketBisaDikirimVendor($laporan['kategori'] ?? 'Hardware')) {
            throw new RuntimeException('Tiket non-hardware tidak dapat dikirim ke vendor.');
        }
        if (!$kirim && ($laporan['acc_status'] ?? '') === 'diacc') {
            throw new RuntimeException('Surat sudah di-ACC Kabag dan tidak dapat diubah.');
        }

        $this->conn->begin_transaction();
        try {
            if (!$this->surat->simpanSurat(
                $id,
                $nama,
                $jabatan,
                $nomor,
                $tglSurat,
                $keterangan,
                $jenisPekerjaan,
                $tindakLanjut
            )) {
                throw new RuntimeException('Gagal menyimpan data surat kerusakan.');
            }

            $this->catatResponsPertama($id, $userId);

            if (!$this->history->recordHistory(
                $id,
                $userId,
                $actorName,
                'Surat kerusakan disimpan',
                'Data penandatangan dan tanggal surat diperbarui.'
            )) {
                throw new RuntimeException('Gagal mencatat perubahan data surat.');
            }

            if ($kirim) {
                if (!$this->laporan->kirim($id, $tanggalKirim ?? date('Y-m-d'))) {
                    throw new RuntimeException('Status pengiriman tidak berubah.');
                }
                if (!$this->history->recordHistory(
                    $id,
                    $userId,
                    $actorName,
                    'Barang dikirim',
                    'Barang dikirim ke vendor/service.'
                )) {
                    throw new RuntimeException('Gagal mencatat pengiriman barang.');
                }
            }

            $this->conn->commit();

            return true;
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /**
     * ACC surat oleh kabag + catat riwayat dalam satu transaksi.
     *
     * @return array{ok:bool, reason?:string}
     */
    public function acc(int $id, int $userId, string $actorName): array
    {
        $row = $this->laporan->getById($id);
        if (!$row || !tiketBisaDikirimVendor($row['kategori'] ?? 'Hardware')) {
            return ['ok' => false, 'reason' => 'ACC surat hanya berlaku untuk tiket kategori Hardware.'];
        }

        $this->conn->begin_transaction();
        try {
            $result = $this->surat->acc($id, $userId);
            if (!$result['ok']) {
                $this->conn->rollback();
                return $result;
            }

            if (!$this->history->recordHistory(
                $id,
                $userId,
                $actorName,
                'Surat di-ACC kabag',
                'Surat pengantar kerusakan disetujui oleh Kabag. Fasilitas dan Keselamatan.'
            )) {
                throw new RuntimeException('Gagal mencatat ACC.');
            }

            $this->conn->commit();

            return ['ok' => true];
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /**
     * Tetapkan/lepas teknisi penanggung jawab tiket + catat riwayat.
     */
    public function tetapkanTeknisi(
        int $id,
        ?int $teknisiId,
        ?string $namaTeknisi,
        ?int $userId,
        string $actorName
    ): bool {
        $this->conn->begin_transaction();
        try {
            if (!$this->laporan->setTeknisi($id, $teknisiId)) {
                throw new RuntimeException('Gagal menetapkan teknisi.');
            }

            $this->catatResponsPertama($id, $userId);

            $detail = $namaTeknisi !== null && $namaTeknisi !== ''
                ? 'Tiket ditugaskan kepada ' . $namaTeknisi . '.'
                : 'Penugasan teknisi dilepas.';

            if (!$this->history->recordHistory(
                $id,
                $userId,
                $actorName,
                'Teknisi ditugaskan',
                $detail
            )) {
                throw new RuntimeException('Gagal mencatat penugasan teknisi.');
            }

            $row = $this->laporan->getById($id);
            if ($row) {
                $nomor = (string) ($row['nomor_tiket'] ?? ('#' . $id));
                $this->kirimNotifikasiKeBanyak(
                    [
                        $teknisiId ?? 0,
                        isset($row['id_pelapor']) ? (int) $row['id_pelapor'] : 0,
                    ],
                    $id,
                    'penugasan',
                    'Penugasan teknisi ' . $nomor,
                    'Tiket ' . $nomor . ': ' . $detail,
                    $userId
                );
            }

            $this->conn->commit();

            return true;
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    public function tambahKomentar(int $laporanId, ?int $userId, string $actorName, string $isi): bool
    {
        $isi = trim($isi);
        if ($isi === '') {
            return false;
        }
        if (mb_strlen($isi) > 1000) {
            $isi = mb_substr($isi, 0, 1000);
        }

        $this->conn->begin_transaction();
        try {
            if (!$this->komentar->create($laporanId, $userId, $actorName, $isi)) {
                $this->conn->rollback();
                return false;
            }

            $this->catatResponsPertama($laporanId, $userId);

            $row = $this->laporan->getById($laporanId);
            if ($row) {
                $nomor = (string) ($row['nomor_tiket'] ?? ('#' . $laporanId));
                $recipients = [
                    isset($row['id_pelapor']) ? (int) $row['id_pelapor'] : 0,
                    isset($row['id_teknisi']) ? (int) $row['id_teknisi'] : 0,
                ];
                if (empty($row['id_teknisi'])) {
                    $recipients = array_merge($recipients, $this->notifikasi->userIdsByRoles(['admin', 'teknisi']));
                }

                $this->kirimNotifikasiKeBanyak(
                    $recipients,
                    $laporanId,
                    'komentar',
                    'Komentar baru ' . $nomor,
                    $actorName . ': ' . $this->ringkas($isi, 140),
                    $userId
                );
            }

            $this->conn->commit();

            return true;
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /** @return array<int, array{id:int, user_id:int|null, actor_name:string, isi:string, created_at:string}> */
    public function getKomentar(int $laporanId): array
    {
        return $this->komentar->getByLaporan($laporanId);
    }
}
