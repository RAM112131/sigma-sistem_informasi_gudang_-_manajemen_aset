<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('divisi_pemintas', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 30)->nullable();
            $table->string('nama', 255);
            $table->boolean('is_aktif')->default(true);
            $table->timestamps();

            $table->unique('nama');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('divisi_pemintas');
    }
};
