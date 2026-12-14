<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stoks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->foreignId('barang_id')->constrained('barangs')->cascadeOnDelete();
            $table->foreignId('lokasi_id')->nullable()->constrained('lokasi_penyimpanan')->nullOnDelete();
            $table->decimal('qty', 18, 4)->default(0);
            $table->decimal('nilai_persediaan', 20, 4)->default(0);
            $table->decimal('hpp_terakhir', 20, 6)->default(0);
            $table->decimal('minimum_stok', 18, 4)->nullable();
            $table->decimal('maksimum_stok', 18, 4)->nullable();
            $table->boolean('is_aktif')->default(true);
            $table->timestamps();

            $table->unique(['unit_bisnis_id', 'barang_id'], 'stoks_unit_barang_unique');
            $table->index(['unit_bisnis_id', 'is_aktif', 'qty'], 'stoks_unit_aktif_qty_idx');
            $table->index(['unit_bisnis_id', 'lokasi_id'], 'stoks_unit_lokasi_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stoks');
    }
};
