<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hpp_histories', function (Blueprint $table): void {
            $table->decimal('qty_koreksi', 18, 4)->default(0)->after('nilai_beli');
            $table->decimal('nilai_koreksi', 20, 4)->default(0)->after('qty_koreksi');
        });
    }

    public function down(): void
    {
        Schema::table('hpp_histories', function (Blueprint $table): void {
            $table->dropColumn(['qty_koreksi', 'nilai_koreksi']);
        });
    }
};
