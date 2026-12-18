<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel penyimpanan berkas (lampiran) untuk disk "database",
 * dipakai saat aplikasi berjalan di hosting tanpa disk permanen (Vercel).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tb_berkas', function (Blueprint $table) {
            $table->string('path', 512)->primary();
            $table->longText('isi');
            $table->string('mime', 191)->nullable();
            $table->unsignedBigInteger('ukuran')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_berkas');
    }
};
