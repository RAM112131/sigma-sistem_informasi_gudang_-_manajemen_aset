<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('barang_unit_bisnis');

        if (! Schema::hasTable('stoks')) {
            Schema::create('stoks', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
                $table->foreignId('barang_id')->constrained('barangs')->cascadeOnDelete();
                $table->foreignId('lokasi_id')->nullable()->constrained('lokasi_penyimpanan')->nullOnDelete();
                $table->decimal('qty', 15, 3)->default(0);
                $table->decimal('minimum_stok', 15, 3)->default(0);
                $table->decimal('hpp_terakhir', 15, 2)->default(0);
                $table->boolean('is_aktif')->default(true);
                $table->timestamps();

                $table->unique(['unit_bisnis_id', 'barang_id'], 'stoks_unit_barang_unique');
                $table->index(['unit_bisnis_id', 'is_aktif', 'qty'], 'stoks_unit_aktif_qty_idx');
                $table->index(['unit_bisnis_id', 'lokasi_id'], 'stoks_unit_lokasi_idx');
            });
        }

        if (! Schema::hasTable('mutasi_stoks')) {
            Schema::create('mutasi_stoks', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
                $table->foreignId('barang_id')->constrained('barangs')->cascadeOnDelete();
                $table->foreignId('lokasi_id')->nullable()->constrained('lokasi_penyimpanan')->nullOnDelete();
                $table->date('tanggal');
                $table->string('jenis_mutasi', 50);
                $table->string('referensi_type')->nullable();
                $table->unsignedBigInteger('referensi_id')->nullable();
                $table->decimal('qty_perubahan', 15, 3);
                $table->decimal('saldo_sebelum', 15, 3)->default(0);
                $table->decimal('saldo_sesudah', 15, 3)->default(0);
                $table->decimal('harga_satuan', 15, 2)->default(0);
                $table->text('keterangan')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['unit_bisnis_id', 'barang_id', 'tanggal'], 'mutasi_stoks_unit_barang_tanggal_idx');
                $table->index(['referensi_type', 'referensi_id'], 'mutasi_stoks_referensi_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mutasi_stoks');
        Schema::dropIfExists('stoks');

        if (! Schema::hasTable('barang_unit_bisnis')) {
            Schema::create('barang_unit_bisnis', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
                $table->foreignId('barang_id')->constrained('barangs')->cascadeOnDelete();
                $table->foreignId('lokasi_id')->nullable()->constrained('lokasi_penyimpanan')->nullOnDelete();
                $table->decimal('minimum_stok', 15, 3)->default(0);
                $table->boolean('is_aktif')->default(true);
                $table->timestamps();

                $table->unique(['unit_bisnis_id', 'barang_id']);
                $table->index(['unit_bisnis_id', 'is_aktif']);
            });
        }
    }
};
