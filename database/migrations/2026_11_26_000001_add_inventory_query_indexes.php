<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('penerimaan_barang_store_details', function (Blueprint $table): void {
            $table->index(
                'penerimaan_barang_store_id',
                'penerimaan_store_details_header_idx',
            );
            $table->index(
                ['barang_id', 'penerimaan_barang_store_id'],
                'penerimaan_store_details_barang_header_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::table('penerimaan_barang_store_details', function (Blueprint $table): void {
            $table->dropIndex('penerimaan_store_details_barang_header_idx');
            $table->dropIndex('penerimaan_store_details_header_idx');
        });
    }
};
