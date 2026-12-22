@extends('layouts.app')

@section('title', ($role !== null ? 'Ubah' : 'Tambah') . ' Role — SIGMA')
@section('mobile_title', $role !== null ? 'Ubah Role' : 'Tambah Role')
@section('back_url', route('admin.roles.index'))
@section('hide_bottom_nav', '1')

@section('content')
    @php
        $isEditing = $role !== null;
        $requiredSuperAdminPermissions = [];
        $selectedPermissions = old('permissions', $role?->permissions?->pluck('name')->all() ?? []);
        $selectedPermissions = is_array($selectedPermissions) ? array_values(array_unique($selectedPermissions)) : [];
        $actionColumns = [
            'create' => ['label' => 'Buat'],
            'read' => ['label' => 'Lihat'],
            'update' => ['label' => 'Update'],
            'delete' => ['label' => 'Delete'],
        ];
        $matrixRows = [];
        $allPermissionNames = [];
        $allPermissionNamesByAction = array_fill_keys(array_keys($actionColumns), []);
        $permissionCells = [];
        $rowMeta = [];
        $groupedSections = [];

        foreach ($permissionGroups as $module => $group) {
            $row = [
                'label' => $group['label'],
                'navigation_group' => $group['navigation_group'] ?: 'Release Gate & Lainnya',
                'permissions' => [],
                'search' => $group['label'] . ' ' . $module . ' ' . ($group['navigation_group'] ?? ''),
                'all_names' => [],
                'cells' => [],
            ];

            foreach ($group['permissions'] as $permission) {
                if (!$permission['exists']) {
                    continue;
                }

                $column = $permission['action_group'];
                $row['permissions'][$column][] = $permission;
                $row['search'] .= ' ' . $permission['name'];
                $row['all_names'][] = $permission['name'];
                $allPermissionNames[] = $permission['name'];
            }

            if ($row['permissions'] === []) {
                continue;
            }

            $row['all_names'] = array_values(array_unique($row['all_names']));
            foreach ($row['permissions'] as $column => $permissions) {
                $cellPermissionNames = array_values(array_unique(array_column($permissions, 'name')));
                $row['cells'][] = $cellPermissionNames;
                $permissionCells[] = $cellPermissionNames;
                $allPermissionNamesByAction[$column] = array_merge(
                    $allPermissionNamesByAction[$column],
                    $cellPermissionNames,
                );
            }

            $matrixRows[] = $row;
            $meta = ['search' => $row['search'], 'allNames' => $row['all_names']];
            $rowMeta[] = $meta;

            $sectionLabel = $row['navigation_group'];
            $sectionKey = \Illuminate\Support\Str::slug($sectionLabel);
            $groupedSections[$sectionKey] ??= [
                'key' => $sectionKey,
                'label' => $sectionLabel,
                'rows' => [],
                'row_meta' => [],
                'all_names' => [],
                'cells' => [],
            ];
            $groupedSections[$sectionKey]['rows'][] = $row;
            $groupedSections[$sectionKey]['row_meta'][] = $meta;
            $groupedSections[$sectionKey]['all_names'] = array_values(
                array_unique(array_merge($groupedSections[$sectionKey]['all_names'], $row['all_names'])),
            );
            $groupedSections[$sectionKey]['cells'] = array_merge($groupedSections[$sectionKey]['cells'], $row['cells']);
        }

        $moduleSections = array_values($groupedSections);
        $sectionsMeta = array_map(
            static fn(array $section): array => [
                'key' => $section['key'],
                'rows' => $section['row_meta'],
            ],
            $moduleSections,
        );

        $allPermissionNames = array_values(array_unique($allPermissionNames));
        foreach ($allPermissionNamesByAction as $column => $permissionNames) {
            $allPermissionNamesByAction[$column] = array_values(array_unique($permissionNames));
        }

        $hasStepOneErrors = $errors->has('name') || $errors->has('description');
        $initialStep = $hasStepOneErrors ? 1 : ($errors->has('permissions') ? 2 : 1);
        $initialOpenGroups = isset($moduleSections[0]) ? [$moduleSections[0]['key']] : [];
    @endphp

    <div class="sa-access-page">
        <header class="sa-access-heading">
            <div>
                <span class="sa-access-eyebrow">Matriks Akses</span>
                <h1>{{ $isEditing ? 'Ubah Role' : 'Tambah Role' }}</h1>
                <p>Tentukan permission yang dapat digunakan oleh pengguna dengan role ini.</p>
            </div>
            @can('admin.roles.read')
                <a class="btn btn-outline sa-access-heading-action" href="{{ route('admin.roles.index') }}">Kembali</a>
            @endcan
        </header>

        @if ($protected)
            <div class="sa-access-protected-notice" role="alert">
                <strong>Role sistem dilindungi</strong>
                <span>Nama role tidak dapat diubah atau dihapus. Seluruh permission dapat disesuaikan sesuai
                    kebutuhan.</span>
            </div>
        @endif

        <form class="sa-access-panel sa-access-role-form" method="POST" x-data="superAdminRoleForm({
            selectedPermissions: @js($selectedPermissions),
            requiredPermissions: @js($requiredSuperAdminPermissions),
            rows: @js($rowMeta),
            sections: @js($sectionsMeta),
            initialStep: @js($initialStep),
            initialOpenGroups: @js($initialOpenGroups),
        })"
            action="{{ $isEditing ? route('admin.roles.update', $role) : route('admin.roles.store') }}">
            @csrf
            @if ($isEditing)
                @method('PUT')
            @endif

            {{-- Single source of truth for submitted permissions (shared by mobile accordion & desktop matrix) --}}
            <template x-for="perm in selectedPermissions" :key="perm">
                <input type="hidden" name="permissions[]" :value="perm">
            </template>

            {{-- Mobile Stepper (< 1024px) --}}
            <nav class="sa-role-stepper" aria-label="Langkah pengaturan role">
                <button type="button" class="sa-role-step-btn" :class="{ 'is-active': step === 1, 'is-done': step === 2 }"
                    :aria-current="step === 1 ? 'step' : null" @click="goToStep(1)">
                    <span class="sa-role-step-num" aria-hidden="true">1</span>
                    <span class="sa-role-step-label">Info Role</span>
                </button>
                <span class="sa-role-step-line" :class="{ 'is-done': step === 2 }" aria-hidden="true"></span>
                <button type="button" class="sa-role-step-btn" :class="{ 'is-active': step === 2 }"
                    :aria-current="step === 2 ? 'step' : null" @click="goToStep(2)">
                    <span class="sa-role-step-num" aria-hidden="true">2</span>
                    <span class="sa-role-step-label">Hak Akses</span>
                </button>
            </nav>

            {{-- Step 1: Info Role --}}
            <section class="sa-role-step-panel" :class="{ 'is-step-active': step === 1 }"
                aria-labelledby="sa-role-step-1-title">
                <header class="sa-access-form-heading">
                    <span class="sa-access-eyebrow">Langkah 1</span>
                    <h2 id="sa-role-step-1-title">Informasi Role</h2>
                    <p>Isi nama dan keterangan singkat role agar mudah dikenali admin.</p>
                </header>

                <p x-show="stepError !== ''" x-cloak class="sa-access-field-error" role="alert" x-text="stepError"></p>

                <div class="sa-access-role-details">
                    <div class="form-group sa-access-name-field">
                        <label class="form-label" for="name">Nama role</label>
                        <input class="form-control sa-access-input" id="name" name="name" x-ref="roleNameInput"
                            value="{{ old('name', $role?->name) }}" required maxlength="100" @readonly($protected)
                            @input="if ($event.target.value.trim() !== '') stepError = ''">
                        @error('name')
                            <p class="sa-access-field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="form-group sa-access-name-field">
                        <label class="form-label" for="description">Keterangan role</label>
                        <textarea class="form-control sa-access-input" id="description" name="description" rows="3" maxlength="1000"
                            placeholder="Contoh: Mengelola stok dan transaksi harian gudang">{{ old('description', $role?->description) }}</textarea>
                        @error('description')
                            <p class="sa-access-field-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </section>

            {{-- Step 2: Hak Akses --}}
            <section class="sa-role-step-panel" :class="{ 'is-step-active': step === 2 }"
                aria-labelledby="sa-role-step-2-title">
                <header class="sa-access-form-heading sa-role-step-2-head">
                    <span class="sa-access-eyebrow">Langkah 2</span>
                    <h2 id="sa-role-step-2-title">Hak Akses (Permission)</h2>
                    <p>Ketuk grup modul untuk membuka dan mengatur akses CRUD per menu.</p>
                </header>

                @error('permissions')
                    <p class="sa-access-field-error sa-access-permission-error">{{ $message }}</p>
                @enderror

                {{-- Mobile Slim Toolbar (< 1024px) --}}
                <div class="sa-perm-mobile-toolbar">
                    <div class="sa-perm-mobile-row">
                        <label class="sa-access-matrix-search sa-perm-mobile-search">
                            <span class="sr-only">Cari menu atau permission</span>
                            <input type="search" x-model="search" placeholder="Cari menu atau permission..."
                                aria-label="Cari menu atau permission">
                        </label>
                        <button type="button" class="sa-perm-filter-trigger"
                            @click="$dispatch('open-sheet', 'sa-perm-filter')" aria-haspopup="dialog">
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                <line x1="4" y1="6" x2="20" y2="6" />
                                <line x1="7" y1="12" x2="17" y2="12" />
                                <line x1="10" y1="18" x2="14" y2="18" />
                            </svg>
                            <span>Filter</span>
                            <span class="sa-perm-filter-badge" x-show="activeFilterCount() > 0" x-cloak
                                x-text="activeFilterCount()"></span>
                        </button>
                    </div>
                    <div class="sa-perm-mobile-meta">
                        <span class="sa-access-count">
                            <span x-text="countSelectedCells(@js($permissionCells))"></span>
                            / {{ count($permissionCells) }} aksi dipilih
                        </span>
                        <button type="button" class="sa-perm-active-chip" x-show="statusFilter !== 'all'" x-cloak
                            @click="statusFilter = 'all'">
                            <span x-text="statusFilterLabel()"></span>
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                </div>

                {{-- Desktop Toolbar (>= 1024px) --}}
                <div class="sa-access-matrix-toolbar">
                    <label class="sa-access-matrix-search">
                        <span class="sr-only">Cari menu atau permission</span>
                        <input type="search" x-model="search" placeholder="Cari menu atau permission..."
                            aria-label="Cari menu atau permission">
                    </label>
                    <div class="sa-access-matrix-selection">
                        <span class="sa-access-count">
                            <span x-text="countSelectedCells(@js($permissionCells))"></span>
                            / {{ count($permissionCells) }} aksi menu dipilih
                        </span>
                        <button class="btn btn-outline btn-sm sa-access-bulk-btn" type="button"
                            @click="select(@js($allPermissionNames))">
                            Pilih semua
                        </button>
                        <button class="btn btn-outline btn-sm sa-access-bulk-btn" type="button"
                            @click="clear(@js($allPermissionNames))">
                            Kosongkan
                        </button>
                    </div>
                </div>

                {{-- Mobile Accordion per Grup Modul (< 1024px) --}}
                <div class="sa-perm-accordion" aria-label="Pengaturan permission per grup modul">
                    @foreach ($moduleSections as $section)
                        <div class="sa-perm-accordion-item" x-show="sectionHasMatches(@js($section['key']))"
                            x-cloak>
                            <h3>
                                <button type="button" class="sa-perm-accordion-trigger"
                                    :aria-expanded="isGroupOpen(@js($section['key'])).toString()"
                                    @click="toggleGroup(@js($section['key']))">
                                    <span class="sa-perm-accordion-title">{{ $section['label'] }}</span>
                                    <span class="sa-perm-accordion-right">
                                        <span class="sa-access-count">
                                            <span
                                                x-text="countSelectedCells(@js($section['cells']))"></span>/{{ count($section['cells']) }}
                                        </span>
                                        <svg class="sa-perm-accordion-chevron"
                                            :class="{ 'is-open': isGroupOpen(@js($section['key'])) }"
                                            viewBox="0 0 24 24" aria-hidden="true">
                                            <path d="m6 9 6 6 6-6" />
                                        </svg>
                                    </span>
                                </button>
                            </h3>

                            <div class="sa-perm-accordion-body" x-show="isGroupOpen(@js($section['key']))"
                                x-cloak>
                                <div class="sa-perm-group-actions">
                                    <button type="button" class="sa-perm-row-toggle"
                                        :class="{ 'is-selected': isSelected(@js($section['all_names'])) }"
                                        @click="toggleNames(@js($section['all_names']))">
                                        <span
                                            x-text="isSelected(@js($section['all_names'])) ? 'Kosongkan grup ini' : 'Pilih semua grup ini'"></span>
                                    </button>
                                </div>

                                <div class="sa-perm-cards">
                                    @foreach ($section['rows'] as $row)
                                        <article class="sa-perm-card"
                                            x-show="rowMatches(@js($row['search']), @js($row['all_names']))"
                                            x-cloak>
                                            <header class="sa-perm-card-head">
                                                <h4>{{ $row['label'] }}</h4>
                                                <button type="button" class="sa-perm-row-toggle"
                                                    :class="{ 'is-selected': isSelected(@js($row['all_names'])) }"
                                                    @click="toggleNames(@js($row['all_names']))">
                                                    <span
                                                        x-text="isSelected(@js($row['all_names'])) ? 'Hapus' : 'Semua'"></span>
                                                </button>
                                            </header>
                                            <div class="sa-perm-pills">
                                                @foreach ($actionColumns as $column => $actionColumn)
                                                    @php
                                                        $cellPermissions = $row['permissions'][$column] ?? [];
                                                        $cellPermissionNames = array_values(
                                                            array_unique(array_column($cellPermissions, 'name')),
                                                        );
                                                    @endphp
                                                    @if ($cellPermissionNames !== [])
                                                        <button type="button" class="sa-perm-pill"
                                                            :class="{
                                                                'is-selected': isSelected(
                                                                    @js($cellPermissionNames)),
                                                                'is-partial': isPartiallySelected(
                                                                    @js($cellPermissionNames))
                                                            }"
                                                            :aria-pressed="isSelected(@js($cellPermissionNames)).toString()"
                                                            @click="toggleNames(@js($cellPermissionNames))">
                                                            <span class="sa-perm-pill-check" aria-hidden="true"></span>
                                                            <span>{{ $actionColumn['label'] }}</span>
                                                        </button>
                                                    @else
                                                        <span class="sa-perm-pill is-disabled" aria-disabled="true">
                                                            {{ $actionColumn['label'] }} &mdash;
                                                        </span>
                                                    @endif
                                                @endforeach
                                            </div>
                                        </article>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                {{-- Desktop Sticky Matrix Table (>= 1024px) --}}
                <div class="table-responsive sa-access-matrix-wrap">
                    <table class="sa-access-matrix">
                        <thead>
                            <tr>
                                <th scope="col" class="sa-access-matrix-menu-column">Nama Menu</th>
                                @foreach ($actionColumns as $column => $actionColumn)
                                    @php
                                        $actionPermissionNames = $allPermissionNamesByAction[$column] ?? [];
                                    @endphp
                                    <th scope="col" class="sa-access-matrix-action-column">
                                        <span>{{ $actionColumn['label'] }}</span>
                                        @if ($actionPermissionNames !== [])
                                            <input type="checkbox"
                                                aria-label="Pilih semua permission {{ $actionColumn['label'] }}"
                                                :checked="isSelected(@js($actionPermissionNames))"
                                                :indeterminate="isPartiallySelected(@js($actionPermissionNames))"
                                                @change="toggle(@js($actionPermissionNames), $event.target.checked)">
                                        @else
                                            <input type="checkbox" disabled aria-hidden="true">
                                        @endif
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($matrixRows as $row)
                                <tr x-show="rowMatches(@js($row['search']), @js($row['all_names']))">
                                    <th scope="row" class="sa-access-matrix-menu-column">
                                        <span>{{ $row['label'] }}</span>
                                    </th>
                                    @foreach ($actionColumns as $column => $actionColumn)
                                        <td class="sa-access-matrix-action-column">
                                            @php
                                                $cellPermissions = $row['permissions'][$column] ?? [];
                                                $cellPermissionNames = array_values(
                                                    array_unique(array_column($cellPermissions, 'name')),
                                                );
                                                $selectedInCell = count(
                                                    array_intersect($cellPermissionNames, $selectedPermissions),
                                                );
                                            @endphp
                                            @if ($cellPermissionNames !== [])
                                                <label class="sa-access-matrix-check"
                                                    title="{{ implode(', ', $cellPermissionNames) }}">
                                                    <input type="checkbox"
                                                        :checked="isSelected(@js($cellPermissionNames))"
                                                        :indeterminate="isPartiallySelected(@js($cellPermissionNames))"
                                                        @checked($selectedInCell === count($cellPermissionNames))
                                                        @change="toggle(@js($cellPermissionNames), $event.target.checked)">
                                                    <span class="sr-only">{{ $row['label'] }} —
                                                        {{ $actionColumn['label'] }}</span>
                                                </label>
                                            @else
                                                <span class="sa-access-matrix-unavailable"
                                                    aria-label="Aksi tidak tersedia">—</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="sa-access-empty" x-show="!hasAnyVisibleRow()" x-cloak>
                    <strong>Menu tidak ditemukan</strong>
                    <span>Coba kata kunci atau ubah filter pilihan.</span>
                    <button type="button" class="btn btn-outline btn-sm sa-access-empty-cta" @click="resetFilters()">
                        Reset filter
                    </button>
                </div>
            </section>

            {{-- Bottom Sheet: Filter & Aksi Massal (Mobile) --}}
            <div class="sa-perm-filter-sheet-wrap">
                <x-ui.bottom-sheet name="sa-perm-filter" title="Filter & Aksi Massal">
                    <div class="sa-perm-sheet">
                        <div class="sa-perm-sheet-section">
                            <p class="sa-perm-sheet-label">Status Pilihan</p>
                            <div class="sa-perm-sheet-options">
                                <button type="button" class="sa-perm-sheet-option"
                                    :class="{ 'is-active': statusFilter === 'all' }" @click="statusFilter = 'all'">
                                    Semua menu
                                </button>
                                <button type="button" class="sa-perm-sheet-option"
                                    :class="{ 'is-active': statusFilter === 'selected' }"
                                    @click="statusFilter = 'selected'">
                                    Sudah dipilih
                                </button>
                                <button type="button" class="sa-perm-sheet-option"
                                    :class="{ 'is-active': statusFilter === 'unselected' }"
                                    @click="statusFilter = 'unselected'">
                                    Belum dipilih
                                </button>
                            </div>
                        </div>

                        <div class="sa-perm-sheet-section">
                            <p class="sa-perm-sheet-label">Aksi Massal</p>
                            <div class="sa-perm-sheet-bulk">
                                <button type="button" class="btn btn-outline sa-perm-sheet-btn"
                                    @click="select(@js($allPermissionNames))">
                                    Pilih semua izin
                                </button>
                                <button type="button" class="btn btn-outline sa-perm-sheet-btn"
                                    @click="clear(@js($allPermissionNames))">
                                    Kosongkan semua
                                </button>
                            </div>
                        </div>

                        <div class="sa-perm-sheet-footer">
                            <button type="button" class="btn btn-outline sa-perm-sheet-btn"
                                @click="resetFilters()">Reset</button>
                            <button type="button" class="btn btn-primary sa-perm-sheet-btn"
                                @click="applyMobileFilter()">Terapkan</button>
                        </div>
                    </div>
                </x-ui.bottom-sheet>
            </div>

            {{-- Contextual Sticky Bottom Action Bar --}}
            <div class="sa-access-form-actions sa-access-matrix-form-actions">
                {{-- Mobile Step 1 actions --}}
                <div class="sa-role-mobile-bar" x-show="step === 1">
                    @can('admin.roles.read')
                        <a class="btn btn-outline sa-access-action-btn" href="{{ route('admin.roles.index') }}">Batal</a>
                    @endcan
                    <button class="btn btn-primary sa-access-action-btn" type="button" @click="nextStep()">
                        Lanjut &rarr;
                    </button>
                </div>

                {{-- Mobile Step 2 actions --}}
                <div class="sa-role-mobile-bar" x-show="step === 2" x-cloak>
                    <button class="btn btn-outline sa-access-action-btn" type="button" @click="prevStep()">
                        &larr; Info Role
                    </button>
                    <button class="btn btn-primary sa-access-action-btn" type="submit">
                        {{ $isEditing ? 'Simpan Perubahan' : 'Buat Role' }}
                    </button>
                </div>

                {{-- Desktop actions --}}
                <div class="sa-role-desktop-bar">
                    @can('admin.roles.read')
                        <a class="btn btn-outline sa-access-action-btn" href="{{ route('admin.roles.index') }}">Batal</a>
                    @endcan
                    <button class="btn btn-primary sa-access-action-btn" type="submit">
                        {{ $isEditing ? 'Simpan Perubahan' : 'Buat Role' }}
                    </button>
                </div>
            </div>
        </form>
    </div>

    @push('styles')
        @vite('resources/css/pages/super-admin/access.css')
    @endpush
@endsection
