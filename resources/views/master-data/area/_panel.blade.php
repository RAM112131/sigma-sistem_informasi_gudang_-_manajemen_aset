@pushOnce('styles')
    @push('styles')
        @vite('resources/css/pages/master-data/area/_panel.css')
    @endpush
@endPushOnce

<section id="master-area-panel" aria-label="Master data user peminta dan area">
    @if ($orphanedAreaCount > 0)
        <section class="area-master-card area-master-card--warning" style="margin-bottom: 16px;">
            <div
                style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 6px;">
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
                        <form action="{{ route('master.area.store') }}" method="POST" class="area-master-orphan-form">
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

    <x-search.filter-bar :action="route('master.barang.index')" target="#master-area-results" :search-value="$filters['search'] ?? ''"
        placeholder="Cari nama area atau user..." aria-label="Cari dan filter user peminta atau area" :reset-url="route('master.barang.index', ['tab' => 'area'])"
        :hidden="['tab' => 'area', 'area_periode' => $selectedAreaPeriod]">
        <label for="area-status-filter" class="sr-only">Status</label>
        <select id="area-status-filter" name="status" data-filter-label="Status" aria-label="Status">
            <option value="">Semua Status</option>
            <option value="1" @selected(($filters['status'] ?? '') === '1')>Aktif</option>
            <option value="0" @selected(($filters['status'] ?? '') === '0')>Nonaktif</option>
        </select>
    </x-search.filter-bar>

    <div id="master-area-results">
        <div class="card" style="padding: 0; overflow: hidden;">
            <div class="md-row-list" aria-label="Daftar User Peminta dan Area">
                @forelse($areas as $area)
                    @php
                        $sheetPayload = [
                            'title' => $area->nama,
                            'subtitle' => $area->unit_bisnis_nama ?: null,
                            'status' => $area->is_aktif ? 'Aktif' : 'Nonaktif',
                            'statusActive' => (bool) $area->is_aktif,
                            'descriptionLabel' => 'Keterangan',
                            'description' => $area->keterangan ?: null,
                            'editModal' => $canUpdateArea ? 'area-edit-' . $area->id_divisi_peminta : null,
                            'toggleUrl' => $canUpdateArea
                                ? route('master.area.toggle', $area->id_divisi_peminta)
                                : null,
                            'toggleHidden' => ['area_periode' => $selectedAreaPeriod],
                            'toggleLabel' => $area->is_aktif ? 'Nonaktifkan Area' : 'Aktifkan Area',
                            'deleteUrl' => $canDeleteArea
                                ? route('master.area.destroy', [
                                    'area' => $area->id_divisi_peminta,
                                    'area_periode' => $selectedAreaPeriod,
                                ])
                                : null,
                            'deleteTarget' => $area->nama,
                        ];
                        $areaMeta = collect([$area->unit_bisnis_nama, $area->keterangan])
                            ->filter()
                            ->implode(' · ');
                    @endphp
                    <div class="md-row">
                        <button type="button" class="md-row-main"
                            @click="openActionSheet(@js($sheetPayload))">
                            <span class="md-row-title-line">
                                <span class="md-row-title">{{ $area->nama }}</span>
                                @unless ($area->is_aktif)
                                    <span class="md-row-badge-off">Nonaktif</span>
                                @endunless
                            </span>
                            <span class="md-row-meta">
                                {{ $areaMeta !== '' ? $areaMeta : '—' }}
                            </span>
                        </button>
                        <button type="button" class="md-row-more"
                            aria-label="Detail dan aksi untuk {{ $area->nama }}"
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
                        @if (($filters['search'] ?? '') !== '' || ($filters['status'] ?? '') !== '')
                            Tidak ada area yang cocok dengan pencarian atau filter.
                        @else
                            Belum ada user peminta atau area yang terdaftar.
                        @endif
                    </div>
                @endforelse
            </div>

            <div class="table-responsive md-desktop-table">
                <table class="data-table area-master-table">
                    <thead>
                        <tr>
                            <th scope="col" class="catalog-row-number">No</th>
                            <th scope="col">Nama</th>
                            <th scope="col">Keterangan</th>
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
                                <td>{{ $area->keterangan ?: '—' }}</td>
                                <td>
                                    <span
                                        class="badge {{ $area->is_aktif ? 'badge-success' : 'area-status-inactive' }}">
                                        {{ $area->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                @if ($canUpdateArea || $canDeleteArea)
                                    <td style="text-align: right;">
                                        <div class="catalog-row-actions">
                                            @if ($canUpdateArea)
                                                <button type="button" class="btn btn-outline btn-sm"
                                                    @click="modal = 'area-edit-{{ $area->id_divisi_peminta }}'">
                                                    Edit
                                                </button>
                                                <form
                                                    action="{{ route('master.area.toggle', $area->id_divisi_peminta) }}"
                                                    method="POST" style="display: inline;">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="area_periode"
                                                        value="{{ $selectedAreaPeriod }}">
                                                    <button type="submit" class="btn btn-outline btn-sm">
                                                        {{ $area->is_aktif ? 'Nonaktifkan' : 'Aktifkan' }}
                                                    </button>
                                                </form>
                                            @endif
                                            @if ($canDeleteArea)
                                                <button type="button" class="btn btn-outline btn-sm"
                                                    style="color: var(--status-critical, #e53e3e);"
                                                    @click="deleteModal = true; deleteUrl = @js(route('master.area.destroy', ['area' => $area->id_divisi_peminta, 'area_periode' => $selectedAreaPeriod])); deleteTarget = @js($area->nama)">
                                                    Hapus
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                @endif
                            </tr>
                            @if ($canUpdateArea)
                                <template x-teleport="body">
                                    <div class="modal-backdrop master-barang-modal-scope"
                                        x-show="modal === 'area-edit-{{ $area->id_divisi_peminta }}'" x-cloak
                                        x-transition @click.self="modal = null">
                                        <section class="modal-card area-modal-card" role="dialog" aria-modal="true"
                                            aria-labelledby="edit-area-title-{{ $area->id_divisi_peminta }}"
                                            style="max-width: 480px; width: 100%;">
                                            <header class="modal-header">
                                                <h2 id="edit-area-title-{{ $area->id_divisi_peminta }}"
                                                    class="modal-title">
                                                    Edit
                                                    User Peminta / Area</h2>
                                                <button type="button" class="modal-close"
                                                    aria-label="Tutup dialog edit area"
                                                    @click="modal = null">&times;</button>
                                            </header>
                                            <form action="{{ route('master.area.update', $area->id_divisi_peminta) }}"
                                                method="POST">
                                                @csrf
                                                @method('PUT')
                                                <input type="hidden" name="area_periode"
                                                    value="{{ $selectedAreaPeriod }}">
                                                <div class="modal-body">
                                                    <div class="form-group">
                                                        <label for="edit-area-nama-{{ $area->id_divisi_peminta }}"
                                                            class="form-label">Nama Area / User Peminta <span
                                                                aria-hidden="true">*</span></label>
                                                        <input id="edit-area-nama-{{ $area->id_divisi_peminta }}"
                                                            name="nama" class="form-control"
                                                            value="{{ $area->nama }}" maxlength="150" required>
                                                    </div>
                                                    <div class="form-group" style="margin-top: 12px;">
                                                        <label for="edit-area-unit-{{ $area->id_divisi_peminta }}"
                                                            class="form-label">Unit Bisnis <span
                                                                aria-hidden="true">*</span></label>
                                                        <select id="edit-area-unit-{{ $area->id_divisi_peminta }}"
                                                            name="unit_bisnis_id" class="form-control" required>
                                                            <option value="" disabled>Pilih Unit Bisnis</option>
                                                            @foreach ($unitBisnisList as $ub)
                                                                <option value="{{ $ub->id }}"
                                                                    @selected((int) $area->unit_bisnis_id === (int) $ub->id)>{{ $ub->nama }}
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                    <div class="form-group" style="margin-top: 12px;">
                                                        <label
                                                            for="edit-area-keterangan-{{ $area->id_divisi_peminta }}"
                                                            class="form-label">Keterangan</label>
                                                        <textarea id="edit-area-keterangan-{{ $area->id_divisi_peminta }}" name="keterangan" class="form-control"
                                                            rows="2" maxlength="1000">{{ $area->keterangan }}</textarea>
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
                                <td colspan="{{ $canUpdateArea || $canDeleteArea ? 5 : 4 }}"
                                    class="area-master-empty">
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
                @include('master-data._mobile-pager', ['paginator' => $areas])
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
                                value="{{ old('nama') }}" maxlength="150" required>
                            @error('nama')
                                <span class="form-error" role="alert">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="form-group" style="margin-top: 12px;">
                            <label for="new-area-unit" class="form-label">Unit Bisnis <span
                                    aria-hidden="true">*</span></label>
                            <select id="new-area-unit" name="unit_bisnis_id" class="form-control" required>
                                <option value="" disabled @selected(old('unit_bisnis_id') === null)>Pilih Unit Bisnis
                                </option>
                                @foreach ($unitBisnisList as $ub)
                                    <option value="{{ $ub->id }}" @selected((int) old('unit_bisnis_id') === (int) $ub->id)>
                                        {{ $ub->nama }}</option>
                                @endforeach
                            </select>
                            @error('unit_bisnis_id')
                                <span class="form-error" role="alert">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="form-group" style="margin-top: 12px;">
                            <label for="new-area-keterangan" class="form-label">Keterangan</label>
                            <textarea id="new-area-keterangan" name="keterangan" class="form-control" rows="2" maxlength="1000">{{ old('keterangan') }}</textarea>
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
