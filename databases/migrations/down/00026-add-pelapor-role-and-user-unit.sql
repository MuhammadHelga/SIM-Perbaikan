-- @description: Rollback 00027 — hapus role pelapor + id_ruangan pada users
UPDATE users SET role = 'teknisi' WHERE role = 'pelapor';

ALTER TABLE users
  DROP FOREIGN KEY fk_users_ruangan;

ALTER TABLE users
  DROP INDEX idx_users_ruangan,
  DROP COLUMN id_ruangan,
  MODIFY COLUMN role ENUM('admin','teknisi','kabag') NOT NULL DEFAULT 'admin';
