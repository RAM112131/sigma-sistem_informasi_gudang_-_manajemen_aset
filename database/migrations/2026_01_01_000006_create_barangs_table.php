<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('barangs', function (Blueprint $table): void {
            $table->id();
            $table->string('kode', 50)->unique();
            $table->string('nama', 200);
            $table->foreignId('kategori_id')->nullable()->constrained('kategori_barangs', 'id_kategori')->nullOnDelete();
            $table->foreignId('satuan_id')->nullable()->constrained('satuans', 'id_satuan')->nullOnDelete();
            $table->integer('minimum_stok')->default(0);
            $table->decimal('harga_satuan', 20, 4)->default(0);
            $table->text('deskripsi')->nullable();
            $table->string('foto_path')->nullable();
            $table->boolean('is_aktif')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barangs');
    }
};
