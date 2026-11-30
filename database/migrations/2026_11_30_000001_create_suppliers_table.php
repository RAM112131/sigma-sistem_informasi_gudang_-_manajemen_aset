<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('suppliers')) {
            Schema::table('suppliers', function (Blueprint $table): void {
                if (! Schema::hasColumn('suppliers', 'gudang_id')) {
                    $table->foreignId('gudang_id')->nullable()->constrained('gudangs')->nullOnDelete();
                }
                if (! Schema::hasColumn('suppliers', 'kontak')) {
                    $table->string('kontak', 100)->nullable();
                }
                if (! Schema::hasColumn('suppliers', 'deleted_at')) {
                    $table->softDeletes();
                }
            });

            return;
        }

        Schema::create('suppliers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('gudang_id')->nullable()->constrained('gudangs')->nullOnDelete();
            $table->string('kode', 50);
            $table->string('nama');
            $table->string('kontak', 100)->nullable();
            $table->string('telepon', 50)->nullable();
            $table->string('email')->nullable();
            $table->text('alamat')->nullable();
            $table->boolean('is_aktif')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['gudang_id', 'kode'], 'suppliers_gudang_kode_unique');
            $table->index(['gudang_id', 'is_aktif', 'nama'], 'suppliers_gudang_active_name_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
