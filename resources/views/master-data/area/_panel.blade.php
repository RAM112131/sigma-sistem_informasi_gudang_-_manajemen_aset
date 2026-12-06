@pushOnce('styles')
    @push('styles')
        @vite('resources/css/pages/master-data/area/_panel.css')
    @endpush
@endPushOnce

<section id="master-area-panel" aria-label="Master data user peminta dan area">
    @if ($orphanedAreaCount > 0)
        <section class="area-master-card area-master-card--warning" style="margin-bottom: 16px;">
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 6px;">
                <h2 style="margin: 0;">Peminta belum terdaftar</h2>
                <form method="GET" action="{{ route('master.barang.index') }}" class="area-master-period-picker">
                    <input type="hidden" name="tab" value="area">
                    @if (($filters['search'] ?? '') !== '')
                        <input type="hidden" name="search" value="{{ $filters['search'] }}">
                    @endif
                    @if (($filters['status'] ?? '') !== '')
                        <input type="hidden" name="status" value="{{ $filters['status'] }}">
                    @endif
                    <label for="area-period" class="sr-only">Periode</label>
                    <select id="area-period" name="area_periode" class="form-control"
                        @change="$el.form.requestSubmit()">
                        @foreach ($areaPeriods as $period)
                            <option value="{{ $period['value'] }}" @selected($selectedAreaPeriod === $period['value'])>
                                {{ $period['label'] }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
            <p>{{ number_format($orphanedAreaCount) }} nama muncul di transaksi bulan {{ $areaMonthLabel }}
                tanpa pasangan area master.</p>
            @if ($orphanedAreaNames->isNotEmpty())
                <div class="area-master-orphans">
                    @foreach ($orphanedAreaNames as $orphan)
                        <form action="{{ route('master.area.store') }}" method="POST"
                            class="area-master-orphan-form">
                            @csrf
                            <input type="hidden" name="area_periode" value="{{ $selectedAreaPeriod }}">
                            <input type="hidden" name="nama" value="{{ $orphan->nama }}">
                            <span>{{ $orphan->nama }} · {{ number_format((int) $orphan->request_count) }}
                                transaksi</span>
                            @if ($canCreateArea)
                                <button type="submit" class="btn btn-outline btn-sm"
                                    aria-label="Daftarkan {{ $orphan->nama }}">Daftarkan</button>
                            @endif
                        </form>
                    @endforeach
                </div>
            @endif
        </section>
    @endif

    <form method="GET" action="{{ route('master.barang.index') }}" class="card area-toolbar"
        aria-label="Cari dan filter user peminta atau area"
        @submit.prevent="submitLiveFilter($el, '#master-area-results')">
        <input type="hidden" name="tab" value="area">
        <input type="hidden" name="area_periode" value="{{ $selectedAreaPeriod }}">
        <div class="form-group">
            <label for="area-search" class="sr-only">Cari nama area atau user</label>
            <div class="catalog-search-field">
                <svg aria-hidden="true" class="catalog-search-icon icon-inline" width="18"
                    height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2">
                    <circle cx="11" cy="11" r="7" />
                    <path d="m20 20-4-4" />
                </svg>
                <input id="area-search" type="search" name="search" class="form-control"
                    value="{{ $filters['search'] ?? '' }}" placeholder="Cari nama area atau user…"
                    @input.debounce.400ms="submitLiveFilter($el.form, '#master-area-results')">
            </div>
        </div>
        <div class="form-group">
            <label for="area-status-filter" class="sr-only">Status</label>
            <select id="area-status-filter" name="status" class="form-control"
                @change="submitLiveFilter($el.form, '#master-area-results')">
                <option value="">Semua Status</option>
                <option value="1" @selected(($filters['status'] ?? '') === '1')>Aktif</option>
                <option value="0" @selected(($filters['status'] ?? '') === '0')>Nonaktif</option>
            </select>
        </div>
        <div class="catalog-filter-actions">
            <a href="{{ route('master.barang.index', ['tab' => 'area']) }}"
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
    </form>

    <div id="master-area-results"
        :style="liveSearchLoading ? 'opacity: 0.65; transition: opacity 150ms;' : ''">
        <div class="card" style="padding: 0; overflow: hidden;">
            <div class="table-responsive">
                <table class="data-table area-master-table">
                    <thead>
                        <tr>
                            <th scope="col" class="catalog-row-number">No</th>
                            <th scope="col">Nama</th>
                            <th scope="col">Status</th>
                            @if ($canUpdateArea || $canDeleteArea)
                                <th scope="col" style="text-align: right;">Aksi</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($areas as $area)
                            <tr>
                                <td class="catalog-row-number">{{ $areas->firstItem() + $loop->index }}</td>
                                <td>
                                    <span class="area-master-name">{{ $area->nama }}</span>
                                    @if ($area->unit_bisnis_nama)
                                        <div class="area-master-unit">{{ $area->unit_bisnis_nama }}</div>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $area->is_aktif ? 'badge-success' : 'area-status-inactive' }}">
                                        {{ $area->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                @if ($canUpdateArea || $canDeleteArea)
                                    <td style="text-align: right;">
                                        <div class="catalog-row-actions">
                                            @if ($canUpdateArea)
                                                <button type="button" class="btn btn-outline btn-sm"
                                                    @click="modal = 'area-edit-{{ $area->id }}'">
                                                    Edit
                                                </button>
                                                <form action="{{ route('master.area.toggle', $area->id) }}" method="POST"
                                                    style="display: inline;">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="area_periode" value="{{ $selectedAreaPeriod }}">
                                                    <button type="submit" class="btn btn-outline btn-sm">
                                                        {{ $area->is_aktif ? 'Nonaktifkan' : 'Aktifkan' }}
                                                    </button>
                                                </form>
                                            @endif
                                            @if ($canDeleteArea)
                                                <form action="{{ route('master.area.destroy', $area->id) }}" method="POST"
                                                    onsubmit="return confirm('Apakah Anda yakin ingin menghapus area {{ addslashes($area->nama) }}?');"
                                                    style="display: inline;">
                                                    @csrf
                                                    @method('DELETE')
                                                    <input type="hidden" name="area_periode"
                                                        value="{{ $selectedAreaPeriod }}">
                                                    <button type="submit" class="btn btn-outline btn-sm"
                                                        style="color: var(--status-critical, #e53e3e);">
                                                        Hapus
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                @endif
                            </tr>
                            @if ($canUpdateArea)
                                <template x-teleport="body">
                                    <div class="modal-backdrop master-barang-modal-scope"
                                        x-show="modal === 'area-edit-{{ $area->id }}'" x-cloak x-transition
                                        @click.self="modal = null">
                                        <section class="modal-card area-modal-card" role="dialog" aria-modal="true"
                                            aria-labelledby="edit-area-title-{{ $area->id }}"
                                            style="max-width: 480px; width: 100%;">
                                            <header class="modal-header">
                                                <h2 id="edit-area-title-{{ $area->id }}" class="modal-title">Edit
                                                    User Peminta / Area</h2>
                                                <button type="button" class="modal-close"
                                                    aria-label="Tutup dialog edit area"
                                                    @click="modal = null">&times;</button>
                                            </header>
                                            <form action="{{ route('master.area.update', $area->id) }}" method="POST">
                                                @csrf
                                                @method('PUT')
                                                <input type="hidden" name="area_periode"
                                                    value="{{ $selectedAreaPeriod }}">
                                                <div class="modal-body">
                                                    <div class="form-group">
                                                        <label for="edit-area-nama-{{ $area->id }}"
                                                            class="form-label">Nama Area / User Peminta <span
                                                                aria-hidden="true">*</span></label>
                                                        <input id="edit-area-nama-{{ $area->id }}" name="nama"
                                                            class="form-control" value="{{ $area->nama }}"
                                                            maxlength="255" required>
                                                    </div>
                                                    <div class="form-group" style="margin-top: 12px;">
                                                        <label for="edit-area-unit-{{ $area->id }}"
                                                            class="form-label">Unit Bisnis</label>
                                                        <select id="edit-area-unit-{{ $area->id }}" name="unit_bisnis_id" class="form-control">
                                                            <option value="">Semua Unit / Global</option>
                                                            @foreach ($unitBisnisList as $ub)
                                                                <option value="{{ $ub->id }}" @selected((int) $area->unit_bisnis_id === (int) $ub->id)>{{ $ub->nama }}</option>
                                                            @endforeach
                                                        </select>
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
                                <td colspan="{{ $canUpdateArea || $canDeleteArea ? 4 : 3 }}" class="area-master-empty">
                                    @if (($filters['search'] ?? '') !== '' || ($filters['status'] ?? '') !== '')
                                        Tidak ada area yang cocok dengan pencarian atau filter.
                                    @else
                                        Belum ada user peminta atau area yang terdaftar.
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <footer class="area-master-footer">
                <span>
                    @if ($areas->total() > 0)
                        Menampilkan {{ number_format($areas->firstItem()) }}–{{ number_format($areas->lastItem()) }}
                        dari {{ number_format($areas->total()) }} area terdaftar
                    @else
                        Menampilkan 0 area
                    @endif
                </span>
                {{ $areas->links() }}
            </footer>
        </div>
    </div>

    @if ($canCreateArea)
        <div class="modal-backdrop master-barang-modal-scope" x-show="modal === 'area-create'" x-cloak x-transition
            @click.self="modal = null">
            <section class="modal-card area-modal-card" role="dialog" aria-modal="true"
                aria-labelledby="create-area-title" style="max-width: 480px; width: 100%;">
                <header class="modal-header">
                    <h2 id="create-area-title" class="modal-title">Tambah User Peminta / Area</h2>
                    <button type="button" class="modal-close" aria-label="Tutup dialog tambah area"
                        @click="modal = null">&times;</button>
                </header>
                <form action="{{ route('master.area.store') }}" method="POST">
                    @csrf
                    <input type="hidden" name="_modal" value="area-create">
                    <input type="hidden" name="area_periode" value="{{ $selectedAreaPeriod }}">
                    <div class="modal-body">
                        <div class="form-group">
                            <label for="new-area-name" class="form-label">Nama Area / User Peminta <span
                                    aria-hidden="true">*</span></label>
                            <input id="new-area-name" name="nama" class="form-control"
                                value="{{ old('nama') }}" maxlength="255" required>
                            @error('nama')
                                <span class="form-error" role="alert">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="form-group" style="margin-top: 12px;">
                            <label for="new-area-unit" class="form-label">Unit Bisnis</label>
                            <select id="new-area-unit" name="unit_bisnis_id" class="form-control">
                                <option value="">Semua Unit / Global</option>
                                @foreach ($unitBisnisList as $ub)
                                    <option value="{{ $ub->id }}" @selected((int) old('unit_bisnis_id') === (int) $ub->id)>{{ $ub->nama }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <footer class="modal-footer">
                        <button type="button" class="btn btn-outline" @click="modal = null">Batal</button>
                        <button type="submit" class="btn btn-primary">Simpan</button>
                    </footer>
                </form>
            </section>
        </div>
    @endif
</section>
