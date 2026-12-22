export function createSuperAdminUserForm({
    isEditing = false,
    selectedRoles = [],
    selectedUnitIds = [],
    unitOptions = [],
} = {}) {
    return {
        isEditing,
        selectedRoles: Array.isArray(selectedRoles) ? selectedRoles : [],
        selectedUnitIds: Array.isArray(selectedUnitIds) ? selectedUnitIds.map(String) : [],
        unitOptions: Array.isArray(unitOptions) ? unitOptions : [],
        unitOpen: false,
        unitSearch: '',
        password: '',
        passwordConfirmation: '',
        passwordTouched: false,
        passwordConfirmationTouched: false,
        showPassword: false,
        showPasswordConfirmation: false,

        init() {
            const validIds = this.unitOptions.map((item) => item.id);
            this.selectedUnitIds = [...new Set(this.selectedUnitIds.filter((id) => validIds.includes(id)))];
        },

        isSuperAdminSelected() {
            return this.selectedRoles.includes('Super Admin') || this.selectedRoles.includes('super_admin');
        },

        openUnitPicker() {
            if (this.isSuperAdminSelected()) {
                return;
            }
            if (window.matchMedia('(max-width: 767px)').matches) {
                this.$dispatch('open-sheet', 'sa-user-unit-picker');
                return;
            }
            this.unitOpen = !this.unitOpen;
        },

        filteredUnits() {
            const q = (this.unitSearch || '').trim().toLowerCase();
            if (!q) {
                return this.unitOptions;
            }
            return this.unitOptions.filter((unit) => String(unit.label).toLowerCase().includes(q));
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
            return (
                this.password !== '' &&
                this.passwordConfirmation !== '' &&
                this.password === this.passwordConfirmation
            );
        },

        passwordError() {
            if (!this.passwordTouched) {
                return '';
            }
            if (this.password === '') {
                return this.isEditing ? '' : 'Kata sandi wajib diisi.';
            }
            if (this.password.length < 8) {
                return `Kata sandi minimal 8 karakter (saat ini ${this.password.length} karakter).`;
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
                        : this.$refs.passwordConfirmationInput
                    )?.focus();
                });
            }
        },

        toggleUnit(unitId, checked) {
            const id = String(unitId);
            if (checked) {
                if (!this.selectedUnitIds.includes(id)) {
                    this.selectedUnitIds.push(id);
                }
                return;
            }
            this.selectedUnitIds = this.selectedUnitIds.filter((item) => item !== id);
        },

        unitSummary() {
            if (this.isSuperAdminSelected()) {
                return 'Seluruh unit bisnis (Global)';
            }
            const validIds = this.unitOptions.map((item) => item.id);
            const selectedIds = [...new Set(this.selectedUnitIds.filter((id) => validIds.includes(id)))];
            if (selectedIds.length === 0) {
                return 'Pilih unit bisnis';
            }
            if (selectedIds.length === 1) {
                const unit = this.unitOptions.find((item) => item.id === selectedIds[0]);
                return unit ? unit.label : '1 unit dipilih';
            }
            return `${selectedIds.length} unit dipilih`;
        },
    };
}
