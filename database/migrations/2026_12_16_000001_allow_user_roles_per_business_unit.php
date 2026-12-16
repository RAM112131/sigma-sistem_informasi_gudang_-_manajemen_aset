<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

return new class extends Migration
{
    private const UNIQUE_INDEX = 'model_has_roles_user_role_unit_unique';

    private const PRIMARY_KEY = 'model_has_roles_role_model_type_primary';

    public function up(): void
    {
        Schema::table('model_has_roles', function (Blueprint $table): void {
            $table->dropPrimary(self::PRIMARY_KEY);
            $table->unique(
                ['role_id', 'model_id', 'model_type', 'unit_bisnis_id'],
                self::UNIQUE_INDEX,
            );
        });
    }

    public function down(): void
    {
        $hasMultipleUnitAssignments = DB::table('model_has_roles')
            ->select(['role_id', 'model_id', 'model_type'])
            ->groupBy(['role_id', 'model_id', 'model_type'])
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasMultipleUnitAssignments) {
            throw new RuntimeException(
                'Cannot restore the original role key while users have the same role in multiple business units.',
            );
        }

        Schema::table('model_has_roles', function (Blueprint $table): void {
            $table->dropUnique(self::UNIQUE_INDEX);
            $table->primary(['role_id', 'model_id', 'model_type'], self::PRIMARY_KEY);
        });
    }
};
