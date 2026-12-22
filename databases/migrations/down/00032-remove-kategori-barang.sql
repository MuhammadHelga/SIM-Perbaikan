-- @description: Rollback master kategori barang dan relasi kategori pada barang
ALTER TABLE barang
  DROP FOREIGN KEY fk_barang_kategori,
  DROP INDEX idx_barang_kategori,
  DROP COLUMN id_kategori;

DROP TABLE kategori_barang;
