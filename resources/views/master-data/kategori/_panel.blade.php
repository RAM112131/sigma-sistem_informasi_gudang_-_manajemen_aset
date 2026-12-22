            <section id="master-kategori-panel" aria-labelledby="master-tab-kategori">
                <div class="kategori-info-banner" role="note">
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10" />
                        <path d="M12 16v-4" />
                        <path d="M12 8h.01" />
                    </svg>
                    <span>Kategori adalah pengelompokan katalog global, bukan data stok per gudang.</span>
                </div>

                <x-search.filter-bar :action="route('master.barang.index')" target="#master-kategori-results" :search-value="$filters['search'] ?? ''"
                    placeholder="Cari nama kategori..." aria-label="Cari dan filter kategori" :reset-url="route('master.barang.index', ['tab' => 'kategori'])"
                    :hidden="['tab' => 'kategori']">
                    <label for="kategori-status-filter" class="sr-only">Status</label>
                    <select id="kategori-status-filter" name="status" data-filter-label="Status" aria-label="Status">
                        <option value="">Semua Status</option>
                        <option value="1" @selected(($filters['status'] ?? '') === '1')>Aktif</option>
                        <option value="0" @selected(($filters['status'] ?? '') === '0')>Nonaktif</option>
                    </select>
                </x-search.filter-bar>

                <div id="master-kategori-results">
                    <div class="card" style="padding: 0; overflow: hidden;">
                        <div class="md-card-list" aria-label="Daftar Kategori">
                            @forelse($kategoris as $kategori)
                                @php
                                    $kategoriViewUrl = route('master.barang.index', [
                                        'tab' => 'kategori',
                                        'search' => $filters['search'] ?? null,
                                        'status' => $filters['status'] ?? null,
                                        'kategori_drawer' => $kategori->getKey(),
                                    ]);
                                @endphp
                                <article class="md-card">
                                    <div class="md-card-header">
                                        <div class="md-card-title-wrap">
                                            <h3 class="md-card-title">{{ $kategori->nama }}</h3>
                                            <p class="md-card-subtitle md-card-subtitle--muted">
                                                Diperbarui {{ $kategori->updated_at?->format('d M Y') ?? '—' }}
                                            </p>
                                        </div>
                                        <span
                                            class="badge {{ $kategori->is_aktif ? 'badge-success' : 'kategori-status-inactive' }}">
                                            {{ $kategori->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                        </span>
                                    </div>

                                    @if ($kategori->deskripsi)
                                        <p class="md-card-desc">{{ $kategori->deskripsi }}</p>
                                    @endif

                                    <dl class="md-card-meta" style="margin: 0;">
                                        <div class="md-card-meta-item">
                                            <dt class="md-card-meta-label">Jumlah Barang</dt>
                                            <dd class="md-card-meta-value" style="margin: 0;">
                                                {{ number_format($kategori->master_barangs_count) }} barang
                                            </dd>
                                        </div>
                                        <div class="md-card-meta-item">
                                            <dt class="md-card-meta-label">Status</dt>
                                            <dd class="md-card-meta-value" style="margin: 0;">
                                                {{ $kategori->is_aktif ? 'Dipakai di katalog' : 'Disembunyikan' }}
                                            </dd>
                                        </div>
                                    </dl>

                                    <div class="md-card-actions">
                                        @can('kategori.update')
                                            <button type="button" class="btn btn-outline md-card-primary-action"
                                                @click="modal = 'kategori-edit-{{ $kategori->getKey() }}'">Edit</button>
                                        @else
                                            <a href="{{ $kategoriViewUrl }}"
                                                class="btn btn-outline md-card-primary-action">Lihat Barang</a>
                                        @endcan
                                        <button type="button" class="md-kebab-btn"
                                            aria-label="Aksi lainnya untuk {{ $kategori->nama }}"
                                            @click="openActionSheet({
                                                title: @js($kategori->nama),
                                                subtitle: @js(number_format($kategori->master_barangs_count) . ' barang'),
                                                editModal: @js(auth()->user()?->can('kategori.update') ? 'kategori-edit-' . $kategori->getKey() : null),
                                                viewUrl: @js($kategoriViewUrl),
                                                viewLabel: 'Lihat Barang',
                                                toggleModal: @js(auth()->user()?->can('kategori.update') && $kategori->is_aktif ? 'kategori-toggle-' . $kategori->getKey() : null),
                                                toggleUrl: @js(auth()->user()?->can('kategori.update') && !$kategori->is_aktif ? route('master.kategori.toggle', ['kategori' => $kategori, 'tab' => 'kategori']) : null),
                                                toggleLabel: @js($kategori->is_aktif ? 'Nonaktifkan Kategori' : 'Aktifkan Kategori'),
                                                deleteUrl: @js(auth()->user()?->can('kategori.delete') ? route('master.kategori.destroy', ['kategori' => $kategori, 'tab' => 'kategori']) : null),
                                                deleteTarget: @js($kategori->nama),
                                            })">
                                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"
                                                fill="currentColor">
                                                <circle cx="12" cy="5" r="2" />
                                                <circle cx="12" cy="12" r="2" />
                                                <circle cx="12" cy="19" r="2" />
                                            </svg>
                                        </button>
                                    </div>
                                </article>
                            @empty
                                <div class="kategori-empty-state">
                                    <svg aria-hidden="true" width="38" height="38" viewBox="0 0 24 24"
                                        fill="none" stroke="currentColor" stroke-width="1.6">
                                        <circle cx="11" cy="11" r="7" />
                                        <path d="m20 20-4-4" />
                                        <path d="M8 11h6" />
                                    </svg>
                                    <strong>Tidak ada kategori yang cocok</strong>
                                    <span>Coba kata kunci lain atau tambah kategori baru.</span>
                                    @can('kategori.create')
                                        <button type="button" class="btn btn-primary" @click="modal = 'kategori-create'">+
                                            Tambah Kategori</button>
                                    @endcan
                                </div>
                            @endforelse
                        </div>

                        <div class="table-responsive md-desktop-table">
                            <table class="data-table kategori-table">
                                <thead>
                                    <tr>
                                        <th scope="col" class="catalog-row-number">No</th>
                                        <th scope="col">Nama Kategori</th>
                                        <th scope="col">Deskripsi</th>
                                        <th scope="col" style="text-align: right;">Jumlah Barang</th>
                                        <th scope="col">Status</th>
                                        <th scope="col">Diperbarui</th>
                                        <th scope="col" style="text-align: right;">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($kategoris as $kategori)
                                        <tr>
                                            <td class="catalog-row-number">{{ $kategoris->firstItem() + $loop->index }}
                                            </td>
                                            <td><span class="kategori-name">{{ $kategori->nama }}</span></td>
                                            <td>
                                                @if ($kategori->deskripsi)
                                                    <span class="kategori-description"
                                                        title="{{ $kategori->deskripsi }}">{{ $kategori->deskripsi }}</span>
                                                @else
                                                    <span class="kategori-description">—</span>
                                                @endif
                                            </td>
                                            <td class="kategori-usage-count">
                                                {{ number_format($kategori->master_barangs_count) }} barang</td>
                                            <td>
                                                <span
                                                    class="badge {{ $kategori->is_aktif ? 'badge-success' : 'kategori-status-inactive' }}">
                                                    {{ $kategori->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                                </span>
                                            </td>
                                            <td>{{ $kategori->updated_at?->format('d M Y') ?? '—' }}</td>
                                            <td style="text-align: right;">
                                                <div class="catalog-row-actions">
                                                    @can('kategori.update')
                                                        <button type="button" class="btn btn-outline btn-sm"
                                                            @click="modal = 'kategori-edit-{{ $kategori->getKey() }}'">Edit</button>
                                                    @endcan
                                                    <a href="{{ route('master.barang.index', ['tab' => 'kategori', 'search' => $filters['search'] ?? null, 'status' => $filters['status'] ?? null, 'kategori_drawer' => $kategori->getKey()]) }}"
                                                        class="btn btn-outline btn-sm">Lihat Barang</a>
                                                    @can('kategori.update')
                                                        @if ($kategori->is_aktif)
                                                            <button type="button" class="btn btn-outline btn-sm"
                                                                style="color: var(--status-critical, #e53e3e);"
                                                                @click="modal = 'kategori-toggle-{{ $kategori->getKey() }}'">Nonaktifkan</button>
                                                        @else
                                                            <form
                                                                action="{{ route('master.kategori.toggle', ['kategori' => $kategori, 'tab' => 'kategori']) }}"
                                                                method="POST" style="display: inline;">
                                                                @csrf
                                                                @method('PATCH')
                                                                <button type="submit"
                                                                    class="btn btn-outline btn-sm">Aktifkan</button>
                                                            </form>
                                                        @endif
                                                    @endcan
                                                    @can('kategori.delete')
                                                        <button type="button" class="btn btn-outline btn-sm"
                                                            style="color: var(--status-critical, #e53e3e);"
                                                            @click="deleteModal = true; deleteUrl = @js(route('master.kategori.destroy', ['kategori' => $kategori, 'tab' => 'kategori'])); deleteTarget = @js($kategori->nama)">Hapus</button>
                                                    @endcan
                                                </div>
                                            </td>
                                        </tr>
                                        @can('kategori.update')
                                            <template x-teleport="body">
                                                <div class="modal-backdrop master-barang-modal-scope"
                                                    x-show="modal === 'kategori-edit-{{ $kategori->getKey() }}'" x-cloak
                                                    x-transition @click.self="modal = null">
                                                    <section class="modal-card kategori-modal-card" role="dialog"
                                                        aria-modal="true"
                                                        aria-labelledby="edit-kategori-title-{{ $kategori->getKey() }}">
                                                        <header class="modal-header">
                                                            <h2 id="edit-kategori-title-{{ $kategori->getKey() }}"
                                                                class="modal-title">Edit Kategori</h2>
                                                            <button type="button" class="modal-close"
                                                                aria-label="Tutup dialog edit kategori"
                                                                @click="modal = null">&times;</button>
                                                        </header>
                                                        <form
                                                            action="{{ route('master.kategori.update', ['kategori' => $kategori, 'tab' => 'kategori']) }}"
                                                            method="POST">
                                                            @csrf
                                                            @method('PUT')
                                                            <input type="hidden" name="_modal"
                                                                value="kategori-edit-{{ $kategori->getKey() }}">
                                                            <input type="hidden" name="is_aktif" value="0">
                                                            <div class="modal-body">
                                                                <div class="form-group">
                                                                    <label
                                                                        for="edit-kategori-nama-{{ $kategori->getKey() }}"
                                                                        class="form-label">Nama Kategori <span
                                                                            aria-hidden="true">*</span></label>
                                                                    <input
                                                                        id="edit-kategori-nama-{{ $kategori->getKey() }}"
                                                                        name="nama" class="form-control"
                                                                        value="{{ $errors->any() && old('_modal') === 'kategori-edit-' . $kategori->getKey() ? old('nama', $kategori->nama) : $kategori->nama }}"
                                                                        required maxlength="100">
                                                                    @if ($errors->any() && old('_modal') === 'kategori-edit-' . $kategori->getKey() && $errors->has('nama'))
                                                                        <span class="kategori-field-error"
                                                                            role="alert">{{ $errors->first('nama') }}</span>
                                                                    @endif
                                                                </div>
                                                                <div class="form-group" x-data="{ description: @js($errors->any() && old('_modal') === 'kategori-edit-' . $kategori->getKey() ? old('deskripsi', $kategori->deskripsi ?? '') : $kategori->deskripsi ?? '') }">
                                                                    <label
                                                                        for="edit-kategori-deskripsi-{{ $kategori->getKey() }}"
                                                                        class="form-label">Deskripsi</label>
                                                                    <textarea id="edit-kategori-deskripsi-{{ $kategori->getKey() }}" name="deskripsi" class="form-control"
                                                                        rows="3" maxlength="200" x-model="description"></textarea>
                                                                    <span class="kategori-character-count"><span
                                                                            x-text="description.length">0</span>/200
                                                                        karakter</span>
                                                                    @if ($errors->any() && old('_modal') === 'kategori-edit-' . $kategori->getKey() && $errors->has('deskripsi'))
                                                                        <span class="kategori-field-error"
                                                                            role="alert">{{ $errors->first('deskripsi') }}</span>
                                                                    @endif
                                                                </div>
                                                                <label class="kategori-status-toggle">
                                                                    <input type="checkbox" name="is_aktif" value="1"
                                                                        @checked(
                                                                            $errors->any() && old('_modal') === 'kategori-edit-' . $kategori->getKey()
                                                                                ? old('is_aktif', $kategori->is_aktif)
                                                                                : $kategori->is_aktif)>
                                                                    <span>Status Aktif</span>
                                                                </label>
                                                                <p class="kategori-change-note">Perubahan nama kategori
                                                                    berlaku
                                                                    untuk semua barang dan semua gudang.</p>
                                                            </div>
                                                            <footer class="modal-footer">
                                                                <button type="button" class="btn btn-outline"
                                                                    @click="modal = null">Batal</button>
                                                                <button type="submit" class="btn btn-primary">Simpan
                                                                    Kategori</button>
                                                            </footer>
                                                        </form>
                                                    </section>
                                                </div>
                                            </template>
                                            @if ($kategori->is_aktif)
                                                <template x-teleport="body">
                                                    <div class="modal-backdrop master-barang-modal-scope"
                                                        x-show="modal === 'kategori-toggle-{{ $kategori->getKey() }}'"
                                                        x-cloak x-transition @click.self="modal = null">
                                                        <section class="modal-card kategori-modal-card" role="dialog"
                                                            aria-modal="true"
                                                            aria-labelledby="toggle-kategori-title-{{ $kategori->getKey() }}">
                                                            <header class="modal-header">
                                                                <h2 id="toggle-kategori-title-{{ $kategori->getKey() }}"
                                                                    class="modal-title">Nonaktifkan Kategori</h2>
                                                                <button type="button" class="modal-close"
                                                                    aria-label="Tutup konfirmasi kategori"
                                                                    @click="modal = null">&times;</button>
                                                            </header>
                                                            <div class="modal-body">
                                                                <p style="margin: 0 0 12px;">Kategori
                                                                    “{{ $kategori->nama }}”
                                                                    tidak akan muncul di pilihan barang baru.</p>
                                                                @if ($kategori->active_master_barangs_count > 0)
                                                                    <div class="kategori-deactivate-note">
                                                                        Kategori ini masih dipakai
                                                                        {{ number_format($kategori->active_master_barangs_count) }}
                                                                        barang aktif. Barang yang ada tidak berubah, tetapi
                                                                        kategori
                                                                        tidak bisa dipilih untuk barang baru.
                                                                    </div>
                                                                @else
                                                                    <p class="kategori-field-helper"
                                                                        style="margin-bottom: 0;">
                                                                        Kategori tidak akan muncul di pilihan barang baru.
                                                                    </p>
                                                                @endif
                                                            </div>
                                                            <footer class="modal-footer">
                                                                <button type="button" class="btn btn-outline"
                                                                    @click="modal = null">Batal</button>
                                                                <form
                                                                    action="{{ route('master.kategori.toggle', ['kategori' => $kategori, 'tab' => 'kategori']) }}"
                                                                    method="POST">
                                                                    @csrf
                                                                    @method('PATCH')
                                                                    <button type="submit"
                                                                        class="btn kategori-critical-button">Nonaktifkan</button>
                                                                </form>
                                                            </footer>
                                                        </section>
                                                    </div>
                                                </template>
                                            @endif
                                        @endcan
                                    @empty
                                        <tr>
                                            <td colspan="7">
                                                <div class="kategori-empty-state">
                                                    <svg aria-hidden="true" width="38" height="38"
                                                        viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                                        stroke-width="1.6">
                                                        <circle cx="11" cy="11" r="7" />
                                                        <path d="m20 20-4-4" />
                                                        <path d="M8 11h6" />
                                                    </svg>
                                                    <strong>Tidak ada kategori yang cocok</strong>
                                                    <span>Coba kata kunci lain atau tambah kategori baru.</span>
                                                    @can('kategori.create')
                                                        <button type="button" class="btn btn-primary"
                                                            @click="modal = 'kategori-create'">+ Tambah Kategori</button>
                                                    @endcan
                                                </div>
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <footer class="kategori-results-footer">
                            <span>
                                @if ($kategoris->total() > 0)
                                    Menampilkan
                                    {{ number_format($kategoris->firstItem()) }}–{{ number_format($kategoris->lastItem()) }}
                                    dari {{ number_format($kategoris->total()) }} kategori
                                @else
                                    Menampilkan 0 kategori
                                @endif
                            </span>
                            {{ $kategoris->links() }}
                        </footer>
                    </div>
                </div>

                @can('kategori.create')
                    <div class="modal-backdrop master-barang-modal-scope" x-show="modal === 'kategori-create'" x-cloak
                        x-transition @click.self="modal = null">
                        <section class="modal-card kategori-modal-card" role="dialog" aria-modal="true"
                            aria-labelledby="create-kategori-title">
                            <header class="modal-header">
                                <h2 id="create-kategori-title" class="modal-title">Tambah Kategori</h2>
                                <button type="button" class="modal-close" aria-label="Tutup dialog tambah kategori"
                                    @click="modal = null">&times;</button>
                            </header>
                            <form action="{{ route('master.kategori.store', ['tab' => 'kategori']) }}" method="POST">
                                @csrf
                                <input type="hidden" name="_modal" value="kategori-create">
                                <input type="hidden" name="is_aktif" value="0">
                                <div class="modal-body">
                                    <div class="form-group">
                                        <label for="create-kategori-nama" class="form-label">Nama Kategori <span
                                                aria-hidden="true">*</span></label>
                                        <input id="create-kategori-nama" name="nama" class="form-control"
                                            value="{{ $errors->any() && old('_modal') === 'kategori-create' ? old('nama') : '' }}"
                                            required maxlength="100">
                                        @if ($errors->any() && old('_modal') === 'kategori-create' && $errors->has('nama'))
                                            <span class="kategori-field-error"
                                                role="alert">{{ $errors->first('nama') }}</span>
                                        @endif
                                    </div>
                                    <div class="form-group" x-data="{ description: @js($errors->any() && old('_modal') === 'kategori-create' ? old('deskripsi', '') : '') }">
                                        <label for="create-kategori-deskripsi" class="form-label">Deskripsi</label>
                                        <textarea id="create-kategori-deskripsi" name="deskripsi" class="form-control" rows="3" maxlength="200"
                                            x-model="description"></textarea>
                                        <span class="kategori-character-count"><span
                                                x-text="description.length">0</span>/200
                                            karakter</span>
                                        @if ($errors->any() && old('_modal') === 'kategori-create' && $errors->has('deskripsi'))
                                            <span class="kategori-field-error"
                                                role="alert">{{ $errors->first('deskripsi') }}</span>
                                        @endif
                                    </div>
                                    <label class="kategori-status-toggle">
                                        <input type="checkbox" name="is_aktif" value="1"
                                            @checked(!$errors->any() || old('_modal') !== 'kategori-create' || old('is_aktif'))>
                                        <span>Status Aktif</span>
                                    </label>
                                    <p class="kategori-change-note">Perubahan nama kategori berlaku untuk semua barang dan
                                        semua gudang.</p>
                                </div>
                                <footer class="modal-footer">
                                    <button type="button" class="btn btn-outline" @click="modal = null">Batal</button>
                                    <button type="submit" class="btn btn-primary">Simpan Kategori</button>
                                </footer>
                            </form>
                        </section>
                    </div>
                @endcan

                @if ($categoryDrawer && $categoryBarang)
                    <div class="kategori-drawer-backdrop"
                        @click.self="window.Turbo.visit(@js(route('master.barang.index', ['tab' => 'kategori', 'search' => $filters['search'] ?? null, 'status' => $filters['status'] ?? null])))">
                        <aside class="kategori-drawer" role="dialog" aria-modal="true"
                            aria-labelledby="kategori-drawer-title">
                            <header class="kategori-drawer-header">
                                <div>
                                    <h2 id="kategori-drawer-title">Barang dalam kategori {{ $categoryDrawer->nama }}
                                    </h2>
                                    <span class="kategori-drawer-count">{{ number_format($categoryBarang->total()) }}
                                        barang</span>
                                </div>
                                <a class="kategori-drawer-close"
                                    href="{{ route('master.barang.index', ['tab' => 'kategori', 'search' => $filters['search'] ?? null, 'status' => $filters['status'] ?? null]) }}"
                                    aria-label="Tutup panel barang kategori">&times;</a>
                            </header>
                            <form method="GET" action="{{ route('master.barang.index') }}"
                                class="kategori-drawer-search">
                                <input type="hidden" name="tab" value="kategori">
                                <input type="hidden" name="kategori_drawer"
                                    value="{{ $categoryDrawer->getKey() }}">
                                @if (!empty($filters['search']))
                                    <input type="hidden" name="search" value="{{ $filters['search'] }}">
                                @endif
                                @if (isset($filters['status']))
                                    <input type="hidden" name="status" value="{{ $filters['status'] }}">
                                @endif
                                <div class="form-group">
                                    <label for="kategori-drawer-search" class="form-label">Cari Barang</label>
                                    <div class="catalog-search-field">
                                        <svg aria-hidden="true" class="catalog-search-icon icon-inline"
                                            width="18" height="18" viewBox="0 0 24 24" fill="none"
                                            stroke="currentColor" stroke-width="2">
                                            <circle cx="11" cy="11" r="7" />
                                            <path d="m20 20-4-4" />
                                        </svg>
                                        <input id="kategori-drawer-search" type="search" name="drawer_search"
                                            class="form-control" value="{{ $filters['drawer_search'] ?? '' }}"
                                            placeholder="Cari kode atau nama barang…"
                                            @input.debounce.400ms="$el.form.requestSubmit()">
                                    </div>
                                </div>
                            </form>
                            <div class="kategori-drawer-content">
                                <div class="md-drawer-card-list" aria-label="Daftar barang dalam kategori">
                                    @forelse($categoryBarang as $masterBarang)
                                        <article class="md-drawer-card">
                                            <div class="md-drawer-card-top">
                                                <span class="md-drawer-card-name">{{ $masterBarang->nama }}</span>
                                                <span
                                                    class="badge {{ $masterBarang->is_aktif ? 'badge-success' : 'kategori-status-inactive' }}">
                                                    {{ $masterBarang->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                                </span>
                                            </div>
                                            <div class="md-drawer-card-meta">
                                                <code class="satuan-code">{{ $masterBarang->kode ?: '—' }}</code>
                                                <span>&middot;</span>
                                                <span>{{ $masterBarang->satuan?->nama ?? '—' }}</span>
                                            </div>
                                        </article>
                                    @empty
                                        <div class="md-card-empty">
                                            Tidak ada barang yang cocok dengan pencarian.
                                        </div>
                                    @endforelse
                                </div>

                                <div class="table-responsive md-desktop-table">
                                    <table class="data-table kategori-drawer-table">
                                        <thead>
                                            <tr>
                                                <th scope="col">Kode</th>
                                                <th scope="col">Nama Barang</th>
                                                <th scope="col">Satuan</th>
                                                <th scope="col">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($categoryBarang as $masterBarang)
                                                <tr>
                                                    <td><code
                                                            class="satuan-code">{{ $masterBarang->kode ?: '—' }}</code>
                                                    </td>
                                                    <td>{{ $masterBarang->nama }}</td>
                                                    <td>{{ $masterBarang->satuan?->nama ?? '—' }}</td>
                                                    <td>
                                                        <span
                                                            class="badge {{ $masterBarang->is_aktif ? 'badge-success' : 'kategori-status-inactive' }}">
                                                            {{ $masterBarang->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                                        </span>
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="4"
                                                        style="padding: 26px 12px; color: var(--text-muted); text-align: center;">
                                                        Tidak ada barang yang cocok dengan pencarian.
                                                    </td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <footer class="kategori-drawer-footer">
                                <a class="kategori-drawer-link"
                                    href="{{ route('master.barang.index', ['tab' => 'barang', 'kategori_id' => $categoryDrawer->getKey()]) }}">Buka
                                    di Master Barang</a>
                                {{ $categoryBarang->links() }}
                                <a href="{{ route('master.barang.index', ['tab' => 'kategori', 'search' => $filters['search'] ?? null, 'status' => $filters['status'] ?? null]) }}"
                                    class="btn btn-outline">Tutup</a>
                            </footer>
                        </aside>
                    </div>
                @endif
            </section>
