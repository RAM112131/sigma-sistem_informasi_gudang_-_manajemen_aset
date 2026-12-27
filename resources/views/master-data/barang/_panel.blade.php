            @if ($activeBarangView === 'import' && $canImportMasterBarang)
                @include('master-data.import._form', [
                    'categorySuggestions' => $categorySuggestions,
                    'unitSuggestions' => $unitSuggestions,
                    'unitBisnisList' => $unitBisnisList ?? collect(),
                    'importPreview' => $importPreview ?? null,
                    'isSuperAdminMasterActor' => $isSuperAdminMasterActor ?? false,
                    'assignedUnitBisnisNames' => $assignedUnitBisnisNames ?? [],
                ])
            @else
                <section id="master-barang-panel" aria-labelledby="master-tab-barang">
                    <x-search.filter-bar :action="route('master.barang.index')" target="#master-barang-results" :search-value="$filters['search'] ?? ''"
                        placeholder="Cari kode, nama, kategori, atau satuan..."
                        aria-label="Cari kode, nama, kategori, atau satuan" :reset-url="route('master.barang.index', ['tab' => 'barang'])" :hidden="[
                            'tab' => 'barang',
                            'registrasi' => $filters['registrasi'] ?? 'semua',
                            'per_page' => $filters['per_page'],
                        ]">
                        <label for="filter-kategori" class="sr-only">Kategori Master</label>
                        <select id="filter-kategori" name="kategori_id" data-filter-label="Kategori"
                            aria-label="Kategori Master">
                            <option value="">Semua Kategori</option>
                            @foreach ($kategoriList as $kategori)
                                <option value="{{ $kategori->getKey() }}" @selected(($filters['kategori_id'] ?? '') == $kategori->getKey())>
                                    {{ $kategori->nama }}</option>
                            @endforeach
                        </select>

                        <label for="filter-satuan" class="sr-only">Satuan Ukur</label>
                        <select id="filter-satuan" name="satuan_id" data-filter-label="Satuan" aria-label="Satuan Ukur">
                            <option value="">Semua Satuan</option>
                            @foreach ($satuanList as $satuan)
                                <option value="{{ $satuan->getKey() }}" @selected(($filters['satuan_id'] ?? '') == $satuan->getKey())>
                                    {{ $satuan->nama }}</option>
                            @endforeach
                        </select>

                        <label for="filter-status" class="sr-only">Status Master</label>
                        <select id="filter-status" name="status" data-filter-label="Status" aria-label="Status Master">
                            <option value="">Semua Status</option>
                            <option value="1" @selected(($filters['status'] ?? '') === '1')>Aktif</option>
                            <option value="0" @selected(($filters['status'] ?? '') === '0')>Nonaktif</option>
                        </select>

                        <label for="filter-kelengkapan" class="sr-only">Kelengkapan Master</label>
                        <select id="filter-kelengkapan" name="kelengkapan" data-filter-label="Kelengkapan"
                            aria-label="Kelengkapan Master">
                            <option value="semua" @selected(($filters['kelengkapan'] ?? 'semua') === 'semua')>Semua Kelengkapan</option>
                            <option value="belum_lengkap" @selected(($filters['kelengkapan'] ?? '') === 'belum_lengkap')>
                                Belum Lengkap{{ ($incompleteMasterBarang ?? 0) > 0 ? ' (' . $incompleteMasterBarang . ')' : '' }}
                            </option>
                        </select>
                    </x-search.filter-bar>

                    <div id="master-barang-results">
                        <div class="card catalog-results-card">
                            <div class="md-row-list" aria-label="Daftar Master Barang">
                                @forelse($masterBarangs as $masterBarang)
                                    @php
                                        $editModalKey = 'edit-' . $masterBarang->id;
                                        $cardActiveUnits = $masterBarang->stoks
                                            ->where('is_aktif', true)
                                            ->map(static fn($stok) => $stok->unitBisnis?->nama)
                                            ->filter()
                                            ->unique()
                                            ->values();
                                        $sheetPayload = [
                                            'title' => $masterBarang->nama,
                                            'subtitle' => $masterBarang->kode ?: 'Tanpa Kode',
                                            'status' => $masterBarang->is_aktif ? 'Aktif' : 'Nonaktif',
                                            'statusActive' => (bool) $masterBarang->is_aktif,
                                            'details' => [
                                                [
                                                    'label' => 'Kategori',
                                                    'value' => $masterBarang->kategori?->nama ?? '—',
                                                ],
                                                ['label' => 'Satuan', 'value' => $masterBarang->satuan?->nama ?? '—'],
                                            ],
                                            'chipsLabel' => 'Lingkup Unit Bisnis',
                                            'chips' => $cardActiveUnits->all(),
                                            'descriptionLabel' => 'Deskripsi',
                                            'description' => $masterBarang->deskripsi ?: null,
                                            'editModal' => auth()->user()?->can('barang.update') ? $editModalKey : null,
                                            'toggleUrl' => auth()->user()?->can('barang.update')
                                                ? route('master.barang.toggle', $masterBarang)
                                                : null,
                                            'toggleLabel' => $masterBarang->is_aktif
                                                ? 'Nonaktifkan Barang'
                                                : 'Aktifkan Barang',
                                            'deleteUrl' => auth()->user()?->can('barang.delete')
                                                ? route('master.barang.destroy', $masterBarang)
                                                : null,
                                            'deleteTarget' => $masterBarang->nama,
                                        ];
                                    @endphp
                                    <div class="md-row">
                                        <button type="button" class="md-row-main"
                                            @click="openActionSheet(@js($sheetPayload))">
                                            <span class="md-row-title-line">
                                                <span class="md-row-title" data-search-value="{{ $masterBarang->nama }}"
                                                    x-init="$el.innerHTML = highlightCatalogMatch($el.dataset.searchValue)">
                                                    {!! $highlightCatalogText($masterBarang->nama) !!}
                                                </span>
                                                @if ($masterBarang->needsMasterCompletion())
                                                    <span class="badge badge-warning">Belum Lengkap</span>
                                                @endif
                                                @unless ($masterBarang->is_aktif)
                                                    <span class="md-row-badge-off">Nonaktif</span>
                                                @endunless
                                            </span>
                                            <span class="md-row-meta">
                                                <span class="md-row-code"
                                                    data-search-value="{{ $masterBarang->kode ?: '—' }}"
                                                    x-init="$el.innerHTML = highlightCatalogMatch($el.dataset.searchValue)">{!! $highlightCatalogText($masterBarang->kode ?: '—') !!}</span>
                                                &middot; {{ $masterBarang->satuan?->nama ?? '—' }}
                                                &middot; {{ $masterBarang->kategori?->nama ?? '—' }}
                                                @if ($cardActiveUnits->count() > 0)
                                                    &middot; {{ $cardActiveUnits->count() }} unit
                                                @endif
                                            </span>
                                        </button>
                                        <button type="button" class="md-row-more"
                                            aria-label="Detail dan aksi untuk {{ $masterBarang->nama }}"
                                            @click="openActionSheet(@js($sheetPayload))">
                                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"
                                                fill="currentColor">
                                                <circle cx="12" cy="5" r="2" />
                                                <circle cx="12" cy="12" r="2" />
                                                <circle cx="12" cy="19" r="2" />
                                            </svg>
                                        </button>
                                    </div>
                                @empty
                                    <div class="md-card-empty">
                                        <strong>Tidak ada barang yang cocok</strong>
                                        <span>Coba ubah kata kunci atau reset filter.</span>
                                        <div style="margin-top: 12px;">
                                            <a href="{{ route('master.barang.index', ['tab' => 'barang']) }}"
                                                class="btn btn-outline btn-sm">Reset Filter</a>
                                        </div>
                                    </div>
                                @endforelse
                            </div>

                            <div class="table-responsive md-desktop-table">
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
                                                        @if ($masterBarang->needsMasterCompletion())
                                                            <span class="badge badge-warning">Belum Lengkap</span>
                                                        @endif
                                                        @unless ($masterBarang->is_aktif)
                                                            <span
                                                                class="badge badge-warning catalog-item-inactive">Nonaktif</span>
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
                                                        $activeUnits = $masterBarang->stoks
                                                            ->where('is_aktif', true)
                                                            ->map(static fn($stok) => $stok->unitBisnis?->nama)
                                                            ->filter()
                                                            ->unique()
                                                            ->values();
                                                        $assignedUnitIds = $masterBarang->stoks
                                                            ->where('is_aktif', true)
                                                            ->pluck('unit_bisnis_id')
                                                            ->map(static fn($id): int => (int) $id)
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
                                                            <span class="catalog-warehouse-empty">Belum
                                                                diaktifkan</span>
                                                        @endforelse
                                                    </div>
                                                </td>
                                                <td>
                                                    <span
                                                        class="status-badge {{ $masterBarang->is_aktif ? 'status-active' : 'status-inactive' }}">
                                                        {{ $masterBarang->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                                    </span>
                                                </td>
                                                <td style="text-align: right;">
                                                    @canany(['barang.update', 'barang.delete'])
                                                        <div class="catalog-row-actions">
                                                            @can('barang.update')
                                                                <button type="button" class="btn btn-outline btn-sm"
                                                                    @click="modal = '{{ $editModalKey }}'">Edit</button>
                                                                <form
                                                                    action="{{ route('master.barang.toggle', $masterBarang) }}"
                                                                    method="POST" data-turbo="false"
                                                                    style="display: inline;">
                                                                    @csrf
                                                                    @method('PATCH')
                                                                    <button type="submit" class="btn btn-outline btn-sm">
                                                                        {{ $masterBarang->is_aktif ? 'Nonaktifkan' : 'Aktifkan' }}
                                                                    </button>
                                                                </form>
                                                            @endcan
                                                            @can('barang.delete')
                                                                <button type="button" class="btn btn-outline btn-sm"
                                                                    style="color: var(--status-critical, #e53e3e);"
                                                                    @click="deleteModal = true; deleteUrl = @js(route('master.barang.destroy', $masterBarang)); deleteTarget = @js($masterBarang->nama)">Hapus</button>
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
                                                        <section class="modal-card wide-modal" role="dialog"
                                                            aria-modal="true"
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
                                                                @if ($isSuperAdminMasterActor ?? false)
                                                                    <input type="hidden" name="unit_bisnis_ids_submitted"
                                                                        value="1">
                                                                @endif
                                                                <div class="modal-body">
                                                                    <div class="master-barang-form-grid">
                                                                        <div class="form-group">
                                                                            <label for="edit-kode-{{ $masterBarang->id }}"
                                                                                class="form-label">Kode Barang <span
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
                                                                            <label
                                                                                for="edit-kategori-{{ $masterBarang->id }}"
                                                                                class="form-label">Kategori <span
                                                                                    aria-hidden="true">*</span></label>
                                                                            <select
                                                                                id="edit-kategori-{{ $masterBarang->id }}"
                                                                                name="kategori_id" class="form-control"
                                                                                required>
                                                                                @foreach ($kategoriList as $kategori)
                                                                                    <option
                                                                                        value="{{ $kategori->getKey() }}"
                                                                                        @selected(($isEditFormError ? old('kategori_id', $masterBarang->kategori_id) : $masterBarang->kategori_id) == $kategori->getKey())>
                                                                                        {{ $kategori->nama }}</option>
                                                                                @endforeach
                                                                            </select>
                                                                        </div>
                                                                        <div class="form-group">
                                                                            <label
                                                                                for="edit-satuan-{{ $masterBarang->id }}"
                                                                                class="form-label">Satuan <span
                                                                                    aria-hidden="true">*</span></label>
                                                                            <select
                                                                                id="edit-satuan-{{ $masterBarang->id }}"
                                                                                name="satuan_id" class="form-control"
                                                                                required>
                                                                                @foreach ($satuanList as $satuan)
                                                                                    <option
                                                                                        value="{{ $satuan->getKey() }}"
                                                                                        @selected(($isEditFormError ? old('satuan_id', $masterBarang->satuan_id) : $masterBarang->satuan_id) == $satuan->getKey())>
                                                                                        {{ $satuan->nama }}
                                                                                    </option>
                                                                                @endforeach
                                                                            </select>
                                                                        </div>
                                                                        <div class="form-group">
                                                                            <label
                                                                                for="edit-status-{{ $masterBarang->id }}"
                                                                                class="form-label">Status</label>
                                                                            <select
                                                                                id="edit-status-{{ $masterBarang->id }}"
                                                                                name="is_aktif" class="form-control">
                                                                                <option value="1"
                                                                                    @selected((string) ($isEditFormError ? old('is_aktif', (int) $masterBarang->is_aktif) : (int) $masterBarang->is_aktif) === '1')>Aktif
                                                                                </option>
                                                                                <option value="0"
                                                                                    @selected((string) ($isEditFormError ? old('is_aktif', (int) $masterBarang->is_aktif) : (int) $masterBarang->is_aktif) === '0')>Nonaktif
                                                                                </option>
                                                                            </select>
                                                                        </div>

                                                                        @if ($isSuperAdminMasterActor ?? false)
                                                                            <div class="form-group form-group-full">
                                                                                <span class="form-label">Lingkup / Akses
                                                                                    Unit Bisnis <span
                                                                                        aria-hidden="true">*</span></span>
                                                                                @php
                                                                                    $editUnitIds = $isEditFormError
                                                                                        ? array_map(
                                                                                            'intval',
                                                                                            (array) old(
                                                                                                'unit_bisnis_ids',
                                                                                                [],
                                                                                            ),
                                                                                        )
                                                                                        : $assignedUnitIds;
                                                                                @endphp
                                                                                <div class="md-unit-checkbox-grid">
                                                                                    @foreach ($unitBisnisList as $ub)
                                                                                        <label
                                                                                            class="md-unit-checkbox-pill">
                                                                                            <input type="checkbox"
                                                                                                name="unit_bisnis_ids[]"
                                                                                                value="{{ $ub->id }}"
                                                                                                @checked(in_array((int) $ub->id, $editUnitIds, true))>
                                                                                            <span>{{ $ub->nama }}</span>
                                                                                        </label>
                                                                                    @endforeach
                                                                                </div>
                                                                                @if ($isEditFormError)
                                                                                    @error('unit_bisnis_ids')
                                                                                        <span class="form-error"
                                                                                            role="alert">{{ $message }}</span>
                                                                                    @enderror
                                                                                @endif
                                                                            </div>
                                                                        @endif
                                                                        <div class="form-group form-group-full">
                                                                            <label
                                                                                for="edit-deskripsi-{{ $masterBarang->id }}"
                                                                                class="form-label">Deskripsi</label>
                                                                            <textarea id="edit-deskripsi-{{ $masterBarang->id }}" name="deskripsi" class="form-control" rows="3">{{ $isEditFormError ? old('deskripsi', $masterBarang->deskripsi) : $masterBarang->deskripsi }}</textarea>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </form>

                                                            <footer class="modal-footer master-barang-modal-footer">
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
                                                    Tidak ada barang yang cocok dengan pencarian atau filter ini. Coba
                                                    ubah kata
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
                                    <input type="hidden" name="kategori_id"
                                        value="{{ $filters['kategori_id'] ?? '' }}">
                                    <input type="hidden" name="satuan_id"
                                        value="{{ $filters['satuan_id'] ?? '' }}">
                                    <input type="hidden" name="status" value="{{ $filters['status'] ?? '' }}">
                                    <input type="hidden" name="registrasi"
                                        value="{{ $filters['registrasi'] ?? 'semua' }}">
                                    <label for="catalog-per-page">Baris:</label>
                                    <select id="catalog-per-page" name="per_page" class="form-control"
                                        @change="$el.form.requestSubmit()">
                                        @foreach ([8, 15, 25, 50] as $pageSize)
                                            <option value="{{ $pageSize }}" @selected($filters['per_page'] === $pageSize)>
                                                {{ $pageSize }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="btn btn-outline btn-sm">Terapkan</button>
                                </form>
                                @include('master-data._mobile-pager', ['paginator' => $masterBarangs])
                            </div>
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
                        <form action="{{ route('master.barang.store') }}" method="POST">
                            @csrf
                            <input type="hidden" name="_modal" value="create">
                            @if ($activeBarangView === 'add')
                                <input type="hidden" name="return_to_add" value="1">
                            @endif
                            <div class="modal-body">
                                <div class="master-barang-form-grid">
                                    <div class="form-group">
                                        <label for="new-kode" class="form-label">Kode Barang <span
                                                aria-hidden="true">*</span></label>
                                        <input id="new-kode" name="kode" class="form-control"
                                            value="{{ $errors->any() && old('_modal') === 'create' ? old('kode') : '' }}"
                                            maxlength="50" required>
                                        @if ($errors->any() && old('_modal') === 'create')
                                            @error('kode')
                                                <span class="form-error" role="alert">{{ $message }}</span>
                                            @enderror
                                        @endif
                                    </div>
                                    <div class="form-group">
                                        <label for="new-nama" class="form-label">Nama Barang <span
                                                aria-hidden="true">*</span></label>
                                        <input id="new-nama" name="nama" class="form-control"
                                            value="{{ $errors->any() && old('_modal') === 'create' ? old('nama') : '' }}"
                                            maxlength="255" required>
                                        @if ($errors->any() && old('_modal') === 'create')
                                            @error('nama')
                                                <span class="form-error" role="alert">{{ $message }}</span>
                                            @enderror
                                        @endif
                                    </div>
                                    <div class="form-group">
                                        <label for="new-kategori" class="form-label">Kategori <span
                                                aria-hidden="true">*</span></label>
                                        <select id="new-kategori" name="kategori_id" class="form-control" required>
                                            <option value="">Pilih kategori</option>
                                            @foreach ($kategoriList as $kategori)
                                                <option value="{{ $kategori->getKey() }}" @selected($errors->any() && old('_modal') === 'create' && old('kategori_id') == $kategori->getKey())>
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
                                                <option value="{{ $satuan->getKey() }}" @selected($errors->any() && old('_modal') === 'create' && old('satuan_id') == $satuan->getKey())>
                                                    {{ $satuan->nama }}</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    @if ($isSuperAdminMasterActor ?? false)
                                        <div class="form-group form-group-full">
                                            <span class="form-label">Lingkup / Akses Unit Bisnis <span
                                                    aria-hidden="true">*</span></span>
                                            @php
                                                $createUnitIds =
                                                    $errors->any() && old('_modal') === 'create'
                                                        ? array_map('intval', (array) old('unit_bisnis_ids', []))
                                                        : [];
                                            @endphp
                                            <div class="md-unit-checkbox-grid">
                                                @foreach ($unitBisnisList as $ub)
                                                    <label class="md-unit-checkbox-pill">
                                                        <input type="checkbox" name="unit_bisnis_ids[]"
                                                            value="{{ $ub->id }}" @checked(in_array((int) $ub->id, $createUnitIds, true))>
                                                        <span>{{ $ub->nama }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                            @if ($errors->any() && old('_modal') === 'create')
                                                @error('unit_bisnis_ids')
                                                    <span class="form-error" role="alert">{{ $message }}</span>
                                                @enderror
                                            @endif
                                        </div>
                                    @elseif (!empty($assignedUnitBisnisNames))
                                        <div class="form-group form-group-full">
                                            <span class="form-label">Unit Bisnis</span>
                                            <p class="catalog-summary-note" style="margin: 4px 0 0;">
                                                Otomatis terdaftar ke unit bisnis Anda:
                                                <strong>{{ implode(', ', $assignedUnitBisnisNames) }}</strong>
                                            </p>
                                        </div>
                                    @endif
                                    <div class="form-group form-group-full">
                                        <label for="new-deskripsi" class="form-label">Deskripsi</label>
                                        <textarea id="new-deskripsi" name="deskripsi" class="form-control" rows="3">{{ $errors->any() && old('_modal') === 'create' ? old('deskripsi') : '' }}</textarea>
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
