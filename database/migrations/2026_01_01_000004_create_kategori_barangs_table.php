<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kategori_barangs', function (Blueprint $table): void {
            $table->id('id_kategori');
            $table->string('nama', 100);
            $table->text('deskripsi')->nullable();
            $table->boolean('is_aktif')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        DB::statement(
            'CREATE UNIQUE INDEX IF NOT EXISTS kategori_barangs_nama_unique_ci ON kategori_barangs (LOWER(TRIM(nama)))'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('kategori_barangs');
    }
};
