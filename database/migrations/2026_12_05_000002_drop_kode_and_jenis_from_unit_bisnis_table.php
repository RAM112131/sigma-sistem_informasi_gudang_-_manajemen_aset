<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('unit_bisnis')) {
            Schema::table('unit_bisnis', function (Blueprint $table): void {
                if (Schema::hasColumn('unit_bisnis', 'jenis')) {
                    $table->dropIndex('unit_bisnis_is_aktif_jenis_index');
                }

                if (Schema::hasColumn('unit_bisnis', 'kode')) {
                    $table->dropUnique('unit_bisnis_kode_unique');
                }

                $columnsToDrop = array_values(array_filter([
                    Schema::hasColumn('unit_bisnis', 'kode') ? 'kode' : null,
                    Schema::hasColumn('unit_bisnis', 'jenis') ? 'jenis' : null,
                ]));

                if ($columnsToDrop !== []) {
                    $table->dropColumn($columnsToDrop);
                }

                $table->index('is_aktif');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('unit_bisnis')) {
            Schema::table('unit_bisnis', function (Blueprint $table): void {
                $table->dropIndex('unit_bisnis_is_aktif_index');

                if (! Schema::hasColumn('unit_bisnis', 'kode')) {
                    $table->string('kode', 50)->nullable()->unique()->after('id');
                }

                if (! Schema::hasColumn('unit_bisnis', 'jenis')) {
                    $table->string('jenis', 50)->default('operasional')->after('nama');
                    $table->index(['is_aktif', 'jenis']);
                }
            });
        }
    }
};

