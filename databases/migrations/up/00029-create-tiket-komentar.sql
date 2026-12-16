-- @description: Tabel komentar/percakapan tiket
CREATE TABLE tiket_komentar (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  laporan_id  INT UNSIGNED NOT NULL,
  user_id     INT UNSIGNED NULL,
  actor_name  VARCHAR(100) NOT NULL,
  isi         TEXT NOT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_komentar_laporan FOREIGN KEY (laporan_id) REFERENCES laporan_kerusakan(id)
      ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_komentar_user FOREIGN KEY (user_id) REFERENCES users(id)
      ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_komentar_laporan_waktu (laporan_id, created_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
