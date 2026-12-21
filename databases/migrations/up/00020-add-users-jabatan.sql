-- @description: Tambah kolom jabatan pada tabel users
ALTER TABLE users
  ADD COLUMN jabatan VARCHAR(100) NULL AFTER nama;
UPDATE users SET jabatan = 'Pjs. Ka. Ur. IT' WHERE username = 'admin';