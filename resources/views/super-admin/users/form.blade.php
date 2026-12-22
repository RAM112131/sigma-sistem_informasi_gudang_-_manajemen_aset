@extends('layouts.app')

@section('title', ($user !== null ? 'Ubah' : 'Tambah') . ' Pengguna — SIGMA')
@section('mobile_title', $user !== null ? 'Ubah Pengguna' : 'Tambah Pengguna')
@section('back_url', route('admin.users.index'))
@section('hide_bottom_nav', '1')

@section('content')
    @php
        $isEditing = $user !== null;
        $selectedRoles = old('roles', $user?->roles?->pluck('name')->unique()->values()->all() ?? []);
        $selectedRoles = is_array($selectedRoles) ? $selectedRoles : [];
        $currentUnitIds = is_array($user?->unit_bisnis_ids) ? $user->unit_bisnis_ids : [];
        $selectedUnitIds = old('unit_bisnis_ids', $currentUnitIds);
        $selectedUnitIds = is_array($selectedUnitIds) ? array_map('strval', $selectedUnitIds) : [];
        $activeUnitIds = $unitBisnisList->pluck('id')->map(static fn(mixed $id): string => (string) $id)->all();
        $selectedUnitIds = array_values(array_intersect(array_unique($selectedUnitIds), $activeUnitIds));
        $unitOptions = $unitBisnisList
            ->map(
                static fn($unit): array => [
                    'id' => (string) $unit->id,
                    'label' => $unit->kode . ' — ' . $unit->nama,
                ],
            )
            ->values()
            ->all();
    @endphp

    <header class="page-header sa-user-form-header">
        <div>
            <h1 class="page-title">{{ $isEditing ? 'Ubah Pengguna' : 'Tambah Pengguna' }}</h1>
            <p class="page-subtitle">Tentukan kredensial, role, cakupan unit, dan status akun pengguna.</p>
        </div>
        @can('admin.users.read')
            <a class="btn btn-outline sa-user-form-back" href="{{ route('admin.users.index') }}">Kembali</a>
        @endcan
    </header>

    <form class="card sa-user-form" method="POST" x-data="superAdminUserForm({
        isEditing: @js($isEditing),
        selectedRoles: @js($selectedRoles),
        selectedUnitIds: @js($selectedUnitIds),
        unitOptions: @js($unitOptions),
    })"
        action="{{ $isEditing ? route('admin.users.update', $user) : route('admin.users.store') }}"
        @submit="handleSubmit($event)">
        @csrf
        @if ($isEditing)
            @method('PUT')
        @endif

        <div class="sa-user-form-fields">
            <div class="form-group">
                <label class="form-label" for="name">Nama</label>
                <input class="form-control" id="name" name="name" value="{{ old('name', $user?->name) }}"
                    maxlength="150" autocomplete="name" required>
                @error('name')
                    <p class="sa-user-role-assignment-error">{{ $message }}</p>
                @enderror
            </div>
            <div class="form-group">
                <label class="form-label" for="username">Username</label>
                <input class="form-control" id="username" name="username" value="{{ old('username', $user?->username) }}"
                    autocomplete="username" autocapitalize="none" required>
                @error('username')
                    <p class="sa-user-role-assignment-error">{{ $message }}</p>
                @enderror
            </div>
            <div class="form-group">
                <label class="form-label"
                    for="password">{{ $isEditing ? 'Kata sandi baru (opsional)' : 'Kata sandi' }}</label>
                <div class="input-wrapper">
                    <input class="form-control has-toggle"
                        :class="{
                            'is-invalid': passwordError() !== '',
                            'is-valid': passwordTouched && password !== '' && passwordError() === '',
                        }"
                        id="password" type="password" :type="showPassword ? 'text' : 'password'" name="password"
                        x-model="password" x-ref="passwordInput" @input="passwordTouched = true"
                        @blur="passwordTouched = true" :aria-invalid="passwordError() !== '' ? 'true' : 'false'"
                        aria-describedby="password-checklist" @required(!$isEditing) autocomplete="new-password">
                    <button type="button" class="input-toggle-btn" @click="showPassword = !showPassword"
                        :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                        :aria-pressed="showPassword ? 'true' : 'false'">
                        <svg x-show="!showPassword" width="18" height="18" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2" class="icon-inline" aria-hidden="true">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                            <circle cx="12" cy="12" r="3" />
                        </svg>
                        <svg x-show="showPassword" x-cloak width="18" height="18" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2" class="icon-inline" aria-hidden="true">
                            <path
                                d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24" />
                            <line x1="1" y1="1" x2="23" y2="23" />
                        </svg>
                    </button>
                </div>
                <ul class="sa-user-password-checklist" id="password-checklist">
                    <li class="sa-user-password-check" :class="{ 'is-met': passwordMeetsLength() }">
                        <span class="sa-user-password-check-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                                stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="20 6 9 17 4 12" />
                            </svg>
                        </span>
                        <span>Minimal 8 karakter</span>
                    </li>
                    <li class="sa-user-password-check" :class="{ 'is-met': passwordHasLetter() }">
                        <span class="sa-user-password-check-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                                stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="20 6 9 17 4 12" />
                            </svg>
                        </span>
                        <span>Terdapat minimal satu huruf</span>
                    </li>
                    <li class="sa-user-password-check" :class="{ 'is-met': passwordHasNumber() }">
                        <span class="sa-user-password-check-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                                stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="20 6 9 17 4 12" />
                            </svg>
                        </span>
                        <span>Terdapat minimal satu angka</span>
                    </li>
                </ul>
                @error('password')
                    <p class="sa-user-role-assignment-error">{{ $message }}</p>
                @enderror
            </div>
            <div class="form-group">
                <label class="form-label" for="password_confirmation">Konfirmasi kata sandi</label>
                <div class="input-wrapper">
                    <input class="form-control has-toggle"
                        :class="{
                            'is-invalid': confirmationError() !== '',
                            'is-valid': passwordConfirmationTouched && passwordConfirmation !== '' &&
                                confirmationError() === '',
                        }"
                        id="password_confirmation" type="password" :type="showPasswordConfirmation ? 'text' : 'password'"
                        name="password_confirmation" x-model="passwordConfirmation" x-ref="passwordConfirmationInput"
                        @input="passwordConfirmationTouched = true" @blur="passwordConfirmationTouched = true"
                        :aria-invalid="confirmationError() !== '' ? 'true' : 'false'"
                        aria-describedby="password-confirmation-checklist" @required(!$isEditing) autocomplete="new-password">
                    <button type="button" class="input-toggle-btn"
                        @click="showPasswordConfirmation = !showPasswordConfirmation"
                        :aria-label="showPasswordConfirmation ? 'Sembunyikan konfirmasi kata sandi' :
                            'Tampilkan konfirmasi kata sandi'"
                        :aria-pressed="showPasswordConfirmation ? 'true' : 'false'">
                        <svg x-show="!showPasswordConfirmation" width="18" height="18" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2" class="icon-inline"
                            aria-hidden="true">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                            <circle cx="12" cy="12" r="3" />
                        </svg>
                        <svg x-show="showPasswordConfirmation" x-cloak width="18" height="18" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2" class="icon-inline"
                            aria-hidden="true">
                            <path
                                d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24" />
                            <line x1="1" y1="1" x2="23" y2="23" />
                        </svg>
                    </button>
                </div>
                <ul class="sa-user-password-checklist" id="password-confirmation-checklist">
                    <li class="sa-user-password-check" :class="{ 'is-met': confirmationMatches() }">
                        <span class="sa-user-password-check-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                                stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="20 6 9 17 4 12" />
                            </svg>
                        </span>
                        <span>Kata sandi dan konfirmasi cocok</span>
                    </li>
                </ul>
                @error('password_confirmation')
                    <p class="sa-user-role-assignment-error">{{ $message }}</p>
                @enderror
            </div>
            <div class="form-group">
                <label class="form-label" for="is_aktif">Status akun</label>
                <select class="form-control" id="is_aktif" name="is_aktif" required>
                    <option value="1" @selected((string) old('is_aktif', (int) ($user?->is_aktif ?? true)) === '1')>Aktif</option>
                    <option value="0" @selected((string) old('is_aktif', (int) ($user?->is_aktif ?? true)) === '0')>Nonaktif</option>
                </select>
                @error('is_aktif')
                    <p class="sa-user-role-assignment-error">{{ $message }}</p>
                @enderror
            </div>
            <div class="form-group sa-user-unit-selection">
                <label class="form-label" for="unit_bisnis_ids">Unit bisnis</label>
                <div class="sa-user-unit-multiselect" @click.outside="unitOpen = false"
                    @keydown.escape.window="unitOpen = false">
                    <button class="form-control sa-user-unit-trigger" id="unit_bisnis_ids" type="button"
                        @click="openUnitPicker()" :disabled="isSuperAdminSelected()"
                        :aria-expanded="unitOpen.toString()">
                        <span x-text="unitSummary()"></span>
                        <span class="sa-user-unit-chevron" aria-hidden="true">&#8964;</span>
                    </button>
                    <div class="sa-user-unit-menu" x-show="unitOpen" x-cloak x-transition>
                        @foreach ($unitBisnisList as $unit)
                            <label class="sa-user-unit-choice" for="user-unit-desktop-{{ $unit->id }}">
                                <input id="user-unit-desktop-{{ $unit->id }}" type="checkbox"
                                    value="{{ $unit->id }}"
                                    :checked="selectedUnitIds.includes(@js((string) $unit->id))"
                                    @change="toggleUnit(@js((string) $unit->id), $event.target.checked)">
                                <span>{{ $unit->kode }} — {{ $unit->nama }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                {{-- Hidden inputs so selected units always submit cleanly on both mobile sheet & desktop dropdown --}}
                <template x-for="unitId in selectedUnitIds" :key="unitId">
                    <input type="hidden" name="unit_bisnis_ids[]" :value="unitId"
                        :disabled="isSuperAdminSelected()">
                </template>

                <p class="sa-user-global-scope" x-show="isSuperAdminSelected()" x-cloak>
                    Cakupan global — seluruh unit bisnis
                </p>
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
                    <label class="sa-user-role-assignment sa-user-role-choice"
                        :class="{ 'is-selected': selectedRoles.includes(@js($role->name)) }"
                        for="role-{{ $role->id }}">
                        <input id="role-{{ $role->id }}" type="checkbox" name="roles[]"
                            value="{{ $role->name }}" @checked($isRoleSelected) x-model="selectedRoles">
                        <span>{{ $role->name }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <div class="sa-user-form-actions">
            @can('admin.users.read')
                <a class="btn btn-outline sa-user-form-btn" href="{{ route('admin.users.index') }}">Batal</a>
            @endcan
            <button class="btn btn-primary sa-user-form-btn"
                type="submit">{{ $isEditing ? 'Simpan Perubahan' : 'Buat Pengguna' }}</button>
        </div>

        <x-ui.bottom-sheet name="sa-user-unit-picker" title="Pilih Unit Bisnis">
            <div class="sa-unit-sheet">
                <input type="search" x-model="unitSearch" class="form-control sa-unit-sheet-search"
                    placeholder="Cari kode atau nama unit..." aria-label="Cari unit bisnis">
                <div class="sa-unit-sheet-list">
                    <template x-for="unit in filteredUnits()" :key="unit.id">
                        <label class="sa-user-unit-choice sa-unit-sheet-row"
                            :class="{ 'is-selected': selectedUnitIds.includes(unit.id) }">
                            <input type="checkbox" :value="unit.id" :checked="selectedUnitIds.includes(unit.id)"
                                @change="toggleUnit(unit.id, $event.target.checked)">
                            <span x-text="unit.label"></span>
                        </label>
                    </template>
                    <p class="sa-unit-sheet-empty" x-show="filteredUnits().length === 0">
                        Tidak ada unit yang cocok.
                    </p>
                </div>
                <button type="button" class="btn btn-primary sa-user-sheet-done"
                    @click="$dispatch('close-sheet', 'sa-user-unit-picker')">
                    Selesai (<span x-text="selectedUnitIds.length"></span>)
                </button>
            </div>
        </x-ui.bottom-sheet>
    </form>

    @push('styles')
        @vite('resources/css/pages/super-admin/users/form.css')
    @endpush
@endsection
