<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hpp_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->foreignId('barang_id')->constrained('barangs')->cascadeOnDelete();
            $table->foreignId('lokasi_id')->nullable()->constrained('lokasi_penyimpanan')->nullOnDelete();
            $table->date('tanggal_efektif');
            $table->decimal('qty_awal', 18, 4)->default(0);
            $table->decimal('hpp_awal', 20, 6)->default(0);
            $table->decimal('nilai_awal', 20, 4)->default(0);
            $table->decimal('qty_beli', 18, 4)->default(0);
            $table->decimal('cost_vlookup', 20, 6)->nullable();
            $table->foreignId('cost_source_detail_id')->nullable()->constrained('detail_penerimaans')->nullOnDelete();
            $table->decimal('nilai_beli', 20, 4)->default(0);
            $table->decimal('qty_koreksi', 18, 4)->default(0);
            $table->decimal('nilai_koreksi', 20, 4)->default(0);
            $table->decimal('qty_tersedia', 18, 4)->default(0);
            $table->decimal('nilai_tersedia', 20, 4)->default(0);
            $table->decimal('hpp_harian', 20, 6)->default(0);
            $table->decimal('qty_keluar', 18, 4)->default(0);
            $table->decimal('nilai_keluar', 20, 4)->default(0);
            $table->decimal('qty_akhir', 18, 4)->default(0);
            $table->decimal('nilai_akhir', 20, 4)->default(0);
            $table->boolean('has_multi_cost_warning')->default(false);
            $table->unsignedInteger('versi_kalkulasi')->default(1);
            $table->foreignId('calculated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('calculated_at')->nullable();
            $table->timestamps();

            $table->index(['unit_bisnis_id', 'barang_id', 'tanggal_efektif'], 'hpp_histories_unit_barang_tgl_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hpp_histories');
    }
};
