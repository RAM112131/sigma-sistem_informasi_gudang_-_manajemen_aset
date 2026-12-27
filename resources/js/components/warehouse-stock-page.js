export function createWarehouseStockPage(config = {}) {
  const defaultDate = config.defaultDate || '';
  const initialForm = config.initialForm || {};
  const rackCreateAction = config.rackCreateAction || '';

  return {
    currentTab: config.currentTab || 'stok_saat_ini',


    stockHistoryOpen: false,
    stockHistoryLoading: false,
    stockHistoryError: '',
    stockHistoryBarang: null,
    stockHistoryMutations: [],
    stockHistoryGudang: '',
    stockHistoryUrl: '',
    stockHistoryController: null,
    stockHistoryReturnFocus: null,


    initialStockModalOpen: Boolean(config.initialStockModalOpen),
    initialBarangSelectId: config.initialBarangSelectId || '',
    returnToInitialStockAfterQuickAdd: false,
    quickAddNotice: '',
    initialStockForm: {
      barang_id: String(initialForm.barang_id ?? ''),
      qty: String(initialForm.qty ?? ''),
      lokasi_id: String(initialForm.lokasi_id ?? ''),
      minimum_stok: String(initialForm.minimum_stok ?? ''),
      harga_awal: String(initialForm.harga_awal ?? ''),
      tanggal_acuan: String(initialForm.tanggal_acuan ?? defaultDate),
      catatan: String(initialForm.catatan ?? ''),
    },


    stockEditOpen: false,
    stockEditTrigger: null,
    detailSheetName: config.detailSheetName || 'store-stock-detail',
    selectedStockDetail: null,
    selectedRackDetail: null,
    stockEditForm: {
      id: '',
      action: '',
      kode: '',
      nama: '',
      kategori: '',
      satuan: '',
      saldo: '0',
      lokasi_id: '',
      minimum_stok: '',
      harga_satuan: '',
    },


    stockDeleteOpen: false,
    stockDeleteTrigger: null,
    stockDeleteForm: {
      action: '',
      name: '',
    },


    rackModalOpen: false,
    rackForm: {
      mode: 'create',
      action: rackCreateAction,
      kode: '',
      nama: '',
      keterangan: '',
      is_aktif: true,
    },

    destroy() {
      this.stockHistoryController?.abort();
      this.stockHistoryController = null;
    },

    openInitialStockModal() {
      this.quickAddNotice = '';
      this.initialStockModalOpen = true;
    },

    closeInitialStockModal() {
      this.returnToInitialStockAfterQuickAdd = false;
      this.quickAddNotice = '';
      this.initialStockModalOpen = false;
    },

    openQuickAddFromInitialStock() {
      this.returnToInitialStockAfterQuickAdd = true;
      this.quickAddNotice = '';
      this.initialStockModalOpen = false;
      window.dispatchEvent(new CustomEvent('open-quick-add', {
        detail: { source: 'initial-stock' },
      }));
    },

    handleQuickAddClosed(detail = {}) {
      if (!this.returnToInitialStockAfterQuickAdd) return;

      this.returnToInitialStockAfterQuickAdd = false;
      this.initialStockModalOpen = true;

      const itemName = detail?.item?.nama || '';
      if (detail?.reason === 'created' && itemName) {
        this.quickAddNotice = `Barang "${itemName}" berhasil ditambahkan dan otomatis dipilih.`;
      } else if (detail?.reason === 'selected' && itemName) {
        this.quickAddNotice = `Barang "${itemName}" dipilih dari katalog.`;
      } else {
        this.quickAddNotice = '';
      }

      if (detail?.reason === 'created' || detail?.reason === 'selected') {
        this.$nextTick(() => {
          const qtyInput = document.getElementById('store-initial-qty')
            || document.getElementById('unit-initial-qty');
          qtyInput?.focus();
        });
      }
    },

    onInitialBarangChange(selectId = 'warehouse-initial-barang') {
      const select = document.getElementById(selectId);
      const opt = select?.selectedOptions?.[0];
      if (!opt) return;

      if (!this.initialStockForm.lokasi_id && opt.dataset.lokasi) {
        this.initialStockForm.lokasi_id = opt.dataset.lokasi;
      }
      if (this.initialStockForm.minimum_stok === '' && opt.dataset.minimum !== undefined) {
        this.initialStockForm.minimum_stok = opt.dataset.minimum;
      }
    },

    handleQuickAddItemSelected(item) {
      if (!item || !item.id) return;

      const selectId = this.initialBarangSelectId ||
        (document.getElementById('store-initial-barang') ? 'store-initial-barang' : 'unit-initial-barang');
      const select = document.getElementById(selectId);
      if (!select) return;

      let option = Array.from(select.options).find((opt) => String(opt.value) === String(item.id));
      if (!option) {
        option = document.createElement('option');
        option.value = String(item.id);
        option.textContent = `${item.kode || ''} — ${item.nama || ''}`.trim() +
          (item.satuan_nama ? ` (${item.satuan_nama})` : '');
        option.dataset.minimum = String(item.minimum_stok ?? 0);
        option.dataset.lokasi = '';
        select.appendChild(option);
      }

      select.value = String(item.id);
      this.initialStockForm.barang_id = String(item.id);
      if (!this.initialStockForm.minimum_stok && item.minimum_stok !== undefined) {
        this.initialStockForm.minimum_stok = String(item.minimum_stok);
      }
    },

    openStockEdit(source) {
      const data = source?.dataset || {};
      this.stockEditForm = {
        id: data.id || '',
        action: data.action || '',
        kode: data.kode || '',
        nama: data.nama || '',
        kategori: data.kategori || 'Umum',
        satuan: data.satuan || '—',
        saldo: data.saldo || '0',
        lokasi_id: data.lokasiId || '',
        minimum_stok: data.minimumStok || '',
        harga_satuan: data.hargaSatuan || '',
      };
      this.stockEditTrigger = source || null;
      this.stockEditOpen = true;
      this.$nextTick(() => this.$refs.stockEditMinimum?.focus());
    },

    openStockDetail(payload) {
      this.selectedStockDetail = payload || null;
      this.$dispatch('open-sheet', this.detailSheetName);
    },

    editSelectedStockDetail() {
      const item = this.selectedStockDetail;
      if (!item) return;
      this.$dispatch('close-sheet', this.detailSheetName);
      this.stockEditForm = {
        id: item.id || '',
        action: item.action || '',
        kode: item.kode || '',
        nama: item.nama || '',
        kategori: item.kategori || 'Umum',
        satuan: item.satuan || '—',
        saldo: item.saldo || '0',
        lokasi_id: item.lokasi_id || '',
        minimum_stok: String(item.minimum_stok ?? ''),
        harga_satuan: String(item.harga_satuan ?? ''),
      };
      this.stockEditTrigger = null;
      this.stockEditOpen = true;
      this.$nextTick(() => this.$refs.stockEditMinimum?.focus());
    },

    openSelectedStockDetailHistory(trigger = null) {
      const item = this.selectedStockDetail;
      if (!item?.history_url) return;
      this.$dispatch('close-sheet', this.detailSheetName);
      this.openStockHistory(item.history_url, trigger);
    },

    deleteSelectedStockDetail() {
      const item = this.selectedStockDetail;
      if (!item?.delete_action) return;
      this.$dispatch('close-sheet', this.detailSheetName);
      this.stockDeleteForm = {
        action: item.delete_action,
        name: item.nama || 'barang',
      };
      this.stockDeleteTrigger = null;
      this.stockDeleteOpen = true;
      this.$nextTick(() => this.$refs.stockDeleteCancel?.focus());
    },

    closeStockEdit() {
      const trigger = this.stockEditTrigger;
      this.stockEditOpen = false;
      this.stockEditTrigger = null;
      this.$nextTick(() => trigger?.focus());
    },

    openStockDelete(source) {
      const data = source?.dataset || {};
      this.stockDeleteForm = {
        action: data.action || '',
        name: data.name || 'barang',
      };
      this.stockDeleteTrigger = source || null;
      this.stockDeleteOpen = true;
      this.$nextTick(() => this.$refs.stockDeleteCancel?.focus());
    },

    closeStockDelete() {
      const trigger = this.stockDeleteTrigger;
      this.stockDeleteOpen = false;
      this.stockDeleteTrigger = null;
      this.$nextTick(() => trigger?.focus());
    },

    openCreateRackModal() {
      this.rackForm = {
        mode: 'create',
        action: rackCreateAction,
        kode: '',
        nama: '',
        keterangan: '',
        is_aktif: true,
      };
      this.rackModalOpen = true;
    },

    openEditRackModal(button) {
      const data = button?.dataset || {};
      this.rackForm = {
        mode: 'edit',
        action: data.action || '',
        kode: data.kode || '',
        nama: data.nama || '',
        keterangan: data.keterangan || '',
        is_aktif: data.aktif === '1',
      };
      this.rackModalOpen = true;
    },

    openRackDetail(payload) {
      this.selectedRackDetail = payload || null;
      this.$dispatch('open-sheet', 'store-rack-detail');
    },

    editSelectedRackDetail() {
      const rack = this.selectedRackDetail;
      if (!rack) return;
      this.$dispatch('close-sheet', 'store-rack-detail');
      this.rackForm = {
        mode: 'edit',
        action: rack.update_action || '',
        kode: rack.kode || '',
        nama: rack.nama || '',
        keterangan: rack.keterangan_raw || '',
        is_aktif: Boolean(rack.is_aktif),
      };
      this.rackModalOpen = true;
    },

    closeRackModal() {
      this.rackModalOpen = false;
    },

    async openStockHistory(url, returnFocus = null) {
      this.stockHistoryController?.abort();
      const controller = new AbortController();
      this.stockHistoryController = controller;
      if (returnFocus) {
        this.stockHistoryReturnFocus = returnFocus;
      }

      this.stockHistoryOpen = true;
      this.stockHistoryUrl = url;
      this.stockHistoryLoading = true;
      this.stockHistoryError = '';
      this.stockHistoryBarang = null;
      this.stockHistoryMutations = [];
      this.stockHistoryGudang = '';

      await this.$nextTick();
      this.$refs.stockHistoryClose?.focus();

      try {
        const response = await fetch(url, {
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          signal: controller.signal,
        });
        if (!response.ok) {
          throw new Error(`Kartu stok gagal dimuat (HTTP ${response.status}).`);
        }

        const payload = await response.json();
        if (!payload?.barang || !Array.isArray(payload?.mutasi)) {
          throw new Error('Data kartu stok tidak lengkap.');
        }

        this.stockHistoryBarang = payload.barang;
        this.stockHistoryMutations = payload.mutasi;
        this.stockHistoryGudang = payload.gudang || '';
      } catch (error) {
        if (error.name !== 'AbortError') {
          this.stockHistoryError = error.message || 'Kartu stok gagal dimuat. Silakan coba lagi.';
        }
      } finally {
        if (this.stockHistoryController === controller) {
          this.stockHistoryLoading = false;
          this.stockHistoryController = null;
        }
      }
    },

    closeStockHistory() {
      this.stockHistoryController?.abort();
      this.stockHistoryController = null;
      this.stockHistoryOpen = false;
      this.stockHistoryLoading = false;
      this.stockHistoryError = '';
      this.stockHistoryBarang = null;
      this.stockHistoryMutations = [];
      this.stockHistoryGudang = '';
      this.stockHistoryUrl = '';
      this.$nextTick(() => this.stockHistoryReturnFocus?.focus());
    },

    trapStockHistoryFocus(event) {
      const focusable = this.$refs.stockHistoryDialog?.querySelectorAll(
        'button:not([disabled]), a[href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
      );
      if (!focusable?.length) return;

      const first = focusable[0];
      const last = focusable[focusable.length - 1];
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    },

    formatStockDate(value) {
      const date = new Date(value);
      if (Number.isNaN(date.getTime())) return value;

      return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' }).format(date);
    },

    formatStockQuantity(value) {
      return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(Number(value) || 0);
    },
  };
}
