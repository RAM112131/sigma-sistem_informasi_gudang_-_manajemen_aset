@extends('layouts.app')

@section('title', ($role !== null ? 'Ubah' : 'Tambah') . ' Role — SIGMA')

@section('content')
    @php
        $isEditing = $role !== null;
        $selectedPermissions = old('permissions', $role?->permissions?->pluck('name')->all() ?? []);
        $selectedPermissions = is_array($selectedPermissions) ? $selectedPermissions : [];
        $permissionNamesByModule = collect($permissionGroups)
            ->map(
                fn(array $group): array => collect($group['permissions'])
                    ->where('exists', true)
                    ->pluck('name')
                    ->values()
                    ->all(),
            )
            ->all();
        $allPermissionNames = collect($permissionNamesByModule)->flatten()->values()->all();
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
            select(names) {
                this.selectedPermissions = Array.from(new Set([...this.selectedPermissions, ...names]));
            },
            clear(names) {
                this.selectedPermissions = this.selectedPermissions.filter(name => !names.includes(name));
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
                <textarea class="form-control" id="description" name="description" rows="3" maxlength="1000">{{ old('description', $role?->description) }}</textarea>
                @error('description')
                    <p class="sa-access-field-error">{{ $message }}</p>
                @enderror
            </div>

            @error('permissions')
                <p class="sa-access-field-error sa-access-permission-error">{{ $message }}</p>
            @enderror

            <div class="sa-access-bulk-actions">
                <button class="btn btn-outline" type="button" @click="select(@js($allPermissionNames))">
                    Pilih semua permission
                </button>
                <button class="btn btn-outline" type="button" @click="clear(@js($allPermissionNames))">
                    Kosongkan pilihan
                </button>
            </div>

            <div class="sa-access-modules">
                @foreach ($permissionGroups as $module => $group)
                    @php($modulePermissions = $permissionNamesByModule[$module] ?? [])
                    <fieldset class="sa-access-module">
                        <legend>{{ $group['label'] }}</legend>
                        <div class="sa-access-module-toolbar">
                            @if ($group['navigation_group'])
                                <span>{{ $group['navigation_group'] }}</span>
                            @else
                                <span>Pilih permission untuk modul ini</span>
                            @endif
                            <div class="sa-access-module-actions">
                                <button class="btn btn-outline btn-sm" type="button"
                                    @click="select(@js($modulePermissions))">
                                    Pilih semua modul
                                </button>
                                <button class="btn btn-outline btn-sm" type="button"
                                    @click="clear(@js($modulePermissions))">
                                    Kosongkan modul
                                </button>
                            </div>
                        </div>
                        <div class="sa-access-permission-grid">
                            @foreach ($group['permissions'] as $permission)
                                @if ($permission['exists'])
                                    <label class="sa-access-permission-option">
                                        <input type="checkbox" name="permissions[]" value="{{ $permission['name'] }}"
                                            x-model="selectedPermissions" @checked(in_array($permission['name'], $selectedPermissions, true))>
                                        <span class="sa-access-permission-copy">
                                            <code>{{ $permission['name'] }}</code>
                                            <small>{{ $permission['action_label'] }}</small>
                                        </span>
                                    </label>
                                @endif
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
            </div>

            <div class="sa-access-form-actions">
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
