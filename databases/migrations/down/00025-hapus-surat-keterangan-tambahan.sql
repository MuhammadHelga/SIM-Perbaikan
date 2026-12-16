-- @description: Rollback 00026 — hapus kolom keterangan_tambahan pada surat_kerusakan
ALTER TABLE surat_kerusakan
  DROP COLUMN keterangan_tambahan;
