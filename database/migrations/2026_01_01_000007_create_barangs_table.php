<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('barangs', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 32)->default('store');
            $table->foreignId('master_barang_id')->nullable()->constrained('master_barangs')->nullOnDelete();
            $table->foreignId('kategori_id')->nullable()->constrained('kategori_barangs')->nullOnDelete();
            $table->foreignId('satuan_id')->nullable()->constrained('satuans')->nullOnDelete();
            $table->string('kode', 50);
            $table->string('nama');
            $table->integer('minimum_stok')->default(0);
            $table->decimal('harga_satuan', 15, 2)->default(0);
            $table->text('deskripsi')->nullable();
            $table->string('foto_path')->nullable();
            $table->string('lokasi_rak', 100)->nullable();
            $table->boolean('is_aktif')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['scope', 'kode'], 'barangs_scope_kode_unique');
            $table->unique(['master_barang_id', 'scope'], 'barangs_master_barang_scope_unique');
            $table->index(['scope', 'is_aktif', 'deleted_at', 'nama'], 'barangs_scope_active_deleted_name_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barangs');
    }
};
