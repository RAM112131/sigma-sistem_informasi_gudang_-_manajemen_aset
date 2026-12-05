<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('barangs') && ! Schema::hasColumn('barangs', 'scope')) {
            Schema::table('barangs', function (Blueprint $table): void {
                $table->string('scope', 32)->default('store')->after('id');
            });

            if (Schema::hasTable('gudangs') && Schema::hasColumn('barangs', 'gudang_id')) {
                $storeIds = DB::table('gudangs')
                    ->whereIn('jenis', ['holding', 'global_master', 'gudang_store'])
                    ->pluck('id')
                    ->all();

                $unitIds = DB::table('gudangs')
                    ->whereIn('jenis', ['unit_bisnis', 'gudang_sukahati', 'gudang_umum'])
                    ->pluck('id')
                    ->all();

                if ($storeIds !== []) {
                    DB::table('barangs')->whereIn('gudang_id', $storeIds)->update(['scope' => 'store']);
                }

                if ($unitIds !== []) {
                    DB::table('barangs')->whereIn('gudang_id', $unitIds)->update(['scope' => 'unit_bisnis']);
                }
            }
        }

        if (Schema::hasTable('barangs') && Schema::hasColumn('barangs', 'gudang_id')) {
            Schema::table('barangs', function (Blueprint $table): void {
                $table->dropForeign(['gudang_id']);
                $table->dropUnique('barangs_gudang_id_kode_unique');
                $table->dropUnique('barangs_master_barang_gudang_unique');
                $table->dropIndex('barangs_gudang_active_deleted_name_idx');
                $table->dropColumn('gudang_id');

                $table->unique(['scope', 'kode'], 'barangs_scope_kode_unique');
                $table->unique(['master_barang_id', 'scope'], 'barangs_master_barang_scope_unique');
                $table->index(['scope', 'is_aktif', 'deleted_at', 'nama'], 'barangs_scope_active_deleted_name_idx');
            });
        }

        if (Schema::hasTable('divisi_pemintas') && Schema::hasColumn('divisi_pemintas', 'gudang_id')) {
            Schema::table('divisi_pemintas', function (Blueprint $table): void {
                $table->dropForeign(['gudang_id']);
                $table->dropUnique('divisi_pemintas_gudang_id_nama_unique');
                $table->dropColumn('gudang_id');
                $table->unique('nama', 'divisi_pemintas_nama_unique');
            });
        }

        if (Schema::hasTable('satuans') && Schema::hasColumn('satuans', 'gudang_id')) {
            Schema::table('satuans', function (Blueprint $table): void {
                $table->dropForeign(['gudang_id']);
                $table->dropColumn('gudang_id');
            });
        }

        if (Schema::hasTable('kategori_barangs') && Schema::hasColumn('kategori_barangs', 'gudang_id')) {
            Schema::table('kategori_barangs', function (Blueprint $table): void {
                $table->dropForeign(['gudang_id']);
                $table->dropIndex('kategori_gudang_active_deleted_name_idx');
                $table->dropColumn('gudang_id');
            });
        }

        if (Schema::hasTable('stok_awals') && Schema::hasColumn('stok_awals', 'gudang_id')) {
            Schema::table('stok_awals', function (Blueprint $table): void {
                $table->dropForeign(['gudang_id']);
                $table->dropUnique('unique_gudang_barang_stok_awal');
                $table->dropColumn('gudang_id');
                $table->unique('barang_id', 'unique_barang_stok_awal');
            });
        }

        if (Schema::hasTable('stok_opnames') && Schema::hasColumn('stok_opnames', 'gudang_id')) {
            Schema::table('stok_opnames', function (Blueprint $table): void {
                $table->dropForeign(['gudang_id']);
                $table->dropUnique('stok_opnames_gudang_id_periode_unique');
                $table->dropIndex('stok_opnames_gudang_id_status_tanggal_efektif_index');
                $table->dropColumn('gudang_id');
                $table->unique('periode', 'stok_opnames_periode_unique');
                $table->index(['status', 'tanggal_efektif'], 'stok_opnames_status_tanggal_efektif_index');
            });
        }

        if (Schema::hasTable('permintaan_barangs')) {
            Schema::table('permintaan_barangs', function (Blueprint $table): void {
                if (Schema::hasColumn('permintaan_barangs', 'gudang_peminta_id')) {
                    $table->dropForeign(['gudang_peminta_id']);
                    $table->dropIndex('idx_permintaan_gudang_peminta');
                    $table->dropColumn('gudang_peminta_id');
                }
                if (Schema::hasColumn('permintaan_barangs', 'gudang_tujuan_id')) {
                    $table->dropForeign(['gudang_tujuan_id']);
                    $table->dropIndex('idx_permintaan_store_status_created');
                    $table->dropColumn('gudang_tujuan_id');
                }
            });
        }

        if (Schema::hasTable('transfer_barangs')) {
            Schema::table('transfer_barangs', function (Blueprint $table): void {
                if (Schema::hasColumn('transfer_barangs', 'gudang_asal_id')) {
                    $table->dropForeign(['gudang_asal_id']);
                    $table->dropIndex('idx_transfer_gudang_asal');
                    $table->dropIndex('idx_transfer_store_item_status');
                    $table->dropIndex('idx_transfer_store_status_created');
                    $table->dropIndex('transfer_store_sent_at_idx');
                    $table->dropColumn('gudang_asal_id');
                }
                if (Schema::hasColumn('transfer_barangs', 'gudang_tujuan_id')) {
                    $table->dropForeign(['gudang_tujuan_id']);
                    $table->dropIndex('idx_transfer_gudang_tujuan');
                    $table->dropColumn('gudang_tujuan_id');
                }
            });
        }

        if (Schema::hasTable('penerimaan_pemindahan_units') && Schema::hasColumn('penerimaan_pemindahan_units', 'gudang_id')) {
            Schema::table('penerimaan_pemindahan_units', function (Blueprint $table): void {
                $table->dropForeign(['gudang_id']);
                $table->dropIndex('penerimaan_pemindahan_units_gudang_id_diterima_at_index');
                $table->dropIndex('ppu_gudang_status_diterima_idx');
                $table->dropIndex('pemindahan_gudang_verified_at_idx');
                $table->dropColumn('gudang_id');
            });
        }

        if (Schema::hasTable('penerimaan_barang_stores') && Schema::hasColumn('penerimaan_barang_stores', 'gudang_id')) {
            Schema::table('penerimaan_barang_stores', function (Blueprint $table): void {
                $table->dropForeign(['gudang_id']);
                $table->dropIndex('idx_penerimaan_gudang_id');
                $table->dropIndex('penerimaan_store_gudang_received_idx');
                $table->dropColumn('gudang_id');
            });
        }

        if (Schema::hasTable('penerimaan_units') && Schema::hasColumn('penerimaan_units', 'gudang_id')) {
            Schema::table('penerimaan_units', function (Blueprint $table): void {
                $table->dropForeign(['gudang_id']);
                $table->dropIndex('penerimaan_units_gudang_id_tanggal_terima_index');
                $table->dropIndex('penerimaan_gudang_verified_at_idx');
                $table->dropColumn('gudang_id');
            });
        }

        if (Schema::hasTable('pengeluaran_units') && Schema::hasColumn('pengeluaran_units', 'gudang_id')) {
            Schema::table('pengeluaran_units', function (Blueprint $table): void {
                $table->dropForeign(['gudang_id']);
                $table->dropIndex('pengeluaran_units_gudang_id_status_verifikasi_tanggal_index');
                $table->dropIndex('pengeluaran_units_gudang_id_tanggal_index');
                $table->dropColumn('gudang_id');
            });
        }

        if (Schema::hasTable('pengembalian_units') && Schema::hasColumn('pengembalian_units', 'gudang_id')) {
            Schema::table('pengembalian_units', function (Blueprint $table): void {
                $table->dropForeign(['gudang_id']);
                $table->dropIndex('pengembalian_units_gudang_id_bagian_peminta_index');
                $table->dropIndex('pengembalian_units_gudang_id_tanggal_kembali_index');
                $table->dropColumn('gudang_id');
            });
        }

        if (Schema::hasTable('kwh_catatans') && Schema::hasColumn('kwh_catatans', 'gudang_id')) {
            Schema::table('kwh_catatans', function (Blueprint $table): void {
                $table->dropForeign(['gudang_id']);
                $table->dropUnique('kwh_catatans_gudang_id_tanggal_unique');
                $table->dropColumn('gudang_id');
                $table->unique('tanggal', 'kwh_catatans_tanggal_unique');
            });
        }

        if (Schema::hasTable('purchase_orders') && Schema::hasColumn('purchase_orders', 'gudang_id')) {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('ALTER TABLE purchase_orders DROP CONSTRAINT IF EXISTS purchase_orders_gudang_id_fkey');
                DB::statement('ALTER TABLE purchase_orders DROP CONSTRAINT IF EXISTS purchase_orders_gudang_id_foreign');
            }

            Schema::table('purchase_orders', function (Blueprint $table): void {
                if (DB::getDriverName() !== 'pgsql') {
                    $table->dropForeign(['gudang_id']);
                }
                $table->dropColumn('gudang_id');
            });
        }

        if (Schema::hasTable('suppliers') && Schema::hasColumn('suppliers', 'gudang_id')) {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('ALTER TABLE suppliers DROP CONSTRAINT IF EXISTS suppliers_gudang_id_foreign');
                DB::statement('ALTER TABLE suppliers DROP CONSTRAINT IF EXISTS suppliers_gudang_id_fkey');
            }

            Schema::table('suppliers', function (Blueprint $table): void {
                if (DB::getDriverName() !== 'pgsql') {
                    $table->dropForeign(['gudang_id']);
                }
                $table->dropColumn('gudang_id');
            });
        }

        Schema::dropIfExists('gudangs');
    }

    public function down(): void
    {
        if (! Schema::hasTable('gudangs')) {
            Schema::create('gudangs', function (Blueprint $table): void {
                $table->id();
                $table->string('kode', 50)->unique();
                $table->string('nama');
                $table->string('jenis', 50);
                $table->boolean('is_aktif')->default(true);
                $table->timestamps();
            });
        }
    }
};
