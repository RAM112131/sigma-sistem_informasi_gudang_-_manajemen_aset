<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mutasi_stoks', function (Blueprint $table): void {
            $table->foreignId('reversal_of_id')
                ->nullable()
                ->unique()
                ->after('referensi_detail_id')
                ->constrained('mutasi_stoks')
                ->nullOnDelete();
        });

        foreach (['penerimaans', 'pengeluarans'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->foreignId('reversed_by')->nullable()->after('posted_at')->constrained('users')->nullOnDelete();
                $table->timestamp('reversed_at')->nullable()->after('reversed_by');
                $table->text('reversal_reason')->nullable()->after('reversed_at');
            });
        }

        Schema::table('stok_opnames', function (Blueprint $table): void {
            $table->timestamp('diajukan_at')->nullable()->after('snapshot_at');
            $table->foreignId('keputusan_oleh')->nullable()->after('diperiksa_oleh')->constrained('users')->nullOnDelete();
            $table->timestamp('keputusan_at')->nullable()->after('keputusan_oleh');
            $table->text('catatan_keputusan')->nullable()->after('keputusan_at');
            $table->foreignId('approved_by')->nullable()->after('catatan_keputusan')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
        });
    }

    public function down(): void
    {
        Schema::table('stok_opnames', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('keputusan_oleh');
            $table->dropColumn([
                'diajukan_at',
                'keputusan_at',
                'catatan_keputusan',
                'approved_at',
            ]);
        });

        foreach (['pengeluarans', 'penerimaans'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('reversed_by');
                $table->dropColumn(['reversed_at', 'reversal_reason']);
            });
        }

        Schema::table('mutasi_stoks', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reversal_of_id');
        });
    }
};
