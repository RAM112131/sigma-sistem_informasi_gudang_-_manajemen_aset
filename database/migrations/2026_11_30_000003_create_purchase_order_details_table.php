<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('purchase_order_details')) {
            Schema::table('purchase_order_details', function (Blueprint $table): void {
                if (! Schema::hasColumn('purchase_order_details', 'kode_barang')) {
                    $table->string('kode_barang')->nullable();
                }
                if (! Schema::hasColumn('purchase_order_details', 'nama_barang')) {
                    $table->string('nama_barang')->nullable();
                }
                if (! Schema::hasColumn('purchase_order_details', 'qty')) {
                    $table->decimal('qty', 14, 3)->default(0);
                }
                if (! Schema::hasColumn('purchase_order_details', 'subtotal')) {
                    $table->decimal('subtotal', 15, 2)->default(0);
                }
                if (! Schema::hasColumn('purchase_order_details', 'created_at')) {
                    $table->timestamps();
                }
            });

            return;
        }

        Schema::create('purchase_order_details', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->foreignId('barang_id')->nullable()->constrained('barangs')->nullOnDelete();
            $table->string('kode_barang')->nullable();
            $table->string('nama_barang');
            $table->string('satuan', 50)->nullable();
            $table->decimal('qty', 14, 3);
            $table->decimal('harga_satuan', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->text('catatan')->nullable();
            $table->timestamps();

            $table->index(['purchase_order_id', 'barang_id'], 'purchase_order_details_order_item_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_details');
    }
};
