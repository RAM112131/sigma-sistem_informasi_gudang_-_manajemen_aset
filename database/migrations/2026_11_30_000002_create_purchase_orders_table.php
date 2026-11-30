<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('purchase_orders')) {
            Schema::table('purchase_orders', function (Blueprint $table): void {
                if (! Schema::hasColumn('purchase_orders', 'jenis')) {
                    $table->string('jenis', 20)->default('supplier');
                }
                if (! Schema::hasColumn('purchase_orders', 'tanggal')) {
                    $table->date('tanggal')->nullable();
                }
                if (! Schema::hasColumn('purchase_orders', 'disetujui_oleh')) {
                    $table->foreignId('disetujui_oleh')->nullable()->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('purchase_orders', 'disetujui_at')) {
                    $table->timestamp('disetujui_at')->nullable();
                }
                if (! Schema::hasColumn('purchase_orders', 'catatan_persetujuan')) {
                    $table->text('catatan_persetujuan')->nullable();
                }
            });

            return;
        }

        Schema::create('purchase_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('nomor_po', 100)->unique();
            $table->foreignId('gudang_id')->constrained('gudangs')->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->string('jenis', 20)->default('supplier');
            $table->string('status', 30)->default('menunggu_approval');
            $table->date('tanggal');
            $table->text('catatan')->nullable();
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('disetujui_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('disetujui_at')->nullable();
            $table->text('catatan_persetujuan')->nullable();
            $table->timestamps();

            $table->index(['gudang_id', 'jenis', 'status', 'tanggal'], 'purchase_orders_gudang_type_status_date_idx');
            $table->index(['gudang_id', 'created_at'], 'purchase_orders_gudang_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_orders');
    }
};
