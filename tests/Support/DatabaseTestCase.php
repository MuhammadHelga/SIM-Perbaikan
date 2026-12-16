<?php

declare(strict_types=1);

namespace Tests\Support;

use mysqli;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Basis integration test: tiap test berjalan dalam satu transaksi yang
 * di-rollback di tearDown, sehingga data test tidak saling memengaruhi.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected mysqli $conn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->conn = TestDatabase::connection();
        $this->conn->begin_transaction();
    }

    protected function tearDown(): void
    {
        try {
            $this->conn->rollback();
        } catch (Throwable) {
            // Abaikan: transaksi mungkin sudah tidak aktif.
        }
        parent::tearDown();
    }

    protected function unique(string $prefix): string
    {
        return $prefix . '-' . bin2hex(random_bytes(4));
    }

    protected function createRuangan(string $nama = 'Ruangan Uji', ?string $kode = null): int
    {
        $kode ??= strtoupper($this->unique('RUANG'));
        $stmt = $this->conn->prepare('INSERT INTO ruangan (kode_ruangan, nama_ruangan) VALUES (?, ?)');
        $stmt->bind_param('ss', $kode, $nama);
        $stmt->execute();

        return (int) $this->conn->insert_id;
    }

    protected function createBarang(string $nama = 'Komputer Uji', ?string $kode = null): int
    {
        $kode ??= strtoupper($this->unique('BRG'));
        $kategori = 'Uji';
        $stmt = $this->conn->prepare(
            'INSERT INTO barang (kode_barang, nama_barang, kategori) VALUES (?, ?, ?)'
        );
        $stmt->bind_param('sss', $kode, $nama, $kategori);
        $stmt->execute();

        return (int) $this->conn->insert_id;
    }

    protected function createAset(
        int $idRuangan,
        int $idBarang,
        ?string $serial = null,
        ?string $tipe = 'Tipe Uji'
    ): int {
        $serial ??= strtoupper($this->unique('SN'));
        $stmt = $this->conn->prepare(
            'INSERT INTO aset_barang (id_ruangan, id_barang, serial_number, tipe) VALUES (?, ?, ?, ?)'
        );
        $stmt->bind_param('iiss', $idRuangan, $idBarang, $serial, $tipe);
        $stmt->execute();

        return (int) $this->conn->insert_id;
    }

    protected function createUser(
        string $role = 'teknisi',
        ?string $username = null,
        string $nama = 'User Uji',
        ?int $idRuangan = null
    ): int {
        $username ??= $this->unique('user');
        $hash = password_hash('password123', PASSWORD_DEFAULT);
        $stmt = $this->conn->prepare(
            'INSERT INTO users (public_id, nama, id_ruangan, username, password_hash, role)
             VALUES (UUID(), ?, ?, ?, ?, ?)'
        );
        $stmt->bind_param('sisss', $nama, $idRuangan, $username, $hash, $role);
        $stmt->execute();

        return (int) $this->conn->insert_id;
    }

    protected function fetchLaporan(int $id): ?array
    {
        $stmt = $this->conn->prepare('SELECT * FROM laporan_kerusakan WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        return $row ?: null;
    }
}
