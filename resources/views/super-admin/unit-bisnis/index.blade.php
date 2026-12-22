@extends('layouts.app')

@section('title', 'Unit Bisnis — SIGMA')
@section('mobile_title', 'Unit Bisnis')

@php
    $currentStatus = (string) ($filters['status'] ?? '');
    $baseQuery = collect($filters ?? [])
        ->reject(static fn(mixed $val): bool => $val === null || $val === '')
        ->all();
    $statusChips = [
        [
            'label' => 'Semua',
            'value' => '',
            'url' => route('admin.unit-bisnis.index', collect($baseQuery)->except('status')->all()),
        ],
        [
            'label' => 'Aktif',
            'value' => 'active',
            'url' => route('admin.unit-bisnis.index', [...$baseQuery, 'status' => 'active']),
        ],
        [
            'label' => 'Nonaktif',
            'value' => 'inactive',
            'url' => route('admin.unit-bisnis.index', [...$baseQuery, 'status' => 'inactive']),
        ],
    ];
@endphp

@section('content')
    <div class="sa-users-page" x-data="{
        deleteModal: false,
        deleteUrl: '',
        deleteTarget: '',
        selectedUnit: null,
        openUnitDetail(payload) {
            if (!window.matchMedia('(max-width: 1023px)').matches) {
                return;
            }
            this.selectedUnit = payload;
            this.$dispatch('open-sheet', 'sa-unit-detail');
        },
        requestDelete(url, name) {
            this.$dispatch('close-sheet', 'sa-unit-detail');
            this.deleteUrl = url;
            this.deleteTarget = name;
            this.deleteModal = true;
        }
    }"
        @resize.window="if (window.matchMedia('(min-width: 1024px)').matches) $dispatch('close-sheet', 'sa-unit-detail')">
        <header class="sa-users-heading">
            <div>
                <span class="sa-users-eyebrow">Administrasi Sistem</span>
                <h1>Unit Bisnis</h1>
                <p>Kelola unit bisnis, status operasional, dan penempatan pengguna per unit bisnis.</p>
            </div>
            @can('admin.unit-bisnis.create')
                <a class="btn btn-primary sa-users-add" href="{{ route('admin.unit-bisnis.create') }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M12 5v14M5 12h14" />
                    </svg>
                    Tambah Unit Bisnis
                </a>
            @endcan
        </header>

        @error('unit_bisnis')
            <div class="alert-toast alert-toast-danger" role="alert">{{ $message }}</div>
        @enderror

        <section class="sa-users-panel" aria-labelledby="sa-unit-bisnis-panel-title">
            <header id="sa-unit-bisnis-panel-heading" class="sa-users-panel-heading">
                <div>
                    <span class="sa-users-eyebrow">Direktori Unit</span>
                    <h2 id="sa-unit-bisnis-panel-title">Daftar Unit Bisnis</h2>
                    <p>Menampilkan {{ number_format($unitBisnisList->total()) }} unit bisnis.</p>
                </div>
                <span class="sa-users-count">{{ number_format($unitBisnisList->total()) }} unit</span>
            </header>

            <x-search.filter-bar :action="route('admin.unit-bisnis.index')" target="#sa-unit-bisnis-results"
                sync-targets="#sa-unit-bisnis-panel-heading" :search-value="$filters['search'] ?? ''"
                placeholder="Cari kode atau nama unit bisnis..." aria-label="Cari unit bisnis" :reset-url="route('admin.unit-bisnis.index')"
                :suggest-endpoint="route('admin.unit-bisnis.search')" :suggest-min-length="1">
                <label class="sr-only" for="unit-status-filter">Filter status</label>
                <select id="unit-status-filter" name="status" data-filter-label="Status" aria-label="Filter status">
                    <option value="">Semua status</option>
                    <option value="active" @selected($currentStatus === 'active')>Aktif</option>
                    <option value="inactive" @selected($currentStatus === 'inactive')>Nonaktif</option>
                </select>
            </x-search.filter-bar>

            <nav class="sa-users-status-chips" aria-label="Filter cepat status unit bisnis">
                @foreach ($statusChips as $chip)
                    <a href="{{ $chip['url'] }}"
                        class="sa-users-status-chip {{ $currentStatus === $chip['value'] ? 'is-active' : '' }}"
                        @if ($currentStatus === $chip['value']) aria-current="true" @endif>
                        {{ $chip['label'] }}
                    </a>
                @endforeach
            </nav>

            <div id="sa-unit-bisnis-results">
                <div class="sa-users-cards" aria-label="Daftar unit bisnis">
                    @forelse ($unitBisnisList as $unit)
                        @php
                            $isStoreScope = str_contains(strtolower((string) $unit->nama), 'store');
                            $scopeLabel = $isStoreScope ? 'Store' : 'Gudang Umum';
                            $detailPayload = [
                                'nama' => (string) $unit->nama,
                                'kode' => (string) $unit->kode,
                                'initial' => strtoupper(substr((string) $unit->nama, 0, 2)),
                                'is_active' => (bool) $unit->is_aktif,
                                'scope' => $scopeLabel,
                                'users_count' => (int) $unit->users_count,
                                'keterangan' => (string) ($unit->keterangan ?? ''),
                                'edit_url' => auth()->user()?->can('admin.unit-bisnis.update')
                                    ? route('admin.unit-bisnis.edit', $unit)
                                    : null,
                                'delete_url' => auth()->user()?->can('admin.unit-bisnis.delete')
                                    ? route('admin.unit-bisnis.destroy', $unit)
                                    : null,
                            ];
                        @endphp
                        <button type="button" class="sa-user-card" @click="openUnitDetail(@js($detailPayload))"
                            aria-label="Lihat detail {{ $unit->nama }}">
                            <span class="sa-users-avatar" aria-hidden="true">
                                {{ strtoupper(substr($unit->nama, 0, 2)) }}
                            </span>
                            <span class="sa-user-card-body">
                                <span class="sa-user-card-top">
                                    <strong>@include('components.search-highlight', [
                                        'value' => $unit->nama,
                                        'query' => $filters['search'] ?? '',
                                    ])</strong>
                                    <span class="sa-users-status {{ $unit->is_aktif ? 'is-active' : 'is-inactive' }}">
                                        <span aria-hidden="true"></span>
                                        {{ $unit->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </span>
                                <small class="sa-user-card-username">@include('components.search-highlight', [
                                    'value' => $unit->kode,
                                    'query' => $filters['search'] ?? '',
                                ])</small>
                                <span class="sa-user-card-meta">
                                    <span class="sa-users-role">{{ $scopeLabel }}</span>
                                    <span class="sa-users-role">{{ number_format($unit->users_count) }} user</span>
                                </span>
                            </span>
                            <span class="sa-user-card-chevron" aria-hidden="true">&rsaquo;</span>
                        </button>
                    @empty
                        <div class="sa-users-empty-state">
                            <strong>Belum ada unit bisnis</strong>
                            <span>Tambahkan unit bisnis baru atau ubah filter pencarian.</span>
                            <a href="{{ route('admin.unit-bisnis.index') }}"
                                class="btn btn-outline btn-sm sa-users-reset-link">
                                Reset filter
                            </a>
                        </div>
                    @endforelse
                </div>

                <div class="table-responsive sa-users-table-wrap">
                    <table class="data-table sa-users-table">
                        <thead>
                            <tr>
                                <th>Nama Unit Bisnis</th>
                                <th>Scope</th>
                                <th>Pengguna</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($unitBisnisList as $unit)
                                @php
                                    $isStoreScope = str_contains(strtolower((string) $unit->nama), 'store');
                                    $scopeLabel = $isStoreScope ? 'Store' : 'Gudang Umum';
                                @endphp
                                <tr>
                                    <td>
                                        <div class="sa-users-identity">
                                            <span class="sa-users-avatar" aria-hidden="true">
                                                {{ strtoupper(substr($unit->nama, 0, 2)) }}
                                            </span>
                                            <span>
                                                <strong>@include('components.search-highlight', [
                                                    'value' => $unit->nama,
                                                    'query' => $filters['search'] ?? '',
                                                ])</strong>
                                                <small>@include('components.search-highlight', [
                                                    'value' => $unit->kode,
                                                    'query' => $filters['search'] ?? '',
                                                ])</small>
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="sa-users-role">{{ $scopeLabel }}</span>
                                    </td>
                                    <td>
                                        <span
                                            class="text-sm font-medium text-slate-700">{{ number_format($unit->users_count) }}
                                            user</span>
                                    </td>
                                    <td>
                                        <span class="sa-users-status {{ $unit->is_aktif ? 'is-active' : 'is-inactive' }}">
                                            <span aria-hidden="true"></span>
                                            {{ $unit->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                        </span>
                                    </td>
                                    <td>
                                        <div class="sa-users-actions">
                                            @can('admin.unit-bisnis.update')
                                                <a class="btn btn-outline btn-sm"
                                                    href="{{ route('admin.unit-bisnis.edit', $unit) }}">Ubah</a>
                                            @endcan
                                            @can('admin.unit-bisnis.delete')
                                                <button type="button" class="btn btn-danger btn-sm"
                                                    @click="deleteModal = true; deleteUrl = @js(route('admin.unit-bisnis.destroy', $unit)); deleteTarget = @js($unit->nama)">
                                                    Hapus
                                                </button>
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5">
                                        <div class="sa-users-empty-state">
                                            <strong>Belum ada unit bisnis</strong>
                                            <span>Tambahkan unit bisnis baru atau ubah filter pencarian.</span>
                                            <a href="{{ route('admin.unit-bisnis.index') }}"
                                                class="btn btn-outline btn-sm sa-users-reset-link">
                                                Reset filter
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($unitBisnisList->hasPages())
                    <div class="sa-users-pagination">{{ $unitBisnisList->links() }}</div>
                @endif
            </div>
        </section>

        <div class="sa-unit-detail-sheet-wrap">
            <x-ui.bottom-sheet name="sa-unit-detail" title="Detail Unit Bisnis">
                <div class="sa-user-sheet" x-show="selectedUnit">
                    <div class="sa-user-sheet-head">
                        <span class="sa-users-avatar sa-user-sheet-avatar" aria-hidden="true"
                            x-text="selectedUnit?.initial"></span>
                        <div class="sa-user-sheet-id">
                            <strong x-text="selectedUnit?.nama"></strong>
                            <small x-text="selectedUnit?.kode"></small>
                        </div>
                        <span class="sa-users-status" :class="selectedUnit?.is_active ? 'is-active' : 'is-inactive'">
                            <span aria-hidden="true"></span>
                            <span x-text="selectedUnit?.is_active ? 'Aktif' : 'Nonaktif'"></span>
                        </span>
                    </div>

                    <dl class="sa-user-sheet-details">
                        <div>
                            <dt>Scope Operasional</dt>
                            <dd>
                                <span class="sa-users-role" x-text="selectedUnit?.scope"></span>
                            </dd>
                        </div>

                        <div>
                            <dt>Pengguna Terdaftar</dt>
                            <dd>
                                <span class="sa-users-role"
                                    x-text="new Intl.NumberFormat('id-ID').format(selectedUnit?.users_count || 0) + ' user'"></span>
                            </dd>
                        </div>

                        <div x-show="(selectedUnit?.keterangan || '').trim() !== ''">
                            <dt>Keterangan</dt>
                            <dd x-text="selectedUnit?.keterangan"></dd>
                        </div>
                    </dl>

                    <div class="sa-user-sheet-actions">
                        <template x-if="selectedUnit?.edit_url">
                            <a :href="selectedUnit.edit_url" class="btn btn-primary sa-user-sheet-btn">Ubah Unit Bisnis</a>
                        </template>
                        <template x-if="selectedUnit?.delete_url">
                            <button type="button" class="btn btn-danger sa-user-sheet-btn"
                                @click="requestDelete(selectedUnit.delete_url, selectedUnit.nama)">
                                Hapus Unit Bisnis
                            </button>
                        </template>
                    </div>
                </div>
            </x-ui.bottom-sheet>
        </div>

        @include('super-admin.partials.delete-modal', [
            'title' => 'Hapus Unit Bisnis?',
            'description' => 'Unit bisnis yang dihapus tidak dapat digunakan lagi. Anda akan menghapus:',
        ])
    </div>

    @push('styles')
        @vite('resources/css/pages/super-admin/users/index.css')
    @endpush
@endsection
