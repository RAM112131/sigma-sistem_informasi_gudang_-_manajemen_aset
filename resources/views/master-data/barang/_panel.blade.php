            @if ($activeBarangView === 'import' && $canImportMasterBarang)
                @include('master-data.import._form', [
                    'categorySuggestions' => $categorySuggestions,
                    'unitSuggestions' => $unitSuggestions,
                ])
            @else
                <section id="master-barang-panel" aria-labelledby="master-tab-barang">
                    <form method="GET" action="{{ route('master.barang.index') }}" class="card catalog-filter-card"
                        aria-label="Filter katalog master barang">
                        <input type="hidden" name="tab" value="barang">
                        <input type="hidden" name="registrasi" value="{{ $filters['registrasi'] ?? 'semua' }}">
                        <input type="hidden" name="per_page" value="{{ $filters['per_page'] }}">
                        <div class="catalog-filter-primary">
                            <div class="form-group">
                                <label for="filter-search" class="form-label">Cari Barang</label>
                                <div class="catalog-search-field">
                                    <svg aria-hidden="true" class="catalog-search-icon icon-inline" width="18"
                                        height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="2">
                                        <circle cx="11" cy="11" r="7" />
                                        <path d="m20 20-4-4" />
                                    </svg>
                                    <input id="filter-search" type="search" name="search" class="form-control"
                                        value="{{ $filters['search'] ?? '' }}"
                                        placeholder="Cari kode, nama, kategori, atau satuan"
                                        @input.debounce.400ms="$el.form.requestSubmit()">
                                </div>
                                @error('search')
                                    <span class="form-error" role="alert">{{ $message }}</span>
                                @enderror
                            </div>
                            <div class="form-group">
                                <label for="filter-kategori" class="form-label">Kategori Master</label>
                                <select id="filter-kategori" name="kategori_id" class="form-control"
                                    @change="$el.form.requestSubmit()">
                                    <option value="">Semua Kategori</option>
                                    @foreach ($kategoriList as $kategori)
                                        <option value="{{ $kategori->id }}" @selected(($filters['kategori_id'] ?? '') == $kategori->id)>
                                            {{ $kategori->nama }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="filter-satuan" class="form-label">Satuan Ukur</label>
                                <select id="filter-satuan" name="satuan_id" class="form-control"
                                    @change="$el.form.requestSubmit()">
                                    <option value="">Semua Satuan</option>
                                    @foreach ($satuanList as $satuan)
                                        <option value="{{ $satuan->id }}" @selected(($filters['satuan_id'] ?? '') == $satuan->id)>
                                            {{ $satuan->nama }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="catalog-filter-secondary">
                            <div class="form-group">
                                <label for="filter-status" class="form-label">Status Master</label>
                                <select id="filter-status" name="status" class="form-control"
                                    @change="$el.form.requestSubmit()">
                                    <option value="">Semua Status</option>
                                    <option value="1" @selected(($filters['status'] ?? '') === '1')>Aktif</option>
                                    <option value="0" @selected(($filters['status'] ?? '') === '0')>Nonaktif</option>
                                </select>
                            </div>
                            <div class="catalog-filter-actions">
                                <a href="{{ route('master.barang.index', ['tab' => 'barang']) }}"
                                    class="btn btn-outline catalog-filter-reset" aria-label="Reset filter"
                                    title="Reset filter">
                                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"
                                        fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                                        stroke-linejoin="round">
                                        <path d="M3 12a9 9 0 1 0 2.64-6.36L3 8" />
                                        <path d="M3 3v5h5" />
                                    </svg>
                                </a>
                            </div>
                        </div>
                    </form>

                    <div class="card catalog-results-card">
                        <div class="table-responsive">
                            <table class="data-table catalog-table">
                                <thead>
                                    <tr>
                                        <th scope="col" class="catalog-row-number">No</th>
                                        <th scope="col">Kode Barang</th>
                                        <th scope="col">Nama Barang</th>
                                        <th scope="col">Kategori Barang</th>
                                        <th scope="col">Satuan</th>
                                        <th scope="col">Lingkup</th>
                                        <th scope="col">Status</th>
                                        <th scope="col" style="text-align: right;">Aksi Master</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($masterBarangs as $masterBarang)
                                        @php
                                            $editModalKey = 'edit-' . $masterBarang->id;
                                            $isEditFormError = $errors->any() && old('_modal') === $editModalKey;
                                        @endphp
                                        <tr>
                                            <td class="catalog-row-number">
                                                {{ $masterBarangs->firstItem() + $loop->index }}</td>
                                            <td>
                                                <span class="catalog-code"
                                                    data-search-value="{{ $masterBarang->kode ?: '—' }}"
                                                    x-init="$el.innerHTML = highlightCatalogMatch($el.dataset.searchValue)">{!! $highlightCatalogText($masterBarang->kode ?: '—') !!}</span>
                                            </td>
                                            <td>
                                                <div class="catalog-item-heading">
                                                    <span class="catalog-item-name"
                                                        data-search-value="{{ $masterBarang->nama }}"
                                                        x-init="$el.innerHTML = highlightCatalogMatch($el.dataset.searchValue)">{!! $highlightCatalogText($masterBarang->nama) !!}</span>
                                                    @unless ($masterBarang->is_aktif)
                                                        <span class="badge badge-warning catalog-item-inactive">Nonaktif</span>
                                                    @endunless
                                                </div>
                                            </td>
                                            <td>
                                                @if ($masterBarang->kategori?->nama)
                                                    <span class="catalog-category"
                                                        data-search-value="{{ $masterBarang->kategori->nama }}"
                                                        x-init="$el.innerHTML = highlightCatalogMatch($el.dataset.searchValue)">{!! $highlightCatalogText($masterBarang->kategori->nama) !!}</span>
                                                @else
                                                    <span class="catalog-summary-note">—</span>
                                                @endif
                                            </td>
                                            <td data-search-value="{{ $masterBarang->satuan?->nama ?? '—' }}"
                                                x-init="$el.innerHTML = highlightCatalogMatch($el.dataset.searchValue)">{!! $highlightCatalogText($masterBarang->satuan?->nama ?? '—') !!}</td>
                                            <td>
                                                @php
                                                    $activeUnits = $masterBarang->barangs
                                                        ->flatMap(static fn ($b) => $b->unitBisnisActivations)
                                                        ->where('is_aktif', true)
                                                        ->map(static fn ($act) => $act->unitBisnis?->nama)
                                                        ->filter()
                                                        ->unique()
                                                        ->values();
                                                    $assignedUnitIds = $masterBarang->barangs
                                                        ->flatMap(static fn ($b) => $b->unitBisnisActivations)
                                                        ->where('is_aktif', true)
                                                        ->pluck('unit_bisnis_id')
                                                        ->map(static fn ($id): int => (int) $id)
                                                        ->unique()
                                                        ->values()
                                                        ->all();
                                                @endphp
                                                <div class="catalog-warehouse-list" aria-label="Akses unit bisnis">
                                                    @forelse($activeUnits as $unitName)
                                                        <span class="badge badge-brand"
                                                            data-search-value="{{ $unitName }}"
                                                            x-init="$el.innerHTML = highlightCatalogMatch($el.dataset.searchValue)">{{ $unitName }}</span>
                                                    @empty
                                                        <span class="catalog-warehouse-empty">Belum diaktifkan</span>
                                                    @endforelse
                                                </div>
                                            </td>
                                            <td>
                                                <span class="status-badge {{ $masterBarang->is_aktif ? 'status-active' : 'status-inactive' }}">
                                                    {{ $masterBarang->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                                </span>
                                            </td>
                                            <td style="text-align: right;">
                                                @canany(['barang.update', 'barang.delete'])
                                                    <div class="catalog-row-actions">
                                                        @can('barang.update')
                                                            <button type="button" class="btn btn-outline btn-sm"
                                                                @click="modal = '{{ $editModalKey }}'">Edit</button>
                                                            <form action="{{ route('master.barang.toggle', $masterBarang) }}"
                                                                method="POST" style="display: inline;">
                                                                @csrf
                                                                @method('PATCH')
                                                                <button type="submit" class="btn btn-outline btn-sm">
                                                                    {{ $masterBarang->is_aktif ? 'Nonaktifkan' : 'Aktifkan' }}
                                                                </button>
                                                            </form>
                                                        @endcan
                                                        @can('barang.delete')
                                                            <form action="{{ route('master.barang.destroy', $masterBarang) }}"
                                                                method="POST"
                                                                onsubmit="return confirm('Hapus master barang {{ addslashes($masterBarang->nama) }}?')"
                                                                style="display: inline;">
                                                                @csrf
                                                                @method('DELETE')
                                                                <button type="submit" class="btn btn-outline btn-sm"
                                                                    style="color: var(--status-critical, #e53e3e);">Hapus</button>
                                                            </form>
                                                        @endcan
                                                    </div>
                                                @else
                                                    <span class="catalog-summary-note">—</span>
                                                @endcanany
                                            </td>
                                        </tr>

                                        @can('barang.update')
                                            <template x-teleport="body">
                                                <div class="modal-backdrop master-barang-modal-scope"
                                                    x-show="modal === '{{ $editModalKey }}'" x-cloak x-transition
                                                    @click.self="modal = null">
                                                    <section class="modal-card wide-modal" role="dialog" aria-modal="true"
                                                        aria-labelledby="edit-master-title-{{ $masterBarang->id }}">
                                                        <header class="modal-header">
                                                            <h2 id="edit-master-title-{{ $masterBarang->id }}"
                                                                class="modal-title">Edit Master Barang</h2>
                                                            <button type="button" class="modal-close"
                                                                aria-label="Tutup dialog edit"
                                                                @click="modal = null">&times;</button>
                                                        </header>

                                                        <form id="edit-master-form-{{ $masterBarang->id }}"
                                                            action="{{ route('master.barang.update', $masterBarang) }}"
                                                            method="POST">
                                                            @csrf
                                                            @method('PUT')
                                                            <input type="hidden" name="_modal"
                                                                value="{{ $editModalKey }}">
                                                            <input type="hidden" name="_unit_bisnis_sync" value="1">
                                                            <div class="modal-body">
                                                                <div class="master-barang-form-grid">
                                                                    <div class="form-group">
                                                                        <label for="edit-kode-{{ $masterBarang->id }}"
                                                                            class="form-label">Kode Perusahaan <span
                                                                                aria-hidden="true">*</span></label>
                                                                        <input id="edit-kode-{{ $masterBarang->id }}"
                                                                            name="kode" class="form-control"
                                                                            value="{{ $isEditFormError ? old('kode', $masterBarang->kode) : $masterBarang->kode }}"
                                                                            required maxlength="50">
                                                                    </div>
                                                                    <div class="form-group">
                                                                        <label for="edit-nama-{{ $masterBarang->id }}"
                                                                            class="form-label">Nama Barang <span
                                                                                aria-hidden="true">*</span></label>
                                                                        <input id="edit-nama-{{ $masterBarang->id }}"
                                                                            name="nama" class="form-control"
                                                                            value="{{ $isEditFormError ? old('nama', $masterBarang->nama) : $masterBarang->nama }}"
                                                                            required maxlength="255">
                                                                    </div>
                                                                    <div class="form-group">
                                                                        <label for="edit-kategori-{{ $masterBarang->id }}"
                                                                            class="form-label">Kategori <span
                                                                                aria-hidden="true">*</span></label>
                                                                        <select id="edit-kategori-{{ $masterBarang->id }}"
                                                                            name="kategori_id" class="form-control" required>
                                                                            @foreach ($kategoriList as $kategori)
                                                                                <option value="{{ $kategori->id }}"
                                                                                    @selected(($isEditFormError ? old('kategori_id', $masterBarang->kategori_id) : $masterBarang->kategori_id) == $kategori->id)>
                                                                                    {{ $kategori->nama }}</option>
                                                                            @endforeach
                                                                        </select>
                                                                    </div>
                                                                    <div class="form-group">
                                                                        <label for="edit-satuan-{{ $masterBarang->id }}"
                                                                            class="form-label">Satuan <span
                                                                                aria-hidden="true">*</span></label>
                                                                        <select id="edit-satuan-{{ $masterBarang->id }}"
                                                                            name="satuan_id" class="form-control" required>
                                                                            @foreach ($satuanList as $satuan)
                                                                                <option value="{{ $satuan->id }}"
                                                                                    @selected(($isEditFormError ? old('satuan_id', $masterBarang->satuan_id) : $masterBarang->satuan_id) == $satuan->id)>
                                                                                    {{ $satuan->nama }} ({{ $satuan->kode }})
                                                                                </option>
                                                                            @endforeach
                                                                        </select>
                                                                    </div>
                                                                    <div class="form-group">
                                                                        <label for="edit-harga-{{ $masterBarang->id }}"
                                                                            class="form-label">Harga Satuan</label>
                                                                        <input id="edit-harga-{{ $masterBarang->id }}"
                                                                            type="number" name="harga_satuan"
                                                                            class="form-control" min="0"
                                                                            step="0.01" inputmode="decimal"
                                                                            value="{{ $isEditFormError ? old('harga_satuan', $masterBarang->harga_satuan) : $masterBarang->harga_satuan }}">
                                                                    </div>
                                                                    <div class="form-group">
                                                                        <label for="edit-status-{{ $masterBarang->id }}"
                                                                            class="form-label">Status</label>
                                                                        <select id="edit-status-{{ $masterBarang->id }}"
                                                                            name="is_aktif" class="form-control">
                                                                            <option value="1"
                                                                                @selected((string) ($isEditFormError ? old('is_aktif', (int) $masterBarang->is_aktif) : (int) $masterBarang->is_aktif) === '1')>Aktif</option>
                                                                            <option value="0"
                                                                                @selected((string) ($isEditFormError ? old('is_aktif', (int) $masterBarang->is_aktif) : (int) $masterBarang->is_aktif) === '0')>Nonaktif</option>
                                                                        </select>
                                                                    </div>
                                                                    <div class="form-group form-group-full">
                                                                        <label for="edit-deskripsi-{{ $masterBarang->id }}"
                                                                            class="form-label">Deskripsi</label>
                                                                        <textarea id="edit-deskripsi-{{ $masterBarang->id }}" name="deskripsi" class="form-control" rows="3">{{ $isEditFormError ? old('deskripsi', $masterBarang->deskripsi) : $masterBarang->deskripsi }}</textarea>
                                                                    </div>
                                                                    <div class="form-group form-group-full">
                                                                        <span class="form-label">Lingkup / Akses Unit Bisnis</span>
                                                                        @php
                                                                            $editUnitIds = $isEditFormError
                                                                                ? array_map('intval', (array) old('unit_bisnis_ids', []))
                                                                                : $assignedUnitIds;
                                                                        @endphp
                                                                        <div style="display: flex; flex-wrap: wrap; gap: 10px; margin-top: 6px;">
                                                                            @foreach ($unitBisnisList as $ub)
                                                                                <label style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px; border: 1px solid #d7ddd9; border-radius: 8px; cursor: pointer;">
                                                                                    <input type="checkbox" name="unit_bisnis_ids[]" value="{{ $ub->id }}"
                                                                                        @checked(in_array((int) $ub->id, $editUnitIds, true))>
                                                                                    <span>{{ $ub->nama }}</span>
                                                                                </label>
                                                                            @endforeach
                                                                        </div>
                                                                    </div>

                                                                </div>
                                                            </div>
                                                        </form>

                                                        <footer class="modal-footer master-barang-modal-footer">
                                                            <div class="master-barang-modal-actions">
                                                                <form class="master-barang-inline-form"
                                                                    action="{{ route('master.barang.toggle', $masterBarang) }}"
                                                                    method="POST">
                                                                    @csrf
                                                                    @method('PATCH')
                                                                    <button class="btn btn-outline btn-sm"
                                                                        type="submit">{{ $masterBarang->is_aktif ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                                                </form>
                                                                @can('barang.delete')
                                                                    <form class="master-barang-inline-form"
                                                                        action="{{ route('master.barang.destroy', $masterBarang) }}"
                                                                        method="POST"
                                                                        onsubmit="return confirm('Hapus master barang {{ addslashes($masterBarang->nama) }}?')">
                                                                        @csrf
                                                                        @method('DELETE')
                                                                        <button class="btn btn-outline btn-sm"
                                                                            style="color: var(--status-critical);"
                                                                            type="submit">Hapus</button>
                                                                    </form>
                                                                @endcan
                                                            </div>
                                                            <button type="button" class="btn btn-outline"
                                                                @click="modal = null">Batal</button>
                                                            <button type="submit"
                                                                form="edit-master-form-{{ $masterBarang->id }}"
                                                                class="btn btn-primary">Simpan Perubahan</button>
                                                        </footer>
                                                    </section>
                                                </div>
                                            </template>
                                        @endcan
                                    @empty
                                        <tr>
                                            <td colspan="8"
                                                style="text-align: center; padding: 32px 16px; color: var(--text-muted);">
                                                Tidak ada barang yang cocok dengan pencarian atau filter ini. Coba ubah kata
                                                kunci atau reset filter.
                                                <div style="margin-top: 10px;">
                                                    <a href="{{ route('master.barang.index', ['tab' => 'barang']) }}"
                                                        class="btn btn-outline btn-sm">Reset Filter</a>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div class="catalog-results-footer">
                            <span class="catalog-results-summary">
                                @if ($masterBarangs->total() > 0)
                                    Menampilkan
                                    {{ number_format($masterBarangs->firstItem()) }}–{{ number_format($masterBarangs->lastItem()) }}
                                    dari {{ number_format($masterBarangs->total()) }} barang master
                                @else
                                    Menampilkan 0 barang master
                                @endif
                            </span>
                            <form method="GET" action="{{ route('master.barang.index') }}"
                                class="catalog-pagination-size">
                                <input type="hidden" name="tab" value="barang">
                                <input type="hidden" name="search" value="{{ $filters['search'] ?? '' }}">
                                <input type="hidden" name="kategori_id" value="{{ $filters['kategori_id'] ?? '' }}">
                                <input type="hidden" name="satuan_id" value="{{ $filters['satuan_id'] ?? '' }}">
                                <input type="hidden" name="status" value="{{ $filters['status'] ?? '' }}">
                                <input type="hidden" name="registrasi" value="{{ $filters['registrasi'] ?? 'semua' }}">
                                <label for="catalog-per-page">Baris:</label>
                                <select id="catalog-per-page" name="per_page" class="form-control">
                                    @foreach ([8, 15, 25, 50] as $pageSize)
                                        <option value="{{ $pageSize }}" @selected($filters['per_page'] === $pageSize)>
                                            {{ $pageSize }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-outline btn-sm">Terapkan</button>
                            </form>
                            {{ $masterBarangs->links() }}
                        </div>
                    </div>

                </section>
            @endif

            @can('barang.create')
                <div class="modal-backdrop master-barang-modal-scope" x-show="modal === 'create'" x-cloak x-transition
                    @click.self="modal = null">
                    <section class="modal-card wide-modal" role="dialog" aria-modal="true"
                        aria-labelledby="create-master-title">
                        <header class="modal-header">
                            <h2 id="create-master-title" class="modal-title">Input Manual Barang</h2>
                            <button type="button" class="modal-close" aria-label="Tutup dialog tambah barang"
                                @click="modal = null">&times;</button>
                        </header>
                        <form action="{{ route('master.barang.store') }}" method="POST" enctype="multipart/form-data">
                            @csrf
                            <input type="hidden" name="_modal" value="create">
                            @if ($activeBarangView === 'add')
                                <input type="hidden" name="return_to_add" value="1">
                            @endif
                            <div class="modal-body">
                                <div class="master-barang-form-grid">
                                    <div class="form-group">
                                        <label for="new-kode" class="form-label">Kode Perusahaan <span
                                                aria-hidden="true">*</span></label>
                                        <input id="new-kode" name="kode" class="form-control"
                                            value="{{ $errors->any() && old('_modal') === 'create' ? old('kode') : '' }}"
                                            maxlength="50" required>
                                    </div>
                                    <div class="form-group">
                                        <label for="new-nama" class="form-label">Nama Barang <span
                                                aria-hidden="true">*</span></label>
                                        <input id="new-nama" name="nama" class="form-control"
                                            value="{{ $errors->any() && old('_modal') === 'create' ? old('nama') : '' }}"
                                            maxlength="255" required>
                                    </div>
                                    <div class="form-group">
                                        <label for="new-kategori" class="form-label">Kategori <span
                                                aria-hidden="true">*</span></label>
                                        <select id="new-kategori" name="kategori_id" class="form-control" required>
                                            <option value="">Pilih kategori</option>
                                            @foreach ($kategoriList as $kategori)
                                                <option value="{{ $kategori->id }}" @selected($errors->any() && old('_modal') === 'create' && old('kategori_id') == $kategori->id)>
                                                    {{ $kategori->nama }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="new-satuan" class="form-label">Satuan <span
                                                aria-hidden="true">*</span></label>
                                        <select id="new-satuan" name="satuan_id" class="form-control" required>
                                            <option value="">Pilih satuan</option>
                                            @foreach ($satuanList as $satuan)
                                                <option value="{{ $satuan->id }}" @selected($errors->any() && old('_modal') === 'create' && old('satuan_id') == $satuan->id)>
                                                    {{ $satuan->nama }} ({{ $satuan->kode }})</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="new-harga" class="form-label">Harga Satuan</label>
                                        <input id="new-harga" type="number" name="harga_satuan" class="form-control"
                                            min="0" step="0.01" inputmode="decimal"
                                            value="{{ $errors->any() && old('_modal') === 'create' ? old('harga_satuan', 0) : 0 }}">
                                    </div>
                                    <div class="form-group">
                                        <label for="new-foto" class="form-label">Foto Barang</label>
                                        <input id="new-foto" type="file" name="foto_barang" class="form-control"
                                            accept="image/*">
                                    </div>
                                    <div class="form-group form-group-full">
                                        <label for="new-deskripsi" class="form-label">Deskripsi</label>
                                        <textarea id="new-deskripsi" name="deskripsi" class="form-control" rows="3">{{ $errors->any() && old('_modal') === 'create' ? old('deskripsi') : '' }}</textarea>
                                    </div>
                                    <div class="form-group form-group-full">
                                        <span class="form-label">Lingkup / Akses Unit Bisnis</span>
                                        @php
                                            $createUnitIds = $errors->any() && old('_modal') === 'create'
                                                ? array_map('intval', (array) old('unit_bisnis_ids', []))
                                                : [];
                                        @endphp
                                        <div style="display: flex; flex-wrap: wrap; gap: 10px; margin-top: 6px;">
                                            @foreach ($unitBisnisList as $ub)
                                                <label style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px; border: 1px solid #d7ddd9; border-radius: 8px; cursor: pointer;">
                                                    <input type="checkbox" name="unit_bisnis_ids[]" value="{{ $ub->id }}"
                                                        @checked(in_array((int) $ub->id, $createUnitIds, true))>
                                                    <span>{{ $ub->nama }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <footer class="modal-footer">
                                <button type="button" class="btn btn-outline" @click="modal = null">Batal</button>
                                <button type="submit" class="btn btn-primary">Simpan Master Barang</button>
                            </footer>
                        </form>
                    </section>
                </div>
            @endcan
