-- @description: Role pelapor + unit/ruangan pada tabel users
ALTER TABLE users
  MODIFY COLUMN role ENUM('admin','teknisi','kabag','pelapor') NOT NULL DEFAULT 'admin',
  ADD COLUMN id_ruangan INT UNSIGNED NULL AFTER jabatan,
  ADD INDEX idx_users_ruangan (id_ruangan),
  ADD CONSTRAINT fk_users_ruangan FOREIGN KEY (id_ruangan) REFERENCES ruangan(id)
      ON UPDATE CASCADE ON DELETE SET NULL;
