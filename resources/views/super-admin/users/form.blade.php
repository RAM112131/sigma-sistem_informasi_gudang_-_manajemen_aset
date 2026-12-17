@extends('layouts.app')

@section('title', ($user !== null ? 'Ubah' : 'Tambah') . ' Pengguna — SIGMA')

@section('content')
    @php
        $isEditing = $user !== null;
        $selectedRoles = old('roles', $user?->roles?->pluck('name')->unique()->values()->all() ?? []);
        $selectedRoles = is_array($selectedRoles) ? $selectedRoles : [];
        $currentUnitIds = is_array($user?->unit_bisnis_ids) ? $user->unit_bisnis_ids : [];
        if ($currentUnitIds === []) {
            $currentUnitIds = $user?->unitBisnis
                ?->pluck('id')
                ->map(static fn (mixed $id): string => (string) $id)
                ->all() ?? [];
        }
        $selectedUnitIds = old('unit_bisnis_ids', $currentUnitIds);
        $selectedUnitIds = is_array($selectedUnitIds)
            ? array_map('strval', $selectedUnitIds)
            : [];
        $activeUnitIds = $unitBisnisList
            ->pluck('id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all();
        $selectedUnitIds = array_values(array_intersect(
            array_unique($selectedUnitIds),
            $activeUnitIds,
        ));
        $isSuperAdminSelected = in_array('Super Admin', $selectedRoles, true)
            || in_array('super_admin', $selectedRoles, true);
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
        x-data="{
            selectedRoles: @js($selectedRoles),
            selectedUnitIds: @js($selectedUnitIds),
            unitOpen: false,
            unitOptions: @js($unitBisnisList->map(static fn ($unit): array => [
                'id' => (string) $unit->id,
                'label' => $unit->kode.' — '.$unit->nama,
            ])->values()->all()),
            init() {
                const validIds = this.unitOptions.map((item) => item.id);
                this.selectedUnitIds = [...new Set(
                    this.selectedUnitIds.filter((id) => validIds.includes(id)),
                )];
            },
            toggleUnit(unitId, checked) {
                if (checked) {
                    if (!this.selectedUnitIds.includes(unitId)) {
                        this.selectedUnitIds.push(unitId);
                    }
                    return;
                }
                this.selectedUnitIds = this.selectedUnitIds.filter((id) => id !== unitId);
            },
            unitSummary() {
                const validIds = this.unitOptions.map((item) => item.id);
                const selectedIds = [...new Set(
                    this.selectedUnitIds.filter((id) => validIds.includes(id)),
                )];
                if (selectedIds.length === 0) {
                    return 'Pilih unit bisnis';
                }
                if (selectedIds.length === 1) {
                    const unit = this.unitOptions.find((item) => item.id === selectedIds[0]);
                    return unit ? unit.label : '1 unit dipilih';
                }
                return selectedIds.length + ' unit dipilih';
            }
        }"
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
            <div class="form-group sa-user-unit-selection">
                <label class="form-label" for="unit_bisnis_ids">Unit bisnis</label>
                <div class="sa-user-unit-multiselect"
                    @click.outside="unitOpen = false"
                    @keydown.escape.window="unitOpen = false">
                    <button class="form-control sa-user-unit-trigger" id="unit_bisnis_ids"
                        type="button" @click="unitOpen = !unitOpen"
                        :disabled="selectedRoles.includes('Super Admin') || selectedRoles.includes('super_admin')"
                        :aria-expanded="unitOpen">
                        <span x-text="unitSummary()"></span>
                        <span class="sa-user-unit-chevron" aria-hidden="true">⌄</span>
                    </button>
                    <div class="sa-user-unit-menu" x-show="unitOpen" x-cloak x-transition>
                        @foreach ($unitBisnisList as $unit)
                            <label class="sa-user-unit-choice" for="user-unit-{{ $unit->id }}">
                                <input id="user-unit-{{ $unit->id }}" type="checkbox"
                                    value="{{ $unit->id }}"
                                    @checked(in_array((string) $unit->id, $selectedUnitIds, true))
                                    @change="toggleUnit(@js((string) $unit->id), $event.target.checked)">
                                <span>{{ $unit->kode }} — {{ $unit->nama }}</span>
                            </label>
                        @endforeach
                    </div>
                    <template x-for="unitId in selectedUnitIds" :key="unitId">
                        <input type="hidden" name="unit_bisnis_ids[]" :value="unitId">
                    </template>
                </div>
                @if ($isSuperAdminSelected)
                    <p class="sa-user-global-scope">Cakupan global — seluruh unit bisnis</p>
                @endif
                @error('unit_bisnis_ids')
                    <p class="sa-user-role-assignment-error">{{ $message }}</p>
                @enderror
                @foreach ($errors->get('unit_bisnis_ids.*') as $message)
                    <p class="sa-user-role-assignment-error">{{ $message }}</p>
                @endforeach
            </div>
        </div>

        <fieldset class="sa-user-role-assignments">
            <legend class="form-label">Role pengguna <span class="text-red-700">*</span></legend>
            <p class="sa-user-role-assignments-help">
                Pilih satu atau beberapa role untuk pengguna.
            </p>
            @error('roles')
                <p class="sa-user-role-assignment-error">{{ $message }}</p>
            @enderror
            <div class="sa-user-role-assignment-list">
                @foreach ($roles as $role)
                    @php
                        $isRoleSelected = in_array($role->name, $selectedRoles, true);
                    @endphp
                    <section class="sa-user-role-assignment">
                        <label class="sa-user-role-choice" for="role-{{ $role->id }}">
                            <input id="role-{{ $role->id }}" type="checkbox" name="roles[]"
                                value="{{ $role->name }}" @checked($isRoleSelected) x-model="selectedRoles">
                            <span>{{ $role->name }}</span>
                        </label>
                    </section>
                @endforeach
            </div>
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
