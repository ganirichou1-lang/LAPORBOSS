<?php

namespace App\Providers;

use App\Filesystem\DatabaseAdapter;
use Carbon\Carbon;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Filesystem;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Nama bulan dan hari pada tanggal ditampilkan dalam bahasa Indonesia.
        Carbon::setLocale(config('app.locale'));

        // Driver disk "database": berkas disimpan di tabel (untuk hosting tanpa disk permanen).
        Storage::extend('database', function ($app, array $config) {
            $adapter = new DatabaseAdapter($app['db']->connection($config['connection'] ?? null), $config['table'] ?? 'tb_berkas');

            return new FilesystemAdapter(new Filesystem($adapter, $config), $adapter, $config);
        });
    }
}
