<?php

/**
 * Fallback autoloader aplikasi untuk class di folder src/.
 *
 * Composer classmap (lihat composer.json) tetap dipakai lebih dulu; autoloader
 * ini menjaga aplikasi tetap berjalan walau vendor/autoload belum di-generate
 * ulang di server setelah update.
 */
spl_autoload_register(static function (string $class): void {
    foreach (['models', 'controllers', 'services', 'repositories', 'support', 'validators'] as $dir) {
        $file = __DIR__ . '/' . $dir . '/' . $class . '.php';
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});
