<?php

/**
 * Controller HTTP untuk halaman dan aksi laporan kegiatan & kerusakan.
 * Route /laporan hanya memanggil method di sini; logika bisnis ada di service/repository.
 */
class laporankerusakanController
{
    private mysqli $conn;
    private LaporanRepository $laporan;
    private LaporanHistoryRepository $history;
    private LaporanWorkflowService $workflow;
    private LaporanService $service;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
        $this->laporan = new LaporanRepository($conn);
        $this->history = new LaporanHistoryRepository($conn);
        $this->workflow = new LaporanWorkflowService($conn);
        $this->service = new LaporanService($conn);
    }

    private function userId(): ?int
    {
        return (int) ($_SESSION['user_id'] ?? 0) ?: null;
    }

    private function actorName(string $default = 'Pengguna'): string
    {
        return (string) ($_SESSION['nama'] ?? $_SESSION['username'] ?? $default);
    }

    private function isAdmin(): bool
    {
        return ($_SESSION['role'] ?? '') === 'admin';
    }

    private function isTeknisi(): bool
    {
        return ($_SESSION['role'] ?? '') === 'teknisi';
    }

    private function isPelapor(): bool
    {
        return ($_SESSION['role'] ?? '') === 'pelapor';
    }

    private function pelaporUnitId(): int
    {
        return (int) ($_SESSION['id_ruangan'] ?? 0);
    }

    /** Terapkan batas unit untuk role pelapor di sisi server. */
    private function scopeFilters(array $filters): array
    {
        if ($this->isPelapor()) {
            $unitId = $this->pelaporUnitId();
            $filters['unit_scope'] = $unitId > 0 ? $unitId : -1;
        }

        return $filters;
    }

    private function canAccessReport(?array $row): bool
    {
        if (!$row) {
            return false;
        }
        if (!$this->isPelapor()) {
            return true;
        }
        $unitId = $this->pelaporUnitId();

        return $unitId > 0 && (int) ($row['id_ruangan'] ?? 0) === $unitId;
    }

    private function canEditReport(?array $row): bool
    {
        if (!$row) {
            return false;
        }
        if ($this->isAdmin() || $this->isTeknisi()) {
            return true;
        }
        if (!$this->isPelapor() || !$this->canAccessReport($row)) {
            return false;
        }
        $userId = $this->userId();

        return $userId !== null && $userId > 0 && (int) ($row['id_pelapor'] ?? 0) === $userId;
    }

    // ===== HALAMAN =====

    public function halamanDaftar(): void
    {
        $filters = $this->scopeFilters(LaporanFilter::fromQuery($_GET));

        $periode      = $filters['periode'];
        $statusFilter = $filters['status'];
        $search       = $filters['search'];
        $accFilter    = $filters['acc'];
        $kategoriFilter = $filters['kategori'];
        $teknisiFilter  = $filters['teknisi'];

        $listing = $this->service->getListing($filters);

        $laporanList = $listing['rows'];
        $stats       = $listing['stats'];
        $page        = $listing['page'];
        $perPage     = $listing['perPage'];
        $totalPages  = $listing['totalPages'];
        $totalRows   = $listing['totalRows'];

        $ruanganList = $this->service->getRuangan();
        $barangList  = $this->service->getBarang();
        $asetList    = (new asetBarangController($this->conn))->index();
        if ($this->isPelapor()) {
            $unitId = $this->pelaporUnitId();
            $asetList = array_values(array_filter(
                $asetList,
                static fn(array $a): bool => (int) ($a['id_ruangan'] ?? 0) === $unitId
            ));
        }
        $userList    = array_map(static function (array $u): array {
            return [
                'id'        => (int) $u['id'],
                'nama'      => (string) ($u['nama'] ?? ''),
                'username'  => (string) ($u['username'] ?? ''),
                'jabatan'   => (string) ($u['jabatan'] ?? ''),
                'role'      => (string) ($u['role'] ?? ''),
                'id_ruangan' => isset($u['id_ruangan']) && $u['id_ruangan'] !== null
                    ? (int) $u['id_ruangan']
                    : null,
            ];
        }, (new userController($this->conn))->index());

        require __DIR__ . '/../views/laporan/screens/LaporanView.php';
    }

    public function halamanCetak(): void
    {
        $filters = $this->scopeFilters(LaporanFilter::fromQuery($_GET));

        $periode      = $filters['periode'];
        $statusFilter = $filters['status'];
        $search       = $filters['search'];
        $accFilter    = $filters['acc'];
        $kategoriFilter = $filters['kategori'];
        $teknisiFilter  = $filters['teknisi'];

        $laporanList = $this->service->getAllFiltered($filters);
        $stats       = $this->service->getStats($periode, $filters['unit_scope'] ?? null);

        require __DIR__ . '/../views/laporan/screens/LaporanCetakView.php';
    }

    public function exportCsv(): void
    {
        $filters     = $this->scopeFilters(LaporanFilter::fromQuery($_GET));
        $laporanList = $this->service->getAllFiltered($filters);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="laporan-kerusakan-' . date('Ymd-His') . '.csv"');
        header('Cache-Control: no-store');

        $out = fopen('php://output', 'w');
        if ($out === false) {
            return;
        }

        // BOM agar Excel membaca UTF-8 dengan benar.
        fwrite($out, "\xEF\xBB\xBF");

        $header = [
            'No', 'Tanggal', 'Waktu Kejadian', 'Unit/Ruangan', 'Jenis Poli',
            'Jenis Barang', 'Tipe', 'No Seri', 'Rincian Masalah / Keluhan',
            'Uraian Kegiatan / Penanganan IT', 'Status', 'Prioritas', 'Status Kirim',
            'Tgl Kirim', 'Tgl Terima', 'ACC', 'No Surat', 'Pelapor',
            'No. Tiket', 'Kategori', 'Teknisi',
        ];
        fputcsv($out, $header, ',', '"', '');

        foreach ($laporanList as $index => $row) {
            $urusan = trim((string) ($row['urusan'] ?? ''));
            if (!empty($row['jenis_poli'])) {
                $urusan .= ' - ' . $row['jenis_poli'];
            }

            $accStatusCsv = (
                tiketBisaDikirimVendor($row['kategori'] ?? 'Hardware')
                && in_array($row['kirim_status'] ?? '', ['dikirim', 'diterima'], true)
            ) ? ($row['acc_status'] ?? '') : '';

            $line = [
                $index + 1,
                $row['tanggal'] ?? '',
                $row['waktu_kejadian'] ?? '',
                $urusan,
                $row['jenis_poli'] ?? '',
                $row['barang'] ?? '',
                $row['tipe_barang'] ?? '',
                $row['serial_number'] ?? '',
                $row['kerusakan'] ?? '',
                $row['uraian'] ?? '',
                $row['status_penanganan'] ?? '',
                $row['prioritas'] ?? '',
                $row['kirim_status'] ?? '',
                $row['tgl_kirim'] ?? '',
                $row['tgl_terima'] ?? '',
                $accStatusCsv,
                $row['nomor_surat'] ?? '',
                $row['nama_pelapor'] ?? '',
                $row['nomor_tiket'] ?? '',
                $row['kategori'] ?? '',
                $row['nama_teknisi'] ?? '',
            ];

            fputcsv($out, array_map('csvCell', $line), ',', '"', '');
        }

        fclose($out);
    }

    public function riwayat(int $id): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');

        try {
            $row = $this->laporan->getById($id);
            if (!$this->canAccessReport($row)) {
                http_response_code(404);
                echo json_encode(['error' => 'Laporan tidak ditemukan.'], JSON_UNESCAPED_UNICODE);
                return;
            }
            echo json_encode($this->history->getHistory($id), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (Throwable $e) {
            app_log_error($e);
            http_response_code(500);
            echo json_encode(['error' => 'Riwayat laporan gagal dimuat.'], JSON_UNESCAPED_UNICODE);
        }
    }

    /** Daftar komentar tiket (JSON). */
    public function komentar(int $id): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');

        try {
            $row = $this->laporan->getById($id);
            if (!$this->canAccessReport($row)) {
                http_response_code(404);
                echo json_encode(['error' => 'Laporan tidak ditemukan.'], JSON_UNESCAPED_UNICODE);
                return;
            }
            echo json_encode(
                $this->workflow->getKomentar($id),
                JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
            );
        } catch (Throwable $e) {
            app_log_error($e);
            http_response_code(500);
            echo json_encode(['error' => 'Komentar tiket gagal dimuat.'], JSON_UNESCAPED_UNICODE);
        }
    }

    /** Tambah komentar tiket (POST + CSRF; mendukung respons JSON untuk fetch). */
    public function tambahKomentar(int $id, string $basePath): void
    {
        $wantsJson = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');

        $fail = function (string $message, int $status = 422) use ($wantsJson, $basePath): void {
            if ($wantsJson) {
                http_response_code($status);
                header('Content-Type: application/json; charset=UTF-8');
                header('Cache-Control: no-store');
                echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
                return;
            }
            flash('error', $message);
            redirect($basePath . '/laporan');
        };

        if (!csrfValid()) {
            $fail('Sesi tidak valid. Silakan coba lagi.', 400);
            return;
        }

        try {
            $row = $this->laporan->getById($id);
            if (!$this->canAccessReport($row)) {
                $fail('Laporan tidak ditemukan.', 404);
                return;
            }

            $isi = trim((string) ($_POST['isi'] ?? ''));
            if ($isi === '') {
                $fail('Komentar wajib diisi.');
                return;
            }
            if (mb_strlen($isi) > 1000) {
                $fail('Komentar maksimal 1000 karakter.');
                return;
            }

            if (!$this->workflow->tambahKomentar($id, $this->userId(), $this->actorName(), $isi)) {
                $fail('Komentar gagal disimpan.', 500);
                return;
            }

            if ($wantsJson) {
                header('Content-Type: application/json; charset=UTF-8');
                header('Cache-Control: no-store');
                echo json_encode(
                    ['ok' => true, 'comments' => $this->workflow->getKomentar($id)],
                    JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
                );
                return;
            }

            flash('success', 'Komentar berhasil dikirim.');
        } catch (Throwable $e) {
            app_log_error($e);
            if ($wantsJson) {
                http_response_code(500);
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['ok' => false, 'error' => 'Komentar gagal disimpan.'], JSON_UNESCAPED_UNICODE);
                return;
            }
            flash('error', 'Komentar gagal disimpan.');
        }

        redirect($basePath . '/laporan');
    }

    /** Tetapkan teknisi penanggung jawab tiket (admin/teknisi). */
    public function tetapkanTeknisi(int $id, string $basePath): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrfValid()) {
            flash('error', 'Permintaan tidak valid. Silakan coba lagi.');
            redirect($basePath . '/laporan');
        }

        $row = $this->laporan->getById($id);
        if (!$row) {
            flash('error', 'Laporan tidak ditemukan.');
            redirect($basePath . '/laporan');
        }

        $teknisiInput = (int) ($_POST['teknisi_id'] ?? 0);
        $teknisiId = $teknisiInput > 0 ? $teknisiInput : null;
        $namaTeknisi = null;

        if ($teknisiId !== null) {
            $user = (new User($this->conn))->getById($teknisiId);
            if (!$user || !in_array($user['role'] ?? '', ['admin', 'teknisi'], true)) {
                flash('error', 'Teknisi yang dipilih tidak valid.');
                redirect($basePath . '/laporan');
            }
            $namaTeknisi = (string) (($user['nama'] ?? '') !== '' ? $user['nama'] : ($user['username'] ?? ''));
        }

        try {
            $this->workflow->tetapkanTeknisi(
                $id,
                $teknisiId,
                $namaTeknisi,
                $this->userId(),
                $this->actorName()
            );
            flash('success', 'Penugasan teknisi berhasil disimpan.');
        } catch (Throwable $e) {
            app_log_error($e);
            flash('error', 'Gagal menyimpan penugasan teknisi.');
        }

        redirect($basePath . '/laporan');
    }

    // ===== AKSI CRUD / ALUR KERJA =====

    public function simpan(string $basePath): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!csrfValid()) {
                flash('error', 'Sesi tidak valid. Silakan coba lagi.');
                redirect($basePath . '/laporan');
            }

            $input = $_POST;
            // Status & prioritas bukan isian form: tiket baru selalu dimulai dari
            // Baru (Pending) + prioritas Sedang; perubahannya lewat aksi workflow.
            $input['status'] = 'Pending';
            $input['prioritas'] = 'Sedang';

            if ($this->isPelapor()) {
                $unitId = $this->pelaporUnitId();
                if ($unitId <= 0) {
                    flash('error', 'Akun pelapor belum memiliki unit/ruangan. Hubungi admin IT.');
                    redirect($basePath . '/laporan');
                }
                // Pelapor selalu membuat tiket untuk unitnya sendiri.
                $input['unit_id'] = $unitId;
                // Uraian kegiatan adalah catatan internal petugas IT, bukan isian pelapor.
                $input['uraian_kegiatan'] = '';
            }

            [$data, $errors] = LaporanValidator::validate($this->conn, $input);

            if ($errors) {
                flash('error', implode(' ', $errors));
                redirect($basePath . '/laporan');
            }

            try {
                $this->workflow->buatLaporan($data, $this->userId(), $this->actorName(), $this->userId());
                flash('success', $this->isPelapor() ? 'Tiket berhasil dibuat.' : 'Laporan berhasil disimpan.');
            } catch (Throwable $e) {
                app_log_error($e);
                flash('error', 'Gagal menyimpan laporan. Periksa kembali data yang diisi.');
            }
        }

        redirect($basePath . '/laporan');
    }

    public function perbarui(string $basePath): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!csrfValid()) {
                flash('error', 'Sesi tidak valid. Silakan coba lagi.');
                redirect($basePath . '/laporan');
            }

            $id       = (int) ($_POST['id'] ?? 0);
            $existing = $id > 0 ? $this->laporan->getById($id) : null;

            if (!$existing) {
                flash('error', 'Laporan tidak ditemukan.');
                redirect($basePath . '/laporan');
            }

            if (!$this->canEditReport($existing)) {
                flash('error', 'Anda tidak memiliki izin untuk mengedit laporan ini.');
                redirect($basePath . '/laporan');
            }

            // Form edit tidak boleh mengubah status/prioritas; itu hanya lewat aksi workflow.
            $input = $_POST;
            $input['status'] = $existing['status_penanganan'];
            $input['prioritas'] = $existing['prioritas'];
            if ($this->isPelapor()) {
                $unitId = $this->pelaporUnitId();
                if ($unitId <= 0) {
                    flash('error', 'Akun pelapor belum memiliki unit/ruangan. Hubungi admin IT.');
                    redirect($basePath . '/laporan');
                }
                // Pelapor hanya mengubah isi laporan; unit dan uraian kegiatan
                // (catatan petugas IT) tetap terkunci.
                $input['unit_id']   = $unitId;
                $input['uraian_kegiatan'] = (string) ($existing['uraian_kegiatan'] ?? '');
            }
            if (!isset($input['kategori']) || $input['kategori'] === '') {
                $input['kategori'] = $existing['kategori'] ?? 'Hardware';
            }

            $existingJenisPoli = mb_strtoupper(trim((string) ($existing['urusan'] ?? '')), 'UTF-8') === 'POLI'
                ? ($existing['jenis_poli'] ?? null)
                : null;
            // Laporan lama (sebelum wajib aset) tetap boleh disimpan tanpa id_aset.
            $allowNoAset = empty($existing['id_aset']);
            [$data, $errors] = LaporanValidator::validate($this->conn, $input, $existingJenisPoli, $allowNoAset);

            if ($errors) {
                flash('error', implode(' ', $errors));
                redirect($basePath . '/laporan');
            }

            try {
                $this->workflow->perbaruiLaporan(
                    $id,
                    $data,
                    $existing,
                    $this->userId(),
                    $this->actorName()
                );
                flash('success', $this->isPelapor() ? 'Tiket berhasil diperbarui.' : 'Laporan berhasil diperbarui.');
            } catch (Throwable $e) {
                app_log_error($e);
                flash('error', 'Gagal memperbarui laporan. Periksa kembali data yang diisi.');
            }
        }

        redirect($basePath . '/laporan');
    }

    /**
     * Aksi dinamis: kirim | terima | hapus. Role sudah diperiksa di route.
     */
    public function aksi(string $action, int $id, string $basePath): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrfValid()) {
            flash('error', 'Permintaan tidak valid. Silakan coba lagi.');
            redirect($basePath . '/laporan');
        }

        $userId = $this->userId();
        $actorName = $this->actorName();

        switch ($action) {
            case 'kirim':
                $row = $this->laporan->getById($id);
                if (!$row || !tiketBisaDikirimVendor($row['kategori'] ?? 'Hardware')) {
                    flash('error', 'Hanya tiket kategori Hardware yang dapat ditandai dikirim ke vendor.');
                    break;
                }
                try {
                    $ok = $this->workflow->kirim($id, date('Y-m-d'), $userId, $actorName);
                    if (!$ok) {
                        flash('error', 'Laporan tidak dapat dikirim: pastikan statusnya Pending/Proses dan belum pernah dikirim.');
                        break;
                    }
                    flash('success', 'Barang ditandai sudah dikirim.');
                } catch (Throwable $e) {
                    app_log_error($e);
                    flash('error', 'Gagal mencatat pengiriman barang.');
                }
                break;
            case 'terima':
                try {
                    $ok = $this->workflow->terima($id, date('Y-m-d'), $userId, $actorName);
                    if (!$ok) {
                        flash('error', 'Barang hanya dapat ditandai diterima setelah statusnya dikirim.');
                        break;
                    }
                    flash('success', 'Barang ditandai sudah diterima.');
                } catch (Throwable $e) {
                    app_log_error($e);
                    flash('error', 'Gagal mencatat penerimaan barang.');
                }
                break;
            case 'hapus':
                $this->workflow->hapus($id);
                flash('success', 'Laporan berhasil dihapus.');
                break;
        }

        redirect($basePath . '/laporan');
    }

    private function pastikanPostCsrf(string $basePath): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrfValid()) {
            flash('error', 'Permintaan tidak valid. Silakan coba lagi.');
            redirect($basePath . '/laporan');
        }
    }

    /** Status Baru (Pending) -> Dikerjakan (Proses). */
    public function mulaiProses(int $id, string $basePath): void
    {
        $this->pastikanPostCsrf($basePath);
        try {
            if (!$this->workflow->mulaiProses($id, $this->userId(), $this->actorName())) {
                flash('error', 'Tiket hanya dapat diproses dari status Baru.');
            } else {
                flash('success', 'Tiket ditandai sedang dikerjakan.');
            }
        } catch (Throwable $e) {
            app_log_error($e);
            flash('error', 'Gagal memperbarui status tiket.');
        }
        redirect($basePath . '/laporan');
    }

    /** Status Pending/Proses -> Selesai. */
    public function selesaikan(int $id, string $basePath): void
    {
        $this->pastikanPostCsrf($basePath);
        try {
            if (!$this->workflow->selesaikan($id, $this->userId(), $this->actorName())) {
                flash('error', 'Tiket sudah berstatus selesai.');
            } else {
                flash('success', 'Tiket ditandai selesai.');
            }
        } catch (Throwable $e) {
            app_log_error($e);
            flash('error', 'Gagal menyelesaikan tiket.');
        }
        redirect($basePath . '/laporan');
    }

    /** Status Selesai -> Dikerjakan (Proses). */
    public function bukaKembali(int $id, string $basePath): void
    {
        $this->pastikanPostCsrf($basePath);
        try {
            if (!$this->workflow->bukaKembali($id, $this->userId(), $this->actorName())) {
                flash('error', 'Hanya tiket berstatus selesai yang dapat dibuka kembali.');
            } else {
                flash('success', 'Tiket dibuka kembali dan ditandai sedang dikerjakan.');
            }
        } catch (Throwable $e) {
            app_log_error($e);
            flash('error', 'Gagal membuka kembali tiket.');
        }
        redirect($basePath . '/laporan');
    }

    /** Ubah prioritas tiket (aksi triage petugas IT). */
    public function ubahPrioritas(int $id, string $basePath): void
    {
        $this->pastikanPostCsrf($basePath);
        $prioritas = (string) ($_POST['prioritas'] ?? '');
        try {
            if (!$this->workflow->ubahPrioritas($id, $prioritas, $this->userId(), $this->actorName())) {
                flash('error', 'Prioritas tidak valid atau tiket tidak ditemukan.');
            } else {
                flash('success', 'Prioritas tiket berhasil diperbarui.');
            }
        } catch (Throwable $e) {
            app_log_error($e);
            flash('error', 'Gagal mengubah prioritas tiket.');
        }
        redirect($basePath . '/laporan');
    }
}
