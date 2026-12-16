@extends('layouts.app')

@section('title', ($user !== null ? 'Ubah' : 'Tambah') . ' Pengguna — SIGMA')

@section('content')
    @php
        $isEditing = $user !== null;
        $selectedRoles = old('roles', $user?->roles?->pluck('name')->unique()->values()->all() ?? []);
        $selectedRoles = is_array($selectedRoles) ? $selectedRoles : [];
        $currentRoleUnits = [];
        foreach ($user?->roles ?? [] as $assignedRole) {
            $unitId = $assignedRole->pivot->unit_bisnis_id;
            if ($unitId !== null) {
                $currentRoleUnits[$assignedRole->id][] = (string) $unitId;
            }
        }
        $selectedUnitsByRole = old('unit_bisnis_by_role', $currentRoleUnits);
        $selectedUnitsByRole = is_array($selectedUnitsByRole) ? $selectedUnitsByRole : [];
    @endphp

    <header class="page-header">
        <div>
            <h1 class="page-title">{{ $isEditing ? 'Ubah Pengguna' : 'Tambah Pengguna' }}</h1>
            <p class="page-subtitle">Tentukan kredensial, role, cakupan unit, dan status akun pengguna.</p>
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

        <fieldset class="sa-user-role-assignments" x-data="{ selectedRoles: @js($selectedRoles) }">
            <legend class="form-label">Role dan cakupan unit <span class="text-red-700">*</span></legend>
            <p class="sa-user-role-assignments-help">
                Pilih role dan satu atau beberapa unit tempat pengguna menjalankan role tersebut. Super Admin memiliki
                akses global.
            </p>
            @error('roles')
                <p class="sa-user-role-assignment-error">{{ $message }}</p>
            @enderror
            @error('unit_bisnis_by_role')
                <p class="sa-user-role-assignment-error">{{ $message }}</p>
            @enderror
            <div class="sa-user-role-assignment-list">
                @foreach ($roles as $role)
                    @php
                        $isGlobalRole = in_array($role->name, ['Super Admin', 'super_admin'], true);
                        $isRoleSelected = in_array($role->name, $selectedRoles, true);
                        $selectedRoleUnitIds = array_map(
                            'strval',
                            (array) ($selectedUnitsByRole[$role->id] ?? []),
                        );
                        $unitField = "unit_bisnis_by_role.{$role->id}";
                    @endphp
                    <section class="sa-user-role-assignment">
                        <label class="sa-user-role-choice" for="role-{{ $role->id }}">
                            <input id="role-{{ $role->id }}" type="checkbox" name="roles[]"
                                value="{{ $role->name }}" @checked($isRoleSelected) x-model="selectedRoles">
                            <span>{{ $role->name }}</span>
                        </label>
                        @if ($isGlobalRole)
                            <p class="sa-user-global-scope">Cakupan global — seluruh unit bisnis</p>
                        @else
                            <span class="sa-user-role-units-label">Unit bisnis untuk role ini</span>
                            <div class="sa-user-role-unit-list" role="group"
                                aria-label="Unit bisnis untuk role {{ $role->name }}">
                                @forelse ($unitBisnisList as $unit)
                                    <label class="sa-user-role-unit-option">
                                        <input type="checkbox" name="unit_bisnis_by_role[{{ $role->id }}][]"
                                            value="{{ $unit->id }}"
                                            @checked(in_array((string) $unit->id, $selectedRoleUnitIds, true))
                                            @disabled(!$isRoleSelected)
                                            :disabled="!selectedRoles.includes(@js($role->name))">
                                        <span>{{ $unit->kode }} — {{ $unit->nama }}</span>
                                    </label>
                                @empty
                                    <span class="sa-user-role-units-help">Belum ada unit bisnis aktif.</span>
                                @endforelse
                            </div>
                            <p class="sa-user-role-units-help">Pilih satu atau beberapa unit sesuai cakupan tugas role.</p>
                            @error($unitField)
                                <p class="sa-user-role-assignment-error">{{ $message }}</p>
                            @enderror
                        @endif
                    </section>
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

    @push('styles')
        @vite('resources/css/pages/super-admin/users/form.css')
    @endpush
@endsection
