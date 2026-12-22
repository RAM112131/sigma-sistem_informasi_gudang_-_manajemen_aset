            <section id="master-satuan-panel" class="master-satuan-panel" aria-labelledby="master-tab-satuan">
                <div class="satuan-info-banner" role="note">
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10" />
                        <path d="M12 16v-4" />
                        <path d="M12 8h.01" />
                    </svg>
                    <span>Satuan bersifat global, dipakai semua gudang, dan dapat ditambah kapan pun.</span>
                </div>

                <x-search.filter-bar :action="route('master.barang.index')" target="#master-satuan-results" :search-value="$filters['search'] ?? ''"
                    placeholder="Cari satuan atau nama panjang..." aria-label="Cari dan filter satuan" :reset-url="route('master.barang.index', ['tab' => 'satuan'])"
                    :hidden="['tab' => 'satuan', 'per_page' => '20']">
                    <label for="satuan-status-filter" class="sr-only">Status</label>
                    <select id="satuan-status-filter" name="status" data-filter-label="Status" aria-label="Status">
                        <option value="">Semua Status</option>
                        <option value="1" @selected(($filters['status'] ?? '') === '1')>Aktif</option>
                        <option value="0" @selected(($filters['status'] ?? '') === '0')>Nonaktif</option>
                    </select>
                </x-search.filter-bar>

                <div id="master-satuan-results">
                    <div class="card" style="padding: 0; overflow: visible;">
                        <div class="md-card-list" aria-label="Daftar Satuan">
                            @forelse($satuans as $satuan)
                                @php
                                    $editSatuanModalKey = 'satuan-edit-' . $satuan->getKey();
                                    $toggleSatuanModalKey = 'satuan-toggle-' . $satuan->getKey();
                                @endphp
                                <article class="md-card">
                                    <div class="md-card-header">
                                        <div class="md-card-title-wrap">
                                            <h3 class="md-card-title">{{ $satuan->nama }}</h3>
                                            <p class="md-card-subtitle md-card-subtitle--muted">
                                                {{ $satuan->nama_panjang }}
                                            </p>
                                        </div>
                                        <span
                                            class="badge {{ $satuan->is_aktif ? 'badge-success' : 'satuan-status-inactive' }}">
                                            {{ $satuan->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                        </span>
                                    </div>

                                    <dl class="md-card-meta" style="margin: 0;">
                                        <div class="md-card-meta-item">
                                            <dt class="md-card-meta-label">Dipakai oleh</dt>
                                            <dd class="md-card-meta-value" style="margin: 0;">
                                                {{ number_format($satuan->master_barangs_count) }} barang
                                            </dd>
                                        </div>
                                        <div class="md-card-meta-item">
                                            <dt class="md-card-meta-label">Dibuat</dt>
                                            <dd class="md-card-meta-value" style="margin: 0;">
                                                {{ $satuan->created_at?->format('d M Y') ?? '—' }}
                                            </dd>
                                        </div>
                                    </dl>

                                    @canany(['satuan.update', 'satuan.delete'])
                                        <div class="md-card-actions">
                                            @can('satuan.update')
                                                <button type="button" class="btn btn-outline md-card-primary-action"
                                                    @click="modal = '{{ $editSatuanModalKey }}'">Edit</button>
                                            @endcan
                                            <button type="button" class="md-kebab-btn"
                                                aria-label="Aksi lainnya untuk {{ $satuan->nama }}"
                                                @click="openActionSheet({
                                                    title: @js($satuan->nama),
                                                    subtitle: @js($satuan->nama_panjang . ' · ' . number_format($satuan->master_barangs_count) . ' barang'),
                                                    editModal: @js(auth()->user()?->can('satuan.update') ? $editSatuanModalKey : null),
                                                    toggleModal: @js(auth()->user()?->can('satuan.update') && $satuan->is_aktif ? $toggleSatuanModalKey : null),
                                                    toggleUrl: @js(auth()->user()?->can('satuan.update') && !$satuan->is_aktif ? route('master.satuan.toggle', ['satuan' => $satuan, 'tab' => 'satuan']) : null),
                                                    toggleLabel: @js($satuan->is_aktif ? 'Nonaktifkan Satuan' : 'Aktifkan Satuan'),
                                                    deleteUrl: @js(auth()->user()?->can('satuan.delete') ? route('master.satuan.destroy', ['satuan' => $satuan, 'tab' => 'satuan']) : null),
                                                    deleteTarget: @js($satuan->nama),
                                                })">
                                                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"
                                                    fill="currentColor">
                                                    <circle cx="12" cy="5" r="2" />
                                                    <circle cx="12" cy="12" r="2" />
                                                    <circle cx="12" cy="19" r="2" />
                                                </svg>
                                            </button>
                                        </div>
                                    @endcanany
                                </article>
                            @empty
                                <div class="md-card-empty">
                                    @if (($filters['search'] ?? '') !== '' || ($filters['status'] ?? '') !== '')
                                        Tidak ada satuan yang sesuai dengan pencarian atau filter.
                                    @else
                                        Belum ada data satuan barang.
                                    @endif
                                </div>
                            @endforelse
                        </div>

                        <div class="table-responsive md-desktop-table">
                            <table class="data-table satuan-table">
                                <thead>
                                    <tr>
                                        <th scope="col" class="catalog-row-number">No</th>
                                        <th scope="col">Satuan</th>
                                        <th scope="col">Nama Panjang</th>
                                        <th scope="col" style="text-align: right;">Dipakai oleh</th>
                                        <th scope="col">Status</th>
                                        <th scope="col">Dibuat</th>
                                        @canany(['satuan.update', 'satuan.delete'])
                                            <th scope="col" style="text-align: right;">Aksi</th>
                                        @endcanany
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($satuans as $satuan)
                                        @php
                                            $editSatuanModalKey = 'satuan-edit-' . $satuan->getKey();
                                            $isEditSatuanError =
                                                $errors->any() && old('_modal') === $editSatuanModalKey;
                                            $toggleSatuanModalKey = 'satuan-toggle-' . $satuan->getKey();
                                            $hasMasterBarangUsage = $satuan->master_barangs_count > 0;
                                        @endphp
                                        <tr>
                                            <td class="catalog-row-number">{{ $satuans->firstItem() + $loop->index }}
                                            </td>
                                            <td style="font-weight: 700;">{{ $satuan->nama }}</td>
                                            <td>{{ $satuan->nama_panjang }}</td>
                                            <td class="satuan-usage-count">
                                                {{ number_format($satuan->master_barangs_count) }}
                                                barang</td>
                                            <td><span
                                                    class="badge {{ $satuan->is_aktif ? 'badge-success' : 'satuan-status-inactive' }}">{{ $satuan->is_aktif ? 'Aktif' : 'Nonaktif' }}</span>
                                            </td>
                                            <td>{{ $satuan->created_at?->format('d M Y') ?? '—' }}</td>
                                            @canany(['satuan.update', 'satuan.delete'])
                                                <td style="text-align: right;">
                                                    <div class="catalog-row-actions">
                                                        @can('satuan.update')
                                                            <button type="button" class="btn btn-outline btn-sm"
                                                                @click="modal = '{{ $editSatuanModalKey }}'">Edit</button>
                                                            @if ($satuan->is_aktif)
                                                                <button type="button" class="btn btn-outline btn-sm"
                                                                    style="color: var(--status-critical, #e53e3e);"
                                                                    @click="modal = '{{ $toggleSatuanModalKey }}'">Nonaktifkan</button>
                                                            @else
                                                                <form
                                                                    action="{{ route('master.satuan.toggle', ['satuan' => $satuan, 'tab' => 'satuan']) }}"
                                                                    method="POST" style="display: inline;">
                                                                    @csrf
                                                                    @method('PATCH')
                                                                    <button type="submit"
                                                                        class="btn btn-outline btn-sm">Aktifkan</button>
                                                                </form>
                                                            @endif
                                                        @endcan
                                                        @can('satuan.delete')
                                                            <button type="button" class="btn btn-outline btn-sm"
                                                                style="color: var(--status-critical, #e53e3e);"
                                                                @click="deleteModal = true; deleteUrl = @js(route('master.satuan.destroy', ['satuan' => $satuan, 'tab' => 'satuan'])); deleteTarget = @js($satuan->nama)">Hapus</button>
                                                        @endcan
                                                    </div>
                                                </td>
                                            @endcanany
                                        </tr>
                                        @can('satuan.update')
                                            <template x-teleport="body">
                                                <div class="modal-backdrop master-barang-modal-scope"
                                                    x-show="modal === '{{ $editSatuanModalKey }}'" x-cloak x-transition
                                                    @click.self="modal = null">
                                                    <section class="modal-card satuan-modal-card" role="dialog"
                                                        aria-modal="true"
                                                        aria-labelledby="edit-satuan-title-{{ $satuan->getKey() }}">
                                                        <header class="modal-header">
                                                            <h2 id="edit-satuan-title-{{ $satuan->getKey() }}"
                                                                class="modal-title">
                                                                Edit Satuan</h2>
                                                            <button type="button" class="modal-close"
                                                                aria-label="Tutup dialog edit satuan"
                                                                @click="modal = null">&times;</button>
                                                        </header>
                                                        <form
                                                            action="{{ route('master.satuan.update', ['satuan' => $satuan, 'tab' => 'satuan']) }}"
                                                            method="POST">
                                                            @csrf
                                                            @method('PUT')
                                                            <input type="hidden" name="_modal"
                                                                value="{{ $editSatuanModalKey }}">
                                                            <div class="modal-body">
                                                                <div class="form-group">
                                                                    <label for="edit-satuan-nama-{{ $satuan->getKey() }}"
                                                                        class="form-label">Satuan <span
                                                                            aria-hidden="true">*</span></label>
                                                                    <input id="edit-satuan-nama-{{ $satuan->getKey() }}"
                                                                        name="nama" class="form-control"
                                                                        value="{{ $isEditSatuanError ? old('nama', $satuan->nama) : $satuan->nama }}"
                                                                        required maxlength="30"
                                                                        @if ($isEditSatuanError && $errors->has('nama')) aria-invalid="true" @endif>
                                                                    <small class="satuan-field-helper">Gunakan nama
                                                                        panjang baku, misalnya “Buah” atau “Liter”.</small>
                                                                    @if ($isEditSatuanError)
                                                                        @error('nama')
                                                                            <small
                                                                                class="satuan-field-error">{{ $message }}</small>
                                                                        @enderror
                                                                    @endif
                                                                </div>
                                                                <div class="form-group">
                                                                    <label
                                                                        for="edit-satuan-nama-panjang-{{ $satuan->getKey() }}"
                                                                        class="form-label">Nama Panjang <span
                                                                            aria-hidden="true">*</span></label>
                                                                    <input
                                                                        id="edit-satuan-nama-panjang-{{ $satuan->getKey() }}"
                                                                        name="nama_panjang" class="form-control"
                                                                        value="{{ $isEditSatuanError ? old('nama_panjang', $satuan->nama_panjang) : $satuan->nama_panjang }}"
                                                                        required maxlength="50"
                                                                        @if ($isEditSatuanError && $errors->has('nama_panjang')) aria-invalid="true" @endif>
                                                                    <small class="satuan-field-helper">Nama panjang baku
                                                                        seperti “Kilogram” atau “Buah”.</small>
                                                                    @if ($isEditSatuanError)
                                                                        @error('nama_panjang')
                                                                            <small
                                                                                class="satuan-field-error">{{ $message }}</small>
                                                                        @enderror
                                                                    @endif
                                                                </div>
                                                                <div class="form-group">
                                                                    <input type="hidden" name="is_aktif" value="0">
                                                                    <label class="satuan-status-toggle"
                                                                        for="edit-satuan-aktif-{{ $satuan->getKey() }}">
                                                                        <input
                                                                            id="edit-satuan-aktif-{{ $satuan->getKey() }}"
                                                                            type="checkbox" name="is_aktif"
                                                                            value="1" @checked($isEditSatuanError ? old('is_aktif', $satuan->is_aktif) == '1' : $satuan->is_aktif)>
                                                                        Status Aktif
                                                                    </label>
                                                                </div>
                                                            </div>
                                                            <footer class="modal-footer">
                                                                <button type="button" class="btn btn-outline"
                                                                    @click="modal = null">Batal</button>
                                                                <button type="submit" class="btn btn-primary">Simpan
                                                                    Satuan</button>
                                                            </footer>
                                                        </form>
                                                    </section>
                                                </div>
                                            </template>
                                        @endcan
                                        @can('satuan.update')
                                            @if ($satuan->is_aktif)
                                                <template x-teleport="body">
                                                    <div class="modal-backdrop master-barang-modal-scope"
                                                        x-show="modal === '{{ $toggleSatuanModalKey }}'" x-cloak
                                                        x-transition @click.self="modal = null">
                                                        <section class="modal-card satuan-modal-card" role="dialog"
                                                            aria-modal="true"
                                                            aria-labelledby="deactivate-satuan-title-{{ $satuan->getKey() }}">
                                                            <header class="modal-header">
                                                                <h2 id="deactivate-satuan-title-{{ $satuan->getKey() }}"
                                                                    class="modal-title">Nonaktifkan Satuan</h2>
                                                                <button type="button" class="modal-close"
                                                                    aria-label="Tutup dialog nonaktifkan satuan"
                                                                    @click="modal = null">&times;</button>
                                                            </header>
                                                            <div class="modal-body">
                                                                <p>Satuan '{{ $satuan->nama }}' tidak akan muncul di
                                                                    pilihan
                                                                    barang baru. Barang yang sudah memakainya tetap aman.
                                                                </p>
                                                                @if ($hasMasterBarangUsage)
                                                                    <div class="satuan-deactivate-note" role="note">
                                                                        Dipakai oleh
                                                                        {{ number_format($satuan->master_barangs_count) }}
                                                                        barang.
                                                                        Satuan hanya dinonaktifkan, tidak dihapus.
                                                                    </div>
                                                                @endif
                                                            </div>
                                                            <footer class="modal-footer">
                                                                <button type="button" class="btn btn-outline"
                                                                    @click="modal = null">Batal</button>
                                                                <form
                                                                    action="{{ route('master.satuan.toggle', ['satuan' => $satuan, 'tab' => 'satuan']) }}"
                                                                    method="POST">
                                                                    @csrf
                                                                    @method('PATCH')
                                                                    <button type="submit"
                                                                        class="btn btn-danger">Nonaktifkan</button>
                                                                </form>
                                                            </footer>
                                                        </section>
                                                    </div>
                                                </template>
                                            @endif
                                        @endcan
                                    @empty
                                        <tr>
                                            <td colspan="@canany(['satuan.update', 'satuan.delete']) 7 @else 6 @endcanany"
                                                style="text-align: center; padding: 32px 16px; color: var(--text-muted);">
                                                @if (($filters['search'] ?? '') !== '' || ($filters['status'] ?? '') !== '')
                                                    Tidak ada satuan yang sesuai dengan pencarian atau filter.
                                                @else
                                                    Belum ada data satuan barang.
                                                @endif
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div class="satuan-results-footer">
                            <span>
                                @if ($satuans->total() > 0)
                                    @if ($satuans->total() <= 20)
                                        Menampilkan {{ number_format($satuans->total()) }} satuan
                                    @else
                                        Menampilkan
                                        {{ number_format($satuans->firstItem()) }}–{{ number_format($satuans->lastItem()) }}
                                        dari {{ number_format($satuans->total()) }} satuan
                                    @endif
                                @else
                                    Menampilkan 0 satuan
                                @endif
                            </span>
                            {{ $satuans->links() }}
                        </div>
                    </div>
                </div>

                @can('satuan.create')
                    <div class="modal-backdrop master-barang-modal-scope" x-show="modal === 'satuan-create'" x-cloak
                        x-transition @click.self="modal = null">
                        <section class="modal-card satuan-modal-card" role="dialog" aria-modal="true"
                            aria-labelledby="create-satuan-title">
                            <header class="modal-header">
                                <h2 id="create-satuan-title" class="modal-title">Tambah Satuan</h2>
                                <button type="button" class="modal-close" aria-label="Tutup dialog tambah satuan"
                                    @click="modal = null">&times;</button>
                            </header>
                            <form action="{{ route('master.satuan.store', ['tab' => 'satuan']) }}" method="POST">
                                @csrf
                                <input type="hidden" name="_modal" value="satuan-create">
                                <div class="modal-body">
                                    <div class="form-group">
                                        <label for="create-satuan-input" class="form-label">Satuan atau Singkatan <span
                                                aria-hidden="true">*</span></label>
                                        <input id="create-satuan-input" name="satuan_input" class="form-control"
                                            value="{{ $errors->any() && old('_modal') === 'satuan-create' ? old('satuan_input', old('kode')) : '' }}"
                                            required maxlength="30" @input="updateSatuanCreateFields($event)"
                                            @if ($errors->any() && old('_modal') === 'satuan-create' && $errors->has('nama')) aria-invalid="true" @endif>
                                        <small id="create-satuan-preview" class="satuan-field-helper"
                                            aria-live="polite">Ketik nama panjang seperti “Liter” atau singkatannya seperti
                                            “ltr”; sistem akan menyimpan nama panjang bakunya.</small>
                                        @if ($errors->any() && old('_modal') === 'satuan-create')
                                            @error('nama')
                                                <small class="satuan-field-error">{{ $message }}</small>
                                            @enderror
                                        @endif
                                    </div>
                                    <div class="form-group">
                                        <label for="create-satuan-nama" class="form-label">Nama Panjang <span
                                                aria-hidden="true">*</span></label>
                                        <input id="create-satuan-nama" name="nama_panjang" class="form-control"
                                            value="{{ $errors->any() && old('_modal') === 'satuan-create' ? old('nama_panjang', old('nama')) : '' }}"
                                            required maxlength="50"
                                            @if ($errors->any() && old('_modal') === 'satuan-create' && $errors->has('nama_panjang')) aria-invalid="true" @endif>
                                        <small class="satuan-field-helper">Singkatan dan nama panjang selalu memakai nama
                                            panjang baku; satuan baru yang belum dikenal bisa disesuaikan.</small>
                                        @if ($errors->any() && old('_modal') === 'satuan-create')
                                            @error('nama_panjang')
                                                <small class="satuan-field-error">{{ $message }}</small>
                                            @enderror
                                        @endif
                                    </div>
                                    <div class="form-group">
                                        <input type="hidden" name="is_aktif" value="0">
                                        <label class="satuan-status-toggle" for="create-satuan-aktif">
                                            <input id="create-satuan-aktif" type="checkbox" name="is_aktif"
                                                value="1" @checked($errors->any() && old('_modal') === 'satuan-create' ? old('is_aktif', '1') == '1' : true)>
                                            Status Aktif
                                        </label>
                                    </div>
                                </div>
                                <footer class="modal-footer">
                                    <button type="button" class="btn btn-outline" @click="modal = null">Batal</button>
                                    <button type="submit" class="btn btn-primary">Simpan Satuan</button>
                                </footer>
                            </form>
                        </section>
                    </div>
                @endcan
            </section>
