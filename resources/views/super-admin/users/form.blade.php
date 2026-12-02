@extends('layouts.app')

@section('title', ($user !== null ? 'Ubah' : 'Tambah') . ' Pengguna — SIGMA')

@section('content')
    @php
        $isEditing = $user !== null;
        $selectedRoles = old('roles', $user?->roles?->pluck('name')->all() ?? []);
        $selectedRoles = is_array($selectedRoles) ? $selectedRoles : [];
        $selectedGudangIds = old('gudang_ids', $user?->gudang?->pluck('id')->all() ?? []);
        $selectedGudangIds = is_array($selectedGudangIds) ? array_map('strval', $selectedGudangIds) : [];
    @endphp

    <header class="page-header">
        <div>
            <h1 class="page-title">{{ $isEditing ? 'Ubah Pengguna' : 'Tambah Pengguna' }}</h1>
            <p class="page-subtitle">Tentukan kredensial, role, status akun, dan gudang yang dapat diakses.</p>
        </div>
        @can('admin.users.read')
            <a class="btn btn-outline" href="{{ route('admin.users.index') }}">Kembali</a>
        @endcan
    </header>

    <form class="card" method="POST"
        action="{{ $isEditing ? route('admin.users.update', $user) : route('admin.users.store') }}">
        @csrf
        @if ($isEditing)
            @method('PUT')
        @endif

        <div class="grid grid-cols-1 gap-x-6 md:grid-cols-2">
            <div class="form-group">
                <label class="form-label" for="name">Nama</label>
                <input class="form-control" id="name" name="name" value="{{ old('name', $user?->name) }}" required>
                @error('name')
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>
            <div class="form-group">
                <label class="form-label" for="username">Username</label>
                <input class="form-control" id="username" name="username" value="{{ old('username', $user?->username) }}"
                    autocomplete="username" required>
                @error('username')
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>
            <div class="form-group">
                <label class="form-label"
                    for="password">{{ $isEditing ? 'Kata sandi baru (opsional)' : 'Kata sandi' }}</label>
                <input class="form-control" id="password" type="password" name="password" @required(!$isEditing)
                    autocomplete="new-password">
                @error('password')
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>
            <div class="form-group">
                <label class="form-label" for="password_confirmation">Konfirmasi kata sandi</label>
                <input class="form-control" id="password_confirmation" type="password" name="password_confirmation"
                    @required(!$isEditing) autocomplete="new-password">
            </div>
            <div class="form-group">
                <label class="form-label" for="is_aktif">Status akun</label>
                <select class="form-control" id="is_aktif" name="is_aktif" required>
                    <option value="1" @selected((string) old('is_aktif', (int) ($user?->is_aktif ?? true)) === '1')>Aktif</option>
                    <option value="0" @selected((string) old('is_aktif', (int) ($user?->is_aktif ?? true)) === '0')>Nonaktif</option>
                </select>
                @error('is_aktif')
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <fieldset class="mb-6">
            <legend class="mb-2 text-base font-bold">Role <span class="text-red-700">*</span></legend>
            @error('roles')
                <p class="mb-2 text-sm text-red-700">{{ $message }}</p>
            @enderror
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($roles as $role)
                    <label class="flex items-center gap-2 rounded border border-slate-200 p-3">
                        <input type="checkbox" name="roles[]" value="{{ $role->name }}" @checked(in_array($role->name, $selectedRoles, true))>
                        <span>{{ $role->name }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <fieldset class="mb-6">
            <legend class="mb-2 text-base font-bold">Penugasan gudang (integrasi SIGMA2)</legend>
            <p class="mb-2 text-sm text-slate-500">
                Penugasan gudang membatasi konteks operasional role biasa. Super Admin dapat memilih seluruh gudang aktif tanpa penugasan khusus.
            </p>
            @error('gudang_ids')
                <p class="mb-2 text-sm text-red-700">{{ $message }}</p>
            @enderror
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($gudangs as $gudang)
                    <label class="flex items-center gap-2 rounded border border-slate-200 p-3">
                        <input type="checkbox" name="gudang_ids[]" value="{{ $gudang->id }}"
                            @checked(in_array((string) $gudang->id, $selectedGudangIds, true))>
                        <span>
                            {{ $gudang->nama }}
                            <small class="block text-slate-500">
                                {{ $gudang->kode }} · {{ $gudang->jenis_label }} ·
                                {{ $gudang->is_aktif ? 'Aktif' : 'Nonaktif' }}
                            </small>
                        </span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <div class="flex flex-wrap gap-3">
            <button class="btn btn-primary" type="submit">{{ $isEditing ? 'Simpan Perubahan' : 'Buat Pengguna' }}</button>
            @can('admin.users.read')
                <a class="btn btn-outline" href="{{ route('admin.users.index') }}">Batal</a>
            @endcan
        </div>
    </form>
@endsection
