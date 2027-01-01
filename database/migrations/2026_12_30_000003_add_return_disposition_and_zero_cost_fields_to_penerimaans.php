<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('detail_penerimaans', function (Blueprint $table): void {
            if (! Schema::hasColumn('detail_penerimaans', 'tindak_lanjut_return')) {
                $table->string('tindak_lanjut_return', 40)->nullable()->after('qty_return');
            }
            if (! Schema::hasColumn('detail_penerimaans', 'alasan_return')) {
                $table->text('alasan_return')->nullable()->after('tindak_lanjut_return');
            }
        });

        Schema::table('penerimaans', function (Blueprint $table): void {
            if (! Schema::hasColumn('penerimaans', 'zero_cost_confirmed_by')) {
                $table->foreignId('zero_cost_confirmed_by')
                    ->nullable()
                    ->after('posted_at')
                    ->constrained('users')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('penerimaans', 'zero_cost_confirmed_at')) {
                $table->timestamp('zero_cost_confirmed_at')
                    ->nullable()
                    ->after('zero_cost_confirmed_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('penerimaans', function (Blueprint $table): void {
            if (Schema::hasColumn('penerimaans', 'zero_cost_confirmed_by')) {
                $table->dropConstrainedForeignId('zero_cost_confirmed_by');
            }
            if (Schema::hasColumn('penerimaans', 'zero_cost_confirmed_at')) {
                $table->dropColumn('zero_cost_confirmed_at');
            }
        });

        Schema::table('detail_penerimaans', function (Blueprint $table): void {
            $columns = array_filter(
                ['tindak_lanjut_return', 'alasan_return'],
                static fn (string $column): bool => Schema::hasColumn('detail_penerimaans', $column),
            );
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
