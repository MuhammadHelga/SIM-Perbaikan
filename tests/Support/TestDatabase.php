<?php

declare(strict_types=1);

namespace Tests\Support;

use mysqli;
use mysqli_result;
use RuntimeException;
use Throwable;

/**
 * Koneksi database khusus pengujian.
 *
 * Database test dibuat ulang dari databases/base.sql + seluruh migrasi up
 * setiap kali proses PHPUnit dimulai. Nama database wajib berakhiran "_test"
 * agar tidak mungkin mengenai database pengembangan/produksi secara tidak sengaja.
 */
final class TestDatabase
{
    private static ?mysqli $conn = null;

    public static function connection(): mysqli
    {
        if (self::$conn instanceof mysqli) {
            return self::$conn;
        }

        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

        $host = self::env('TEST_DB_HOST', DB_HOST);
        $port = (int) self::env('TEST_DB_PORT', (string) DB_PORT);
        $user = self::env('TEST_DB_USER', DB_USER);
        $pass = self::env('TEST_DB_PASS', DB_PASS);
        $name = self::env('TEST_DB_NAME', 'lkah_test');

        if (preg_match('/^[A-Za-z0-9_]+_test$/', $name) !== 1) {
            throw new RuntimeException(
                'Nama database test harus hanya berisi huruf/angka/underscore dan berakhiran "_test": ' . $name
            );
        }

        $rootDir = dirname(__DIR__, 2);
        $conn = new mysqli($host, $user, $pass, '', $port);
        $conn->set_charset('utf8mb4');

        $conn->query("DROP DATABASE IF EXISTS `{$name}`");
        $conn->query("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $conn->select_db($name);

        self::runSqlFile($conn, $rootDir . '/databases/base.sql');

        $upFiles = glob($rootDir . '/databases/migrations/up/*.sql') ?: [];
        sort($upFiles, SORT_STRING);
        foreach ($upFiles as $upFile) {
            self::runSqlFile($conn, $upFile);
        }

        self::$conn = $conn;

        return $conn;
    }

    private static function env(string $key, string $default): string
    {
        $value = getenv($key);

        return $value === false ? $default : $value;
    }

    private static function runSqlFile(mysqli $conn, string $path): void
    {
        $sql = file_get_contents($path);
        if ($sql === false) {
            throw new RuntimeException('Gagal membaca file SQL: ' . $path);
        }
        if (trim($sql) === '') {
            return;
        }

        try {
            $conn->multi_query($sql);
            do {
                $result = $conn->store_result();
                if ($result instanceof mysqli_result) {
                    $result->free();
                }
                if (!$conn->more_results()) {
                    break;
                }
                $conn->next_result();
            } while (true);
        } catch (Throwable $e) {
            throw new RuntimeException('Migrasi gagal pada ' . basename($path) . ': ' . $e->getMessage(), 0, $e);
        }
    }
}
