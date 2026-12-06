<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql' || ! Schema::hasTable('unit_bisnis')) {
            return;
        }

        $available = DB::selectOne(
            "SELECT CASE WHEN EXISTS (
                SELECT 1 FROM pg_available_extensions WHERE name = 'vector'
            ) THEN 1 ELSE 0 END AS available"
        );

        if ((int) ($available->available ?? 0) !== 1) {
            return;
        }

        try {
            DB::statement('CREATE EXTENSION IF NOT EXISTS vector');
        } catch (QueryException $exception) {
            Log::warning('Unable to enable pgvector for unit_bisnis.', ['exception' => $exception]);

            return;
        }

        $column = DB::selectOne(
            'SELECT format_type(attribute.atttypid, attribute.atttypmod) AS type
             FROM pg_attribute AS attribute
             WHERE attribute.attrelid = to_regclass(?)
               AND attribute.attname = ?
               AND NOT attribute.attisdropped',
            ['unit_bisnis', 'embedding_search'],
        );

        if (($column->type ?? null) === 'vector(1536)') {
            return;
        }

        if ($column) {
            DB::statement('ALTER TABLE unit_bisnis DROP COLUMN embedding_search');
        }

        DB::statement('ALTER TABLE unit_bisnis ADD COLUMN embedding_search vector(1536) NULL');
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql'
            && Schema::hasTable('unit_bisnis')
            && Schema::hasColumn('unit_bisnis', 'embedding_search')) {
            DB::statement('ALTER TABLE unit_bisnis DROP COLUMN IF EXISTS embedding_search');
        }
    }
};
