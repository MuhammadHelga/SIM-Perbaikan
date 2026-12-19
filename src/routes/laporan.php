<?php

/**
 * Rute laporan kegiatan & kerusakan.
 * Handler tipis: pengecekan akses + panggil controller; logika ada di controller/service.
 */

return function (Router $router, mysqli $conn, string $basePath, AuthService $authService): void {
    // Halaman verifikasi surat (publik, dibuka saat QR discan).
    // Sah hanya bila verify_token cocok — ID saja tidak cukup, jadi data
    // tidak bisa dienumerasi dengan menebak ID.
    $router->any('/surat/verifikasi/{id:\d+}', function (array $params) use ($conn) {
        (new suratKerusakanController($conn))->verifikasi(
            (int) $params['id'],
            (string) ($_GET['token'] ?? '')
        );
    });

    $router->any('/surat/verifikasi', function () use ($conn) {
        (new suratKerusakanController($conn))->verifikasi(
            (int) ($_GET['id'] ?? 0),
            (string) ($_GET['token'] ?? '')
        );
    });

    $router->get('/laporan/{id:\d+}/riwayat', function (array $params) use ($conn, $basePath) {
        requireLogin($basePath);
        (new laporankerusakanController($conn))->riwayat((int) $params['id']);
    });

    $router->get('/laporan/{id:\d+}/komentar', function (array $params) use ($conn, $basePath) {
        requireLogin($basePath);
        (new laporankerusakanController($conn))->komentar((int) $params['id']);
    });

    $router->post('/laporan/{id:\d+}/komentar', function (array $params) use ($conn, $basePath) {
        requireLogin($basePath);
        (new laporankerusakanController($conn))->tambahKomentar((int) $params['id'], $basePath);
    });

    // Penugasan teknisi (admin/teknisi).
    $router->any('/laporan/teknisi/{id:\d+}', function (array $params) use ($conn, $basePath) {
        requireRole($basePath, ['admin', 'teknisi']);
        (new laporankerusakanController($conn))->tetapkanTeknisi((int) $params['id'], $basePath);
    });

    // Aksi workflow status tiket & prioritas (khusus admin/teknisi; POST + CSRF di controller).
    $router->any('/laporan/proses/{id:\d+}', function (array $params) use ($conn, $basePath) {
        requireRole($basePath, ['admin', 'teknisi']);
        (new laporankerusakanController($conn))->mulaiProses((int) $params['id'], $basePath);
    });

    $router->any('/laporan/selesai/{id:\d+}', function (array $params) use ($conn, $basePath) {
        requireRole($basePath, ['admin', 'teknisi']);
        (new laporankerusakanController($conn))->selesaikan((int) $params['id'], $basePath);
    });

    $router->any('/laporan/buka/{id:\d+}', function (array $params) use ($conn, $basePath) {
        requireRole($basePath, ['admin', 'teknisi']);
        (new laporankerusakanController($conn))->bukaKembali((int) $params['id'], $basePath);
    });

    $router->any('/laporan/prioritas/{id:\d+}', function (array $params) use ($conn, $basePath) {
        requireRole($basePath, ['admin', 'teknisi']);
        (new laporankerusakanController($conn))->ubahPrioritas((int) $params['id'], $basePath);
    });

    // Aksi dinamis (wajib POST + CSRF): /laporan/kirim/{id}, /laporan/terima/{id}, /laporan/hapus/{id}
    // Kabag tidak boleh mengubah laporan (khusus lihat + ACC surat).
    $router->any('/laporan/{action:kirim|terima|hapus}/{id:\d+}', function (array $params) use ($conn, $basePath) {
        requireRole($basePath, ['admin', 'teknisi']);

        if ($params['action'] === 'hapus') {
            requireRole($basePath, ['admin']);
        }

        (new laporankerusakanController($conn))->aksi($params['action'], (int) $params['id'], $basePath);
    });

    // Simpan data penandatangan surat (dikirim dari modal cetak surat).
    $router->any('/laporan/surat/{id:\d+}', function (array $params) use ($conn, $basePath) {
        requireRole($basePath, ['admin', 'teknisi']);
        (new suratKerusakanController($conn))->simpan((int) $params['id'], $basePath);
    });

    // ACC surat oleh kabag (khusus role kabag): POST + CSRF.
    $router->any('/laporan/acc/{id:\d+}', function (array $params) use ($conn, $basePath) {
        requireRole($basePath, ['kabag']);
        (new suratKerusakanController($conn))->acc((int) $params['id'], $basePath);
    });

    $router->any('/laporan', function () use ($conn, $basePath) {
        requireLogin($basePath);
        (new laporankerusakanController($conn))->halamanDaftar();
    });

    // Cetak rekap: semua baris sesuai filter (tanpa paginasi).
    $router->any('/laporan/cetak', function () use ($conn, $basePath) {
        requireLogin($basePath);
        (new laporankerusakanController($conn))->halamanCetak();
    });

    // Export CSV: semua baris sesuai filter aktif (tanpa paginasi).
    $router->get('/laporan/export', function () use ($conn, $basePath) {
        requireLogin($basePath);
        (new laporankerusakanController($conn))->exportCsv();
    });

    $router->any('/laporan/simpan', function () use ($conn, $basePath) {
        requireRole($basePath, ['admin', 'teknisi', 'pelapor']);
        (new laporankerusakanController($conn))->simpan($basePath);
    });

    $router->any('/laporan/update', function () use ($conn, $basePath) {
        requireRole($basePath, ['admin', 'teknisi', 'pelapor']);
        (new laporankerusakanController($conn))->perbarui($basePath);
    });

    $router->any('/laporan/tambah', function () use ($basePath) {
        // Penambahan laporan dilakukan lewat modal di halaman /laporan
        requireLogin($basePath);
        redirect($basePath . '/laporan');
    });
};
