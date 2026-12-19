@extends('layouts.app')

@section('title', ($user !== null ? 'Ubah' : 'Tambah') . ' Pengguna — SIGMA')

@section('content')
    @php
        $isEditing = $user !== null;
        $selectedRoles = old('roles', $user?->roles?->pluck('name')->unique()->values()->all() ?? []);
        $selectedRoles = is_array($selectedRoles) ? $selectedRoles : [];
        $currentUnitIds = is_array($user?->unit_bisnis_ids) ? $user->unit_bisnis_ids : [];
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
            isEditing: @js($isEditing),
            selectedRoles: @js($selectedRoles),
            selectedUnitIds: @js($selectedUnitIds),
            unitOpen: false,
            unitOptions: @js($unitBisnisList->map(static fn ($unit): array => [
                'id' => (string) $unit->id,
                'label' => $unit->kode.' — '.$unit->nama,
            ])->values()->all()),
            password: '',
            passwordConfirmation: '',
            passwordTouched: false,
            passwordConfirmationTouched: false,
            showPassword: false,
            showPasswordConfirmation: false,
            init() {
                const validIds = this.unitOptions.map((item) => item.id);
                this.selectedUnitIds = [...new Set(
                    this.selectedUnitIds.filter((id) => validIds.includes(id)),
                )];
            },
            passwordMeetsLength() {
                return this.password.length >= 8;
            },
            passwordHasLetter() {
                return /\p{L}/u.test(this.password);
            },
            passwordHasNumber() {
                return /\d/.test(this.password);
            },
            confirmationMatches() {
                return this.password !== ''
                    && this.passwordConfirmation !== ''
                    && this.password === this.passwordConfirmation;
            },
            passwordError() {
                if (!this.passwordTouched) {
                    return '';
                }
                if (this.password === '') {
                    return this.isEditing ? '' : 'Kata sandi wajib diisi.';
                }
                if (this.password.length < 8) {
                    return 'Kata sandi minimal 8 karakter (saat ini ' + this.password.length + ' karakter).';
                }
                if (!/\p{L}/u.test(this.password)) {
                    return 'Kata sandi harus mengandung minimal satu huruf.';
                }
                if (!/\d/.test(this.password)) {
                    return 'Kata sandi harus mengandung minimal satu angka.';
                }
                return '';
            },
            confirmationError() {
                if (this.password === '' && this.passwordConfirmation === '') {
                    return !this.isEditing && this.passwordConfirmationTouched
                        ? 'Konfirmasi kata sandi wajib diisi.'
                        : '';
                }
                if (this.passwordConfirmation === '') {
                    return this.passwordConfirmationTouched ? 'Konfirmasi kata sandi wajib diisi.' : '';
                }
                if (this.password === '') {
                    return 'Isi kata sandi terlebih dahulu sebelum konfirmasi.';
                }
                if (this.password !== this.passwordConfirmation) {
                    return 'Konfirmasi kata sandi tidak cocok dengan kata sandi.';
                }
                return '';
            },
            handleSubmit(event) {
                this.passwordTouched = true;
                this.passwordConfirmationTouched = true;
                if (this.passwordError() !== '' || this.confirmationError() !== '') {
                    event.preventDefault();
                    this.$nextTick(() => {
                        (this.passwordError() !== ''
                            ? this.$refs.passwordInput
                            : this.$refs.passwordConfirmationInput)?.focus();
                    });
                }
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
                    maxlength="150" required>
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
                <div class="input-wrapper">
                    <input class="form-control has-toggle" :class="{
                            'is-invalid': passwordError() !== '',
                            'is-valid': passwordTouched && password !== '' && passwordError() === '',
                        }" id="password" type="password" :type="showPassword ? 'text' : 'password'"
                        name="password" x-model="password" x-ref="passwordInput" @input="passwordTouched = true"
                        @blur="passwordTouched = true" :aria-invalid="passwordError() !== '' ? 'true' : 'false'"
                        aria-describedby="password-checklist" @required(!$isEditing)
                        autocomplete="new-password">
                    <button type="button" class="input-toggle-btn" @click="showPassword = !showPassword"
                        :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                        :aria-pressed="showPassword ? 'true' : 'false'">
                        <svg x-show="!showPassword" style="width: 18px; height: 18px;" width="18" height="18"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            class="icon-inline" aria-hidden="true">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                            <circle cx="12" cy="12" r="3" />
                        </svg>
                        <svg x-show="showPassword" x-cloak style="width: 18px; height: 18px;" width="18"
                            height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            class="icon-inline" aria-hidden="true">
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
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>
            <div class="form-group">
                <label class="form-label" for="password_confirmation">Konfirmasi kata sandi</label>
                <div class="input-wrapper">
                    <input class="form-control has-toggle" :class="{
                            'is-invalid': confirmationError() !== '',
                            'is-valid': passwordConfirmationTouched && passwordConfirmation !== '' && confirmationError() === '',
                        }" id="password_confirmation" type="password"
                        :type="showPasswordConfirmation ? 'text' : 'password'" name="password_confirmation"
                        x-model="passwordConfirmation" x-ref="passwordConfirmationInput"
                        @input="passwordConfirmationTouched = true" @blur="passwordConfirmationTouched = true"
                        :aria-invalid="confirmationError() !== '' ? 'true' : 'false'"
                        aria-describedby="password-confirmation-checklist"
                        @required(!$isEditing) autocomplete="new-password">
                    <button type="button" class="input-toggle-btn"
                        @click="showPasswordConfirmation = !showPasswordConfirmation"
                        :aria-label="showPasswordConfirmation ? 'Sembunyikan konfirmasi kata sandi' : 'Tampilkan konfirmasi kata sandi'"
                        :aria-pressed="showPasswordConfirmation ? 'true' : 'false'">
                        <svg x-show="!showPasswordConfirmation" style="width: 18px; height: 18px;" width="18"
                            height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            class="icon-inline" aria-hidden="true">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                            <circle cx="12" cy="12" r="3" />
                        </svg>
                        <svg x-show="showPasswordConfirmation" x-cloak style="width: 18px; height: 18px;"
                            width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2" class="icon-inline" aria-hidden="true">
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
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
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
                                    name="unit_bisnis_ids[]"
                                    value="{{ $unit->id }}"
                                    @checked(in_array((string) $unit->id, $selectedUnitIds, true))
                                    @change="toggleUnit(@js((string) $unit->id), $event.target.checked)">
                                <span>{{ $unit->kode }} — {{ $unit->nama }}</span>
                            </label>
                        @endforeach
                    </div>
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
