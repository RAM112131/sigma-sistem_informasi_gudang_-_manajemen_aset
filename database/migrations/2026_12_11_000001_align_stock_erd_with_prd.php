<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aligns the stock core with PRD WMS §7.1 / §8.3:
 * - balance per unit + barang + lokasi
 * - immutable movement ledger with value + direction + posting state
 * - HPP history, period snapshot, and current-period balance
 *
 * Forward-only by design: the previous schema is replaced, legacy transaction
 * tables are ported to the same ledger in later migrations.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->alignUnitBisnis();
        $this->alignLokasiPenyimpanan();
        $this->alignDivisiPemintas();
        $this->alignStoks();
        $this->alignMutasiStoks();
        $this->createHppHistories();
        $this->createPeriodeStok();
        $this->createSaldoStokPeriode();
    }

    public function down(): void
    {
        Schema::dropIfExists('saldo_stok_periode');
        Schema::dropIfExists('periode_stok');
        Schema::dropIfExists('hpp_histories');

        if (Schema::hasTable('mutasi_stoks')) {
            Schema::table('mutasi_stoks', function (Blueprint $table): void {
                $table->dropColumn([
                    'arah',
                    'nilai_mutasi',
                    'saldo_nilai_setelah',
                    'sumber_detail_id',
                    'status',
                    'posted_at',
                ]);
            });
        }

        if (Schema::hasTable('stoks')) {
            DB::statement('DROP INDEX IF EXISTS stoks_unit_barang_lokasi_unique');
            DB::statement('DROP INDEX IF EXISTS stoks_unit_barang_nolokasi_unique');

            Schema::table('stoks', function (Blueprint $table): void {
                $table->dropColumn([
                    'nilai_persediaan',
                    'hpp_berjalan',
                    'maksimum_stok',
                    'status',
                ]);
            });

            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS stoks_unit_barang_unique ON stoks (unit_bisnis_id, barang_id)');
        }

        if (Schema::hasTable('divisi_pemintas')) {
            DB::statement('DROP INDEX IF EXISTS divisi_pemintas_unit_nama_unique');

            Schema::table('divisi_pemintas', function (Blueprint $table): void {
                $table->dropColumn([
                    'jenis_entitas',
                    'dapat_mengajukan',
                    'dapat_menerima',
                    'nama_penanggung_jawab',
                    'keterangan',
                ]);
            });

            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS divisi_pemintas_nama_unique ON divisi_pemintas (nama)');
        }

        if (Schema::hasTable('unit_bisnis')) {
            DB::statement('DROP INDEX IF EXISTS unit_bisnis_kode_unique');

            Schema::table('unit_bisnis', function (Blueprint $table): void {
                $table->dropColumn(['kode', 'jenis']);
            });
        }
    }

    private function alignUnitBisnis(): void
    {
        if (! Schema::hasTable('unit_bisnis')) {
            return;
        }

        if (! Schema::hasColumn('unit_bisnis', 'kode')) {
            Schema::table('unit_bisnis', function (Blueprint $table): void {
                $table->string('kode', 30)->nullable()->after('id');
            });
        }

        if (! Schema::hasColumn('unit_bisnis', 'jenis')) {
            Schema::table('unit_bisnis', function (Blueprint $table): void {
                $table->string('jenis', 50)->default('operasional')->after('nama');
            });
        }

        if (Schema::hasColumn('unit_bisnis', 'kode')) {
            DB::table('unit_bisnis')
                ->where(static function ($query): void {
                    $query->whereNull('kode')->orWhere('kode', '');
                })
                ->orderBy('id')
                ->each(function (object $unit): void {
                    $base = strtoupper(preg_replace('/[^A-Z0-9]+/', '-', (string) $unit->nama) ?: 'UNIT');
                    $base = trim($base, '-') ?: 'UNIT-'.$unit->id;

                    DB::table('unit_bisnis')->where('id', $unit->id)->update([
                        'kode' => substr($base.'-'.$unit->id, 0, 30),
                    ]);
                });

            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS unit_bisnis_kode_unique ON unit_bisnis (kode)');
        }
    }

    private function alignLokasiPenyimpanan(): void
    {
        if (! Schema::hasTable('lokasi_penyimpanan')) {
            return;
        }

        $this->ensureDefaultLocationForEachUnit();
        $this->deduplicateLocationCodes();

        DB::statement(
            'CREATE UNIQUE INDEX IF NOT EXISTS lokasi_penyimpanan_unit_kode_unique '.
            'ON lokasi_penyimpanan (unit_bisnis_id, kode)'
        );
    }

    private function alignDivisiPemintas(): void
    {
        if (! Schema::hasTable('divisi_pemintas')) {
            return;
        }

        Schema::table('divisi_pemintas', function (Blueprint $table): void {
            if (! Schema::hasColumn('divisi_pemintas', 'jenis_entitas')) {
                $table->string('jenis_entitas', 20)->default('divisi')->after('nama');
            }

            if (! Schema::hasColumn('divisi_pemintas', 'dapat_mengajukan')) {
                $table->boolean('dapat_mengajukan')->default(true);
            }

            if (! Schema::hasColumn('divisi_pemintas', 'dapat_menerima')) {
                $table->boolean('dapat_menerima')->default(true);
            }

            if (! Schema::hasColumn('divisi_pemintas', 'nama_penanggung_jawab')) {
                $table->string('nama_penanggung_jawab', 150)->nullable();
            }

            if (! Schema::hasColumn('divisi_pemintas', 'keterangan')) {
                $table->text('keterangan')->nullable();
            }
        });

        if ($this->hasIndex('divisi_pemintas', 'divisi_pemintas_nama_unique')) {
            if (DB::connection()->getDriverName() === 'pgsql') {
                DB::statement('ALTER TABLE divisi_pemintas DROP CONSTRAINT IF EXISTS divisi_pemintas_nama_unique');
            }

            DB::statement('DROP INDEX IF EXISTS divisi_pemintas_nama_unique');
        }

        DB::statement(
            'CREATE UNIQUE INDEX IF NOT EXISTS divisi_pemintas_unit_nama_unique '.
            'ON divisi_pemintas (unit_bisnis_id, nama)'
        );
    }

    private function alignStoks(): void
    {
        if (! Schema::hasTable('stoks')) {
            return;
        }

        Schema::table('stoks', function (Blueprint $table): void {
            if (! Schema::hasColumn('stoks', 'nilai_persediaan')) {
                $table->decimal('nilai_persediaan', 20, 4)->default(0)->after('qty');
            }

            if (! Schema::hasColumn('stoks', 'hpp_berjalan')) {
                $table->decimal('hpp_berjalan', 20, 6)->default(0)->after('nilai_persediaan');
            }

            if (! Schema::hasColumn('stoks', 'maksimum_stok')) {
                $table->decimal('maksimum_stok', 18, 4)->nullable()->after('minimum_stok');
            }

            if (! Schema::hasColumn('stoks', 'status')) {
                $table->string('status', 20)->default('aktif')->after('is_aktif');
            }
        });

        // New ledger rows always carry a bin, but legacy rows and legacy
        // writers may still leave it empty. Keep the column nullable and let a
        // partial unique index guarantee "one unassigned bucket per item".
        DB::table('stoks')->where('hpp_berjalan', 0)->update([
            'hpp_berjalan' => DB::raw('hpp_terakhir'),
        ]);
        DB::table('stoks')->where('status', 'aktif')->where('is_aktif', false)->update([
            'status' => 'nonaktif',
        ]);

        $driver = DB::connection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE stoks DROP CONSTRAINT IF EXISTS stoks_unit_barang_unique');
        }

        DB::statement('DROP INDEX IF EXISTS stoks_unit_barang_unique');
        DB::statement(
            'CREATE UNIQUE INDEX IF NOT EXISTS stoks_unit_barang_lokasi_unique '.
            'ON stoks (unit_bisnis_id, barang_id, lokasi_id)'
        );
        DB::statement(
            'CREATE UNIQUE INDEX IF NOT EXISTS stoks_unit_barang_nolokasi_unique '.
            'ON stoks (unit_bisnis_id, barang_id) WHERE lokasi_id IS NULL'
        );
        DB::statement(
            'CREATE INDEX IF NOT EXISTS stoks_unit_lokasi_aktif_idx '.
            'ON stoks (unit_bisnis_id, lokasi_id, is_aktif)'
        );
    }

    private function alignMutasiStoks(): void
    {
        if (! Schema::hasTable('mutasi_stoks')) {
            return;
        }

        Schema::table('mutasi_stoks', function (Blueprint $table): void {
            if (! Schema::hasColumn('mutasi_stoks', 'arah')) {
                $table->string('arah', 20)->default('masuk')->after('jenis_mutasi');
            }

            if (! Schema::hasColumn('mutasi_stoks', 'nilai_mutasi')) {
                $table->decimal('nilai_mutasi', 20, 4)->nullable()->after('qty_perubahan');
            }

            if (! Schema::hasColumn('mutasi_stoks', 'saldo_nilai_setelah')) {
                $table->decimal('saldo_nilai_setelah', 20, 4)->nullable()->after('saldo_sesudah');
            }

            if (! Schema::hasColumn('mutasi_stoks', 'sumber_detail_id')) {
                $table->unsignedBigInteger('sumber_detail_id')->nullable()->after('referensi_id');
            }

            if (! Schema::hasColumn('mutasi_stoks', 'status')) {
                $table->string('status', 20)->default('posted')->after('keterangan');
            }

            if (! Schema::hasColumn('mutasi_stoks', 'posted_at')) {
                $table->timestamp('posted_at')->nullable()->after('status');
            }
        });

        DB::table('mutasi_stoks')->where('qty_perubahan', '<', 0)->update(['arah' => 'keluar']);
        DB::table('mutasi_stoks')->where('qty_perubahan', '>', 0)->update(['arah' => 'masuk']);
        DB::table('mutasi_stoks')->where('qty_perubahan', 0)->update(['arah' => 'penyesuaian']);

        DB::statement(
            'CREATE INDEX IF NOT EXISTS mutasi_stoks_unit_barang_tanggal_idx '.
            'ON mutasi_stoks (unit_bisnis_id, barang_id, tanggal)'
        );
        DB::statement(
            'CREATE INDEX IF NOT EXISTS mutasi_stoks_status_tanggal_idx '.
            'ON mutasi_stoks (status, tanggal)'
        );
    }

    private function createHppHistories(): void
    {
        if (Schema::hasTable('hpp_histories')) {
            return;
        }

        Schema::create('hpp_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->foreignId('barang_id')->constrained('barangs')->cascadeOnDelete();
            $table->foreignId('mutasi_stok_id')->nullable()->constrained('mutasi_stoks')->nullOnDelete();
            $table->dateTime('tanggal_efektif');
            $table->decimal('qty_sebelum', 18, 4)->default(0);
            $table->decimal('nilai_sebelum', 20, 4)->default(0);
            $table->decimal('qty_masuk', 18, 4)->default(0);
            $table->decimal('nilai_masuk', 20, 4)->default(0);
            $table->decimal('hpp_sebelum', 20, 6)->default(0);
            $table->decimal('hpp_sesudah', 20, 6)->default(0);
            $table->decimal('qty_sesudah', 18, 4)->default(0);
            $table->decimal('nilai_sesudah', 20, 4)->default(0);
            $table->unsignedInteger('recalculation_version')->default(1);
            $table->timestamps();

            $table->index(['unit_bisnis_id', 'barang_id', 'tanggal_efektif'], 'hpp_histories_item_date_idx');
            $table->index('mutasi_stok_id', 'hpp_histories_mutasi_idx');
        });
    }

    private function createPeriodeStok(): void
    {
        if (Schema::hasTable('periode_stok')) {
            return;
        }

        Schema::create('periode_stok', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->string('kode_periode', 20);
            $table->date('tanggal_mulai');
            $table->date('tanggal_selesai');
            $table->string('status', 20)->default('draft');
            $table->foreignId('dibuka_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ditutup_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ditutup_at')->nullable();
            $table->timestamps();

            $table->unique(['unit_bisnis_id', 'kode_periode'], 'periode_stok_unit_kode_unique');
            $table->index(['unit_bisnis_id', 'status']);
        });
    }

    private function createSaldoStokPeriode(): void
    {
        if (Schema::hasTable('saldo_stok_periode')) {
            return;
        }

        Schema::create('saldo_stok_periode', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('periode_stok_id')->constrained('periode_stok')->cascadeOnDelete();
            $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->foreignId('barang_id')->constrained('barangs')->cascadeOnDelete();
            $table->foreignId('lokasi_id')->nullable()->constrained('lokasi_penyimpanan')->nullOnDelete();
            $table->decimal('qty_awal', 18, 4)->default(0);
            $table->decimal('hpp_awal', 20, 6)->default(0);
            $table->decimal('nilai_awal', 20, 4)->default(0);
            $table->decimal('qty_masuk', 18, 4)->default(0);
            $table->decimal('nilai_masuk', 20, 4)->default(0);
            $table->decimal('qty_keluar', 18, 4)->default(0);
            $table->decimal('nilai_keluar', 20, 4)->default(0);
            $table->decimal('qty_akhir', 18, 4)->default(0);
            $table->decimal('hpp_akhir', 20, 6)->default(0);
            $table->decimal('nilai_akhir', 20, 4)->default(0);
            $table->string('status', 20)->default('draft');
            $table->timestamps();

            $table->index(['periode_stok_id', 'barang_id'], 'saldo_stok_periode_item_idx');
            $table->index(['unit_bisnis_id', 'barang_id'], 'saldo_stok_periode_unit_item_idx');
        });
    }

    private function ensureDefaultLocationForEachUnit(): void
    {
        $units = DB::table('unit_bisnis')->pluck('id');

        foreach ($units as $unitId) {
            $exists = DB::table('lokasi_penyimpanan')
                ->where('unit_bisnis_id', $unitId)
                ->where('kode', 'UNASSIGNED')
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('lokasi_penyimpanan')->insert([
                'unit_bisnis_id' => $unitId,
                'kode' => 'UNASSIGNED',
                'nama' => 'Belum Ditentukan',
                'keterangan' => 'Lokasi default untuk saldo yang belum dipetakan ke rak.',
                'is_aktif' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function deduplicateLocationCodes(): void
    {
        $duplicates = DB::table('lokasi_penyimpanan')
            ->select('unit_bisnis_id', 'kode')
            ->whereNotNull('kode')
            ->groupBy('unit_bisnis_id', 'kode')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $duplicate) {
            $ids = DB::table('lokasi_penyimpanan')
                ->where('unit_bisnis_id', $duplicate->unit_bisnis_id)
                ->where('kode', $duplicate->kode)
                ->orderBy('id')
                ->pluck('id')
                ->all();

            array_shift($ids);

            foreach ($ids as $index => $id) {
                DB::table('lokasi_penyimpanan')->where('id', $id)->update([
                    'kode' => substr($duplicate->kode.'-'.($index + 2), 0, 50),
                ]);
            }
        }
    }

    private function hasIndex(string $table, string $index): bool
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'pgsql') {
            return DB::table('pg_indexes')
                ->where('tablename', $table)
                ->where('indexname', $index)
                ->exists();
        }

        if ($driver === 'sqlite') {
            return DB::table('sqlite_master')
                ->where('type', 'index')
                ->where('name', $index)
                ->exists();
        }

        return DB::select('SHOW INDEX FROM '.$table.' WHERE Key_name = ?', [$index]) !== [];
    }
};
