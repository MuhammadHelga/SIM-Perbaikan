-- @description: Master kategori barang dan relasi kategori pada setiap barang
CREATE TABLE kategori_barang (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama       VARCHAR(80) NOT NULL,
  urutan     INT NOT NULL DEFAULT 0,
  aktif      TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uk_kategori_barang_nama (nama)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO kategori_barang (nama, urutan) VALUES
  ('Hardware', 1),
  ('Printer', 2),
  ('Scanner', 3),
  ('CCTV', 4),
  ('Jaringan', 5),
  ('Aplikasi', 6),
  ('Lainnya', 7);

ALTER TABLE barang
  ADD COLUMN id_kategori INT UNSIGNED NULL AFTER kategori,
  ADD CONSTRAINT fk_barang_kategori FOREIGN KEY (id_kategori) REFERENCES kategori_barang(id)
      ON UPDATE CASCADE ON DELETE RESTRICT,
  ADD INDEX idx_barang_kategori (id_kategori);

SET @kat_hardware = (SELECT id FROM kategori_barang WHERE nama = 'Hardware');
SET @kat_printer  = (SELECT id FROM kategori_barang WHERE nama = 'Printer');
SET @kat_scanner  = (SELECT id FROM kategori_barang WHERE nama = 'Scanner');
SET @kat_cctv     = (SELECT id FROM kategori_barang WHERE nama = 'CCTV');
SET @kat_jaringan = (SELECT id FROM kategori_barang WHERE nama = 'Jaringan');
SET @kat_aplikasi = (SELECT id FROM kategori_barang WHERE nama = 'Aplikasi');
SET @kat_lainnya  = (SELECT id FROM kategori_barang WHERE nama = 'Lainnya');

-- Petakan data lama: nama spesifik (printer/scanner/cctv) diprioritaskan,
-- lalu kategori lama yang dikenal, sisanya fallback ke Hardware.
UPDATE barang
SET id_kategori = CASE
  WHEN LOWER(nama_barang) LIKE '%printer%' THEN @kat_printer
  WHEN LOWER(nama_barang) LIKE '%scanner%' THEN @kat_scanner
  WHEN LOWER(nama_barang) LIKE '%cctv%'    THEN @kat_cctv
  WHEN LOWER(TRIM(COALESCE(kategori, ''))) = 'hardware' THEN @kat_hardware
  WHEN LOWER(TRIM(COALESCE(kategori, ''))) = 'printer'  THEN @kat_printer
  WHEN LOWER(TRIM(COALESCE(kategori, ''))) = 'scanner'  THEN @kat_scanner
  WHEN LOWER(TRIM(COALESCE(kategori, ''))) = 'cctv'     THEN @kat_cctv
  WHEN LOWER(TRIM(COALESCE(kategori, ''))) = 'jaringan' THEN @kat_jaringan
  WHEN LOWER(TRIM(COALESCE(kategori, ''))) = 'aplikasi' THEN @kat_aplikasi
  WHEN LOWER(TRIM(COALESCE(kategori, ''))) = 'lainnya'  THEN @kat_lainnya
  ELSE @kat_hardware
END;

-- Sinkronkan kolom kategori lama agar pembaca lama tetap mendapat nama kategori.
UPDATE barang
JOIN kategori_barang kb ON kb.id = barang.id_kategori
SET barang.kategori = kb.nama;
