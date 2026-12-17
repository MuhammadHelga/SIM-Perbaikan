<?php

/**
 * Rute notifikasi in-app (semua role login).
 */

return function (Router $router, mysqli $conn, string $basePath, AuthService $authService): void {
    $router->get('/notifikasi', function () use ($conn, $basePath) {
        requireLogin($basePath);
        (new notifikasiController($conn))->index();
    });

    $router->post('/notifikasi/baca-semua', function () use ($conn, $basePath) {
        requireLogin($basePath);
        (new notifikasiController($conn))->tandaiSemuaDibaca($basePath);
    });
};
