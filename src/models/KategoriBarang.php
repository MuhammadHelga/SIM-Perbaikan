<?php

/**
 * Master kategori barang untuk klasifikasi perangkat/barang.
 * Kategori yang aktif menjadi pilihan pada form barang dan kolom laporan vendor.
 */
class KategoriBarang
{
    private $conn;

    public function __construct($conn)
    {
        $this->conn = $conn;
    }

    public function getAll()
    {
        $stmt = $this->conn->prepare(
            "SELECT * FROM kategori_barang ORDER BY aktif DESC, urutan ASC, id ASC"
        );
        $stmt->execute();

        return $stmt->get_result();
    }

    /** Hanya kategori aktif — untuk dropdown form barang. */
    public function getActive()
    {
        $stmt = $this->conn->prepare(
            "SELECT * FROM kategori_barang WHERE aktif = 1 ORDER BY urutan ASC, id ASC"
        );
        $stmt->execute();

        return $stmt->get_result();
    }

    public function getById($id)
    {
        $stmt = $this->conn->prepare('SELECT * FROM kategori_barang WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $id);
        $stmt->execute();

        return $stmt->get_result()->fetch_assoc();
    }

    public function namaExists(string $nama, int $exceptId = 0): bool
    {
        $stmt = $this->conn->prepare(
            'SELECT 1 FROM kategori_barang WHERE LOWER(nama) = LOWER(?) AND id <> ? LIMIT 1'
        );
        $stmt->bind_param('si', $nama, $exceptId);
        $stmt->execute();

        return (bool) $stmt->get_result()->fetch_row();
    }

    public function nextUrutan(): int
    {
        $res = $this->conn->query('SELECT COALESCE(MAX(urutan), 0) + 1 AS next FROM kategori_barang');
        $row = $res->fetch_assoc();

        return (int) ($row['next'] ?? 1);
    }

    public function create(string $nama, int $urutan): bool
    {
        $stmt = $this->conn->prepare(
            'INSERT INTO kategori_barang (nama, urutan) VALUES (?, ?)'
        );
        $stmt->bind_param('si', $nama, $urutan);

        return $stmt->execute();
    }

    public function update($id, string $nama, int $urutan): bool
    {
        $stmt = $this->conn->prepare(
            'UPDATE kategori_barang SET nama = ?, urutan = ? WHERE id = ?'
        );
        $stmt->bind_param('sii', $nama, $urutan, $id);
        if (!$stmt->execute()) {
            return false;
        }

        // Jaga kolom kategori lama tetap sinkron dengan nama kategori terbaru.
        $sync = $this->conn->prepare('UPDATE barang SET kategori = ? WHERE id_kategori = ?');
        $sync->bind_param('si', $nama, $id);

        return $sync->execute();
    }

    public function setAktif($id, int $aktif): bool
    {
        $aktif = $aktif ? 1 : 0;
        $stmt = $this->conn->prepare(
            'UPDATE kategori_barang SET aktif = ? WHERE id = ?'
        );
        $stmt->bind_param('ii', $aktif, $id);

        return $stmt->execute();
    }

    public function delete($id): bool
    {
        $stmt = $this->conn->prepare('DELETE FROM kategori_barang WHERE id = ?');
        $stmt->bind_param('i', $id);

        return $stmt->execute();
    }

    public function countUsed($id): int
    {
        $stmt = $this->conn->prepare(
            'SELECT COUNT(*) AS j FROM barang WHERE id_kategori = ?'
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();

        return (int) ($stmt->get_result()->fetch_assoc()['j'] ?? 0);
    }
}
