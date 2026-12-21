-- @description: Simpan checklist jenis pekerjaan dan tindak lanjut surat kerusakan
ALTER TABLE surat_kerusakan
  ADD COLUMN jenis_pekerjaan TEXT NULL AFTER keterangan_tambahan,
  ADD COLUMN tindak_lanjut TEXT NULL AFTER jenis_pekerjaan;
