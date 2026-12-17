-- @description: Tambah timestamp first_response_at & resolved_at + backfill dari riwayat
ALTER TABLE laporan_kerusakan
  ADD COLUMN first_response_at DATETIME NULL AFTER tgl_terima,
  ADD COLUMN resolved_at DATETIME NULL AFTER first_response_at;

-- Backfill respons pertama dari riwayat aktivitas setelah laporan dibuat.
UPDATE laporan_kerusakan lk
INNER JOIN (
  SELECT laporan_id, MIN(created_at) AS waktu
  FROM laporan_riwayat
  WHERE aksi <> 'Laporan dibuat'
  GROUP BY laporan_id
) r ON r.laporan_id = lk.id
SET lk.first_response_at = r.waktu
WHERE lk.first_response_at IS NULL;

-- Backfill waktu selesai dari transisi status ke 'Selesai'.
UPDATE laporan_kerusakan lk
INNER JOIN (
  SELECT laporan_id, MIN(created_at) AS waktu
  FROM laporan_riwayat
  WHERE status_baru = 'Selesai'
  GROUP BY laporan_id
) r ON r.laporan_id = lk.id
SET lk.resolved_at = r.waktu
WHERE lk.resolved_at IS NULL
  AND lk.status_penanganan = 'Selesai';
