<?php

/**
 * Controller master kategori barang.
 */
class kategoriBarangController
{
    private KategoriBarang $kategori;

    public function __construct(mysqli $conn)
    {
        $this->kategori = new KategoriBarang($conn);
    }

    /** Kategori aktif — untuk dropdown form barang. */
    public function index()
    {
        return $this->kategori->getActive();
    }

    /** Semua kategori, termasuk nonaktif — untuk halaman admin. */
    public function indexAll()
    {
        return $this->kategori->getAll();
    }

    public function show(int $id): ?array
    {
        return $this->kategori->getById($id) ?: null;
    }

    public function namaExists(string $nama, int $exceptId = 0): bool
    {
        return $this->kategori->namaExists($nama, $exceptId);
    }

    public function nextUrutan(): int
    {
        return $this->kategori->nextUrutan();
    }

    public function store(string $nama, int $urutan): bool
    {
        return $this->kategori->create($nama, $urutan);
    }

    public function update(int $id, string $nama, int $urutan): bool
    {
        return $this->kategori->update($id, $nama, $urutan);
    }

    public function destroy(int $id): bool
    {
        return $this->kategori->setAktif($id, 0);
    }

    public function restore(int $id): bool
    {
        return $this->kategori->setAktif($id, 1);
    }

    public function destroyPermanent(int $id): bool
    {
        return $this->kategori->delete($id);
    }

    public function countUsed(int $id): int
    {
        return $this->kategori->countUsed($id);
    }
}
