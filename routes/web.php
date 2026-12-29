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
use App\Http\Controllers\SuperAdmin\ActivityLogController as SuperAdminActivityLogController;
use App\Http\Controllers\SuperAdmin\DashboardController as SuperAdminDashboardController;
use App\Http\Controllers\SuperAdmin\RoleController as SuperAdminRoleController;
use App\Http\Controllers\SuperAdmin\UnitBisnisController as SuperAdminUnitBisnisController;
use App\Http\Controllers\SuperAdmin\UserController as SuperAdminUserController;
use App\Http\Controllers\UnitBisnis\AdminGudangUmum\DashboardController as AdminGUDashboardController;
use App\Http\Controllers\UnitBisnis\AdminGudangUmum\KoreksiReversalController;
use App\Http\Controllers\UnitBisnis\AdminGudangUmum\KwhController as AdminGUKwhController;
use App\Http\Controllers\UnitBisnis\AdminGudangUmum\PenerimaanController as AdminGUPenerimaanController;
use App\Http\Controllers\UnitBisnis\AdminGudangUmum\PengeluaranController as AdminGUPengeluaranController;
use App\Http\Controllers\UnitBisnis\AdminGudangUmum\PeriodeStokController as AdminGUPeriodeStokController;
use App\Http\Controllers\UnitBisnis\AdminGudangUmum\PersetujuanController as AdminGUPersetujuanController;
use App\Http\Controllers\UnitBisnis\AdminGudangUmum\PrintExportSettingsController as AdminGUPrintExportSettingsController;
use App\Http\Controllers\UnitBisnis\AdminGudangUmum\RekomendasiPengadaanController as AdminGURekomendasiController;
use App\Http\Controllers\UnitBisnis\AdminGudangUmum\ReportController as AdminGUReportController;
use App\Http\Controllers\UnitBisnis\AdminGudangUmum\StokOpnameController as AdminGUStokOpnameController;
use App\Http\Controllers\UnitBisnis\DailyHppController;
use App\Http\Controllers\UnitBisnis\OperasionalGudangUmumController;
use App\Http\Controllers\UnitBisnis\PengembalianController;
use App\Http\Controllers\UnitBisnis\RecordingGudangUmum\DashboardController as RecordingGUDashboardController;
use App\Http\Controllers\UnitBisnis\RecordingGudangUmum\MonitoringController as RecordingGUMonitoringController;
use App\Http\Controllers\UnitBisnis\RecordingGudangUmum\PenerimaanController as RecordingGUPenerimaanController;
use App\Http\Controllers\UnitBisnis\RecordingGudangUmum\PengeluaranController as RecordingGUPengeluaranController;
use App\Http\Controllers\UnitBisnis\StokController as UnitBisnisStokController;
use App\Http\Middleware\LogReadActivity;
use Illuminate\Support\Facades\Route;

Route::get('/', WelcomeController::class)->name('welcome');

require __DIR__.'/auth.php';

Route::middleware('auth')->group(function () {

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
        });

    Route::prefix('store')->name('store.')->group(function () {
        Route::get('/dashboard', DashboardStoreController::class)
            ->middleware('permission:store.dashboard')
            ->middleware(LogReadActivity::class)
            ->name('dashboard');

        Route::get('/katalog', fn () => redirect()->route('master.barang.index'))
            ->middleware('permission:barang.read')
            ->name('katalog.index');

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

        Route::middleware('permission:store_penerimaan.read|store_penerimaan.create')->group(function () {
            Route::get('/penerimaan', [PenerimaanStoreController::class, 'index'])->name('penerimaan.index');
        });
        Route::middleware('permission:store_penerimaan.create')->group(function () {
            Route::post('/penerimaan', [PenerimaanStoreController::class, 'store'])->name('penerimaan.store');
        });

        Route::middleware('permission:store_pengeluaran.read|store_pengeluaran.create|store_pengeluaran.update')->group(function () {
            Route::get('/pengeluaran', [PengeluaranStoreController::class, 'index'])->name('pengeluaran.index');
            Route::get('/pengeluaran/barang-search', [PengeluaranStoreController::class, 'searchBarang'])->name('pengeluaran.barang-search');
        });
        Route::middleware('permission:store_pengeluaran.create')->group(function () {
            Route::post('/pengeluaran', [PengeluaranStoreController::class, 'store'])->name('pengeluaran.store');
        });
        Route::middleware('permission:store_pengeluaran.update|store_pengeluaran.create')->group(function () {
            Route::post('/pengeluaran/{pengeluaran}/post', [PengeluaranStoreController::class, 'post'])->name('pengeluaran.post');
        });

        Route::middleware('permission:store_laporan.read|store_laporan.export')->group(function () {
            Route::get('/laporan', [LaporanStoreController::class, 'index'])
                ->name('laporan.index');
            Route::get('/laporan/{jenis}/preview', [LaporanExportController::class, 'preview'])
                ->whereIn('jenis', ['persediaan', 'penerimaan', 'pengeluaran'])
                ->name('laporan.export.preview');
        });
        Route::middleware('permission:store_laporan.export')->group(function () {
            Route::get('/laporan/export-semua', [LaporanExportController::class, 'exportSemua'])
                ->name('laporan.export.semua');
            Route::get('/laporan/{jenis}/export', [LaporanExportController::class, 'export'])
                ->whereIn('jenis', ['persediaan', 'penerimaan', 'pengeluaran'])
                ->name('laporan.export.generate');
        });
    });

    Route::prefix('unit-bisnis')->name('unit-bisnis.')->group(function () {
        Route::prefix('operasional-gu')->name('operasional-gu.')->group(function (): void {
            Route::get('/', [OperasionalGudangUmumController::class, 'index'])
                ->middleware('permission:admin_gu.lembar_kerja.read|admin_gu.lembar_kerja.create|recording_gu.operasional.read|recording_gu.operasional.report|recording_gu.penerimaan.read|recording_gu.pengeluaran.read|recording_gu.pengeluaran.create|recording_gu.pengembalian.read|recording_gu.pengembalian.create')
                ->name('index');
            Route::post('/bukti', [OperasionalGudangUmumController::class, 'store'])
                ->middleware('permission:recording_gu.operasional.report|recording_gu.pengeluaran.create|recording_gu.pengembalian.create')
                ->name('bukti.store');
            Route::patch('/bukti/{reportId}/status', [OperasionalGudangUmumController::class, 'updateStatus'])
                ->middleware('permission:admin_gu.lembar_kerja.create')
                ->name('bukti.status');
        });

        Route::prefix('admin-gu')->name('admin-gu.')->group(function () {
            Route::get('/dashboard', AdminGUDashboardController::class)
                ->middleware(['permission:admin_gu.dashboard', LogReadActivity::class])
                ->name('dashboard');

            Route::prefix('transaksi')->name('transaksi.')->group(function (): void {
                Route::prefix('penerimaan')->name('penerimaan.')->group(function (): void {
                    Route::get('/', [AdminGUPenerimaanController::class, 'index'])
                        ->middleware('permission:admin_gu.lembar_kerja.read|admin_gu.lembar_kerja.create')
                        ->name('index');
                    Route::get('/buat', [AdminGUPenerimaanController::class, 'create'])
                        ->middleware('permission:admin_gu.lembar_kerja.create')
                        ->name('create');
                    Route::post('/', [AdminGUPenerimaanController::class, 'store'])
                        ->middleware('permission:admin_gu.lembar_kerja.create')
                        ->name('store');
                    Route::get('/antrean-store', [AdminGUPenerimaanController::class, 'storeQueue'])
                        ->middleware('permission:admin_gu.lembar_kerja.read|admin_gu.lembar_kerja.create')
                        ->name('store-queue');
                    Route::post('/antrean-store/{pengeluaran}/terima', [AdminGUPenerimaanController::class, 'receiveStore'])
                        ->middleware('permission:admin_gu.lembar_kerja.create')
                        ->name('store-queue.receive');
                    Route::get('/{penerimaan}', [AdminGUPenerimaanController::class, 'show'])
                        ->middleware('permission:admin_gu.lembar_kerja.read|admin_gu.lembar_kerja.create')
                        ->whereNumber('penerimaan')
                        ->name('show');
                    Route::post('/{penerimaan}/post', [AdminGUPenerimaanController::class, 'post'])
                        ->middleware('permission:admin_gu.lembar_kerja.create')
                        ->name('post');
                });

                Route::prefix('pengeluaran')->name('pengeluaran.')->group(function (): void {
                    Route::get('/', [AdminGUPengeluaranController::class, 'index'])
                        ->middleware('permission:admin_gu.lembar_kerja.read|admin_gu.lembar_kerja.create')
                        ->name('index');
                    Route::get('/buat', [AdminGUPengeluaranController::class, 'create'])
                        ->middleware('permission:admin_gu.lembar_kerja.create')
                        ->name('create');
                    Route::post('/', [AdminGUPengeluaranController::class, 'store'])
                        ->middleware('permission:admin_gu.lembar_kerja.create')
                        ->name('store');
                    Route::get('/{pengeluaran}', [AdminGUPengeluaranController::class, 'show'])
                        ->middleware('permission:admin_gu.lembar_kerja.read|admin_gu.lembar_kerja.create')
                        ->whereNumber('pengeluaran')
                        ->name('show');
                    Route::post('/{pengeluaran}/post', [AdminGUPengeluaranController::class, 'post'])
                        ->middleware('permission:admin_gu.lembar_kerja.create')
                        ->name('post');
                    Route::post('/{pengeluaran}/reject', [AdminGUPengeluaranController::class, 'reject'])
                        ->middleware('permission:admin_gu.lembar_kerja.create')
                        ->name('reject');
                });

                Route::prefix('pengembalian')->name('pengembalian.')->group(function (): void {
                    Route::get('/', [PengembalianController::class, 'adminIndex'])
                        ->middleware('permission:admin_gu.pengembalian.read|admin_gu.pengembalian.create')
                        ->name('index');
                    Route::get('/buat', [PengembalianController::class, 'create'])
                        ->middleware('permission:admin_gu.pengembalian.create')
                        ->name('create');
                    Route::post('/', [PengembalianController::class, 'store'])
                        ->middleware('permission:admin_gu.pengembalian.create')
                        ->name('store');
                    Route::patch('/{pengembalian}/periksa', [PengembalianController::class, 'inspect'])
                        ->middleware('permission:admin_gu.pengembalian.create')
                        ->name('inspect');
                    Route::post('/{pengembalian}/post', [PengembalianController::class, 'post'])
                        ->middleware('permission:pengembalian.post')
                        ->name('post');
                });

                Route::prefix('koreksi')->name('koreksi.')->group(function (): void {
                    Route::get('/', [KoreksiReversalController::class, 'index'])
                        ->middleware('permission:admin_gu.koreksi.read')
                        ->name('index');
                    Route::get('/buat', [KoreksiReversalController::class, 'create'])
                        ->middleware('permission:admin_gu.koreksi.reverse')
                        ->name('create');
                    Route::post('/', [KoreksiReversalController::class, 'store'])
                        ->middleware('permission:admin_gu.koreksi.reverse')
                        ->name('store');
                    Route::get('/riwayat', [KoreksiReversalController::class, 'history'])
                        ->middleware('permission:admin_gu.koreksi.read')
                        ->name('history');
                });
            });

            Route::prefix('laporan')
                ->name('laporan.')
                ->group(function (): void {
                    Route::get('/', [AdminGUReportController::class, 'index'])
                        ->middleware('permission:admin_gu.laporan.read|admin_gu.laporan.export')
                        ->name('index');
                    Route::get('/pengeluaran-drilldown', [AdminGUReportController::class, 'pengeluaranDrilldown'])
                        ->middleware('permission:admin_gu.laporan.read')
                        ->name('pengeluaran-drilldown');
                    Route::get('/pusat-ekspor', [AdminGUReportController::class, 'exportCenter'])
                        ->middleware('permission:admin_gu.laporan.export')
                        ->name('export-center');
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
                    Route::get('/pengajuan', [AdminGUStokOpnameController::class, 'review'])
                        ->middleware('permission:admin_gu.stok_opname.read')
                        ->middleware(LogReadActivity::class)
                        ->name('review');
                    Route::get('/pengajuan/{opname}', [AdminGUStokOpnameController::class, 'reviewShow'])
                        ->middleware('permission:admin_gu.stok_opname.read')
                        ->middleware(LogReadActivity::class)
                        ->name('review-show');
                    Route::get('/{opname}/detail', [AdminGUStokOpnameController::class, 'reviewDetail'])
                        ->middleware('permission:admin_gu.stok_opname.read')
                        ->name('review-detail');
                    Route::get('/{opname}/export.xlsx', [AdminGUStokOpnameController::class, 'exportExcel'])
                        ->middleware('permission:admin_gu.stok_opname.read')
                        ->name('export-excel');
                    Route::get('/penyesuaian', [AdminGUStokOpnameController::class, 'adjustments'])
                        ->middleware('permission:opname.adjust.approve')
                        ->middleware(LogReadActivity::class)
                        ->name('adjustments');
                    Route::get('/draf', [AdminGUStokOpnameController::class, 'drafts'])
                        ->middleware('permission:admin_gu.stok_opname.read')
                        ->middleware(LogReadActivity::class)
                        ->name('drafts');
                    Route::post('/draf', [AdminGUStokOpnameController::class, 'saveDraft'])
                        ->middleware('permission:admin_gu.stok_opname.create')
                        ->name('draft');
                    Route::post('/ajukan', [AdminGUStokOpnameController::class, 'submit'])
                        ->middleware('permission:admin_gu.stok_opname.create')
                        ->name('submit');
                    Route::post('/reset', [AdminGUStokOpnameController::class, 'reset'])
                        ->middleware('permission:admin_gu.stok_opname.update')
                        ->name('reset');
                    Route::delete('/{opname}/draf', [AdminGUStokOpnameController::class, 'destroyDraft'])
                        ->middleware('permission:admin_gu.stok_opname.update')
                        ->name('destroy-draft');
                    Route::post('/{opname}/setujui', [AdminGUStokOpnameController::class, 'approve'])
                        ->middleware('permission:opname.adjust.approve')
                        ->name('approve');
                    Route::post('/{opname}/tolak', [AdminGUStokOpnameController::class, 'reject'])
                        ->middleware('permission:opname.adjust.approve')
                        ->name('reject');
                    Route::get('/berita-acara.pdf', [AdminGUStokOpnameController::class, 'pdf'])
                        ->middleware('permission:admin_gu.stok_opname.read')
                        ->name('pdf');
                });

            Route::prefix('rekomendasi')
                ->name('rekomendasi.')
                ->group(function (): void {
                    Route::get('/', [AdminGURekomendasiController::class, 'index'])
                        ->middleware('permission:admin_gu.stok.read|admin_gu.stok.update')
                        ->name('index');
                    Route::post('/', [AdminGURekomendasiController::class, 'store'])
                        ->middleware('permission:admin_gu.lembar_kerja.create')
                        ->name('store');
                    Route::get('/{rekomendasi}', [AdminGURekomendasiController::class, 'show'])
                        ->middleware('permission:admin_gu.stok.read|admin_gu.stok.update')
                        ->whereNumber('rekomendasi')
                        ->name('show');
                    Route::put('/{rekomendasi}', [AdminGURekomendasiController::class, 'update'])
                        ->middleware('permission:admin_gu.lembar_kerja.create')
                        ->whereNumber('rekomendasi')
                        ->name('update');
                    Route::post('/{rekomendasi}/finalisasi', [AdminGURekomendasiController::class, 'finalize'])
                        ->middleware('permission:admin_gu.lembar_kerja.create')
                        ->whereNumber('rekomendasi')
                        ->name('finalize');
                    Route::patch('/{rekomendasi}/referensi', [AdminGURekomendasiController::class, 'updateRefs'])
                        ->middleware('permission:admin_gu.lembar_kerja.create')
                        ->whereNumber('rekomendasi')
                        ->name('refs');
                    Route::get('/{rekomendasi}/export-excel', [AdminGURekomendasiController::class, 'exportExcel'])
                        ->middleware('permission:admin_gu.stok.read|admin_gu.laporan.export')
                        ->whereNumber('rekomendasi')
                        ->name('export-excel');
                    Route::get('/{rekomendasi}/export-pdf', [AdminGURekomendasiController::class, 'exportPdf'])
                        ->middleware('permission:admin_gu.stok.read|admin_gu.laporan.export')
                        ->whereNumber('rekomendasi')
                        ->name('export-pdf');
                });

            Route::prefix('kwh')
                ->name('kwh.')
                ->group(function (): void {
                    Route::get('/', [AdminGUKwhController::class, 'index'])
                        ->middleware('permission:admin_gu.laporan.read|admin_gu.lembar_kerja.create')
                        ->name('index');
                    Route::post('/', [AdminGUKwhController::class, 'store'])
                        ->middleware('permission:admin_gu.lembar_kerja.create')
                        ->name('store');
                    Route::post('/{record}/post', [AdminGUKwhController::class, 'post'])
                        ->middleware('permission:admin_gu.lembar_kerja.create')
                        ->whereNumber('record')
                        ->name('post');
                });

            Route::get('/persetujuan', [AdminGUPersetujuanController::class, 'index'])
                ->middleware('permission:admin_gu.stok_opname.read|admin_gu.koreksi.read|admin_gu.pengembalian.read')
                ->name('persetujuan.index');

            Route::prefix('pengaturan-cetak')
                ->name('print-export-settings.')
                ->middleware('permission:admin_gu.laporan.export')
                ->group(function (): void {
                    Route::get('/', [AdminGUPrintExportSettingsController::class, 'index'])->name('index');
                    Route::put('/', [AdminGUPrintExportSettingsController::class, 'update'])->name('update');
                });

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

        Route::prefix('recording-gu')->name('recording-gu.')->group(function () {
            Route::get('/dashboard', RecordingGUDashboardController::class)
                ->middleware(['permission:recording_gu.dashboard', LogReadActivity::class])
                ->name('dashboard');

            Route::get('/penerimaan', [RecordingGUPenerimaanController::class, 'index'])
                ->middleware('permission:recording_gu.penerimaan.read')
                ->name('penerimaan.index');

            Route::get('/pengeluaran', [RecordingGUPengeluaranController::class, 'index'])
                ->middleware('permission:recording_gu.pengeluaran.read')
                ->name('pengeluaran.index');

            Route::get('/monitoring', [RecordingGUMonitoringController::class, 'index'])
                ->middleware('permission:recording_gu.penerimaan.read|recording_gu.pengeluaran.read')
                ->middleware(LogReadActivity::class)
                ->name('monitoring.index');

            Route::get('/pengembalian', static fn () => redirect()->route('unit-bisnis.operasional-gu.index', [
                'jenis' => 'pengembalian',
            ]))
                ->middleware('permission:recording_gu.pengembalian.read|recording_gu.operasional.read|recording_gu.operasional.report')
                ->name('pengembalian.index');
        });
        Route::middleware('permission:admin_gu.stok.read|admin_gu.stok.import|admin_gu.stok.update|admin_gu.stok.delete|recording_gu.stok.read')->group(function () {
            Route::get('/stok', [UnitBisnisStokController::class, 'index'])->name('stok.index');
            Route::get('/stok/hpp-harian', [DailyHppController::class, 'index'])
                ->middleware('permission:admin_gu.stok.read|admin_gu.stok.update')
                ->name('stok.hpp-harian');
            Route::get('/stok/hpp-harian/search', [DailyHppController::class, 'search'])
                ->middleware('permission:admin_gu.stok.read|admin_gu.stok.update')
                ->name('stok.hpp-harian.search');
            Route::get('/stok/hpp-harian/export-excel', [DailyHppController::class, 'exportExcel'])
                ->middleware('permission:admin_gu.stok.read|admin_gu.stok.update')
                ->name('stok.hpp-harian.export-excel');
            Route::get('/stok/hpp-harian/export-pdf', [DailyHppController::class, 'exportPdf'])
                ->middleware('permission:admin_gu.stok.read|admin_gu.stok.update')
                ->name('stok.hpp-harian.export-pdf');
            Route::post('/stok/hpp-harian/rekalkulasi', [DailyHppController::class, 'recalculate'])
                ->middleware('permission:admin_gu.stok.update')
                ->name('stok.hpp-harian.recalculate');
            Route::post('/stok/hpp-harian/sinkronkan', [DailyHppController::class, 'syncMissing'])
                ->middleware('permission:admin_gu.stok.update')
                ->name('stok.hpp-harian.sync');
            Route::get('/stok/{barang}/kartu', [UnitBisnisStokController::class, 'kartuStok'])->name('stok.kartu');
            Route::get('/stok/{barang}/edit', [UnitBisnisStokController::class, 'edit'])->middleware('permission:admin_gu.stok.update')->name('stok.edit');
            Route::put('/stok/{barang}', [UnitBisnisStokController::class, 'update'])->middleware('permission:admin_gu.stok.update')->name('stok.update');
            Route::delete('/stok/{barang}', [UnitBisnisStokController::class, 'destroy'])->middleware('permission:admin_gu.stok.delete')->name('stok.destroy');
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

    Route::prefix('transaksi')->name('transaksi.')->group(function () {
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

        Route::get('/area', static fn () => redirect()->route('master.barang.index', ['tab' => 'area']))
            ->middleware('permission:area.read|area.create|area.update|area.delete')
            ->name('area.index');
        Route::post('/area', [DivisiPemintaController::class, 'store'])
            ->middleware('permission:area.create')
            ->name('area.store');
        Route::put('/area/{area}', [DivisiPemintaController::class, 'update'])
            ->middleware('permission:area.update')
            ->name('area.update');
        Route::patch('/area/{area}/toggle', [DivisiPemintaController::class, 'toggle'])
            ->middleware('permission:area.update')
            ->name('area.toggle');

        Route::get('/supplier', static fn () => redirect()->route('master.barang.index', ['tab' => 'supplier']))
            ->middleware('permission:supplier.read|supplier.create|supplier.update|supplier.delete')
            ->name('supplier.index');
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

    Route::prefix('api/quick-add')->group(function () {
        Route::get('/check-similarity', [QuickAddController::class, 'checkSimilarity']);
        Route::middleware('permission:barang.create')->post('/barang', [QuickAddController::class, 'storeBarang']);
        Route::middleware('permission:kategori.create')->post('/kategori', [QuickAddController::class, 'storeKategori']);
        Route::middleware('permission:satuan.create')->post('/satuan', [QuickAddController::class, 'storeSatuan']);
    });

    Route::prefix('quick-add')->group(function () {
        Route::get('/check-similarity', [QuickAddController::class, 'checkSimilarity']);
        Route::middleware('permission:barang.create')->post('/barang', [QuickAddController::class, 'storeBarang']);
        Route::middleware('permission:kategori.create')->post('/kategori', [QuickAddController::class, 'storeKategori']);
        Route::middleware('permission:satuan.create')->post('/satuan', [QuickAddController::class, 'storeSatuan']);
    });
});
