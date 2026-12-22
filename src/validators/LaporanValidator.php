<?php

/**
 * Validasi + normalisasi input form laporan kerusakan (tambah/edit).
 */
final class LaporanValidator
{
    /**
     * @return array{0: array<string,mixed>, 1: string[]} [data bersih, daftar error]
     */
    public static function validate(
        mysqli $conn,
        array $input,
        ?string $existingJenisPoli = null,
        bool $allowNoAset = false,
        ?array $existingRow = null
    ): array {
        $statusList = ['Pending', 'Proses', 'Selesai'];
        $errors     = [];

        $barangId     = (int) ($input['barang_id'] ?? 0);
        $unitId       = (int) ($input['unit_id'] ?? 0);
        $jenisPoli    = trim((string) ($input['jenis_poli'] ?? ''));
        $tanggal      = trim((string) ($input['tanggal'] ?? ''));
        $waktuKejadianInput = trim((string) ($input['waktu_kejadian'] ?? ''));
        $waktuKejadian = parseLocalDateTime($waktuKejadianInput);
        $asetId       = (int) ($input['aset_id'] ?? 0);
        $noSeri       = trim((string) ($input['no_seri'] ?? ''));
        $tipe         = trim((string) ($input['tipe_barang'] ?? ''));
        $rincian      = trim((string) ($input['rincian_kerusakan'] ?? ''));
        $uraian       = trim((string) ($input['uraian_kegiatan'] ?? ''));
        $status       = (string) ($input['status'] ?? '');
        $kategori     = trim((string) ($input['kategori'] ?? ''));
        if ($kategori === '') {
            $kategori = 'Hardware';
        }

        // Jenis barang opsional: tiket non-perangkat (SIMRS, akun, jaringan, dll)
        // boleh dibuat tanpa barang/aset.
        $barangKategori = null;
        if ($barangId > 0) {
            $stmt = $conn->prepare(
                "SELECT COALESCE(kb.nama, b.kategori) AS kategori_barang
                 FROM barang b
                 LEFT JOIN kategori_barang kb ON kb.id = b.id_kategori
                 WHERE b.id = ? LIMIT 1"
            );
            $stmt->bind_param('i', $barangId);
            $stmt->execute();
            $barangRow = $stmt->get_result()->fetch_assoc();
            if (!$barangRow) {
                $errors[] = 'Jenis barang tidak valid.';
            } else {
                $barangKategori = trim((string) ($barangRow['kategori_barang'] ?? ''));
            }
        } else {
            $barangId = 0;
        }
        $namaRuangan = null;
        if (!self::idExists($conn, 'ruangan', $unitId)) {
            $errors[] = 'Unit/ruangan tidak valid.';
        } else {
            $stmt = $conn->prepare('SELECT nama_ruangan FROM ruangan WHERE id = ?');
            $stmt->bind_param('i', $unitId);
            $stmt->execute();
            $namaRuangan = $stmt->get_result()->fetch_column();
        }

        if (!in_array($kategori, tiketKategoriOptions(), true)) {
            $errors[] = 'Kategori tiket tidak valid.';
        } elseif ($barangId > 0 && $barangKategori !== null) {
            $legacyPair = $existingRow !== null
                && (int) ($existingRow['id_barang'] ?? 0) === $barangId
                && (string) ($existingRow['kategori'] ?? '') === $kategori;
            if (!$legacyPair && !tiketKategoriBarangCocok($kategori, $barangKategori)) {
                $errors[] = 'Jenis barang tidak sesuai dengan kategori masalah.';
            }
        }

        // Bila aset dipilih: pastikan cocok dengan unit & barang, lalu isi serial
        // & tipe dari aset (tidak percaya nilai kiriman untuk kedua itu).
        $asetTipe = null;
        if ($asetId > 0) {
            $stmt = $conn->prepare(
                'SELECT id_ruangan, id_barang, serial_number, tipe FROM aset_barang WHERE id = ? LIMIT 1'
            );
            $stmt->bind_param('i', $asetId);
            $stmt->execute();
            $asetRow = $stmt->get_result()->fetch_assoc();

            if (!$asetRow
                || (int) $asetRow['id_ruangan'] !== $unitId
                || (int) $asetRow['id_barang'] !== $barangId) {
                $errors[] = 'Aset terpilih tidak sesuai unit/ruangan dan jenis barang.';
                $asetId = 0;
            } else {
                $noSeri   = $asetRow['serial_number'];
                $asetTipe = $asetRow['tipe'];
            }
        }

        if ($asetTipe !== null && $asetTipe !== '') {
            $tipe = $asetTipe;
        }

        if (mb_strtoupper(trim((string) $namaRuangan), 'UTF-8') === 'POLI') {
            $isExistingJenisPoli = $existingJenisPoli !== null
                && $jenisPoli !== ''
                && $jenisPoli === $existingJenisPoli;
            if (!in_array($jenisPoli, poliJenisOptions(), true) && !$isExistingJenisPoli) {
                $errors[] = 'Jenis poli wajib dipilih.';
            }
        } else {
            $jenisPoli = '';
        }

        if ($waktuKejadian === false) {
            $errors[] = 'Waktu kejadian/laporan diterima tidak valid.';
            $waktuKejadian = null;
        } elseif ($waktuKejadian !== null) {
            $tanggal = substr($waktuKejadian, 0, 10);
        }

        if ($tanggal === '') {
            $tanggal = date('Y-m-d');
        } elseif (!validDateYmd($tanggal)) {
            $errors[] = 'Format tanggal tidak valid.';
        }

        if ($rincian === '') {
            $errors[] = 'Rincian kerusakan wajib diisi.';
        } elseif (mb_strlen($rincian) > 300) {
            $errors[] = 'Rincian kerusakan maksimal 300 karakter.';
        }

        if (mb_strlen($uraian) > 500) {
            $errors[] = 'Uraian kegiatan maksimal 500 karakter.';
        }
        if (mb_strlen((string) $noSeri) > 50) {
            $errors[] = 'No seri maksimal 50 karakter.';
        }
        if (mb_strlen($tipe) > 80) {
            $errors[] = 'Tipe barang maksimal 80 karakter.';
        }

        // Serial kosong disimpan sebagai NULL (bukan string kosong).
        $noSeri = ($noSeri === null || trim((string) $noSeri) === '') ? null : trim((string) $noSeri);

        if (!in_array($status, $statusList, true)) {
            $errors[] = 'Status penanganan tidak valid.';
        }

        return [[
            'barang_id' => $barangId > 0 ? $barangId : null,
            'unit_id'   => $unitId,
            'jenis_poli' => $jenisPoli,
            'tanggal'   => $tanggal,
            'waktu_kejadian' => $waktuKejadian,
            'aset_id'   => $asetId > 0 ? $asetId : null,
            'no_seri'   => $noSeri,
            'tipe'      => $tipe,
            'rincian'   => $rincian,
            'uraian'    => $uraian,
            'status'    => $status,
            'kategori'  => $kategori,
        ], $errors];
    }

    /** Cek keberadaan baris berdasarkan id. Nama tabel dibatasi whitelist. */
    private static function idExists(mysqli $conn, string $table, int $id): bool
    {
        $allowed = ['barang', 'ruangan'];
        if (!in_array($table, $allowed, true) || $id <= 0) {
            return false;
        }

        $stmt = $conn->prepare("SELECT 1 FROM {$table} WHERE id = ? LIMIT 1");
        $stmt->bind_param('i', $id);
        $stmt->execute();

        return (bool) $stmt->get_result()->fetch_row();
    }
}
