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

                <form method="GET" action="{{ route('master.barang.index') }}" class="card satuan-toolbar"
                    aria-label="Cari dan filter satuan">
                    <input type="hidden" name="tab" value="satuan">
                    <input type="hidden" name="per_page" value="20">
                    <div class="form-group">
                        <label for="satuan-search" class="form-label">Cari Satuan</label>
                        <div class="catalog-search-field">
                            <svg aria-hidden="true" class="catalog-search-icon icon-inline" width="18"
                                height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2">
                                <circle cx="11" cy="11" r="7" />
                                <path d="m20 20-4-4" />
                            </svg>
                            <input id="satuan-search" type="search" name="search" class="form-control"
                                value="{{ $filters['search'] ?? '' }}" placeholder="Cari satuan atau nama panjang…">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="satuan-status-filter" class="form-label">Status</label>
                        <select id="satuan-status-filter" name="status" class="form-control">
                            <option value="">Semua Status</option>
                            <option value="1" @selected(($filters['status'] ?? '') === '1')>Aktif</option>
                            <option value="0" @selected(($filters['status'] ?? '') === '0')>Nonaktif</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary">Terapkan</button>
                </form>

                <div class="card" style="padding: 0; overflow: visible;">
                    <div class="table-responsive">
                        <table class="data-table satuan-table">
                            <thead>
                                <tr>
                                    <th scope="col">Satuan</th>
                                    <th scope="col">Nama Panjang</th>
                                    <th scope="col" style="text-align: right;">Dipakai oleh</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Dibuat</th>
                                    @can('satuan.update')
                                        <th scope="col" style="text-align: right;">Aksi</th>
                                    @endcan
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($satuans as $satuan)
                                    @php
                                        $editSatuanModalKey = 'satuan-edit-' . $satuan->id;
                                        $isEditSatuanError = $errors->any() && old('_modal') === $editSatuanModalKey;
                                        $toggleSatuanModalKey = 'satuan-toggle-' . $satuan->id;
                                        $hasMasterBarangUsage = $satuan->master_barangs_count > 0;
                                    @endphp
                                    <tr>
                                        <td><code class="satuan-code">{{ $satuan->kode }}</code></td>
                                        <td style="font-weight: 700;">{{ $satuan->nama }}</td>
                                        <td class="satuan-usage-count">{{ number_format($satuan->master_barangs_count) }}
                                            barang</td>
                                        <td><span
                                                class="badge {{ $satuan->is_aktif ? 'badge-success' : 'satuan-status-inactive' }}">{{ $satuan->is_aktif ? 'Aktif' : 'Nonaktif' }}</span>
                                        </td>
                                        <td>{{ $satuan->created_at?->format('d M Y') ?? '—' }}</td>
                                        @can('satuan.update')
                                            <td>
                                                <details class="satuan-actions">
                                                    <summary aria-label="Aksi untuk satuan {{ $satuan->kode }}">
                                                        Aksi
                                                        <svg aria-hidden="true" width="14" height="14"
                                                            viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                                            stroke-width="2">
                                                            <path d="m6 9 6 6 6-6" />
                                                        </svg>
                                                    </summary>
                                                    <div class="satuan-action-menu">
                                                        <button type="button"
                                                            @click="modal = '{{ $editSatuanModalKey }}'">Edit</button>
                                                        @if ($satuan->is_aktif)
                                                            <button type="button" class="satuan-deactivate-action"
                                                                @click="modal = '{{ $toggleSatuanModalKey }}'">Nonaktifkan</button>
                                                        @else
                                                            <form
                                                                action="{{ route('master.satuan.toggle', ['satuan' => $satuan, 'tab' => 'satuan']) }}"
                                                                method="POST">
                                                                @csrf
                                                                @method('PATCH')
                                                                <button type="submit">Aktifkan</button>
                                                            </form>
                                                        @endif
                                                    </div>
                                                </details>
                                            </td>
                                        @endcan
                                    </tr>
                                    @can('satuan.update')
                                        <template x-teleport="body">
                                            <div class="modal-backdrop master-barang-modal-scope"
                                                x-show="modal === '{{ $editSatuanModalKey }}'" x-cloak x-transition
                                                @click.self="modal = null">
                                                <section class="modal-card satuan-modal-card" role="dialog"
                                                    aria-modal="true"
                                                    aria-labelledby="edit-satuan-title-{{ $satuan->id }}">
                                                    <header class="modal-header">
                                                        <h2 id="edit-satuan-title-{{ $satuan->id }}" class="modal-title">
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
                                                                <label for="edit-satuan-kode-{{ $satuan->id }}"
                                                                    class="form-label">Satuan <span
                                                                        aria-hidden="true">*</span></label>
                                                                @if ($hasMasterBarangUsage)
                                                                    <div class="satuan-code-lock">
                                                                        <input id="edit-satuan-kode-{{ $satuan->id }}"
                                                                            name="kode" class="form-control"
                                                                            value="{{ $satuan->kode }}" readonly required
                                                                            maxlength="20">
                                                                        <svg aria-hidden="true" width="17" height="17"
                                                                            viewBox="0 0 24 24" fill="none"
                                                                            stroke="currentColor" stroke-width="2">
                                                                            <rect x="3" y="11" width="18" height="11"
                                                                                rx="2" />
                                                                            <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                                                                        </svg>
                                                                    </div>
                                                                    <small class="satuan-field-helper">Satuan tidak dapat
                                                                        diubah karena sudah dipakai
                                                                        {{ number_format($satuan->master_barangs_count) }}
                                                                        barang</small>
                                                                @else
                                                                    <input id="edit-satuan-kode-{{ $satuan->id }}"
                                                                        name="kode" class="form-control"
                                                                        value="{{ $isEditSatuanError ? old('kode', $satuan->kode) : $satuan->kode }}"
                                                                        required maxlength="20"
                                                                        @input="updateSatuanEditFields($event, '{{ $satuan->id }}')">
                                                                    <small class="satuan-field-helper">Masukkan singkatan atau
                                                                        nama yang dikenali; nama panjang akan disesuaikan
                                                                        otomatis.</small>
                                                                @endif
                                                                @if ($isEditSatuanError)
                                                                    @error('kode')
                                                                        <small
                                                                            class="satuan-field-error">{{ $message }}</small>
                                                                    @enderror
                                                                @endif
                                                            </div>
                                                            <div class="form-group">
                                                                <label for="edit-satuan-nama-{{ $satuan->id }}"
                                                                    class="form-label">Nama Panjang <span
                                                                        aria-hidden="true">*</span></label>
                                                                <input id="edit-satuan-nama-{{ $satuan->id }}"
                                                                    name="nama" class="form-control"
                                                                    value="{{ $isEditSatuanError ? old('nama', $satuan->nama) : $satuan->nama }}"
                                                                    required maxlength="100"
                                                                    @if ($isEditSatuanError && $errors->has('nama')) aria-invalid="true" @endif>
                                                                <small class="satuan-field-helper">Contoh nama panjang:
                                                                    Kilogram</small>
                                                                @if ($isEditSatuanError)
                                                                    @error('nama')
                                                                        <small
                                                                            class="satuan-field-error">{{ $message }}</small>
                                                                    @enderror
                                                                @endif
                                                            </div>
                                                            <div class="form-group">
                                                                <input type="hidden" name="is_aktif" value="0">
                                                                <label class="satuan-status-toggle"
                                                                    for="edit-satuan-aktif-{{ $satuan->id }}">
                                                                    <input id="edit-satuan-aktif-{{ $satuan->id }}"
                                                                        type="checkbox" name="is_aktif" value="1"
                                                                        @checked($isEditSatuanError ? old('is_aktif', $satuan->is_aktif) == '1' : $satuan->is_aktif)>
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
                                                    x-show="modal === '{{ $toggleSatuanModalKey }}'" x-cloak x-transition
                                                    @click.self="modal = null">
                                                    <section class="modal-card satuan-modal-card" role="dialog"
                                                        aria-modal="true"
                                                        aria-labelledby="deactivate-satuan-title-{{ $satuan->id }}">
                                                        <header class="modal-header">
                                                            <h2 id="deactivate-satuan-title-{{ $satuan->id }}"
                                                                class="modal-title">Nonaktifkan Satuan</h2>
                                                            <button type="button" class="modal-close"
                                                                aria-label="Tutup dialog nonaktifkan satuan"
                                                                @click="modal = null">&times;</button>
                                                        </header>
                                                        <div class="modal-body">
                                                            <p>Satuan '{{ $satuan->kode }}' tidak akan muncul di pilihan
                                                                barang baru. Barang yang sudah memakainya tetap aman.</p>
                                                            @if ($hasMasterBarangUsage)
                                                                <div class="satuan-deactivate-note" role="note">
                                                                    Dipakai oleh
                                                                    {{ number_format($satuan->master_barangs_count) }} barang.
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
                                        <td colspan="@can('satuan.update') 6 @else 5 @endcan"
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
                                        <label for="create-satuan-input" class="form-label">Satuan <span
                                                aria-hidden="true">*</span></label>
                                        <input id="create-satuan-input" name="satuan_input" class="form-control"
                                            value="{{ $errors->any() && old('_modal') === 'satuan-create' ? old('satuan_input', old('kode')) : '' }}"
                                            required maxlength="100" @input="updateSatuanCreateFields($event)"
                                            @if ($errors->any() && old('_modal') === 'satuan-create' && $errors->has('kode')) aria-invalid="true" @endif>
                                        <input id="create-satuan-kode" type="hidden" name="kode"
                                            value="{{ $errors->any() && old('_modal') === 'satuan-create' ? old('kode') : '' }}">
                                        <small id="create-satuan-preview" class="satuan-field-helper"
                                            aria-live="polite">Ketik nama panjang seperti “Liter” atau singkatannya seperti
                                            “ltr”; sistem akan menyiapkan pasangan satuannya.</small>
                                        @if ($errors->any() && old('_modal') === 'satuan-create')
                                            @error('kode')
                                                <small class="satuan-field-error">{{ $message }}</small>
                                            @enderror
                                        @endif
                                    </div>
                                    <div class="form-group">
                                        <label for="create-satuan-nama" class="form-label">Nama Panjang <span
                                                aria-hidden="true">*</span></label>
                                        <input id="create-satuan-nama" name="nama" class="form-control"
                                            value="{{ $errors->any() && old('_modal') === 'satuan-create' ? old('nama') : '' }}"
                                            required maxlength="100"
                                            @if ($errors->any() && old('_modal') === 'satuan-create' && $errors->has('nama')) aria-invalid="true" @endif>
                                        <small class="satuan-field-helper">Satuan yang dikenali memakai nama panjang baku;
                                            satuan baru yang belum dikenal bisa disesuaikan.</small>
                                        @if ($errors->any() && old('_modal') === 'satuan-create')
                                            @error('nama')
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
