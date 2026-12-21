<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('detail_pembelians', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pembelian_id')->constrained('pembelians')->cascadeOnDelete();
            $table->foreignId('barang_id')->constrained('barangs')->cascadeOnDelete();
            $table->foreignId('satuan_id')->nullable()->constrained('satuans', 'id_satuan')->nullOnDelete();
            $table->decimal('qty_diminta', 18, 4);
            $table->decimal('qty_diterima', 18, 4)->default(0);
            $table->decimal('estimasi_harga', 20, 6)->nullable();
            $table->decimal('estimasi_total', 20, 4)->nullable();
            $table->text('catatan')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detail_pembelians');
    }
};
