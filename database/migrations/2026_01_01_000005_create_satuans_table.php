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
        Schema::create('satuans', function (Blueprint $table): void {
            $table->id('id_satuan');
            $table->string('nama', 30);
            $table->string('nama_panjang', 50);
            $table->boolean('is_aktif')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        DB::statement(
            'CREATE UNIQUE INDEX IF NOT EXISTS satuans_nama_unique_ci ON satuans (LOWER(TRIM(nama)))'
        );
        DB::statement(
            'CREATE UNIQUE INDEX IF NOT EXISTS satuans_nama_panjang_unique_ci ON satuans (LOWER(TRIM(nama_panjang)))'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('satuans');
    }
};
