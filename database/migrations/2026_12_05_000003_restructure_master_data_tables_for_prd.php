<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('divisi_pemintas') && ! Schema::hasColumn('divisi_pemintas', 'unit_bisnis_id')) {
            Schema::table('divisi_pemintas', function (Blueprint $table): void {
                $table->foreignId('unit_bisnis_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('unit_bisnis')
                    ->nullOnDelete();
                $table->index(['unit_bisnis_id', 'is_aktif']);
            });
        }

        if (! Schema::hasTable('lokasi_penyimpanan')) {
            Schema::create('lokasi_penyimpanan', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
                $table->string('kode', 50)->nullable();
                $table->string('nama');
                $table->text('keterangan')->nullable();
                $table->boolean('is_aktif')->default(true);
                $table->timestamps();
                $table->softDeletes();

                $table->index(['unit_bisnis_id', 'is_aktif']);
            });
        }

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

        if (! Schema::hasTable('suppliers')) {
            Schema::create('suppliers', function (Blueprint $table): void {
                $table->id();
                $table->string('kode', 50)->nullable()->unique();
                $table->string('nama');
                $table->string('kontak')->nullable();
                $table->string('telepon', 50)->nullable();
                $table->string('email')->nullable();
                $table->text('alamat')->nullable();
                $table->boolean('is_aktif')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('barang_unit_bisnis');
        Schema::dropIfExists('lokasi_penyimpanan');

        if (Schema::hasTable('divisi_pemintas') && Schema::hasColumn('divisi_pemintas', 'unit_bisnis_id')) {
            Schema::table('divisi_pemintas', function (Blueprint $table): void {
                $table->dropIndex('divisi_pemintas_unit_bisnis_id_is_aktif_index');
                $table->dropForeign(['unit_bisnis_id']);
                $table->dropColumn('unit_bisnis_id');
            });
        }
    }
};
