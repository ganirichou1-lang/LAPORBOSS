<?php

/*
 * Titik masuk untuk Vercel (runtime vercel-php).
 * Di Vercel hanya folder /tmp yang bisa ditulis, jadi folder storage Laravel
 * dipindahkan ke /tmp/storage sebelum aplikasi dijalankan.
 */

$storage = '/tmp/storage';

foreach (['app/private', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs', 'fonts'] as $dir) {
    if (! is_dir("{$storage}/{$dir}")) {
        @mkdir("{$storage}/{$dir}", 0777, true);
    }
}

$_ENV['LARAVEL_STORAGE_PATH'] = $_SERVER['LARAVEL_STORAGE_PATH'] = $storage;

require __DIR__.'/../public/index.php';
