<?php

/**
 * Rute dashboard Kinerja Layanan IT (admin, teknisi, kabag).
 */

return function (Router $router, mysqli $conn, string $basePath, AuthService $authService): void {
    $router->get('/dashboard/kinerja', function () use ($conn, $basePath) {
        requireRole($basePath, ['admin', 'teknisi', 'kabag']);
        (new kinerjaController($conn))->halaman();
    });
};
