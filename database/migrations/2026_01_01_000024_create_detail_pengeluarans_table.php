<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('detail_pengeluarans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pengeluaran_id')->constrained('pengeluarans')->cascadeOnDelete();
            $table->foreignId('barang_id')->constrained('barangs')->cascadeOnDelete();
            $table->decimal('qty', 18, 4);
            $table->foreignId('satuan_id')->nullable()->constrained('satuans')->nullOnDelete();
            $table->foreignId('divisi_peminta_id')->nullable()->constrained('divisi_pemintas')->nullOnDelete();
            $table->text('keterangan_detail')->nullable();
            $table->string('kategori_penggunaan', 32)->default('belum_diklasifikasikan'); // produksi | teknisi | operasional | lainnya | belum_diklasifikasikan
            $table->decimal('hpp_unit_saat_transaksi', 20, 6)->nullable();
            $table->decimal('nilai_pengeluaran', 20, 4)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detail_pengeluarans');
    }
};
