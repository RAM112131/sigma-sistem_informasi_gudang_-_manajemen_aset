<section class="catalog-section" aria-label="Master data supplier">
    <x-search.filter-bar :action="route('master.barang.index')" target="#master-supplier-results" :search-value="$filters['search'] ?? ''"
        placeholder="Cari nama, telepon, email, atau alamat supplier..." aria-label="Cari dan filter supplier"
        :reset-url="route('master.barang.index', ['tab' => 'supplier'])" :hidden="['tab' => 'supplier']">
        <label for="supplier-status-filter" class="sr-only">Status</label>
        <select id="supplier-status-filter" name="status" data-filter-label="Status" aria-label="Status">
            <option value="">Semua status</option>
            <option value="1" @selected(($filters['status'] ?? '') === '1')>Aktif</option>
            <option value="0" @selected(($filters['status'] ?? '') === '0')>Nonaktif</option>
        </select>
    </x-search.filter-bar>

    <div id="master-supplier-results">
        <div class="card" style="padding: 0; overflow: hidden;">
            <div class="md-card-list" aria-label="Daftar Supplier">
                @forelse ($suppliers as $supplier)
                    <article class="md-card">
                        <div class="md-card-header">
                            <div class="md-card-title-wrap">
                                <h3 class="md-card-title">{{ $supplier->nama }}</h3>
                            </div>
                            <span class="status-badge {{ $supplier->is_aktif ? 'status-active' : 'status-inactive' }}">
                                {{ $supplier->is_aktif ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </div>

                        @if ($supplier->telepon || $supplier->email || $supplier->alamat)
                            <dl class="md-card-meta" style="margin: 0;">
                                @if ($supplier->telepon)
                                    <div class="md-card-meta-item">
                                        <dt class="md-card-meta-label">Telepon</dt>
                                        <dd class="md-card-meta-value" style="margin: 0;">
                                            <a class="md-card-meta-link"
                                                href="tel:{{ preg_replace('/[^0-9+]/', '', $supplier->telepon) }}">{{ $supplier->telepon }}</a>
                                        </dd>
                                    </div>
                                @endif
                                @if ($supplier->email)
                                    <div class="md-card-meta-item">
                                        <dt class="md-card-meta-label">Email</dt>
                                        <dd class="md-card-meta-value" style="margin: 0;">
                                            <a class="md-card-meta-link"
                                                href="mailto:{{ $supplier->email }}">{{ $supplier->email }}</a>
                                        </dd>
                                    </div>
                                @endif
                                @if ($supplier->alamat)
                                    <div class="md-card-meta-item md-card-meta-item--full">
                                        <dt class="md-card-meta-label">Alamat</dt>
                                        <dd class="md-card-meta-value" style="margin: 0; font-weight: 500;">
                                            {{ $supplier->alamat }}
                                        </dd>
                                    </div>
                                @endif
                            </dl>
                        @endif

                        @if ($canUpdateSupplier || $canDeleteSupplier)
                            <div class="md-card-actions">
                                @if ($canUpdateSupplier)
                                    <button type="button" class="btn btn-outline md-card-primary-action"
                                        @click="modal = 'supplier-edit-{{ $supplier->id_supplier }}'">Edit</button>
                                @endif
                                <button type="button" class="md-kebab-btn"
                                    aria-label="Aksi lainnya untuk {{ $supplier->nama }}"
                                    @click="openActionSheet({
                                        title: @js($supplier->nama),
                                        subtitle: @js($supplier->telepon ?: ($supplier->email ?: null)),
                                        editModal: @js($canUpdateSupplier ? 'supplier-edit-' . $supplier->id_supplier : null),
                                        toggleUrl: @js($canUpdateSupplier ? route('master.supplier.toggle', $supplier) : null),
                                        toggleLabel: @js($supplier->is_aktif ? 'Nonaktifkan Supplier' : 'Aktifkan Supplier'),
                                        deleteUrl: @js($canDeleteSupplier ? route('master.supplier.destroy', $supplier) : null),
                                        deleteTarget: @js($supplier->nama),
                                    })">
                                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"
                                        fill="currentColor">
                                        <circle cx="12" cy="5" r="2" />
                                        <circle cx="12" cy="12" r="2" />
                                        <circle cx="12" cy="19" r="2" />
                                    </svg>
                                </button>
                            </div>
                        @endif
                    </article>
                @empty
                    <div class="md-card-empty">
                        Belum ada data supplier.
                    </div>
                @endforelse
            </div>

            <div class="table-responsive md-desktop-table">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th class="catalog-row-number">No</th>
                            <th>Nama Supplier</th>
                            <th>Telepon</th>
                            <th>Email</th>
                            <th>Alamat</th>
                            <th>Status</th>
                            @if ($canUpdateSupplier || $canDeleteSupplier)
                                <th>Aksi</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($suppliers as $supplier)
                            <tr>
                                <td class="catalog-row-number">{{ $suppliers->firstItem() + $loop->index }}</td>
                                <td><strong>{{ $supplier->nama }}</strong></td>
                                <td>{{ $supplier->telepon ?: '—' }}</td>
                                <td>{{ $supplier->email ?: '—' }}</td>
                                <td>{{ $supplier->alamat ?: '—' }}</td>
                                <td>
                                    <span
                                        class="status-badge {{ $supplier->is_aktif ? 'status-active' : 'status-inactive' }}">
                                        {{ $supplier->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                @if ($canUpdateSupplier || $canDeleteSupplier)
                                    <td>
                                        <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                            @if ($canUpdateSupplier)
                                                <button type="button" class="btn btn-outline btn-sm"
                                                    @click="modal = 'supplier-edit-{{ $supplier->id_supplier }}'">Edit</button>
                                                <form action="{{ route('master.supplier.toggle', $supplier) }}"
                                                    method="POST" style="display:inline;">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="btn btn-outline btn-sm">
                                                        {{ $supplier->is_aktif ? 'Nonaktifkan' : 'Aktifkan' }}
                                                    </button>
                                                </form>
                                            @endif
                                            @if ($canDeleteSupplier)
                                                <button type="button" class="btn btn-danger btn-sm"
                                                    @click="deleteModal = true; deleteUrl = @js(route('master.supplier.destroy', $supplier)); deleteTarget = @js($supplier->nama)">Hapus</button>
                                            @endif
                                        </div>
                                    </td>
                                @endif
                            </tr>

                            @if ($canUpdateSupplier)
                                <template x-teleport="body">
                                    <div class="modal-backdrop master-barang-modal-scope"
                                        x-show="modal === 'supplier-edit-{{ $supplier->id_supplier }}'" x-cloak
                                        x-transition @click.self="modal = null">
                                        <section class="modal-card" role="dialog" aria-modal="true"
                                            aria-labelledby="edit-supplier-title-{{ $supplier->id_supplier }}"
                                            style="max-width: 540px; width: 100%;">
                                            <header class="modal-header">
                                                <h2 id="edit-supplier-title-{{ $supplier->id_supplier }}"
                                                    class="modal-title">
                                                    Edit
                                                    Supplier</h2>
                                                <button type="button" class="modal-close" aria-label="Tutup dialog"
                                                    @click="modal = null">&times;</button>
                                            </header>
                                            @php
                                                $editSupplierModalKey = 'supplier-edit-' . $supplier->id_supplier;
                                                $isEditSupplierError =
                                                    $errors->any() && old('_modal') === $editSupplierModalKey;
                                            @endphp
                                            <form action="{{ route('master.supplier.update', $supplier) }}"
                                                method="POST">
                                                @csrf
                                                @method('PUT')
                                                <input type="hidden" name="_modal"
                                                    value="{{ $editSupplierModalKey }}">
                                                <div class="modal-body">
                                                    <div class="master-form-grid">
                                                        <div class="form-group master-form-full">
                                                            <label class="form-label"
                                                                for="edit-supplier-nama-{{ $supplier->id_supplier }}">Nama
                                                                Supplier <span aria-hidden="true">*</span></label>
                                                            <input
                                                                id="edit-supplier-nama-{{ $supplier->id_supplier }}"
                                                                name="nama" class="form-control"
                                                                value="{{ $isEditSupplierError ? old('nama', $supplier->nama) : $supplier->nama }}"
                                                                maxlength="180" required>
                                                            @if ($isEditSupplierError)
                                                                @error('nama')
                                                                    <span class="form-error"
                                                                        role="alert">{{ $message }}</span>
                                                                @enderror
                                                            @endif
                                                        </div>
                                                        <div class="form-group">
                                                            <label class="form-label"
                                                                for="edit-supplier-telepon-{{ $supplier->id_supplier }}">Telepon</label>
                                                            <input
                                                                id="edit-supplier-telepon-{{ $supplier->id_supplier }}"
                                                                type="tel" inputmode="tel" name="telepon"
                                                                class="form-control"
                                                                value="{{ $isEditSupplierError ? old('telepon', $supplier->telepon) : $supplier->telepon }}"
                                                                maxlength="40">
                                                            @if ($isEditSupplierError)
                                                                @error('telepon')
                                                                    <span class="form-error"
                                                                        role="alert">{{ $message }}</span>
                                                                @enderror
                                                            @endif
                                                        </div>
                                                        <div class="form-group">
                                                            <label class="form-label"
                                                                for="edit-supplier-email-{{ $supplier->id_supplier }}">Email</label>
                                                            <input
                                                                id="edit-supplier-email-{{ $supplier->id_supplier }}"
                                                                type="email" autocomplete="email" name="email"
                                                                class="form-control"
                                                                value="{{ $isEditSupplierError ? old('email', $supplier->email) : $supplier->email }}"
                                                                maxlength="150">
                                                            @if ($isEditSupplierError)
                                                                @error('email')
                                                                    <span class="form-error"
                                                                        role="alert">{{ $message }}</span>
                                                                @enderror
                                                            @endif
                                                        </div>
                                                        <div class="form-group master-form-full">
                                                            <label class="form-label"
                                                                for="edit-supplier-alamat-{{ $supplier->id_supplier }}">Alamat</label>
                                                            <textarea id="edit-supplier-alamat-{{ $supplier->id_supplier }}" name="alamat" class="form-control" rows="2"
                                                                maxlength="1000">{{ $isEditSupplierError ? old('alamat', $supplier->alamat) : $supplier->alamat }}</textarea>
                                                            @if ($isEditSupplierError)
                                                                @error('alamat')
                                                                    <span class="form-error"
                                                                        role="alert">{{ $message }}</span>
                                                                @enderror
                                                            @endif
                                                        </div>
                                                    </div>
                                                </div>
                                                <footer class="modal-footer">
                                                    <button type="button" class="btn btn-outline"
                                                        @click="modal = null">Batal</button>
                                                    <button type="submit" class="btn btn-primary">Simpan
                                                        Perubahan</button>
                                                </footer>
                                            </form>
                                        </section>
                                    </div>
                                </template>
                            @endif
                        @empty
                            <tr>
                                <td colspan="{{ $canUpdateSupplier || $canDeleteSupplier ? 7 : 6 }}"
                                    style="text-align: center; padding: 32px 16px; color: var(--text-muted);">
                                    Belum ada data supplier.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <footer class="catalog-results-footer">
                <span class="catalog-results-summary">
                    @if ($suppliers->total() > 0)
                        Menampilkan
                        {{ number_format($suppliers->firstItem()) }}–{{ number_format($suppliers->lastItem()) }}
                        dari {{ number_format($suppliers->total()) }} supplier
                    @else
                        Menampilkan 0 supplier
                    @endif
                </span>
                {{ $suppliers->links() }}
            </footer>
        </div>
    </div>

    @if ($canCreateSupplier)
        <template x-teleport="body">
            <div class="modal-backdrop master-barang-modal-scope" x-show="modal === 'supplier-create'" x-cloak
                x-transition @click.self="modal = null">
                <section class="modal-card" role="dialog" aria-modal="true" aria-labelledby="create-supplier-title"
                    style="max-width: 540px; width: 100%;">
                    <header class="modal-header">
                        <h2 id="create-supplier-title" class="modal-title">Tambah Supplier</h2>
                        <button type="button" class="modal-close" aria-label="Tutup dialog"
                            @click="modal = null">&times;</button>
                    </header>
                    <form action="{{ route('master.supplier.store') }}" method="POST">
                        @csrf
                        <input type="hidden" name="_modal" value="supplier-create">
                        <div class="modal-body">
                            @php
                                $isCreateSupplierError = $errors->any() && old('_modal') === 'supplier-create';
                            @endphp
                            <div class="master-form-grid">
                                <div class="form-group master-form-full">
                                    <label class="form-label" for="create-supplier-nama">Nama Supplier <span
                                            aria-hidden="true">*</span></label>
                                    <input id="create-supplier-nama" name="nama" class="form-control"
                                        value="{{ $isCreateSupplierError ? old('nama') : '' }}" maxlength="180"
                                        required>
                                    @if ($isCreateSupplierError)
                                        @error('nama')
                                            <span class="form-error" role="alert">{{ $message }}</span>
                                        @enderror
                                    @endif
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="create-supplier-telepon">Telepon</label>
                                    <input id="create-supplier-telepon" type="tel" inputmode="tel"
                                        name="telepon" class="form-control"
                                        value="{{ $isCreateSupplierError ? old('telepon') : '' }}" maxlength="40">
                                    @if ($isCreateSupplierError)
                                        @error('telepon')
                                            <span class="form-error" role="alert">{{ $message }}</span>
                                        @enderror
                                    @endif
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="create-supplier-email">Email</label>
                                    <input id="create-supplier-email" type="email" autocomplete="email"
                                        name="email" class="form-control"
                                        value="{{ $isCreateSupplierError ? old('email') : '' }}" maxlength="150">
                                    @if ($isCreateSupplierError)
                                        @error('email')
                                            <span class="form-error" role="alert">{{ $message }}</span>
                                        @enderror
                                    @endif
                                </div>
                                <div class="form-group master-form-full">
                                    <label class="form-label" for="create-supplier-alamat">Alamat</label>
                                    <textarea id="create-supplier-alamat" name="alamat" class="form-control" rows="2" maxlength="1000">{{ $isCreateSupplierError ? old('alamat') : '' }}</textarea>
                                    @if ($isCreateSupplierError)
                                        @error('alamat')
                                            <span class="form-error" role="alert">{{ $message }}</span>
                                        @enderror
                                    @endif
                                </div>
                            </div>
                        </div>
                        <footer class="modal-footer">
                            <button type="button" class="btn btn-outline" @click="modal = null">Batal</button>
                            <button type="submit" class="btn btn-primary">Simpan Supplier</button>
                        </footer>
                    </form>
                </section>
            </div>
        </template>
    @endif
</section>
