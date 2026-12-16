<?php

/**
 * Rute kelola user (khusus admin).
 */

return function (Router $router, mysqli $conn, string $basePath, AuthService $authService): void {
    // Aksi dinamis (wajib POST + CSRF): /user/hapus/{id}
    $router->any('/user/hapus/{id:\d+}', function (array $params) use ($conn, $basePath) {
        requireRole($basePath, ['admin']);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrfValid()) {
            flash('error', 'Permintaan tidak valid. Silakan coba lagi.');
            redirect($basePath . '/user');
        }

        $id = (int) $params['id'];

        require_once __DIR__ . '/../controllers/userController.php';
        $userController = new userController($conn);
        $target = $userController->show($id);

        if (!$target) {
            flash('error', 'User tidak ditemukan.');
        } elseif ($id === (int) ($_SESSION['user_id'] ?? 0)) {
            flash('error', 'Tidak bisa menghapus akun sendiri.');
        } elseif ($userController->isLastAdmin($id)) {
            flash('error', 'Tidak bisa menghapus: harus ada minimal satu IT.');
        } else {
            $userController->destroy($id);
            flash('success', 'User "' . $target['username'] . '" berhasil dihapus.');
        }

        redirect($basePath . '/user');
    });

    $router->any('/user/simpan', function () use ($conn, $basePath) {
        requireRole($basePath, ['admin']);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!csrfValid()) {
                flash('error', 'Sesi tidak valid. Silakan coba lagi.');
                redirect($basePath . '/user');
            }

            require_once __DIR__ . '/../controllers/userController.php';
            $userController = new userController($conn);

            $id       = (int) ($_POST['id'] ?? 0);
            $nama     = mb_substr(trim((string) ($_POST['nama'] ?? '')), 0, 100);
            $jabatan  = mb_substr(trim((string) ($_POST['jabatan'] ?? '')), 0, 100);
            $username = mb_substr(trim((string) ($_POST['username'] ?? '')), 0, 50);
            $password = (string) ($_POST['password'] ?? '');
            $role     = (string) ($_POST['role'] ?? '');
            $idRuanganInput = (int) ($_POST['id_ruangan'] ?? 0);
            $idRuangan = $idRuanganInput > 0 ? $idRuanganInput : null;

            $ruanganValid = true;
            if ($idRuangan !== null) {
                require_once __DIR__ . '/../controllers/ruanganController.php';
                $ruanganValid = (new ruanganController($conn))->show($idRuangan) !== null;
            }

            if ($nama === '' || $username === '' || !in_array($role, ['admin', 'teknisi', 'kabag', 'pelapor'], true)) {
                flash('error', 'Nama, username, dan role wajib diisi dengan benar.');
            } elseif ($idRuangan !== null && !$ruanganValid) {
                flash('error', 'Unit/ruangan yang dipilih tidak valid.');
            } elseif ($role === 'pelapor' && $idRuangan === null) {
                flash('error', 'Role Pelapor wajib memiliki unit/ruangan.');
            } elseif ($userController->usernameExists($username, $id)) {
                flash('error', 'Username "' . $username . '" sudah dipakai user lain.');
            } elseif ($id === 0 && $password === '') {
                flash('error', 'Password wajib diisi untuk user baru.');
            } elseif ($password !== '' && mb_strlen($password) < 6) {
                flash('error', 'Password minimal 6 karakter.');
            } else {
                try {
                    if ($id > 0) {
                        $existing = $userController->show($id);
                        if (!$existing) {
                            flash('error', 'User tidak ditemukan.');
                            redirect($basePath . '/user');
                        }

                        if ($userController->isLastAdmin($id, $role)) {
                            flash('error', 'Tidak bisa mengubah role: harus ada minimal satu IT.');
                            redirect($basePath . '/user');
                        }

                        $userController->update($id, $nama, $jabatan, $username, $role, $idRuangan);

                        if ($password !== '') {
                            $userController->updatePassword($id, $password);
                        }

                        if ($id === (int) ($_SESSION['user_id'] ?? 0)) {
                            $_SESSION['nama'] = $nama;
                            $_SESSION['username'] = $username;
                            $_SESSION['role'] = $role;
                            $_SESSION['id_ruangan'] = $idRuangan;
                        }

                        flash('success', 'User "' . $username . '" berhasil diperbarui.');
                    } else {
                        $userController->store($nama, $jabatan, $username, $password, $role, $idRuangan);
                        flash('success', 'User "' . $username . '" berhasil ditambahkan.');
                    }
                } catch (mysqli_sql_exception $e) {
                    flash('error', 'Gagal menyimpan: username mungkin sudah dipakai.');
                }
            }
        }

        redirect($basePath . '/user');
    });

    $router->any('/user', function () use ($conn, $basePath) {
        requireRole($basePath, ['admin']);

        require_once __DIR__ . '/../controllers/userController.php';
        require_once __DIR__ . '/../controllers/ruanganController.php';
        $userList = (new userController($conn))->index();
        $ruanganList = (new ruanganController($conn))->index();

        require __DIR__ . '/../views/user/screens/UserView.php';
    });
};
