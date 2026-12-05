<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('unit_bisnis')) {
            Schema::create('unit_bisnis', function (Blueprint $table): void {
                $table->id();
                $table->string('kode', 50)->unique();
                $table->string('nama');
                $table->string('jenis', 50)->default('operasional');
                $table->text('alamat')->nullable();
                $table->text('keterangan')->nullable();
                $table->boolean('is_aktif')->default(true);
                $table->timestamps();
                $table->softDeletes();

                $table->index(['is_aktif', 'jenis']);
            });
        }

        if (! Schema::hasTable('user_unit_bisnis')) {
            Schema::create('user_unit_bisnis', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['user_id', 'unit_bisnis_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_unit_bisnis');
        Schema::dropIfExists('unit_bisnis');
    }
};
