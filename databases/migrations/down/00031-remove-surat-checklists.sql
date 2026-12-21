-- @description: Rollback checklist jenis pekerjaan dan tindak lanjut surat kerusakan
ALTER TABLE surat_kerusakan
  DROP COLUMN tindak_lanjut,
  DROP COLUMN jenis_pekerjaan;
