<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengeluarans', function (Blueprint $table): void {
            $table->string('jenis_penerima', 32)->nullable()->after('unit_bisnis_id');
            $table->foreignId('unit_tujuan_id')->nullable()->after('jenis_penerima')
                ->constrained('unit_bisnis')->nullOnDelete();
            $table->decimal('hpp_unit_snapshot', 20, 6)->nullable()->after('unit_tujuan_id');
        });

        Schema::table('detail_pengeluarans', function (Blueprint $table): void {
            $table->decimal('hpp_unit_snapshot', 20, 6)->nullable()->after('hpp_unit_saat_transaksi');
        });

        Schema::table('detail_penerimaans', function (Blueprint $table): void {
            $table->foreignId('detail_pengeluaran_id')->nullable()->after('penerimaan_id')
                ->constrained('detail_pengeluarans')->nullOnDelete();
        });

        Schema::table('penerimaans', function (Blueprint $table): void {
            $table->foreignId('pengeluaran_store_id')->nullable()->after('transfer_id')
                ->constrained('pengeluarans')->nullOnDelete();
            $table->string('nomor_pr_eksternal', 80)->nullable()->after('pengeluaran_store_id');
            $table->string('nomor_po_eksternal', 80)->nullable()->after('nomor_pr_eksternal');
        });
    }

    public function down(): void
    {
        Schema::table('penerimaans', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('pengeluaran_store_id');
            $table->dropColumn(['nomor_pr_eksternal', 'nomor_po_eksternal']);
        });

        Schema::table('detail_penerimaans', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('detail_pengeluaran_id');
        });

        Schema::table('detail_pengeluarans', function (Blueprint $table): void {
            $table->dropColumn('hpp_unit_snapshot');
        });

        Schema::table('pengeluarans', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('unit_tujuan_id');
            $table->dropColumn(['jenis_penerima', 'hpp_unit_snapshot']);
        });
    }
};
