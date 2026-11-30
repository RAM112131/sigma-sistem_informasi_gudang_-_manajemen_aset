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

    <header class="page-header">
        <div>
            <h1 class="page-title">{{ $isEditing ? 'Ubah Role' : 'Tambah Role' }}</h1>
            <p class="page-subtitle">Pilih permission yang akan diberikan kepada role ini.</p>
        </div>
        <a class="btn btn-outline" href="{{ route('admin.roles.index') }}">Kembali</a>
    </header>

    @if ($protected)
        <div class="alert-toast alert-toast-danger" role="alert">
            Role Super Admin dilindungi dan tidak dapat diubah.
        </div>
    @else
        <form class="card" method="POST" x-data="{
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

            <div class="form-group">
                <label class="form-label" for="name">Nama role</label>
                <input class="form-control" id="name" name="name" value="{{ old('name', $role?->name) }}" required
                    maxlength="100">
                @error('name')
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>

            @error('permissions')
                <p class="mb-4 text-sm text-red-700">{{ $message }}</p>
            @enderror
            <div class="mb-6 flex flex-wrap gap-2">
                <button class="btn btn-outline" type="button" @click="select(@js($allPermissionNames))">
                    Pilih semua permission
                </button>
                <button class="btn btn-outline" type="button" @click="clear(@js($allPermissionNames))">
                    Kosongkan pilihan
                </button>
            </div>
            @foreach ($permissionGroups as $module => $group)
                @php($modulePermissions = $permissionNamesByModule[$module] ?? [])
                <fieldset class="mb-6">
                    <legend class="mb-3 text-base font-bold">{{ $group['label'] }}</legend>
                    <div class="mb-3 flex flex-wrap justify-end gap-2">
                        <button class="btn btn-outline" type="button" @click="select(@js($modulePermissions))">
                            Pilih semua modul
                        </button>
                        <button class="btn btn-outline" type="button" @click="clear(@js($modulePermissions))">
                            Kosongkan modul
                        </button>
                    </div>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($group['permissions'] as $permission)
                            @if ($permission['exists'])
                                <label class="flex items-start gap-2 rounded border border-slate-200 p-3">
                                    <input type="checkbox" name="permissions[]" value="{{ $permission['name'] }}"
                                        x-model="selectedPermissions" @checked(in_array($permission['name'], $selectedPermissions, true))>
                                    <span>
                                        <code class="block text-sm">{{ $permission['name'] }}</code>
                                        <span class="text-xs text-slate-500">{{ $permission['action_label'] }}</span>
                                    </span>
                                </label>
                            @endif
                        @endforeach
                    </div>
                </fieldset>
            @endforeach

            <div class="flex flex-wrap gap-3">
                <button class="btn btn-primary" type="submit">{{ $isEditing ? 'Simpan Perubahan' : 'Buat Role' }}</button>
                <a class="btn btn-outline" href="{{ route('admin.roles.index') }}">Batal</a>
            </div>
        </form>
    @endif
@endsection
