<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('penerimaans', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('pembelian_id');
            $table->dropConstrainedForeignId('transfer_id');
        });

        Schema::dropIfExists('detail_transfer_stoks');
        Schema::dropIfExists('transfer_stoks');
        Schema::dropIfExists('detail_pembelians');
        Schema::dropIfExists('pembelians');
        Schema::dropIfExists('detail_permintaans');
        Schema::dropIfExists('permintaan_barangs');
    }

    public function down(): void
    {
        Schema::create('permintaan_barangs', function (Blueprint $table): void {
            $table->id();
            $table->string('nomor_permintaan', 50)->unique();
            $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->foreignId('divisi_peminta_id')->nullable()->constrained('divisi_pemintas', 'id_divisi_peminta')->nullOnDelete();
            $table->timestamp('tanggal_permintaan')->useCurrent();
            $table->string('jenis_permintaan', 32)->default('kebutuhan_internal');
            $table->text('alasan')->nullable();
            $table->string('status', 32)->default('draft');
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['unit_bisnis_id', 'status'], 'idx_permintaan_unit_status');
        });

        Schema::create('detail_permintaans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('permintaan_id')->constrained('permintaan_barangs')->cascadeOnDelete();
            $table->foreignId('barang_id')->constrained('barangs')->cascadeOnDelete();
            $table->decimal('qty_diminta', 18, 4);
            $table->decimal('qty_disetujui', 18, 4)->nullable();
            $table->text('catatan')->nullable();
            $table->timestamps();
        });

        Schema::create('pembelians', function (Blueprint $table): void {
            $table->id();
            $table->string('nomor_po', 60)->unique();
            $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->string('tujuan_type', 32);
            $table->foreignId('tujuan_unit_bisnis_id')->nullable()->constrained('unit_bisnis')->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers', 'id_supplier')->nullOnDelete();
            $table->date('tanggal');
            $table->foreignId('sumber_permintaan_id')->nullable()->constrained('permintaan_barangs')->nullOnDelete();
            $table->text('alasan')->nullable();
            $table->text('catatan')->nullable();
            $table->string('status', 32)->default('draft');
            $table->foreignId('revisi_dari_id')->nullable()->constrained('pembelians')->nullOnDelete();
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();

            $table->index(['unit_bisnis_id', 'status', 'tanggal'], 'pembelians_unit_status_tanggal_idx');
        });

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

        Schema::create('transfer_stoks', function (Blueprint $table): void {
            $table->id();
            $table->string('nomor_sj', 60)->unique();
            $table->foreignId('pembelian_id')->nullable()->unique()->constrained('pembelians')->nullOnDelete();
            $table->foreignId('unit_asal_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->foreignId('unit_tujuan_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->date('tanggal');
            $table->string('status', 32)->default('draft');
            $table->string('supir_pengantar', 120)->nullable();
            $table->text('catatan')->nullable();
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('dikirim_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('diterima_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dikirim_at')->nullable();
            $table->timestamp('diterima_at')->nullable();
            $table->timestamps();

            $table->index(['unit_asal_id', 'unit_tujuan_id', 'status'], 'transfer_stoks_units_status_idx');
        });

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

        Schema::table('penerimaans', function (Blueprint $table): void {
            $table->foreignId('pembelian_id')->nullable()->after('unit_bisnis_id')
                ->constrained('pembelians')->nullOnDelete();
            $table->foreignId('transfer_id')->nullable()->after('pembelian_id')
                ->constrained('transfer_stoks')->nullOnDelete();
        });
    }
};
