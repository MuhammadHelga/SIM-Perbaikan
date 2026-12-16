# Automated Test

Project ini memakai PHPUnit untuk unit test dan integration test.

## Prasyarat

- PHP 8.2+ untuk menjalankan PHPUnit 11 (aplikasi sendiri tetap kompatibel PHP 8.0+).
- Ekstensi `mysqli`.
- MySQL/MariaDB yang bisa diakses dengan user yang boleh `CREATE`/`DROP DATABASE`.

## Database test

Integration test memakai database terpisah bernama `lkah_test` (default).
Setiap kali test dijalankan, database test **dihapus lalu dibuat ulang** dari
`databases/base.sql` + seluruh file di `databases/migrations/up/`, sehingga
skema dan migrasi ikut teruji.

Demi keamanan, nama database test wajib berakhiran `_test`.

Koneksi default mengikuti konstanta di `config/conf.php` (`DB_HOST`, `DB_PORT`,
`DB_USER`, `DB_PASS`). Bisa dioverride lewat environment variable:

```bash
export TEST_DB_HOST=127.0.0.1
export TEST_DB_PORT=3306
export TEST_DB_USER=user_test
export TEST_DB_PASS=rahasia
export TEST_DB_NAME=lkah_test
```

Jangan arahkan `TEST_DB_NAME` ke database yang berisi data nyata.

## Menjalankan

```bash
composer test              # semua test (butuh database test)
composer test:unit         # hanya unit test, tanpa database
composer test:integration  # hanya integration test
composer lint              # php -l seluruh file PHP aplikasi
```

Test dijalankan dalam transaksi yang di-rollback setelah tiap test, jadi data
test tidak saling memengaruhi. Beberapa test memanfaatkan data seed dari
migrasi (mis. akun `admin`).

## Struktur

- `tests/Unit/` — logika murni tanpa database: `Router`, helper, token HMAC,
  dan pengecekan timezone.
- `tests/Integration/` — model, workflow laporan, validasi input, dan aturan
  user terhadap database test.
- `tests/Support/TestDatabase.php` — membangun ulang skema database test.
- `tests/Support/DatabaseTestCase.php` — basis transaksi rollback + helper
  membuat data uji.

## Menambah test baru

1. Unit test untuk fungsi/class yang tidak menyentuh database.
2. Integration test turunan `Tests\Support\DatabaseTestCase` untuk query,
   transaksi, workflow, dan validator yang membutuhkan database.
3. Test HTTP/endpoint (login, CSRF, redirect) bisa ditambahkan terpisah nanti
   dengan menjalankan `php -S` atau server Apache lokal.
