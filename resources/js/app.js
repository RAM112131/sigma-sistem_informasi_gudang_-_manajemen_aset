  import Alpine from 'alpinejs';
  import { start as startTurbo } from '@hotwired/turbo';
  import { createQuickAddModal } from './quick-add-modal.js';
  import { createRecordingGuIssue } from './recording-gu-issue.js';
  import { createRecordingGuReceipt } from './recording-gu-receipt.js';
  import { createStocktakeRow } from './stok-opname.js';
  import { createLiveFilter } from './components/live-filter.js';
  import { createMasterBarangPasteGrid } from './components/master-barang-paste-grid.js';
import { createStoreStockPasteGrid, createUnitStockPasteGrid } from './components/store-stock-paste-grid.js';
import { createWarehouseStockPage } from './components/warehouse-stock-page.js';

  window.Alpine = Alpine;
  Alpine.data('quickAddModal', createQuickAddModal);
  Alpine.data('recordingGuReceipt', createRecordingGuReceipt);
  Alpine.data('recordingGuIssue', createRecordingGuIssue);
  Alpine.data('stocktakeRow', createStocktakeRow);
  Alpine.data('liveFilter', createLiveFilter);
  Alpine.data('masterBarangPasteGrid', createMasterBarangPasteGrid);
Alpine.data('storeStockPasteGrid', createStoreStockPasteGrid);
Alpine.data('unitStockPasteGrid', createUnitStockPasteGrid);
Alpine.data('warehouseStockPage', createWarehouseStockPage);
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
