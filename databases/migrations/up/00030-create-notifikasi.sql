-- @description: Tabel notifikasi in-app per user
CREATE TABLE notifikasi (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  laporan_id  INT UNSIGNED NULL,
  tipe        VARCHAR(30) NOT NULL,
  judul       VARCHAR(150) NOT NULL,
  pesan       VARCHAR(500) NOT NULL,
  is_read     TINYINT(1) NOT NULL DEFAULT 0,
  read_at     TIMESTAMP NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id)
      ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_notif_laporan FOREIGN KEY (laporan_id) REFERENCES laporan_kerusakan(id)
      ON UPDATE CASCADE ON DELETE CASCADE,
  INDEX idx_notif_user_baca (user_id, is_read, created_at),
  INDEX idx_notif_laporan (laporan_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
