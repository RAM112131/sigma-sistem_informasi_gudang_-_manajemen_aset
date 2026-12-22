@extends('layouts.app')

@section('title', ($role !== null ? 'Ubah' : 'Tambah') . ' Role — SIGMA')
@section('mobile_title', $role !== null ? 'Ubah Role' : 'Tambah Role')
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

        foreach ($permissionGroups as $module => $group) {
            $row = [
                'label' => $group['label'],
                'permissions' => [],
                'search' => $group['label'] . ' ' . $module,
                'all_names' => [],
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
            $matrixRows[] = $row;
            $rowMeta[] = ['search' => $row['search'], 'allNames' => $row['all_names']];
            foreach ($row['permissions'] as $column => $permissions) {
                $cellPermissionNames = array_values(array_unique(array_column($permissions, 'name')));
                $permissionCells[] = $cellPermissionNames;
                $allPermissionNamesByAction[$column] = array_merge(
                    $allPermissionNamesByAction[$column],
                    $cellPermissionNames,
                );
            }
        }

        $allPermissionNames = array_values(array_unique($allPermissionNames));
        foreach ($allPermissionNamesByAction as $column => $permissionNames) {
            $allPermissionNamesByAction[$column] = array_values(array_unique($permissionNames));
        }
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
        })"
            action="{{ $isEditing ? route('admin.roles.update', $role) : route('admin.roles.store') }}">
            @csrf
            @if ($isEditing)
                @method('PUT')
            @endif

            {{-- Single source of truth for submitted permissions (shared by mobile cards & desktop table) --}}
            <template x-for="perm in selectedPermissions" :key="perm">
                <input type="hidden" name="permissions[]" :value="perm">
            </template>

            <header class="sa-access-form-heading">
                <span class="sa-access-eyebrow">Informasi Role</span>
                <h2>Detail dan hak akses</h2>
                <p>Empat aksi CRUD dikelompokkan per menu agar mudah diatur baik di HP maupun desktop.</p>
            </header>

            <div class="sa-access-role-details">
                <div class="form-group sa-access-name-field">
                    <label class="form-label" for="name">Nama role</label>
                    <input class="form-control sa-access-input" id="name" name="name"
                        value="{{ old('name', $role?->name) }}" required maxlength="100" @readonly($protected)>
                    @error('name')
                        <p class="sa-access-field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="form-group sa-access-name-field">
                    <label class="form-label" for="description">Keterangan role</label>
                    <textarea class="form-control sa-access-input" id="description" name="description" rows="2" maxlength="1000">{{ old('description', $role?->description) }}</textarea>
                    @error('description')
                        <p class="sa-access-field-error">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            @error('permissions')
                <p class="sa-access-field-error sa-access-permission-error">{{ $message }}</p>
            @enderror

            <div class="sa-access-matrix-toolbar">
                <label class="sa-access-matrix-search">
                    <span class="sr-only">Cari menu atau permission</span>
                    <input type="search" x-model="search" placeholder="Cari menu atau permission..."
                        aria-label="Cari menu atau permission">
                </label>

                <div class="sa-perm-filter-chips" role="tablist" aria-label="Filter status pilihan menu">
                    <button type="button" role="tab" class="sa-perm-filter-chip"
                        :class="{ 'is-active': statusFilter === 'all' }"
                        :aria-selected="(statusFilter === 'all').toString()" @click="statusFilter = 'all'">
                        Semua
                    </button>
                    <button type="button" role="tab" class="sa-perm-filter-chip"
                        :class="{ 'is-active': statusFilter === 'selected' }"
                        :aria-selected="(statusFilter === 'selected').toString()" @click="statusFilter = 'selected'">
                        Dipilih
                    </button>
                    <button type="button" role="tab" class="sa-perm-filter-chip"
                        :class="{ 'is-active': statusFilter === 'unselected' }"
                        :aria-selected="(statusFilter === 'unselected').toString()" @click="statusFilter = 'unselected'">
                        Belum dipilih
                    </button>
                </div>

                <div class="sa-access-matrix-selection">
                    <span class="sa-access-count">
                        <span x-text="countSelectedCells(@js($permissionCells))"></span>
                        / {{ count($permissionCells) }} aksi
                    </span>
                    <div class="sa-access-bulk-btns">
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
            </div>

            {{-- Mobile Permission Cards (< 1024px) --}}
            <div class="sa-perm-cards" aria-label="Pengaturan permission per menu">
                @foreach ($matrixRows as $row)
                    <article class="sa-perm-card"
                        x-show="rowMatches(@js($row['search']), @js($row['all_names']))" x-cloak>
                        <header class="sa-perm-card-head">
                            <h3>{{ $row['label'] }}</h3>
                            <button type="button" class="sa-perm-row-toggle"
                                :class="{
                                    'is-selected': isSelected(@js($row['all_names'])),
                                    'is-partial': isPartiallySelected(@js($row['all_names']))
                                }"
                                @click="toggleNames(@js($row['all_names']))">
                                <span
                                    x-text="isSelected(@js($row['all_names'])) ? 'Hapus semua' : 'Pilih semua'"></span>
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
                                            'is-selected': isSelected(@js($cellPermissionNames)),
                                            'is-partial': isPartiallySelected(@js($cellPermissionNames))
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

            <div class="sa-access-form-actions sa-access-matrix-form-actions">
                @can('admin.roles.read')
                    <a class="btn btn-outline sa-access-action-btn" href="{{ route('admin.roles.index') }}">Batal</a>
                @endcan
                <button class="btn btn-primary sa-access-action-btn" type="submit">
                    {{ $isEditing ? 'Simpan Perubahan' : 'Buat Role' }}
                </button>
            </div>
        </form>
    </div>

    @push('styles')
        @vite('resources/css/pages/super-admin/access.css')
    @endpush
@endsection
