<?php

declare(strict_types=1);

use App\Http\Controllers\Api\QuickAddController;
use App\Http\Controllers\MasterData\DivisiPemintaController;
use App\Http\Controllers\MasterData\KategoriController;
use App\Http\Controllers\MasterData\MasterBarangController;
use App\Http\Controllers\MasterData\SatuanController;
use App\Http\Controllers\MasterData\SupplierController;
use App\Http\Controllers\Portal\WelcomeController;
use App\Http\Controllers\Store\DashboardStoreController;
use App\Http\Controllers\Store\LaporanExportController;
use App\Http\Controllers\Store\LaporanStoreController;
use App\Http\Controllers\Store\LokasiPenyimpananController;
use App\Http\Controllers\Store\PenerimaanStoreController;
use App\Http\Controllers\Store\PengeluaranStoreController;
use App\Http\Controllers\Store\StokStoreController;
use App\Http\Controllers\Store\TransferStokController;
use App\Http\Controllers\SuperAdmin\ActivityLogController as SuperAdminActivityLogController;
use App\Http\Controllers\SuperAdmin\DashboardController as SuperAdminDashboardController;
use App\Http\Controllers\SuperAdmin\RoleController as SuperAdminRoleController;
use App\Http\Controllers\SuperAdmin\SystemRecoveryController as SuperAdminSystemRecoveryController;
use App\Http\Controllers\SuperAdmin\UnitBisnisController as SuperAdminUnitBisnisController;
use App\Http\Controllers\SuperAdmin\UserController as SuperAdminUserController;
use App\Http\Controllers\Svp\DashboardController;
use App\Http\Controllers\UnitBisnis\AdminGudangUmum\DashboardController as AdminGUDashboardController;
use App\Http\Controllers\UnitBisnis\AdminGudangUmum\LembarKerjaController;
use App\Http\Controllers\UnitBisnis\AdminGudangUmum\PemindahanController as AdminGUPemindahanController;
use App\Http\Controllers\UnitBisnis\AdminGudangUmum\PeriodeStokController as AdminGUPeriodeStokController;
use App\Http\Controllers\UnitBisnis\AdminGudangUmum\PermintaanBarangController as AdminGUPermintaanBarangController;
use App\Http\Controllers\UnitBisnis\AdminGudangUmum\ReportController as AdminGUReportController;
use App\Http\Controllers\UnitBisnis\AdminGudangUmum\StokOpnameController as AdminGUStokOpnameController;
use App\Http\Controllers\UnitBisnis\LokasiPenyimpananController as UnitBisnisLokasiPenyimpananController;
use App\Http\Controllers\UnitBisnis\PengembalianController;
use App\Http\Controllers\UnitBisnis\PurchaseOrderController;
use App\Http\Controllers\UnitBisnis\RecordingGudangUmum\DashboardController as RecordingGUDashboardController;
use App\Http\Controllers\UnitBisnis\RecordingGudangUmum\PenerimaanController as RecordingGUPenerimaanController;
use App\Http\Controllers\UnitBisnis\RecordingGudangUmum\PengeluaranController as RecordingGUPengeluaranController;
use App\Http\Controllers\UnitBisnis\StokController as UnitBisnisStokController;
use App\Http\Middleware\LogReadActivity;
use Illuminate\Support\Facades\Route;

// Public Welcome Page
Route::get('/', WelcomeController::class)->name('welcome');

// Auth Routes (Login, Logout)
require __DIR__.'/auth.php';

// Authenticated Main Routes
Route::middleware('auth')->group(function () {
    // Halaman Informasi Akses Resmi (Pending Config / Unconfigured Access)
    Route::get('/pending-access', function () {
        return view('errors.pending-access');
    })->name('pending-access');

    Route::prefix('admin')
        ->name('admin.')
        ->group(function (): void {
            Route::get('/', static fn () => redirect()->route('admin.dashboard'))
                ->middleware('permission:admin.dashboard');
            Route::get('/dashboard', SuperAdminDashboardController::class)
                ->middleware('permission:admin.dashboard')
                ->middleware(LogReadActivity::class)
                ->name('dashboard');

            Route::get('/unit-bisnis', [SuperAdminUnitBisnisController::class, 'index'])
                ->middleware('permission:admin.unit-bisnis.read|admin.unit-bisnis.create|admin.unit-bisnis.update|admin.unit-bisnis.delete')
                ->middleware(LogReadActivity::class)
                ->name('unit-bisnis.index');
            Route::get('/unit-bisnis/create', [SuperAdminUnitBisnisController::class, 'create'])
                ->middleware('permission:admin.unit-bisnis.create')
                ->name('unit-bisnis.create');
            Route::post('/unit-bisnis', [SuperAdminUnitBisnisController::class, 'store'])
                ->middleware('permission:admin.unit-bisnis.create')
                ->name('unit-bisnis.store');
            Route::get('/unit-bisnis/search', [SuperAdminUnitBisnisController::class, 'search'])
                ->middleware('permission:admin.unit-bisnis.read')
                ->name('unit-bisnis.search');
            Route::get('/unit-bisnis/{unitBisnis}/edit', [SuperAdminUnitBisnisController::class, 'edit'])
                ->middleware('permission:admin.unit-bisnis.update')
                ->name('unit-bisnis.edit');
            Route::put('/unit-bisnis/{unitBisnis}', [SuperAdminUnitBisnisController::class, 'update'])
                ->middleware('permission:admin.unit-bisnis.update')
                ->name('unit-bisnis.update');
            Route::delete('/unit-bisnis/{unitBisnis}', [SuperAdminUnitBisnisController::class, 'destroy'])
                ->middleware('permission:admin.unit-bisnis.delete')
                ->name('unit-bisnis.destroy');

            Route::get('/users', [SuperAdminUserController::class, 'index'])
                ->middleware('permission:admin.users.read|admin.users.create|admin.users.update|admin.users.delete')
                ->name('users.index');
            Route::get('/users/create', [SuperAdminUserController::class, 'create'])
                ->middleware('permission:admin.users.create')
                ->name('users.create');
            Route::post('/users', [SuperAdminUserController::class, 'store'])
                ->middleware('permission:admin.users.create')
                ->name('users.store');
            Route::get('/users/search', [SuperAdminUserController::class, 'search'])
                ->middleware('permission:admin.users.read')
                ->name('users.search');
            Route::get('/users/{user}/edit', [SuperAdminUserController::class, 'edit'])
                ->middleware('permission:admin.users.update')
                ->name('users.edit');
            Route::put('/users/{user}', [SuperAdminUserController::class, 'update'])
                ->middleware('permission:admin.users.update')
                ->name('users.update');
            Route::delete('/users/{user}', [SuperAdminUserController::class, 'destroy'])
                ->middleware('permission:admin.users.delete')
                ->name('users.destroy');

            Route::get('/roles', [SuperAdminRoleController::class, 'index'])
                ->middleware('permission:admin.roles.read|admin.roles.create|admin.roles.update|admin.roles.delete')
                ->name('roles.index');
            Route::get('/roles/create', [SuperAdminRoleController::class, 'create'])
                ->middleware('permission:admin.roles.create')
                ->name('roles.create');
            Route::post('/roles', [SuperAdminRoleController::class, 'store'])
                ->middleware('permission:admin.roles.create')
                ->name('roles.store');
            Route::get('/roles/{role}/edit', [SuperAdminRoleController::class, 'edit'])
                ->middleware('permission:admin.roles.update')
                ->name('roles.edit');
            Route::put('/roles/{role}', [SuperAdminRoleController::class, 'update'])
                ->middleware('permission:admin.roles.update')
                ->name('roles.update');
            Route::delete('/roles/{role}', [SuperAdminRoleController::class, 'destroy'])
                ->middleware('permission:admin.roles.delete')
                ->name('roles.destroy');

            Route::get('/activity-log', [SuperAdminActivityLogController::class, 'index'])
                ->middleware('permission:admin.activity-log.read')
                ->middleware(LogReadActivity::class)
                ->name('activity-log.index');
            Route::get('/activity-log/search', [SuperAdminActivityLogController::class, 'search'])
                ->middleware('permission:admin.activity-log.read')
                ->name('activity-log.search');

            Route::get('/system-recovery', [SuperAdminSystemRecoveryController::class, 'index'])
                ->middleware('permission:admin.system-recovery.restore')
                ->middleware(LogReadActivity::class)
                ->name('system-recovery.index');
            Route::post('/system-recovery/restore', [SuperAdminSystemRecoveryController::class, 'restore'])
                ->middleware('permission:admin.system-recovery.restore')
                ->name('system-recovery.restore');
        });

    // =========================================================================
    // 1. ROLE: ADMIN GUDANG STORE (Armada / Sentral)
    // =========================================================================
    Route::prefix('store')->name('store.')->group(function () {
        Route::get('/dashboard', DashboardStoreController::class)
            ->middleware('permission:store.dashboard')
            ->middleware(LogReadActivity::class)
            ->name('dashboard');

        // Master Barang (Katalog Master - Read-Only Browse for Admin Store)
        Route::get('/katalog', fn () => redirect()->route('master.barang.index'))
            ->middleware('permission:barang.read')
            ->name('katalog.index');

        // Stok Gudang Store, Kartu Stok, & Import Data Awal
        Route::middleware('permission:store_stok.read|store_stok.create')->group(function () {
            Route::get('/stok', [StokStoreController::class, 'index'])->name('stok.index');
            Route::get('/stok/{barang}/kartu', [StokStoreController::class, 'kartuStok'])->name('stok.kartu');
        });
        Route::middleware('permission:store_stok.create')->group(function () {
            Route::post('/stok/awal', [StokStoreController::class, 'storeInitialStock'])->name('stok.awal.store');
            Route::patch('/stok/{barang}/lokasi', [StokStoreController::class, 'updateLokasi'])->name('stok.lokasi.update');
            Route::post('/lokasi', [LokasiPenyimpananController::class, 'store'])->name('lokasi.store');
            Route::put('/lokasi/{lokasi}', [LokasiPenyimpananController::class, 'update'])->name('lokasi.update');
            Route::patch('/lokasi/{lokasi}/toggle', [LokasiPenyimpananController::class, 'toggle'])->name('lokasi.toggle');
            Route::delete('/lokasi/{lokasi}', [LokasiPenyimpananController::class, 'destroy'])->name('lokasi.destroy');
            Route::get('/stok/import-template', [StokStoreController::class, 'downloadImportTemplate'])->name('stok.import-template');
            Route::post('/stok/import-excel', [StokStoreController::class, 'parseImportExcel'])->name('stok.import-excel');
            Route::post('/stok/import-analyze', [StokStoreController::class, 'analyzeImport'])->name('stok.import-analyze');
            Route::post('/stok/import-process', [StokStoreController::class, 'processImport'])->name('stok.import-process');
        });

        // Penerimaan Barang Supplier
        Route::middleware('permission:store_penerimaan.read|store_penerimaan.create')->group(function () {
            Route::get('/penerimaan', [PenerimaanStoreController::class, 'index'])->name('penerimaan.index');
        });
        Route::middleware('permission:store_penerimaan.create')->group(function () {
            Route::post('/penerimaan', [PenerimaanStoreController::class, 'store'])->name('penerimaan.store');
        });

        // Permintaan Barang (incoming requests from unit bisnis)
        Route::middleware('permission:store_pengeluaran.read|store_pengeluaran.create|store_pengeluaran.update')->group(function () {
            Route::get('/permintaan', [PengeluaranStoreController::class, 'permintaanIndex'])->name('permintaan.index');
        });

        // Pengeluaran Barang: incoming requests and transfer dispatch are one workflow.
        Route::middleware('permission:store_pengeluaran.read|store_pengeluaran.create|store_pengeluaran.update')->group(function () {
            Route::get('/pengeluaran', [PengeluaranStoreController::class, 'index'])->name('pengeluaran.index');
            Route::get('/pengeluaran/barang-search', [PengeluaranStoreController::class, 'cariBarangPemindahan'])->name('pengeluaran.barang-search');
        });
        Route::middleware('permission:store_pengeluaran.create')->group(function () {
            Route::post('/pengeluaran/internal', [PengeluaranStoreController::class, 'storeInternal'])->name('pengeluaran.internal.store');
            Route::post('/pengeluaran/pemindahan', [PengeluaranStoreController::class, 'buatPemindahanLangsung'])->name('pengeluaran.pemindahan.store');
            Route::post('/pengeluaran/permintaan/{permintaan}/proses', [PengeluaranStoreController::class, 'prosesPermintaan'])->name('pengeluaran.permintaan.proses');
        });
        Route::middleware('permission:store_pengeluaran.update')->group(function () {
            Route::post('/pengeluaran/permintaan/{permintaan}/tolak', [PengeluaranStoreController::class, 'tolakPermintaan'])->name('pengeluaran.permintaan.tolak');
            Route::post('/pengeluaran/pemindahan/{transfer}/kirim', [PengeluaranStoreController::class, 'konfirmasiKirim'])->name('pengeluaran.pemindahan.kirim');
        });

        // Transfer Stok dari PO GU disetujui SVP (PRD v0.7)
        Route::prefix('transfer')->name('transfer.')->group(function (): void {
            Route::get('/', [TransferStokController::class, 'index'])
                ->middleware('permission:store_transfer.read|store_transfer.create')
                ->name('index');
            Route::get('/{transferStok}', [TransferStokController::class, 'show'])
                ->middleware('permission:store_transfer.read|store_transfer.create')
                ->name('show');
            Route::post('/', [TransferStokController::class, 'store'])
                ->middleware('permission:store_transfer.create')
                ->name('store');
            Route::post('/{transferStok}/prepare', [TransferStokController::class, 'prepare'])
                ->middleware('permission:store_transfer.create')
                ->name('prepare');
            Route::post('/{transferStok}/dispatch', [TransferStokController::class, 'dispatch'])
                ->middleware('permission:store_transfer.create')
                ->name('dispatch');
        });

        // Laporan Stok Store
        Route::get('/laporan', [LaporanStoreController::class, 'index'])
            ->middleware('permission:store_laporan.read|store_laporan.export')
            ->name('laporan.index');
        Route::middleware('permission:store_laporan.export')->group(function () {
            Route::get('/laporan/{jenis}/preview', [LaporanExportController::class, 'preview'])
                ->whereIn('jenis', ['stok', 'barang_masuk', 'barang_keluar', 'pembelian_tunai_transfer'])
                ->name('laporan.export.preview');
            Route::get('/laporan/{jenis}/export', [LaporanExportController::class, 'export'])
                ->whereIn('jenis', ['stok', 'barang_masuk', 'barang_keluar', 'pembelian_tunai_transfer'])
                ->name('laporan.export.generate');
        });
    });

    // =========================================================================
    // 3. ROLE: UNIT BISNIS (Admin Gudang Umum & Recording Gudang Umum)
    // =========================================================================
    Route::prefix('unit-bisnis')->name('unit-bisnis.')->group(function () {
        // PO Gudang Umum (AdminGU: internal/external, RecordingGU: internal_store only)
        Route::prefix('po')->name('po.')->middleware('permission:admin_gu.po.read|admin_gu.po.create|recording_gu.po.read|recording_gu.po.create')->group(function (): void {
            Route::get('/', [PurchaseOrderController::class, 'index'])->name('index');
            Route::get('/create', [PurchaseOrderController::class, 'create'])
                ->middleware('permission:admin_gu.po.create|recording_gu.po.create')
                ->name('create');
            Route::post('/', [PurchaseOrderController::class, 'store'])
                ->middleware('permission:admin_gu.po.create|recording_gu.po.create')
                ->name('store');
            Route::get('/{pembelian}', [PurchaseOrderController::class, 'show'])->name('show');
            Route::post('/{pembelian}/submit', [PurchaseOrderController::class, 'submit'])
                ->middleware('permission:admin_gu.po.create|recording_gu.po.create')
                ->name('submit');
        });
        // 3.1. SUB-ROLE: ADMIN GUDANG UMUM (Manajerial & Verifikasi Unit)
        Route::prefix('admin-gu')->name('admin-gu.')->group(function () {
            Route::get('/dashboard', AdminGUDashboardController::class)
                ->middleware(['permission:admin_gu.dashboard', LogReadActivity::class])
                ->name('dashboard');

            Route::prefix('lembar-kerja')->name('lembar-kerja.')->middleware('permission:admin_gu.lembar_kerja.read|admin_gu.lembar_kerja.create')->group(function (): void {
                Route::get('/', [LembarKerjaController::class, 'index'])->name('index');
                Route::post('/penerimaan', [LembarKerjaController::class, 'storePenerimaan'])
                    ->middleware('permission:admin_gu.lembar_kerja.create')
                    ->name('penerimaan.store');
                Route::post('/penerimaan/{penerimaan}/post', [LembarKerjaController::class, 'postPenerimaan'])
                    ->middleware('permission:admin_gu.lembar_kerja.create')
                    ->name('penerimaan.post');
                Route::post('/transfer/{transferStok}/terima', [LembarKerjaController::class, 'receiveTransfer'])
                    ->middleware('permission:admin_gu.lembar_kerja.create')
                    ->name('transfer.receive');
                Route::post('/pengeluaran', [LembarKerjaController::class, 'storePengeluaran'])
                    ->middleware('permission:admin_gu.lembar_kerja.create')
                    ->name('pengeluaran.store');
                Route::post('/pengeluaran/{pengeluaran}/reconcile', [LembarKerjaController::class, 'reconcilePengeluaran'])
                    ->middleware('permission:admin_gu.lembar_kerja.create')
                    ->name('pengeluaran.reconcile');
                Route::post('/pengeluaran/{pengeluaran}/reject', [LembarKerjaController::class, 'rejectPengeluaran'])
                    ->middleware('permission:admin_gu.lembar_kerja.create')
                    ->name('pengeluaran.reject');
                Route::post('/kwh', [LembarKerjaController::class, 'storeKwh'])
                    ->middleware('permission:admin_gu.lembar_kerja.create')
                    ->name('kwh.store');
            });

            Route::prefix('laporan')
                ->name('laporan.')
                ->group(function (): void {
                    Route::get('/', [AdminGUReportController::class, 'index'])
                        ->middleware('permission:admin_gu.laporan.read|admin_gu.laporan.export')
                        ->name('index');
                    Route::get('/export-excel', [AdminGUReportController::class, 'exportExcel'])
                        ->middleware('permission:admin_gu.laporan.export')
                        ->name('export-excel');
                    Route::get('/export-pdf', [AdminGUReportController::class, 'exportPdf'])
                        ->middleware('permission:admin_gu.laporan.export')
                        ->name('export-pdf');
                });

            Route::prefix('stok-opname')
                ->name('stok-opname.')
                ->group(function (): void {
                    Route::get('/', [AdminGUStokOpnameController::class, 'index'])
                        ->middleware('permission:admin_gu.stok_opname.read|admin_gu.stok_opname.create|admin_gu.stok_opname.update')
                        ->middleware(LogReadActivity::class)
                        ->name('index');
                    Route::get('/draf', [AdminGUStokOpnameController::class, 'drafts'])
                        ->middleware('permission:admin_gu.stok_opname.read')
                        ->middleware(LogReadActivity::class)
                        ->name('drafts');
                    Route::post('/draf', [AdminGUStokOpnameController::class, 'saveDraft'])
                        ->middleware('permission:admin_gu.stok_opname.create')
                        ->name('draft');
                    Route::post('/reset', [AdminGUStokOpnameController::class, 'reset'])
                        ->middleware('permission:admin_gu.stok_opname.update')
                        ->name('reset');
                    Route::post('/terapkan', [AdminGUStokOpnameController::class, 'apply'])
                        ->middleware('permission:opname.adjust.approve')
                        ->name('apply');
                    Route::get('/berita-acara.pdf', [AdminGUStokOpnameController::class, 'pdf'])
                        ->middleware('permission:admin_gu.stok_opname.read')
                        ->name('pdf');
                });

            Route::middleware('permission:admin_gu.permintaan_barang.read|admin_gu.permintaan_barang.create')->group(function () {
                Route::get('/permintaan', [AdminGUPermintaanBarangController::class, 'index'])
                    ->name('permintaan.index');
                Route::get('/permintaan/barang-search', [AdminGUPermintaanBarangController::class, 'cariBarang'])
                    ->name('permintaan.barang-search');
                Route::post('/permintaan', [AdminGUPermintaanBarangController::class, 'store'])
                    ->middleware('permission:admin_gu.permintaan_barang.create')
                    ->name('permintaan.store');
            });

            // Admin GU memantau & menerima transfer dari Store
            Route::get('/pemindahan', [AdminGUPemindahanController::class, 'index'])
                ->middleware('permission:admin_gu.pemindahan.read')
                ->name('pemindahan.index');

            // Pengembalian Barang Sisa (Admin GU)
            Route::prefix('pengembalian')->name('pengembalian.')->middleware('permission:admin_gu.pengembalian.read|admin_gu.pengembalian.create')->group(function (): void {
                Route::get('/', [PengembalianController::class, 'adminIndex'])->name('index');
                Route::post('/', [PengembalianController::class, 'store'])
                    ->middleware('permission:admin_gu.pengembalian.create')
                    ->name('store');
            });

            // Periode & Penutupan Stok (Admin GU + Reopen gate)
            Route::prefix('periode')->name('periode.')->middleware('permission:admin_gu.periode.read|admin_gu.periode.close')->group(function (): void {
                Route::get('/', [AdminGUPeriodeStokController::class, 'index'])->name('index');
                Route::post('/', [AdminGUPeriodeStokController::class, 'store'])
                    ->middleware('permission:admin_gu.periode.close')
                    ->name('store');
                Route::post('/{periode}/close', [AdminGUPeriodeStokController::class, 'close'])
                    ->middleware('permission:admin_gu.periode.close')
                    ->name('close');
                Route::post('/{periode}/reopen', [AdminGUPeriodeStokController::class, 'reopen'])
                    ->middleware('permission:periode.reopen')
                    ->name('reopen');
            });
        });

        // 3.2. SUB-ROLE: RECORDING GUDANG UMUM (Monitoring Read-Only + PO ke Store)
        Route::prefix('recording-gu')->name('recording-gu.')->group(function () {
            Route::get('/dashboard', RecordingGUDashboardController::class)
                ->middleware(['permission:recording_gu.dashboard', LogReadActivity::class])
                ->name('dashboard');

            Route::get('/penerimaan', [RecordingGUPenerimaanController::class, 'index'])
                ->middleware('permission:recording_gu.penerimaan.read')
                ->name('penerimaan.index');

            Route::get('/pengeluaran', [RecordingGUPengeluaranController::class, 'index'])
                ->middleware('permission:recording_gu.pengeluaran.read|recording_gu.pengeluaran.create')
                ->name('pengeluaran.index');
            Route::post('/pengeluaran', [RecordingGUPengeluaranController::class, 'store'])
                ->middleware('permission:recording_gu.pengeluaran.create')
                ->name('pengeluaran.store');

            Route::prefix('pengembalian')->name('pengembalian.')->middleware('permission:recording_gu.pengembalian.read|recording_gu.pengembalian.create')->group(function (): void {
                Route::get('/', [PengembalianController::class, 'recordingIndex'])->name('index');
                Route::post('/', [PengembalianController::class, 'store'])
                    ->middleware('permission:recording_gu.pengembalian.create')
                    ->name('store');
            });
        });
        Route::middleware('permission:admin_gu.stok.read|admin_gu.stok.import|admin_gu.stok.export|admin_gu.stok.update|admin_gu.stok.delete|recording_gu.stok.read')->group(function () {
            Route::get('/stok', [UnitBisnisStokController::class, 'index'])->name('stok.index');
            Route::get('/stok/{barang}/kartu', [UnitBisnisStokController::class, 'kartuStok'])->name('stok.kartu');
            Route::get('/stok/export', [UnitBisnisStokController::class, 'downloadExport'])->middleware('permission:admin_gu.stok.export')->name('stok.export');
            Route::get('/stok/{barang}/edit', [UnitBisnisStokController::class, 'edit'])->middleware('permission:admin_gu.stok.update')->name('stok.edit');
            Route::put('/stok/{barang}', [UnitBisnisStokController::class, 'update'])->middleware('permission:admin_gu.stok.update')->name('stok.update');
            Route::delete('/stok/{barang}', [UnitBisnisStokController::class, 'destroy'])->middleware('permission:admin_gu.stok.delete')->name('stok.destroy');
        });
        Route::middleware('permission:admin_gu.stok.import|admin_gu.stok.update')->group(function () {
            Route::post('/lokasi', [UnitBisnisLokasiPenyimpananController::class, 'store'])->name('lokasi.store');
            Route::put('/lokasi/{lokasi}', [UnitBisnisLokasiPenyimpananController::class, 'update'])->name('lokasi.update');
            Route::patch('/lokasi/{lokasi}/toggle', [UnitBisnisLokasiPenyimpananController::class, 'toggle'])->name('lokasi.toggle');
            Route::delete('/lokasi/{lokasi}', [UnitBisnisLokasiPenyimpananController::class, 'destroy'])->name('lokasi.destroy');
        });
        Route::middleware('permission:admin_gu.stok.import')->group(function () {
            Route::post('/stok/awal', [UnitBisnisStokController::class, 'storeInitialStock'])->name('stok.awal.store');
            Route::get('/stok/import-template', [UnitBisnisStokController::class, 'downloadImportTemplate'])->name('stok.import-template');
            Route::post('/stok/import-excel', [UnitBisnisStokController::class, 'parseImportExcel'])->name('stok.import-excel');
            Route::get('/stok/import-search', [UnitBisnisStokController::class, 'searchImportCatalog'])->name('stok.import-search');
            Route::post('/stok/import-analyze', [UnitBisnisStokController::class, 'analyzeImport'])->name('stok.import-analyze');
            Route::post('/stok/import-process', [UnitBisnisStokController::class, 'processImport'])->name('stok.import-process');
        });
    });

    // =========================================================================
    // COMPATIBILITY LAYER (Read-Only Bookmarks Only; RecordingGU Write Locked per PRD v0.7)
    // =========================================================================
    Route::prefix('transaksi')->name('transaksi.')->group(function () {
        Route::get('/pemindahan-unit', [AdminGUPemindahanController::class, 'index'])
            ->middleware('permission:admin_gu.pemindahan.read')
            ->name('pemindahan-unit.index');
        Route::get('/penerimaan', [RecordingGUPenerimaanController::class, 'index'])
            ->middleware('permission:recording_gu.penerimaan.read')
            ->name('penerimaan.index');
        Route::get('/pengeluaran', [RecordingGUPengeluaranController::class, 'index'])
            ->middleware('permission:recording_gu.pengeluaran.read')
            ->name('pengeluaran.index');
    });

    Route::prefix('master')->name('master.')->group(function () {
        Route::middleware('permission:barang.import')->prefix('barang/import')->name('barang.import.')->group(function () {
            Route::get('/', [MasterBarangController::class, 'importIndex'])->name('index');
            Route::get('/template', [MasterBarangController::class, 'downloadImportTemplate'])->name('template');
            Route::post('/excel', [MasterBarangController::class, 'parseImportExcel'])->name('excel');
            Route::post('/analyze', [MasterBarangController::class, 'analyzeImport'])->name('analyze');
            Route::post('/confirm', [MasterBarangController::class, 'confirmImport'])->name('confirm');
        });

        Route::get('/barang', [MasterBarangController::class, 'index'])
            ->middleware('permission:barang.read|barang.create|barang.update|barang.delete|barang.import|kategori.read|kategori.create|kategori.update|kategori.delete|satuan.read|satuan.create|satuan.update|satuan.delete|area.read|area.create|area.update|area.delete|supplier.read|supplier.create|supplier.update|supplier.delete')
            ->name('barang.index');
        Route::post('/barang', [MasterBarangController::class, 'store'])
            ->middleware('permission:barang.create')
            ->name('barang.store');
        Route::put('/barang/{masterBarang}', [MasterBarangController::class, 'update'])
            ->middleware('permission:barang.update')
            ->name('barang.update');
        Route::patch('/barang/{masterBarang}/toggle', [MasterBarangController::class, 'toggle'])
            ->middleware('permission:barang.update')
            ->name('barang.toggle');
        Route::delete('/barang/{masterBarang}', [MasterBarangController::class, 'destroy'])
            ->middleware('permission:barang.delete')
            ->name('barang.destroy');

        Route::get('/kategori', [KategoriController::class, 'index'])
            ->middleware('permission:kategori.read|kategori.create|kategori.update|kategori.delete')
            ->name('kategori.index');
        Route::post('/kategori', [KategoriController::class, 'store'])
            ->middleware('permission:kategori.create')
            ->name('kategori.store');
        Route::put('/kategori/{kategori}', [KategoriController::class, 'update'])
            ->middleware('permission:kategori.update')
            ->name('kategori.update');
        Route::patch('/kategori/{kategori}/toggle', [KategoriController::class, 'toggle'])
            ->middleware('permission:kategori.update')
            ->name('kategori.toggle');
        Route::delete('/kategori/{kategori}', [KategoriController::class, 'destroy'])
            ->middleware('permission:kategori.delete')
            ->name('kategori.destroy');

        Route::get('/satuan', [SatuanController::class, 'index'])
            ->middleware('permission:satuan.read|satuan.create|satuan.update|satuan.delete')
            ->name('satuan.index');
        Route::post('/satuan', [SatuanController::class, 'store'])
            ->middleware('permission:satuan.create')
            ->name('satuan.store');
        Route::put('/satuan/{satuan}', [SatuanController::class, 'update'])
            ->middleware('permission:satuan.update')
            ->name('satuan.update');
        Route::patch('/satuan/{satuan}/toggle', [SatuanController::class, 'toggle'])
            ->middleware('permission:satuan.update')
            ->name('satuan.toggle');
        Route::delete('/satuan/{satuan}', [SatuanController::class, 'destroy'])
            ->middleware('permission:satuan.delete')
            ->name('satuan.destroy');

        Route::post('/area', [DivisiPemintaController::class, 'store'])
            ->middleware('permission:area.create')
            ->name('area.store');
        Route::put('/area/{area}', [DivisiPemintaController::class, 'update'])
            ->middleware('permission:area.update')
            ->name('area.update');
        Route::patch('/area/{area}/toggle', [DivisiPemintaController::class, 'toggle'])
            ->middleware('permission:area.update')
            ->name('area.toggle');

        Route::post('/supplier', [SupplierController::class, 'store'])
            ->middleware('permission:supplier.create')
            ->name('supplier.store');
        Route::put('/supplier/{supplier}', [SupplierController::class, 'update'])
            ->middleware('permission:supplier.update')
            ->name('supplier.update');
        Route::patch('/supplier/{supplier}/toggle', [SupplierController::class, 'toggle'])
            ->middleware('permission:supplier.update')
            ->name('supplier.toggle');
        Route::delete('/supplier/{supplier}', [SupplierController::class, 'destroy'])
            ->middleware('permission:supplier.delete')
            ->name('supplier.destroy');
        Route::delete('/area/{area}', [DivisiPemintaController::class, 'destroy'])
            ->middleware('permission:area.delete')
            ->name('area.destroy');

        Route::get('/barang-store', fn () => redirect()->route('master.barang.index'))->name('barang-store.index');
    });

    // =========================================================================
    // SVP ROUTES (PO GU APPROVAL)
    // =========================================================================
    Route::prefix('svp')->name('svp.')->group(function (): void {
        Route::get('/dashboard', DashboardController::class)
            ->middleware('permission:svp.dashboard')
            ->name('dashboard');
        Route::get('/po', [App\Http\Controllers\Svp\PurchaseOrderController::class, 'index'])
            ->middleware('permission:svp.po.read')
            ->name('po.index');
        Route::get('/po/{pembelian}', [App\Http\Controllers\Svp\PurchaseOrderController::class, 'show'])
            ->middleware('permission:svp.po.read')
            ->name('po.show');
        Route::post('/po/{pembelian}/approve', [App\Http\Controllers\Svp\PurchaseOrderController::class, 'approve'])
            ->middleware('permission:svp.po.approve')
            ->name('po.approve');
        Route::post('/po/{pembelian}/reject', [App\Http\Controllers\Svp\PurchaseOrderController::class, 'reject'])
            ->middleware('permission:svp.po.approve')
            ->name('po.reject');
    });

    // =========================================================================
    // API Quick-Add Inline Services (Reusable Component)
    Route::prefix('api/quick-add')->group(function () {
        Route::get('/check-similarity', [QuickAddController::class, 'checkSimilarity']);
        Route::middleware('permission:barang.create')->post('/barang', [QuickAddController::class, 'storeBarang']);
        Route::middleware('permission:kategori.create')->post('/kategori', [QuickAddController::class, 'storeKategori']);
        Route::middleware('permission:satuan.create')->post('/satuan', [QuickAddController::class, 'storeSatuan']);
    });

    // Keep the paths used by existing Quick-Add forms working alongside the API paths.
    Route::prefix('quick-add')->group(function () {
        Route::get('/check-similarity', [QuickAddController::class, 'checkSimilarity']);
        Route::middleware('permission:barang.create')->post('/barang', [QuickAddController::class, 'storeBarang']);
        Route::middleware('permission:kategori.create')->post('/kategori', [QuickAddController::class, 'storeKategori']);
        Route::middleware('permission:satuan.create')->post('/satuan', [QuickAddController::class, 'storeSatuan']);
    });
});
