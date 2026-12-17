# Database & Migrasi — SIM-Perbaikan (`lkah`)

Folder ini mengatur skema database `lkah` (laporan kerusakan Al-Huda) memakai
[`byjg/migration`](https://github.com/byjg/migration). Semua perubahan skema
**wajib** lewat file migrasi di sini, jangan ganti tabel manual di phpMyAdmin.

---

## Struktur folder

```
databases/
├── base.sql                          # Skema awal (versi 0) — dibaca hanya saat "reset"
├── migrations/
│   ├── up/
│   │   ├── 00001-seed-awal.sql       # Naik dari versi 0 -> 1
│   │   └── 00002-....sql             # Naik dari versi 1 -> 2 (contoh berikutnya)
│   └── down/
│       └── 00000-seed-awal.sql       # Kebalikan dari up/00001 (untuk rollback)
└── seeds/
    ├── dev/                          # Data contoh development (jalankan manual)
    ├── prod/                         # Skrip satu kali untuk produksi
    └── README.md                     # Aturan seed vs migrasi
```

- **`base.sql`** = isi database saat versi 0. Hanya dijalankan oleh perintah `reset`.
- **`migrations/up/NNNNN-*.sql`** = perubahan menuju versi `NNNNN`.
- **`migrations/down/NNNNN-*.sql`** = rollback (opsional). Perhatikan konvensi tool: `down/NNNNN`
  dijalankan saat **turun ke versi `NNNNN`**, jadi `down/00000` membatalkan `up/00001`,
  `down/00001` membatalkan `up/00002`, dan seterusnya — **nomor `down` = versi tujuan, bukan
  nomor `up` yang dibatalkan.**
- Tabel `migration_version` dibuat otomatis oleh tool, **jangan diedit manual**.

Aturan nama file: `NNNNN[-deskripsi].sql` (angka = versi tujuan). Contoh: `00002-tambah-kolom-prioritas.sql`.

> **Data contoh bukan migrasi.** Mulai sekarang data dummy development diletakkan di
> `seeds/dev/`, bukan di `migrations/up/`. Lihat `seeds/README.md`.

---

## Kredensial

Ada di `config/conf.php` (`DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS`, `DB_NAME`).
Sesuaikan dengan lokal masing-masing. Format URI migrasi:

```
mysql://USER:PASSWORD@HOST:PORT/lkah
```

> Kalau password punya karakter spesial (`@`, `:`, `/`, `#`), URL-encode dulu — mis. `@` → `%40`.

---

## Cara pakai

### Setup pertama kali (generate database)

> ⚠️ `reset` akan **menghapus** database `lkah` lebih dulu, lalu membangun ulang dari `base.sql` + semua `up`. Jalankan hanya saat database masih kosong/baru.

```bash
cd /path/ke/SIM-Perbaikan
URI="mysql://root:PASSWORD@127.0.0.1/lkah"

php vendor/bin/migrate reset -c "$URI" -p databases -vv
```

Hasil: database `lkah` + semua tabel + data seed, versi **terbaru** sesuai
jumlah file di `migrations/up/`.

### Cek status versi

```bash
php vendor/bin/migrate version -c "$URI" -p databases
```

### Menjalankan migrasi baru

```bash
php vendor/bin/migrate up -c "$URI" -p databases -vv
```

Jalankan perintah ini pada setiap laptop setelah menarik perubahan terbaru. Migrasi
berjalan pada database lokal sesuai koneksi `URI`, dicatat pada `migration_version`,
dan tidak menghapus data atau mengubah database laptop lain. Jangan gunakan `reset`
pada database yang sudah berisi data. Migrasi `00007-normalisasi-nama-barang.sql`
merapikan kapitalisasi nama barang yang sudah ada tanpa mengubah kode barang, ID,
atau relasi laporan. Nama barang baru dan yang diedit juga dinormalisasi oleh aplikasi:
huruf pertama kapital, kecuali singkatan yang dikenal seperti `SIMRS`, `CCTV`, dan `CPU`.

### Instalasi produksi baru

1. **Backup** database (walau masih kosong, simpan bukti kondisi awal).
2. Jalankan `migrate reset` (hanya untuk database baru) atau `migrate up`.
3. Jalankan pembersihan data demo **hanya jika** database baru saja dibuat dan
   belum berisi laporan nyata:

   ```bash
   mysql -u USER -p lkah < databases/seeds/prod/cleanup-demo.sql
   ```

   Baca bagian `REVIEW` di file tersebut terlebih dahulu. Skrip itu menghapus
   24 laporan dummy dari `up/00002` dan 7 aset contoh dari `up/00022`.
4. Ganti password admin seed (`admin` / `admin123`) sebelum aplikasi dipakai.

Catatan: `up/00002` dan `up/00022` adalah **seed demo warisan** yang tetap berada
di jalur migrasi agar database lama tidak rusak. Jangan menambahkan seed demo
baru ke `migrations/up/`; gunakan `seeds/dev/`.

### Rollback

```bash
# Turun ke versi tertentu
php vendor/bin/migrate down -c "$URI" -p databases --version 1

# Kosongkan skema (turun ke versi 0)
php vendor/bin/migrate down -c "$URI" -p databases --version 0
```

### Alternatif: environment variable

```bash
export MIGRATION_CONNECTION="mysql://root:PASSWORD@127.0.0.1/lkah"
export MIGRATION_PATH="databases"

php vendor/bin/migrate up -vv
php vendor/bin/migrate version
```

---

## Menambah perubahan skema (alur kerja)

1. Buat file `databases/migrations/up/00002-deskripsi-singkat.sql`.
2. (Disarankan) buat pasangannya `databases/migrations/down/00002-deskripsi-singkat.sql`.
3. Jalankan `php vendor/bin/migrate up -c "$URI" -p databases -vv`.
4. Commit kedua file tersebut.

Contoh isi `up/00002-add-prioritas.sql`:

```sql
-- @description: Tambah kolom prioritas pada laporan
ALTER TABLE laporan_kerusakan
  ADD COLUMN prioritas ENUM('Rendah','Sedang','Tinggi') NOT NULL DEFAULT 'Sedang'
  AFTER status_penanganan;
```

Contoh `down/00002-add-prioritas.sql`:

```sql
ALTER TABLE laporan_kerusakan DROP COLUMN prioritas;
```

### Kalau kerja berbarengan (multi-developer)

Pakai suffix `-dev` supaya nomor versi tidak bentrok antar cabang:

```
43-dev.sql   # developer A di branch-nya
43-dev.sql   # developer B di branch lain (aman, beda branch)
```

Saat merge, yang pertama merge mengganti nama jadi `00043.sql`; yang kedua menaikkan
nomornya jadi `00044-dev.sql`. Detail: `vendor/byjg/migration/docs/migration-scripts.md`.

---

## Aturan penting

- **Jangan mengedit `base.sql`** setelah dipakai. Perubahan skema berikutnya lewat `migrations/up/`.
- **`up` tidak menjalankan `base.sql`.** Generate awal harus pakai `reset`.
- **`reset` menghapus database.** Jangan dipakai kalau sudah ada data yang mau dipertahankan.
- Perubahan bersifat maju (append-only): selalu tambah file baru, jangan ubah migrasi yang sudah dijalankan/di-commit.
- Setiap migrasi dijalankan **satu kali**. Kalau salah, buat migrasi baru untuk memperbaikinya.

---

## Ringkasan tabel

| Tabel | Isi |
|---|---|
| `users` | Akun login (`username`, `password_hash`, `role`; role `pelapor` punya `id_ruangan`) |
| `ruangan` | Master unit/ruangan (mis. POLI, UGD, Radiologi) |
| `barang` | Master jenis barang/perangkat (mis. Komputer, Printer) |
| `laporan_kerusakan` | Data laporan/tiket: `nomor_tiket`, `kategori`, jenis poli, barang/aset opsional, pelapor (`id_pelapor`), teknisi (`id_teknisi`), status, prioritas, pengiriman |
| `laporan_riwayat` | Catatan aktivitas laporan, pengguna, detail perubahan, transisi status (`status_lama`/`status_baru`), dan waktu |
| `tiket_komentar` | Komentar/percakapan teks pada tiket (tanpa lampiran) |
| `notifikasi` | Notifikasi in-app per user (tiket baru, penugasan, perubahan status, komentar) |
| `surat_kerusakan` | Data surat pengantar kerusakan: `verify_uid`, nama/jabatan pelapor, `keterangan_tambahan`, nomor & tanggal surat, ACC kabag |
| `migration_version` | Versi migrasi (dikelola tool, jangan diubah manual) |

Kolom penting di `laporan_kerusakan`:
`nomor_tiket` (unik, format `TKT-YYYY-NNNN`), `kategori` (`Hardware`/`Jaringan`/`Aplikasi / SIMRS`/`Akun & Akses`/`Lainnya`),
`id_barang` (boleh NULL untuk tiket non-perangkat), `id_pelapor`, `id_teknisi`,
`tanggal`, `id_ruangan`, `serial_number`, `rincian_kerusakan`,
`jenis_poli` (diisi jika unitnya POLI), `uraian_kegiatan`,
`status_penanganan` (`Pending`/`Proses`/`Selesai`),
`prioritas` (`Rendah`/`Sedang`/`Tinggi`), `kirim_status` (`belum`/`dikirim`/`diterima`),
`tgl_kirim`, `tgl_terima`, `id_user`.
`waktu_kejadian` mencatat waktu kejadian/laporan diterima bila diketahui, sedangkan
`created_at` otomatis mencatat waktu data dimasukkan ke sistem. Migrasi versi 15
membiarkan `waktu_kejadian` laporan lama tetap `NULL` karena waktu sebenarnya tidak diketahui.

`first_response_at` mencatat respons pertama petugas IT dan `resolved_at` mencatat saat status pertama kali menjadi `Selesai` (dibersihkan bila tiket dibuka kembali); keduanya dipakai dashboard Kinerja IT untuk MTTR & SLA.

Riwayat pada `laporan_riwayat` mulai tercatat sejak migrasi versi 14 diterapkan;
aktivitas laporan yang terjadi sebelumnya tidak dapat direkonstruksi otomatis.
Sejak migrasi versi 23, baris riwayat ikut terhapus saat laporan dihapus
(`ON DELETE CASCADE`). Sejak versi 24, kolom `status_lama`/`status_baru` menyimpan
transisi status secara terstruktur; kolom ini dipakai untuk menghitung rata-rata
durasi penyelesaian tanpa menebak dari teks detail.

---

## Akun seed

File `migrations/up/00001-seed-awal.sql` membuat user awal:

- **username:** `admin`
- **password:** `admin123`

> Segera ganti password ini (buat user baru dengan `password_hash()` dari PHP), dan
> jangan dipakai di lingkungan produksi.
