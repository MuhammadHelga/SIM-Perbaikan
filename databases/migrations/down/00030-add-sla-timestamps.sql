-- @description: Rollback 00031 — hapus kolom timestamp SLA
ALTER TABLE laporan_kerusakan
  DROP COLUMN resolved_at,
  DROP COLUMN first_response_at;
