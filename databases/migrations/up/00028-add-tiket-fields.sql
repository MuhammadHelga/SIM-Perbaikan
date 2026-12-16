-- @description: Kolom ticketing pada laporan_kerusakan (nomor tiket, kategori, pelapor, teknisi, aset opsional)
ALTER TABLE laporan_kerusakan
  MODIFY COLUMN id_barang INT UNSIGNED NULL,
  ADD COLUMN nomor_tiket VARCHAR(30) NULL UNIQUE AFTER id,
  ADD COLUMN kategori VARCHAR(50) NOT NULL DEFAULT 'Hardware' AFTER id_barang,
  ADD COLUMN id_pelapor INT UNSIGNED NULL AFTER id_user,
  ADD COLUMN id_teknisi INT UNSIGNED NULL AFTER id_pelapor,
  ADD INDEX idx_lap_kategori (kategori),
  ADD INDEX idx_lap_pelapor (id_pelapor),
  ADD INDEX idx_lap_teknisi (id_teknisi),
  ADD CONSTRAINT fk_lap_pelapor FOREIGN KEY (id_pelapor) REFERENCES users(id)
      ON UPDATE CASCADE ON DELETE SET NULL,
  ADD CONSTRAINT fk_lap_teknisi FOREIGN KEY (id_teknisi) REFERENCES users(id)
      ON UPDATE CASCADE ON DELETE SET NULL;

-- Nomor tiket untuk data lama: berbasis id (unik) agar tidak bentrok.
UPDATE laporan_kerusakan
SET nomor_tiket = CONCAT('TKT-', YEAR(COALESCE(created_at, tanggal)), '-', LPAD(id, 4, '0'))
WHERE nomor_tiket IS NULL;

-- Pembuat laporan lama dianggap sebagai pelapor awal.
UPDATE laporan_kerusakan
SET id_pelapor = id_user
WHERE id_pelapor IS NULL AND id_user IS NOT NULL;
