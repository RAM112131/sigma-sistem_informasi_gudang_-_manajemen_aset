@extends('layouts.app')

@section('title', ($role !== null ? 'Ubah' : 'Tambah') . ' Role — SIGMA')

@section('content')
    @php
        $isEditing = $role !== null;
        $selectedPermissions = old('permissions', $role?->permissions?->pluck('name')->all() ?? []);
        $selectedPermissions = is_array($selectedPermissions) ? $selectedPermissions : [];
        $actionColumns = [
            'create' => ['label' => 'Buat', 'actions' => ['create']],
            'read' => ['label' => 'Lihat', 'actions' => ['read', 'view', 'index', 'show', 'dashboard']],
            'update' => ['label' => 'Update', 'actions' => ['update', 'edit', 'manage']],
            'delete' => ['label' => 'Delete', 'actions' => ['delete', 'destroy']],
        ];
        $matrixGroups = [];
        $allPermissionNames = [];

        foreach ($permissionGroups as $module => $group) {
            $row = [
                'label' => $group['label'],
                'module' => $module,
                'permissions' => [],
                'all' => [],
                'search' => $group['label'] . ' ' . $module,
            ];

            foreach ($group['permissions'] as $permission) {
                if (! $permission['exists']) {
                    continue;
                }

                $action = mb_strtolower($permission['action']);
                $column = match ($action) {
                    'create' => 'create',
                    'read', 'view', 'index', 'show', 'dashboard' => 'read',
                    'update', 'edit', 'manage' => 'update',
                    'delete', 'destroy' => 'delete',
                    default => str_replace([' ', '-'], '_', $action),
                };

                if (! isset($actionColumns[$column])) {
                    $actionColumns[$column] = [
                        'label' => $permission['action_label'],
                        'actions' => [$action],
                    ];
                } elseif (! in_array($action, $actionColumns[$column]['actions'], true)) {
                    $actionColumns[$column]['actions'][] = $action;
                }

                $row['permissions'][$column][] = $permission;
                $row['all'][] = $permission['name'];
                $row['search'] .= ' ' . $permission['name'];
                $allPermissionNames[] = $permission['name'];
            }

            if ($row['all'] === []) {
                continue;
            }

            $navigationGroup = $group['navigation_group'] ?: 'Lainnya';
            $matrixGroups[$navigationGroup][] = $row;
        }

        $allPermissionNames = array_values(array_unique($allPermissionNames));
        $matrixSearchText = collect($matrixGroups)
            ->map(fn(array $rows, string $groupName): string => $groupName . ' ' . collect($rows)->pluck('search')->implode(' '))
            ->implode(' ');
    @endphp

    <div class="sa-access-page">
        <header class="sa-access-heading">
            <div>
                <span class="sa-access-eyebrow">Matriks Akses</span>
                <h1>{{ $isEditing ? 'Ubah Role' : 'Tambah Role' }}</h1>
                <p>Tentukan permission yang dapat digunakan oleh pengguna dengan role ini.</p>
            </div>
            <a class="btn btn-outline sa-access-heading-action" href="{{ route('admin.roles.index') }}">Kembali</a>
        </header>

        @if ($protected)
            <div class="sa-access-protected-notice" role="alert">
                <strong>Role sistem dilindungi</strong>
                <span>Nama role tidak dapat diubah atau dihapus. Akses penuh Super Admin diberikan melalui mekanisme sistem.</span>
            </div>
        @endif

        <form class="sa-access-panel sa-access-role-form" method="POST" x-data="{
            selectedPermissions: @js($selectedPermissions),
            search: '',
            select(names) {
                this.selectedPermissions = Array.from(new Set([...this.selectedPermissions, ...names]));
            },
            clear(names) {
                this.selectedPermissions = this.selectedPermissions.filter(name => !names.includes(name));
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
                <p>Gunakan pilihan permission untuk membatasi fitur yang tersedia bagi role ini.</p>
            </header>

            <div class="sa-access-role-details">
                <div class="form-group sa-access-name-field">
                    <label class="form-label" for="name">Nama role</label>
                    <input class="form-control" id="name" name="name" value="{{ old('name', $role?->name) }}" required
                        maxlength="100" @readonly($protected)>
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
                        <span x-text="countSelected(@js($allPermissionNames))"></span>
                        / {{ count($allPermissionNames) }} dipilih
                    </span>
                    <button class="btn btn-outline" type="button" @click="select(@js($allPermissionNames))">
                        Pilih semua
                    </button>
                    <button class="btn btn-outline" type="button" @click="clear(@js($allPermissionNames))">
                        Kosongkan
                    </button>
                </div>
            </div>

            <div class="sa-access-matrix-groups">
                @foreach ($matrixGroups as $navigationGroup => $rows)
                    @php
                        $groupPermissionNames = collect($rows)->flatMap(fn(array $row): array => $row['all'])->values()->all();
                        $groupSearchText = collect($rows)->pluck('search')->implode(' ');
                    @endphp
                    <details class="sa-access-matrix-section" x-show="matches(@js($groupSearchText))"
                        :open="search.trim() !== '' || @js($loop->first)">
                        <summary class="sa-access-matrix-section-heading">
                            <span>
                                <span class="sa-access-eyebrow">Kelompok Menu</span>
                                <strong>{{ $navigationGroup }}</strong>
                            </span>
                            <span class="sa-access-count">
                                <span x-text="countSelected(@js($groupPermissionNames))"></span>
                                / {{ count($groupPermissionNames) }} permission
                            </span>
                        </summary>
                        <div class="table-responsive sa-access-matrix-wrap">
                            <table class="sa-access-matrix">
                                <thead>
                                    <tr>
                                        <th scope="col" class="sa-access-matrix-menu-column">Nama Menu / Modul</th>
                                        @foreach ($actionColumns as $column => $actionColumn)
                                            @php
                                                $actionPermissionNames = collect($rows)
                                                    ->flatMap(fn(array $row): array => collect($row['permissions'][$column] ?? [])
                                                        ->pluck('name')
                                                        ->all())
                                                    ->values()
                                                    ->all();
                                            @endphp
                                            <th scope="col" class="sa-access-matrix-action-column">
                                                <span>{{ $actionColumn['label'] }}</span>
                                                @if ($actionPermissionNames !== [])
                                                    <input type="checkbox"
                                                        aria-label="Pilih semua permission {{ $actionColumn['label'] }} di {{ $navigationGroup }}"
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
                                    @foreach ($rows as $row)
                                        <tr x-show="matches(@js($row['search'])) || matches(@js($navigationGroup))">
                                            <th scope="row" class="sa-access-matrix-menu-column">
                                                <span>{{ $row['label'] }}</span>
                                                <small>{{ $row['module'] }}</small>
                                            </th>
                                            @foreach ($actionColumns as $column => $actionColumn)
                                                <td class="sa-access-matrix-action-column">
                                                    @forelse ($row['permissions'][$column] ?? [] as $permission)
                                                        <label class="sa-access-matrix-check"
                                                            title="{{ $permission['name'] }}">
                                                            <input type="checkbox" name="permissions[]"
                                                                value="{{ $permission['name'] }}"
                                                                x-model="selectedPermissions"
                                                                @checked(in_array($permission['name'], $selectedPermissions, true))>
                                                            <span class="sr-only">{{ $permission['name'] }}</span>
                                                        </label>
                                                    @empty
                                                        <span class="sa-access-matrix-unavailable"
                                                            aria-label="Aksi tidak tersedia">—</span>
                                                    @endforelse
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="sa-access-matrix-group-actions">
                            <button class="btn btn-outline btn-sm" type="button"
                                @click="select(@js($groupPermissionNames))">
                                Pilih semua di kelompok ini
                            </button>
                            <button class="btn btn-outline btn-sm" type="button"
                                @click="clear(@js($groupPermissionNames))">
                                Kosongkan kelompok
                            </button>
                        </div>
                    </details>
                @endforeach
            </div>
            <div class="sa-access-empty" x-show="!matches(@js($matrixSearchText))">
                <strong>Menu tidak ditemukan</strong>
                <span>Coba kata kunci lain.</span>
            </div>

            <div class="sa-access-form-actions sa-access-matrix-form-actions">
                <button class="btn btn-primary" type="submit">
                    {{ $isEditing ? 'Simpan Perubahan' : 'Buat Role' }}
                </button>
                <a class="btn btn-outline" href="{{ route('admin.roles.index') }}">Batal</a>
            </div>
        </form>
    </div>

    @push('styles')
        @vite('resources/css/pages/super-admin/access.css')
    @endpush
@endsection
