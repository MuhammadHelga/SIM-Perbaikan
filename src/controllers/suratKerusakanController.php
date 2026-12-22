<?php

/**
 * Controller HTTP untuk surat kerusakan: halaman verifikasi QR,
 * simpan/cetak surat, dan ACC kabag.
 */
class suratKerusakanController
{
    private const JENIS_PEKERJAAN = ['Instalasi', 'Uji Fungsi', 'Training', 'Kalibrasi', 'Perbaikan', 'Pemeliharaan'];
    private const TINDAK_LANJUT = ['Penggantian spare part', 'Pengajuan barang baru', 'Dikirim ke vendor untuk perbaikan'];

    private mysqli $conn;
    private LaporanRepository $laporan;
    private SuratKerusakanRepository $surat;
    private LaporanWorkflowService $workflow;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
        $this->laporan = new LaporanRepository($conn);
        $this->surat = new SuratKerusakanRepository($conn);
        $this->workflow = new LaporanWorkflowService($conn);
    }

    /** Nama pelapor/penandatangan surat harus berasal dari user role IT atau teknisi. */
    private function namaPetugasIt(string $nama): bool
    {
        $stmt = $this->conn->prepare(
            "SELECT 1 FROM users
             WHERE nama = ? AND role IN ('admin', 'teknisi')
             LIMIT 1"
        );
        $stmt->bind_param('s', $nama);
        $stmt->execute();

        return (bool) $stmt->get_result()->fetch_row();
    }

    private function userId(): ?int
    {
        return (int) ($_SESSION['user_id'] ?? 0) ?: null;
    }

    private function actorName(string $default = 'Pengguna'): string
    {
        return (string) ($_SESSION['nama'] ?? $_SESSION['username'] ?? $default);
    }

    private function checklist(string $field, array $allowed, bool $allowCustom = false): ?array
    {
        $raw = $_POST[$field] ?? '[]';
        if (!is_string($raw)) {
            return null;
        }

        try {
            $values = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            return null;
        }

        if (!is_array($values)) {
            return null;
        }

        $selected = [];
        $custom = [];
        foreach ($values as $value) {
            if (!is_string($value)) {
                return null;
            }
            $value = trim($value);
            if (in_array($value, $allowed, true)) {
                $selected[] = $value;
                continue;
            }
            if (!$allowCustom || $value === '' || mb_strlen($value) > 120
                || strcasecmp($value, 'Lainnya') === 0) {
                return null;
            }
            $custom[] = $value;
        }

        if (count($custom) > 1) {
            return null;
        }
        if ($custom) {
            $selected[] = $custom[0];
        }

        return array_values(array_unique($selected));
    }

    /**
     * Halaman verifikasi surat (publik, dibuka saat QR discan).
     * Sah hanya bila verify_token cocok — ID saja tidak cukup.
     */
    public function verifikasi(int $id, string $token): void
    {
        $row = $token !== '' ? $this->surat->getByVerifyToken($token) : null;

        if (!$row || ($id > 0 && (int) $row['id'] !== $id)) {
            http_response_code(404);
            header('X-Robots-Tag: noindex');
            require __DIR__ . '/../views/errors/screens/404View.php';
            return;
        }

        header('X-Robots-Tag: noindex');
        require __DIR__ . '/../views/laporan/screens/VerifikasiSuratView.php';
    }

    /**
     * Simpan data penandatangan surat (dikirim dari modal cetak surat).
     * Mode 'kirim' = cetak pertama (sekalian tandai terkirim);
     * mode lain (mis. 'reprint') hanya menyimpan, tidak mengubah status.
     */
    public function simpan(int $id, string $basePath): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrfValid()) {
            flash('error', 'Permintaan tidak valid. Silakan coba lagi.');
            redirect($basePath . '/laporan');
        }

        $nama    = mb_substr(trim((string) ($_POST['nama_pelapor'] ?? '')), 0, 100);
        $jabatan = mb_substr(trim((string) ($_POST['jabatan_pelapor'] ?? '')), 0, 100);
        $nomor   = mb_substr(trim((string) ($_POST['nomor_surat'] ?? '')), 0, 60);
        $tgl     = trim((string) ($_POST['tgl_surat'] ?? ''));
        $keteranganRaw = trim((string) ($_POST['keterangan'] ?? ''));
        $keterangan = $keteranganRaw === '' ? null : mb_substr($keteranganRaw, 0, 500);
        $jenisPekerjaan = $this->checklist('jenis_pekerjaan', self::JENIS_PEKERJAAN);
        $tindakLanjut = $this->checklist('tindak_lanjut', self::TINDAK_LANJUT, true);
        $mode    = (string) ($_POST['mode'] ?? 'kirim');

        if ($jenisPekerjaan === null || $tindakLanjut === null) {
            flash('error', 'Pilihan jenis pekerjaan atau tindak lanjut tidak valid.');
            redirect($basePath . '/laporan');
        }

        // Laporan harus ada.
        $laporan = $this->laporan->getById($id);
        if (!$laporan) {
            flash('error', 'Laporan tidak ditemukan.');
            redirect($basePath . '/laporan');
        }

        if (!tiketBisaDikirimVendor($laporan['kategori'] ?? 'Hardware')) {
            flash('error', 'Tiket non-hardware tidak dapat dikirim ke vendor.');
            redirect($basePath . '/laporan');
        }

        if ($mode !== 'kirim' && ($laporan['acc_status'] ?? '') === 'diacc') {
            flash('error', 'Surat sudah di-ACC Kabag sehingga tidak dapat diubah.');
            redirect($basePath . '/laporan');
        }

        if ($mode === 'kirim'
            && (($laporan['kirim_status'] ?? '') !== 'belum'
                || !in_array($laporan['status_penanganan'] ?? '', ['Pending', 'Proses'], true))) {
            flash('error', 'Laporan tidak dapat dikirim: pastikan statusnya Pending/Proses dan belum pernah dikirim.');
            redirect($basePath . '/laporan');
        }

        // Validasi sisi server: nama & jabatan penandatangan wajib terisi.
        if ($nama === '' || $jabatan === '') {
            flash('error', 'Nama dan jabatan penandatangan wajib diisi.');
            redirect($basePath . '/laporan');
        }

        // Nama pelapor baru harus user role IT/teknisi; nama tersimpan lama
        // tetap boleh dipertahankan saat reprint surat lama.
        $namaLama = (string) ($laporan['nama_pelapor'] ?? '');
        if (($mode === 'kirim' || $nama !== $namaLama) && !$this->namaPetugasIt($nama)) {
            flash('error', 'Nama pelapor harus akun dengan role IT atau teknisi.');
            redirect($basePath . '/laporan');
        }

        if ($tgl !== '' && !validDateYmd($tgl)) {
            flash('error', 'Tanggal surat tidak valid. Silakan pilih tanggal kalender yang benar.');
            redirect($basePath . '/laporan');
        }
        $tglSurat = $tgl === '' ? null : $tgl;

        try {
            $this->workflow->prosesSurat(
                $id,
                $nama,
                $jabatan,
                $nomor,
                $tglSurat,
                $keterangan,
                $mode === 'kirim',
                $this->userId(),
                $this->actorName(),
                null,
                $jenisPekerjaan,
                $tindakLanjut
            );

            flash('success', $mode === 'kirim'
                ? 'Data surat tersimpan dan barang ditandai sudah dikirim.'
                : 'Data surat kerusakan tersimpan.');
        } catch (Throwable $e) {
            app_log_error($e);
            if ($mode === 'kirim') {
                flash('error', 'Surat atau status pengiriman gagal disimpan. Muat ulang data lalu coba kembali.');
            } else {
                flash('error', 'Gagal menyimpan data surat kerusakan.');
            }
        }

        redirect($basePath . '/laporan');
    }

    /**
     * ACC surat oleh kabag (role sudah diperiksa di route): POST + CSRF.
     */
    public function acc(int $id, string $basePath): void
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

        if (!tiketBisaDikirimVendor($row['kategori'] ?? 'Hardware')) {
            flash('error', 'ACC surat hanya berlaku untuk tiket kategori Hardware yang dikirim ke vendor.');
            redirect($basePath . '/laporan');
        }

        // Validasi isi surat di server: tombol di UI bisa dilewati lewat POST langsung.
        if (empty($row['nama_pelapor']) || empty($row['jabatan_pelapor']) || empty($row['tgl_surat'])) {
            flash('error', 'Surat belum lengkap. Isi dan simpan surat terlebih dahulu sebelum di-ACC.');
            redirect($basePath . '/laporan');
        }

        if (!in_array($row['kirim_status'] ?? '', ['dikirim', 'diterima'], true)) {
            flash('error', 'Surat hanya bisa di-ACC setelah barang ditandai dikirim.');
            redirect($basePath . '/laporan');
        }

        if (($row['acc_status'] ?? '') !== 'menunggu') {
            flash('error', 'Surat sudah pernah di-ACC.');
            redirect($basePath . '/laporan');
        }

        try {
            $result = $this->workflow->acc($id, (int) ($this->userId() ?? 0), $this->actorName('Kabag'));
            if (!$result['ok']) {
                flash('error', $result['reason'] ?? 'ACC gagal.');
            } else {
                flash('success', 'Surat berhasil di-ACC.');
            }
        } catch (Throwable $e) {
            flash('error', $e->getMessage() !== '' ? $e->getMessage() : 'Gagal meng-ACC surat.');
        }

        redirect($basePath . '/laporan');
    }
}
