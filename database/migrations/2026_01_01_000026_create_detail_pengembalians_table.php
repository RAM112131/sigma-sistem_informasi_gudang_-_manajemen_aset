<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('detail_pengembalians', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pengembalian_id')->constrained('pengembalians')->cascadeOnDelete();
            $table->foreignId('barang_id')->constrained('barangs')->cascadeOnDelete();
            $table->decimal('qty_dikembalikan', 18, 4);
            $table->decimal('qty_layak_pakai', 18, 4)->default(0);
            $table->decimal('qty_rusak', 18, 4)->default(0);
            $table->string('kondisi', 32)->default('layak'); // layak | rusak | karantina | campuran
            $table->decimal('nilai_unit_referensi', 20, 6)->nullable();
            $table->text('catatan')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detail_pengembalians');
    }
};
