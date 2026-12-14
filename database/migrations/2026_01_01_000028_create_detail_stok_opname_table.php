<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('detail_stok_opname', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stok_opname_id')->constrained('stok_opnames')->cascadeOnDelete();
            $table->foreignId('barang_id')->constrained('barangs')->cascadeOnDelete();
            $table->decimal('qty_sistem', 18, 4);
            $table->decimal('qty_fisik', 18, 4)->nullable();
            $table->decimal('selisih_qty', 18, 4)->default(0);
            $table->decimal('hpp_referensi', 20, 6)->nullable();
            $table->decimal('nilai_selisih', 20, 4)->nullable();
            $table->text('alasan_selisih')->nullable();
            $table->string('status_tindak_lanjut', 20)->default('belum'); // belum | disetujui | ditolak | disesuaikan
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detail_stok_opname');
    }
};
