<?php

/**
 * Fungsi bantu global: CSRF, validasi input, dan penjaga akses.
 * Di-require dari public/index.php setelah session & config siap.
 */

// ===== CSRF =====

function csrfToken(): string
{
    return $_SESSION['csrf'] ?? '';
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf" value="' . htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') . '">';
}

function csrfValid(): bool
{
    return isset($_POST['csrf'])
        && is_string($_POST['csrf'])
        && hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf']);
}

// ===== Output helper =====

/**
 * Nilai aman untuk string JavaScript di dalam atribut HTML (mis. onclick).
 *
 * htmlspecialchars(ENT_QUOTES) saja TIDAK cukup untuk konteks ini: browser
 * mengubah &#039; menjadi ' sebelum JS dieksekusi, sehingga nilai berisi kutip
 * bisa keluar dari string. JSON_HEX_* menetralkan karakter tersebut.
 */
function jsString($value): string
{
    $json = json_encode(
        (string) ($value ?? ''),
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE
    );

    return htmlspecialchars($json === false ? '""' : $json, ENT_QUOTES, 'UTF-8');
}

/**
 * URL aset di public/assets dengan cache-buster filemtime (bila file ada).
 * Contoh: assetUrl('css/theme.css') -> /assets/css/theme.css?v=123456
 */
function assetUrl(string $relativePath): string
{
    $relativePath = ltrim($relativePath, '/');
    $file = BASE_PATH . '/public/assets/' . $relativePath;
    $version = is_file($file) ? filemtime($file) : false;

    return BASE_URL . '/assets/' . $relativePath . ($version !== false ? '?v=' . $version : '');
}

/**
 * Netralkan sel CSV agar tidak dieksekusi sebagai formula oleh Excel.
 */
function csvCell($value): string
{
    $value = (string) ($value ?? '');

    return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'" . $value : $value;
}

function tiketKategoriOptions(): array
{
    return [
        'Hardware',
        'Jaringan',
        'Aplikasi / SIMRS',
        'Akun & Akses',
        'Lainnya',
    ];
}

/**
 * Pemetaan Kategori Masalah tiket ke nama Kategori Barang yang sesuai.
 * Dipakai oleh form laporan dan validasi server.
 *
 * @return array<string, string[]>
 */
function tiketKategoriBarangMap(): array
{
    return [
        'Hardware'          => ['Hardware', 'Printer', 'Scanner', 'CCTV'],
        'Jaringan'          => ['Jaringan'],
        'Aplikasi / SIMRS'  => ['Aplikasi'],
        'Akun & Akses'      => ['Aplikasi', 'Lainnya'],
        'Lainnya'           => ['Lainnya'],
    ];
}

/** Apakah Kategori Barang cocok dengan Kategori Masalah tiket. */
function tiketKategoriBarangCocok(string $kategoriTiket, string $kategoriBarang): bool
{
    $kategoriBarang = trim($kategoriBarang);
    if ($kategoriBarang === '') {
        return true; // data lama yang belum memiliki kategori
    }

    $map = tiketKategoriBarangMap();
    $known = [];
    foreach ($map as $allowed) {
        foreach ($allowed as $nama) {
            $known[$nama] = true;
        }
    }

    // Kategori kustom di luar daftar standar dianggap bisa dipakai di Hardware/Lainnya.
    if (!isset($known[$kategoriBarang])) {
        return in_array($kategoriTiket, ['Hardware', 'Lainnya'], true);
    }

    return in_array($kategoriBarang, $map[$kategoriTiket] ?? [], true);
}

/** Hanya tiket kategori Hardware (perangkat fisik) yang dapat dikirim ke vendor. */
function tiketBisaDikirimVendor(?string $kategori): bool
{
    $kategori = trim((string) ($kategori ?: 'Hardware'));

    return $kategori === 'Hardware';
}

/** Label status tiket yang ramah pengguna (nilai DB tetap Pending/Proses/Selesai). */
function tiketStatusLabel(string $status): string
{
    return match ($status) {
        'Pending' => 'Baru',
        'Proses'  => 'Dikerjakan',
        'Selesai' => 'Selesai',
        default   => $status,
    };
}

function poliJenisOptions(): array
{
    return [
        'Poli Paru',
        'Poli Penyakit Dalam',
        'Poli Obgyn Mata',
        'Poli Jiwa',
        'Poli Andrologi',
        'Poli Penyakit Dalam Dr. Afina',
        'Poli DOTS',
        'Poli Anak',
        'Poli Jantung',
        'Poli Syaraf',
        'Poli KIA',
        'Poli KIA Belakang',
        'Poli Bedah Umum',
        'Poli Gigi',
        'Poli Gizi',
        'Poli Dalam',
        'Poli Orthopedi',
        'Poli Bedah Saraf',
        'Lainnya',
    ];
}

// ===== Flash & redirect =====

function flash(string $type, string $text): void
{
    $_SESSION['flash'] = ['type' => $type, 'text' => $text];
}

function redirect(string $location): void
{
    header('Location: ' . $location);
    exit;
}

// ===== Penjaga akses =====

function requireLogin(string $basePath): void
{
    if (empty($_SESSION['is_logged_in'])) {
        redirect($basePath . '/login');
    }
}

function requireRole(string $basePath, array $roles): void
{
    requireLogin($basePath);

    if (!in_array($_SESSION['role'] ?? '', $roles, true)) {
        flash('error', 'Akses ditolak untuk role Anda.');
        redirect($basePath . '/dashboard');
    }
}

// ===== Validasi input (server-side, jangan percaya dropdown/HTML) =====

function validDateYmd($value): bool
{
    if (!is_string($value) || $value === '') {
        return false;
    }

    $date = DateTime::createFromFormat('!Y-m-d', $value);

    return $date !== false && $date->format('Y-m-d') === $value;
}

function parseLocalDateTime(?string $value)
{
    if ($value === null || $value === '') {
        return null;
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value) !== 1) {
        return false;
    }

    $date = DateTime::createFromFormat('!Y-m-d\TH:i', $value);
    if ($date === false || $date->format('Y-m-d\TH:i') !== $value) {
        return false;
    }

    return $date->format('Y-m-d H:i:s');
}

/**
 * Validasi + normalisasi input form laporan (tambah/edit).
 * Wrapper kompatibilitas untuk LaporanValidator::validate().
 *
 * @return array{0: array<string,mixed>, 1: string[]} [data bersih, daftar error]
 */
function validateLaporanInput(
    mysqli $conn,
    array $input,
    ?string $existingJenisPoli = null,
    bool $allowNoAset = false,
    ?array $existingRow = null
): array {
    if (!class_exists('LaporanValidator', false)) {
        require_once __DIR__ . '/validators/LaporanValidator.php';
    }

    return LaporanValidator::validate($conn, $input, $existingJenisPoli, $allowNoAset, $existingRow);
}
