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
                $currentRoleUnits[$assignedRole->id] ??= [];
                $currentRoleUnits[$assignedRole->id][] = (string) $unitId;
            }
        }
        $selectedUnitsByRole = old('unit_bisnis_by_role', $currentRoleUnits);
        $selectedUnitsByRole = is_array($selectedUnitsByRole) ? $selectedUnitsByRole : [];
        foreach ($selectedUnitsByRole as $roleId => $unitIds) {
            $unitIds = is_array($unitIds) ? $unitIds : [$unitIds];
            $selectedUnitsByRole[$roleId] = array_map('strval', $unitIds);
        }
        $allowedUnitsByRole = [];
        foreach ($rolesByUnit as $unitId => $unitRoles) {
            foreach ($unitRoles as $eligibleRole) {
                $allowedUnitsByRole[$eligibleRole->id][] = (string) $unitId;
            }
        }
    @endphp

    <header class="page-header sa-user-form-header">
        <div>
            <h1 class="page-title">{{ $isEditing ? 'Ubah Pengguna' : 'Tambah Pengguna' }}</h1>
            <p class="page-subtitle">Tentukan kredensial, role, cakupan unit, dan status akun pengguna.</p>
        </div>
        @can('admin.users.read')
            <a class="btn btn-outline" href="{{ route('admin.users.index') }}">Kembali</a>
        @endcan
    </header>

    <form class="card sa-user-form" method="POST"
        action="{{ $isEditing ? route('admin.users.update', $user) : route('admin.users.store') }}">
        @csrf
        @if ($isEditing)
            @method('PUT')
        @endif

        <div class="sa-user-form-fields">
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

        <fieldset class="sa-user-role-assignments" x-data="{
            selectedRoles: @js($selectedRoles),
            selectedUnitsByRole: @js($selectedUnitsByRole),
            allowedUnitsByRole: @js($allowedUnitsByRole),
            assignedToOtherUnit(roleId, unitId) {
                const allowedUnitIds = this.allowedUnitsByRole[roleId] || [];
                return (this.selectedUnitsByRole[roleId] || []).some((assignedUnitId) =>
                    assignedUnitId !== unitId && allowedUnitIds.includes(assignedUnitId)
                );
            },
            setRoleAssignment(roleId, roleName, unitId, checked) {
                this.selectedUnitsByRole[roleId] = checked ? [unitId] : [];
                this.selectedRoles = checked
                    ? [...new Set([...this.selectedRoles, roleName])]
                    : this.selectedRoles.filter((selectedRole) => selectedRole !== roleName);
            }
        }">
            <legend class="form-label">Role dan cakupan unit <span class="text-red-700">*</span></legend>
            <p class="sa-user-role-assignments-help">
                Pilih unit satu kali, lalu centang role yang berlaku di unit tersebut. Cakupan unit mengikuti role;
                Super Admin mencakup seluruh unit.
            </p>
            @error('roles')
                <p class="sa-user-role-assignment-error">{{ $message }}</p>
            @enderror
            @error('unit_bisnis_by_role')
                <p class="sa-user-role-assignment-error">{{ $message }}</p>
            @enderror

            @foreach ($roles as $role)
                @php($isRoleSelected = in_array($role->name, $selectedRoles, true))
                <input type="hidden" name="roles[]" value="{{ $role->name }}"
                    @disabled(!$isRoleSelected) :disabled="!selectedRoles.includes(@js($role->name))">
            @endforeach

            <section class="sa-user-global-assignment">
                @foreach ($roles as $role)
                    @php
                        $isGlobalRole = in_array($role->name, ['Super Admin', 'super_admin'], true);
                        $isRoleSelected = in_array($role->name, $selectedRoles, true);
                    @endphp
                    @if ($isGlobalRole)
                        <div class="sa-user-global-role">
                            <label class="sa-user-role-choice" for="role-{{ $role->id }}">
                                <input id="role-{{ $role->id }}" type="checkbox" value="{{ $role->name }}"
                                    @checked($isRoleSelected) x-model="selectedRoles">
                                <span>{{ $role->name }}</span>
                            </label>
                            <div>
                                <p class="sa-user-global-scope">Cakupan global — seluruh unit bisnis</p>
                                <div class="sa-user-global-units">
                                    @foreach ($unitBisnisList as $unit)
                                        <label class="sa-user-unit-choice"
                                            for="global-unit-{{ $role->id }}-{{ $unit->id }}">
                                            <input id="global-unit-{{ $role->id }}-{{ $unit->id }}" type="checkbox"
                                                value="{{ $unit->id }}" @checked($isRoleSelected) disabled
                                                :checked="selectedRoles.includes(@js($role->name))">
                                            <span>{{ $unit->kode }} — {{ $unit->nama }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endif
                @endforeach
            </section>

            <div class="sa-user-unit-assignment-list">
                @foreach ($unitBisnisList as $unit)
                    @php($unitRoles = $rolesByUnit[$unit->id] ?? collect())
                    @if ($unitRoles->isNotEmpty())
                        <section class="sa-user-unit-assignment" data-unit-business-id="{{ $unit->id }}">
                            <h3 class="sa-user-unit-assignment-title">{{ $unit->kode }} — {{ $unit->nama }}</h3>
                            <div class="sa-user-unit-role-list">
                                @foreach ($unitRoles as $role)
                                    @php
                                        $isRoleSelected = in_array($role->name, $selectedRoles, true);
                                        $selectedRoleUnitIds = $selectedUnitsByRole[$role->id] ?? [];
                                    @endphp
                                    <label class="sa-user-unit-role-choice"
                                        for="role-unit-{{ $role->id }}-{{ $unit->id }}">
                                        <input id="role-unit-{{ $role->id }}-{{ $unit->id }}" type="checkbox"
                                            name="unit_bisnis_by_role[{{ $role->id }}][]" value="{{ $unit->id }}"
                                            @checked(in_array((string) $unit->id, $selectedRoleUnitIds, true))
                                            :checked="(selectedUnitsByRole[@js((string) $role->id)] || []).includes(@js((string) $unit->id))"
                                            :disabled="assignedToOtherUnit(@js((string) $role->id), @js((string) $unit->id))"
                                            @change="setRoleAssignment(@js((string) $role->id), @js($role->name), @js((string) $unit->id), $event.target.checked)">
                                        <span>{{ $role->name }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </section>
                    @endif
                @endforeach
            </div>

            @foreach ($roles as $role)
                @if (!in_array($role->name, ['Super Admin', 'super_admin'], true))
                    @php($unitField = "unit_bisnis_by_role.{$role->id}")
                    @error($unitField)
                        <p class="sa-user-role-assignment-error">{{ $message }}</p>
                    @enderror
                    @foreach ($errors->get("{$unitField}.*") as $message)
                        <p class="sa-user-role-assignment-error">{{ $message }}</p>
                    @endforeach
                @endif
            @endforeach
        </fieldset>

        <div class="sa-user-form-actions">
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
