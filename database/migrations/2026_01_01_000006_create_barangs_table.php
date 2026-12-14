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
            $table->string('scope', 32)->default('store');
            $table->string('kode', 50)->unique();
            $table->string('nama', 200);
            $table->foreignId('kategori_id')->nullable()->constrained('kategori_barangs')->nullOnDelete();
            $table->foreignId('satuan_id')->nullable()->constrained('satuans')->nullOnDelete();
            $table->integer('minimum_stok')->default(0);
            $table->decimal('harga_satuan', 20, 4)->default(0);
            $table->text('deskripsi')->nullable();
            $table->string('foto_path')->nullable();
            $table->boolean('is_aktif')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['scope', 'is_aktif', 'deleted_at', 'nama'], 'barangs_scope_active_deleted_name_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barangs');
    }
};
