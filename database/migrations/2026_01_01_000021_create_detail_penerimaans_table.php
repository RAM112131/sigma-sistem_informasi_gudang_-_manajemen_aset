<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('detail_penerimaans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('penerimaan_id')->constrained('penerimaans')->cascadeOnDelete();
            $table->foreignId('detail_pengeluaran_id')->nullable()->after('penerimaan_id');
            $table->foreignId('barang_id')->constrained('barangs')->cascadeOnDelete();
            $table->string('deskripsi_barang')->nullable();
            $table->decimal('qty_receipt', 18, 4)->nullable();
            $table->decimal('qty_fisik', 18, 4)->default(0);
            $table->decimal('qty_baik', 18, 4)->default(0);
            $table->decimal('qty_real', 18, 4);
            $table->decimal('qty_return', 18, 4)->default(0);
            $table->string('tindak_lanjut_return', 40)->nullable();
            $table->text('alasan_return')->nullable();
            $table->string('kondisi', 32)->default('Baik');
            $table->decimal('qty_rusak', 18, 4)->default(0);
            $table->decimal('qty_kurang', 18, 4)->default(0);
            $table->decimal('qty_lebih', 18, 4)->default(0);
            $table->decimal('qty_ditahan', 18, 4)->default(0);
            $table->decimal('qty_kurang_po', 18, 4)->default(0);
            $table->string('pemakai', 255)->nullable();
            $table->foreignId('satuan_id')->nullable()->constrained('satuans', 'id_satuan')->nullOnDelete();
            $table->decimal('cost', 20, 6)->default(0);
            $table->decimal('total_netto', 20, 4)->default(0);
            $table->string('user_create_text', 150)->nullable();
            $table->timestamp('date_create_source')->nullable();
            $table->text('catatan')->nullable();
            $table->integer('urutan_sumber')->nullable();
            $table->string('source_sheet', 40)->nullable();
            $table->integer('source_row_number')->nullable();
            $table->timestamps();

            $table->index(['penerimaan_id', 'urutan_sumber'], 'detail_penerimaans_urutan_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detail_penerimaans');
    }
};
