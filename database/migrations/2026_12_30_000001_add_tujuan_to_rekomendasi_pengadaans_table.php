<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rekomendasi_pengadaans', function (Blueprint $table): void {
            $table->string('tujuan', 30)->default('supplier_luar')->after('status');
            $table->index(['unit_bisnis_id', 'tujuan', 'status'], 'rekomendasi_unit_tujuan_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('rekomendasi_pengadaans', function (Blueprint $table): void {
            $table->dropIndex('rekomendasi_unit_tujuan_status_idx');
            $table->dropColumn('tujuan');
        });
    }
};
