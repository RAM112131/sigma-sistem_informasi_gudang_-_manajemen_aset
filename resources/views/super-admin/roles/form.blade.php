@extends('layouts.app')

@section('title', ($role !== null ? 'Ubah' : 'Tambah') . ' Role — SIGMA')

@section('content')
    @php
        $isEditing = $role !== null;
        $requiredSuperAdminPermissions = $protected
            ? ['admin.roles.read', 'admin.roles.update']
            : [];
        $selectedPermissions = old('permissions', $role?->permissions?->pluck('name')->all() ?? []);
        $selectedPermissions = is_array($selectedPermissions) ? $selectedPermissions : [];
        $selectedPermissions = array_values(array_unique([
            ...$selectedPermissions,
            ...$requiredSuperAdminPermissions,
        ]));
        if ($protected) {
            $selectedPermissions = array_values(array_filter(
                $selectedPermissions,
                static fn (string $permission): bool => str_starts_with($permission, 'admin.'),
            ));
        }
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

        foreach ($permissionGroups as $module => $group) {
            $row = [
                'label' => $group['label'],
                'permissions' => [],
                'search' => $group['label'] . ' ' . $module,
            ];

            foreach ($group['permissions'] as $permission) {
                if (!$permission['exists']) {
                    continue;
                }

                $column = $permission['action_group'];
                $row['permissions'][$column][] = $permission;
                $row['search'] .= ' ' . $permission['name'];
                $allPermissionNames[] = $permission['name'];
            }

            if ($row['permissions'] === []) {
                continue;
            }

            $matrixRows[] = $row;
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
        $matrixSearchText = collect($matrixRows)->pluck('search')->implode(' ');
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
                <span>Nama role tidak dapat diubah atau dihapus. Hak akses mengikuti permission admin yang dipilih;
                    akses baca dan ubah Role &amp; Permission wajib dipertahankan agar pengelolaan akses tidak terkunci.</span>
            </div>
        @endif

        <form class="sa-access-panel sa-access-role-form" method="POST" x-data="{
            selectedPermissions: @js($selectedPermissions),
            requiredPermissions: @js($requiredSuperAdminPermissions),
            search: '',
            select(names) {
                this.selectedPermissions = Array.from(new Set([...this.selectedPermissions, ...names]));
            },
            clear(names) {
                this.selectedPermissions = this.selectedPermissions.filter(name =>
                    !names.includes(name) || this.requiredPermissions.includes(name));
            },
            toggle(names, checked) {
                checked ? this.select(names) : this.clear(names);
            },
            isSelected(names) {
                return names.length > 0 && names.every(name => this.selectedPermissions.includes(name));
            },
            isPartiallySelected(names) {
                const selected = this.countSelected(names);
                return selected > 0 && selected < names.length;
            },
            countSelected(names) {
                return names.filter(name => this.selectedPermissions.includes(name)).length;
            },
            countSelectedCells(cells) {
                return cells.filter(names => names.some(name => this.selectedPermissions.includes(name))).length;
            },
            matches(value) {
                const query = this.search.trim().toLocaleLowerCase();
                return query === '' || value.toLocaleLowerCase().includes(query);
            }
        }"
            action="{{ $isEditing ? route('admin.roles.update', $role) : route('admin.roles.store') }}">
            @csrf
            @if ($isEditing)
                @method('PUT')
            @endif

            <header class="sa-access-form-heading">
                <span class="sa-access-eyebrow">Informasi Role</span>
                <h2>Detail dan hak akses</h2>
                <p>Matriks hanya menampilkan empat aksi CRUD. Permission khusus yang mendukung alur lama dikelompokkan ke
                    aksi terdekat tanpa mengganti nama permission yang dipakai route.</p>
            </header>

            <div class="sa-access-role-details">
                <div class="form-group sa-access-name-field">
                    <label class="form-label" for="name">Nama role</label>
                    <input class="form-control" id="name" name="name" value="{{ old('name', $role?->name) }}"
                        required maxlength="100" @readonly($protected)>
                    @error('name')
                        <p class="sa-access-field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="form-group sa-access-name-field">
                    <label class="form-label" for="description">Keterangan role</label>
                    <textarea class="form-control" id="description" name="description" rows="2" maxlength="1000">{{ old('description', $role?->description) }}</textarea>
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
                <div class="sa-access-matrix-selection">
                    <span class="sa-access-count">
                        <span x-text="countSelectedCells(@js($permissionCells))"></span>
                        / {{ count($permissionCells) }} aksi menu dipilih
                    </span>
                    <button class="btn btn-outline" type="button" @click="select(@js($allPermissionNames))">
                        Pilih semua
                    </button>
                    <button class="btn btn-outline" type="button" @click="clear(@js($allPermissionNames))">
                        Kosongkan
                    </button>
                </div>
            </div>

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
                            <tr x-show="matches(@js($row['search']))">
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
                                                <input type="checkbox" :checked="isSelected(@js($cellPermissionNames))"
                                                    :indeterminate="isPartiallySelected(@js($cellPermissionNames))"
                                                    @checked($selectedInCell === count($cellPermissionNames))
                                                    @change="toggle(@js($cellPermissionNames), $event.target.checked)">
                                                <span class="sr-only">{{ $row['label'] }} —
                                                    {{ $actionColumn['label'] }}</span>
                                            </label>
                                            @foreach ($cellPermissions as $permission)
                                                <input type="hidden" name="permissions[]"
                                                    value="{{ $permission['name'] }}" @disabled(!in_array($permission['name'], $selectedPermissions, true))
                                                    :disabled="!selectedPermissions.includes(@js($permission['name']))">
                                            @endforeach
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
            <div class="sa-access-empty" x-show="!matches(@js($matrixSearchText))">
                <strong>Menu tidak ditemukan</strong>
                <span>Coba kata kunci lain.</span>
            </div>

            <div class="sa-access-form-actions sa-access-matrix-form-actions">
                <button class="btn btn-primary" type="submit">
                    {{ $isEditing ? 'Simpan Perubahan' : 'Buat Role' }}
                </button>
                @can('admin.roles.read')
                    <a class="btn btn-outline" href="{{ route('admin.roles.index') }}">Batal</a>
                @endcan
            </div>
        </form>
    </div>

    @push('styles')
        @vite('resources/css/pages/super-admin/access.css')
    @endpush
@endsection
