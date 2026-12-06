@pushOnce('styles')
    @push('styles')
        @vite('resources/css/pages/master-data/area/_panel.css')
    @endpush
@endPushOnce

<section class="area-master-layout" aria-label="Master data user peminta dan area">
    <div class="area-master-card">
        <h2>Daftar user peminta / area</h2>
        <p>
            Unit Bisnis · Jumlah permintaan dan nilai pengeluaran bulan {{ $areaMonthLabel }}.
        </p>

        <form method="GET" action="{{ route('master.barang.index') }}" class="area-master-search"
            @submit.prevent="submitLiveFilter($el, '#master-area-results')">
            <input type="hidden" name="tab" value="area">
            <input type="hidden" name="area_periode" value="{{ $selectedAreaPeriod }}">
                <label for="area-search" class="sr-only">Cari nama area atau user</label>
                <input id="area-search" type="search" name="search" class="form-control"
                    value="{{ $filters['search'] ?? '' }}" placeholder="Cari nama area atau user"
                    @input.debounce.400ms="submitLiveFilter($el.form, '#master-area-results')">
                <button type="submit" class="btn btn-outline">Cari</button>
            </form>

            <div id="master-area-results"
                :style="liveSearchLoading ? 'opacity: 0.65; transition: opacity 150ms;' : ''">
            <div class="area-master-table-wrap">
                <table class="area-master-table">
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
                                </td>
                                <td>
                                    <span class="status-badge {{ $area->is_aktif ? 'status-active' : 'status-inactive' }}">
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
                                            @endif
                                            @if ($canDeleteArea)
                                                <form action="{{ route('master.area.destroy', $area->id) }}" method="POST"
                                                    onsubmit="return confirm('Apakah Anda yakin ingin menghapus area {{ addslashes($area->nama) }}?');"
                                                    style="display:inline;">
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
                                                    <div class="form-group">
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
                                    @if (($filters['search'] ?? '') !== '')
                                        Tidak ada area yang cocok dengan pencarian.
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

    <aside class="area-master-side" aria-label="Aksi data area">
        <div class="area-master-period-group">
            <form method="GET" action="{{ route('master.barang.index') }}" class="area-master-period-picker">
                <input type="hidden" name="tab" value="area">
                @if (($filters['search'] ?? '') !== '')
                    <input type="hidden" name="search" value="{{ $filters['search'] }}">
                @endif
                <label for="area-period" class="form-label">Periode</label>
                <select id="area-period" name="area_periode" class="form-control"
                    @change="$el.form.requestSubmit()">
                    @foreach ($areaPeriods as $period)
                        <option value="{{ $period['value'] }}" @selected($selectedAreaPeriod === $period['value'])>
                            {{ $period['label'] }}</option>
                    @endforeach
                </select>
            </form>

            <section class="area-master-card area-master-card--warning">
                <h2>Nama peminta belum terdaftar</h2>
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
                                    <button type="submit" class="btn btn-outline"
                                        aria-label="Daftarkan {{ $orphan->nama }}">Daftarkan</button>
                                @endif
                            </form>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>

        @if ($canCreateArea)
            <section class="area-master-card">
                <h2>Tambah cepat</h2>
                <p>Nama yang ditambahkan tersedia sebagai pilihan di form Recording.</p>
                <form action="{{ route('master.area.store') }}" method="POST" class="area-master-quick-form">
                    @csrf
                    <input type="hidden" name="area_periode" value="{{ $selectedAreaPeriod }}">
                    <div class="form-group">
                        <label for="new-area-name" class="form-label">Nama area / user</label>
                        <input id="new-area-name" name="nama" class="form-control"
                            value="{{ old('nama') }}" maxlength="255" required>
                        @error('nama')
                            <span class="form-error" role="alert">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="form-group">
                        <label for="new-area-unit" class="form-label">Unit Bisnis</label>
                        <select id="new-area-unit" name="unit_bisnis_id" class="form-control">
                            <option value="">Semua Unit / Global</option>
                            @foreach ($unitBisnisList as $ub)
                                <option value="{{ $ub->id }}" @selected((int) old('unit_bisnis_id') === (int) $ub->id)>{{ $ub->nama }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary">Simpan</button>
                </form>
            </section>
        @endif
    </aside>
</section>
