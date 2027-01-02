  import Alpine from 'alpinejs';
  import Chart from 'chart.js/auto';
  import { start as startTurbo } from '@hotwired/turbo';
  import { createQuickAddModal } from './quick-add-modal.js';
  import { createLiveFilter } from './components/live-filter.js';
  import { createMasterBarangPasteGrid } from './components/master-barang-paste-grid.js';
import { createStoreStockPasteGrid, createUnitStockPasteGrid } from './components/store-stock-paste-grid.js';
import { createWarehouseStockPage } from './components/warehouse-stock-page.js';
import { createSuperAdminDashboard } from './pages/super-admin/dashboard.js';
import { createStoreDashboard } from './pages/store/dashboard.js';
import { createSuperAdminUserForm } from './pages/super-admin/user-form.js';
import { createSuperAdminRoleForm } from './pages/super-admin/role-form.js';
import { createStorePengeluaranForm } from './pages/store/pengeluaran-form.js';
import { createHistoriPengeluaranApp } from './pages/store/pengeluaran-histori.js';
import { createStoreLaporanPage } from './pages/store/laporan.js';
import { createGuLaporanPage } from './pages/unit-bisnis/gu-laporan.js';
import { createHppAuditPage } from './pages/unit-bisnis/hpp-audit.js';
import { createStokOpnamePage, createStokOpnameReviewItem } from './pages/unit-bisnis/stok-opname.js';
import { createExcelExportSettings } from './pages/unit-bisnis/excel-export-settings.js';

  window.Alpine = Alpine;
  window.Chart = Chart;
  Alpine.data('quickAddModal', createQuickAddModal);
  Alpine.data('liveFilter', createLiveFilter);
  Alpine.data('masterBarangPasteGrid', createMasterBarangPasteGrid);
Alpine.data('storeStockPasteGrid', createStoreStockPasteGrid);
Alpine.data('unitStockPasteGrid', createUnitStockPasteGrid);
Alpine.data('warehouseStockPage', createWarehouseStockPage);
Alpine.data('superAdminDashboard', createSuperAdminDashboard);
Alpine.data('storeDashboard', createStoreDashboard);
Alpine.data('superAdminUserForm', createSuperAdminUserForm);
Alpine.data('superAdminRoleForm', createSuperAdminRoleForm);
Alpine.data('storePengeluaranForm', createStorePengeluaranForm);
Alpine.data('historiPengeluaranApp', createHistoriPengeluaranApp);
Alpine.data('storeLaporanPage', createStoreLaporanPage);
Alpine.data('guLaporanPage', createGuLaporanPage);
Alpine.data('hppAuditPage', createHppAuditPage);
Alpine.data('stokOpnamePage', createStokOpnamePage);
Alpine.data('stokOpnameReviewItem', createStokOpnameReviewItem);
Alpine.data('excelExportSettings', createExcelExportSettings);
  Alpine.start();

  document.addEventListener('turbo:before-cache', () => {
    const layoutState = Alpine.$data(document.body);
    if (layoutState && layoutState.sidebarOpen !== undefined) {
      layoutState.sidebarOpen = false;
    }

    Array.from(document.body.children).forEach((element) => {
      Alpine.destroyTree(element);
    });
  });

  document.addEventListener('turbo:load', () => {
    Alpine.initTree(document.body);

    if (document.querySelector('[data-admin-gu-dashboard]')) {
      import('./admin-gu-dashboard.js').then(({ mountAdminGUDashboard }) => {
        mountAdminGUDashboard();
      });
    }
  });

  document.addEventListener('submit', (event) => {
    if (event.target instanceof HTMLFormElement) {
      const action = event.target.getAttribute('action') || '';
      if (action.includes('/export') || action.includes('.pdf') || action.includes('.xlsx') || action.includes('-template')) {
        event.target.dataset.turbo = 'false';
      }
    }
  }, true);

        startTurbo();
