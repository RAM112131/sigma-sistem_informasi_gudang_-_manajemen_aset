<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('model_has_roles', function (Blueprint $table): void {
            $table->foreignId('unit_bisnis_id')
                ->nullable()
                ->after('model_id')
                ->constrained('unit_bisnis')
                ->nullOnDelete();

            $table->index(['model_id', 'model_type', 'unit_bisnis_id'], 'model_has_roles_unit_bisnis_idx');
        });
    }

    public function down(): void
    {
        Schema::table('model_has_roles', function (Blueprint $table): void {
            $table->dropIndex('model_has_roles_unit_bisnis_idx');
            $table->dropForeign(['unit_bisnis_id']);
            $table->dropColumn('unit_bisnis_id');
        });
    }
};
