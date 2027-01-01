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
            $table->string('tujuan', 120)->default('Supplier Luar')->change();
        });
    }

    public function down(): void
    {
        Schema::table('rekomendasi_pengadaans', function (Blueprint $table): void {
            $table->string('tujuan', 30)->default('supplier_luar')->change();
        });
    }
};
