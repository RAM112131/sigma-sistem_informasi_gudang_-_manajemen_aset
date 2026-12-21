<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('detail_transfer_stoks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('transfer_stok_id')->constrained('transfer_stoks')->cascadeOnDelete();
            $table->foreignId('barang_id')->constrained('barangs')->cascadeOnDelete();
            $table->foreignId('satuan_id')->nullable()->constrained('satuans', 'id_satuan')->nullOnDelete();
            $table->decimal('qty_dikirim', 18, 4);
            $table->decimal('qty_diterima', 18, 4)->default(0);
            $table->decimal('hpp_asal_snapshot', 20, 6)->default(0);
            $table->text('catatan')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detail_transfer_stoks');
    }
};
