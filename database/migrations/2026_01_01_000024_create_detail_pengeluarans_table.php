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
            $table->foreignId('satuan_id')->nullable()->constrained('satuans', 'id_satuan')->nullOnDelete();
            $table->foreignId('divisi_peminta_id')->nullable()->constrained('divisi_pemintas', 'id_divisi_peminta')->nullOnDelete();
            $table->text('keterangan_detail')->nullable();
            $table->string('kategori_penggunaan', 32)->default('belum_diklasifikasikan');
            $table->decimal('hpp_unit_saat_transaksi', 20, 6)->nullable();
            $table->decimal('hpp_unit_snapshot', 20, 6)->nullable()->after('hpp_unit_saat_transaksi');
            $table->decimal('nilai_pengeluaran', 20, 4)->nullable();
            $table->timestamps();
        });

        Schema::table('detail_penerimaans', function (Blueprint $table): void {
            $table->foreign('detail_pengeluaran_id')->references('id')->on('detail_pengeluarans')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('detail_penerimaans', function (Blueprint $table): void {
            $table->dropForeign(['detail_pengeluaran_id']);
        });

        Schema::dropIfExists('detail_pengeluarans');
    }
};
