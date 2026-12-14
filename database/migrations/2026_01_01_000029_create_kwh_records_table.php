<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kwh_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->date('tanggal_catat');
            $table->decimal('meter_lwbp', 18, 4)->nullable();
            $table->decimal('selisih_lwbp', 18, 4)->nullable();
            $table->decimal('meter_wbp', 18, 4)->nullable();
            $table->decimal('selisih_wbp', 18, 4)->nullable();
            $table->decimal('ct_factor', 8, 2)->default(1.00);
            $table->decimal('tarif_lwbp', 20, 6)->nullable();
            $table->decimal('tarif_wbp', 20, 6)->nullable();
            $table->decimal('nominal_lwbp', 20, 4)->nullable();
            $table->decimal('nominal_wbp', 20, 4)->nullable();
            $table->decimal('total_biaya', 20, 4)->nullable();
            $table->text('keterangan')->nullable();
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('posted');
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->unique(['unit_bisnis_id', 'tanggal_catat'], 'kwh_records_unit_tanggal_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kwh_records');
    }
};
