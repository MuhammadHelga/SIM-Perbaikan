-- @description: Rollback 00028 — hapus kolom ticketing pada laporan_kerusakan
ALTER TABLE laporan_kerusakan
  DROP FOREIGN KEY fk_lap_pelapor,
  DROP FOREIGN KEY fk_lap_teknisi;

ALTER TABLE laporan_kerusakan
  DROP INDEX idx_lap_kategori,
  DROP INDEX idx_lap_pelapor,
  DROP INDEX idx_lap_teknisi,
  DROP COLUMN nomor_tiket,
  DROP COLUMN kategori,
  DROP COLUMN id_pelapor,
  DROP COLUMN id_teknisi,
  MODIFY COLUMN id_barang INT UNSIGNED NOT NULL;
