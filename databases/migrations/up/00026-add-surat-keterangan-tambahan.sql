-- @description: Simpan keterangan tambahan pada surat kerusakan
ALTER TABLE surat_kerusakan
  ADD COLUMN keterangan_tambahan VARCHAR(500) NULL AFTER jabatan_pelapor;
