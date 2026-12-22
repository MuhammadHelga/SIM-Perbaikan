<?php

class Barang
{
    private $conn;

    public function __construct($conn)
    {
        $this->conn = $conn;
    }

    // READ
    public function getAll()
    {
        $stmt = $this->conn->prepare(
            "SELECT b.*, kb.nama AS nama_kategori
             FROM barang b
             LEFT JOIN kategori_barang kb ON kb.id = b.id_kategori
             ORDER BY b.aktif DESC, b.nama_barang ASC"
        );

        $stmt->execute();

        return $stmt->get_result();
    }

    /** Hanya barang aktif — dipakai untuk dropdown form. */
    public function getActive()
    {
        $stmt = $this->conn->prepare(
            "SELECT b.*, kb.nama AS nama_kategori
             FROM barang b
             LEFT JOIN kategori_barang kb ON kb.id = b.id_kategori
             WHERE b.aktif = 1
             ORDER BY b.nama_barang ASC"
        );

        $stmt->execute();

        return $stmt->get_result();
    }

    // READ BY ID
    public function getById($id)
    {
        $stmt = $this->conn->prepare(
            "SELECT b.*, kb.nama AS nama_kategori
             FROM barang b
             LEFT JOIN kategori_barang kb ON kb.id = b.id_kategori
             WHERE b.id = ?
             LIMIT 1"
        );

        $stmt->bind_param("i", $id);
        $stmt->execute();

        return $stmt->get_result()->fetch_assoc();
    }

    private function getKategoriNama(?int $idKategori): ?string
    {
        if ($idKategori === null || $idKategori <= 0) {
            return null;
        }
        $stmt = $this->conn->prepare('SELECT nama FROM kategori_barang WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $idKategori);
        $stmt->execute();
        $nama = $stmt->get_result()->fetch_column();

        return $nama !== false ? (string) $nama : null;
    }

    private function normalizeNama(string $nama): string
    {
        $nama = preg_replace('/\s+/u', ' ', trim($nama));
        if ($nama === null || $nama === '') {
            return '';
        }

        if (function_exists('mb_strtolower') && function_exists('mb_substr') && function_exists('mb_strtoupper')) {
            $nama = mb_strtolower($nama, 'UTF-8');
            $nama = mb_strtoupper(mb_substr($nama, 0, 1, 'UTF-8'), 'UTF-8')
                . mb_substr($nama, 1, null, 'UTF-8');
        } else {
            $nama = ucfirst(strtolower($nama));
        }

        $singkatan = [
            'AC' => 'AC',
            'CCTV' => 'CCTV',
            'CPU' => 'CPU',
            'IP' => 'IP',
            'LCD' => 'LCD',
            'LED' => 'LED',
            'SIMRS' => 'SIMRS',
            'UPS' => 'UPS',
        ];

        return preg_replace_callback(
            '/\b(' . implode('|', array_map('preg_quote', array_keys($singkatan))) . ')\b/iu',
            static function (array $matches) use ($singkatan): string {
                foreach ($singkatan as $key => $value) {
                    if (strcasecmp($matches[0], $key) === 0) {
                        return $value;
                    }
                }
                return $matches[0];
            },
            $nama
        ) ?? $nama;
    }

    // CREATE
    public function create($kode_barang, $nama_barang, $id_kategori = null)
    {
        $kode = ($kode_barang === '' ? null : $kode_barang);
        $nama_barang = $this->normalizeNama((string) $nama_barang);
        $idKategori = ($id_kategori !== null && (int) $id_kategori > 0)
            ? (int) $id_kategori
            : null;
        $kategoriNama = $this->getKategoriNama($idKategori);

        if ($idKategori !== null && $kategoriNama === null) {
            $idKategori = null;
        }

        $stmt = $this->conn->prepare(
            "INSERT INTO barang (kode_barang, nama_barang, kategori, id_kategori)
             VALUES (?, ?, ?, ?)"
        );

        $stmt->bind_param("sssi", $kode, $nama_barang, $kategoriNama, $idKategori);

        return $stmt->execute();
    }

    // UPDATE
    public function update($id, $kode_barang, $nama_barang, $id_kategori = null)
    {
        $kode = ($kode_barang === '' ? null : $kode_barang);
        $nama_barang = $this->normalizeNama((string) $nama_barang);
        $idKategori = ($id_kategori !== null && (int) $id_kategori > 0)
            ? (int) $id_kategori
            : null;
        $kategoriNama = $this->getKategoriNama($idKategori);

        if ($idKategori !== null && $kategoriNama === null) {
            $idKategori = null;
        }

        if ($idKategori === null) {
            // Kompatibilitas pemanggil lama: kategori yang ada dipertahankan.
            $stmt = $this->conn->prepare(
                "UPDATE barang
                 SET kode_barang = ?, nama_barang = ?
                 WHERE id = ?"
            );
            $stmt->bind_param("ssi", $kode, $nama_barang, $id);

            return $stmt->execute();
        }

        $stmt = $this->conn->prepare(
            "UPDATE barang
             SET kode_barang = ?, nama_barang = ?, kategori = ?, id_kategori = ?
             WHERE id = ?"
        );

        $stmt->bind_param("sssii", $kode, $nama_barang, $kategoriNama, $idKategori, $id);

        return $stmt->execute();
    }

    /** Aktifkan (1) / nonaktifkan (0) — pengganti hapus permanen. */
    public function setAktif($id, int $aktif): bool
    {
        $aktif = $aktif ? 1 : 0;
        $stmt = $this->conn->prepare(
            "UPDATE barang SET aktif = ? WHERE id = ?"
        );

        $stmt->bind_param("ii", $aktif, $id);

        return $stmt->execute();
    }

    // DELETE
    public function delete($id)
    {
        $stmt = $this->conn->prepare(
            "DELETE FROM barang WHERE id = ?"
        );

        $stmt->bind_param("i", $id);

        return $stmt->execute();
    }
}
