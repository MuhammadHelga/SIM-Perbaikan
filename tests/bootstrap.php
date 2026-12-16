<?php

declare(strict_types=1);

// Bootstrap test: siapkan environment mirip public/index.php tanpa memulai session
// atau mengirim header. Base URL dibuat stabil agar config/conf.php bisa di-require.
$_SERVER['SCRIPT_NAME'] = '/public/index.php';

require __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/autoload.php';
require_once __DIR__ . '/../config/conf.php';
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/Router.php';
require_once __DIR__ . '/../src/models/LaporanKerusakan.php';
require_once __DIR__ . '/../src/models/User.php';
require_once __DIR__ . '/../src/controllers/userController.php';
