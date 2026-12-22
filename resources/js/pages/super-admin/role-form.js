export function createSuperAdminRoleForm({
    selectedPermissions = [],
    requiredPermissions = [],
    rows = [],
    sections = [],
    initialStep = 1,
    initialOpenGroups = [],
} = {}) {
    return {
        selectedPermissions: Array.isArray(selectedPermissions) ? [...new Set(selectedPermissions)] : [],
        requiredPermissions: Array.isArray(requiredPermissions) ? requiredPermissions : [],
        rows: Array.isArray(rows) ? rows : [],
        sections: Array.isArray(sections) ? sections : [],
        step: initialStep,
        stepError: '',
        openGroups: Array.isArray(initialOpenGroups) ? [...initialOpenGroups] : [],
        search: '',
        statusFilter: 'all',

        validateStepOne() {
            const nameInput = this.$refs.roleNameInput;
            const value = (nameInput?.value || '').trim();
            if (value === '') {
                this.stepError = 'Nama role wajib diisi sebelum lanjut ke hak akses.';
                this.$nextTick(() => nameInput?.focus());
                return false;
            }
            this.stepError = '';
            return true;
        },

        goToStep(target) {
            if (target === 2 && !this.validateStepOne()) {
                return;
            }
            this.step = target;
            this.stepError = '';
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        nextStep() {
            this.goToStep(2);
        },

        prevStep() {
            this.goToStep(1);
        },

        toggleGroup(key) {
            if (this.openGroups.includes(key)) {
                this.openGroups = this.openGroups.filter((item) => item !== key);
                return;
            }
            this.openGroups = [...this.openGroups, key];
        },

        isGroupOpen(key) {
            if ((this.search || '').trim() !== '' || this.statusFilter !== 'all') {
                return true;
            }
            return this.openGroups.includes(key);
        },

        select(names) {
            this.selectedPermissions = Array.from(new Set([...this.selectedPermissions, ...names]));
        },

        clear(names) {
            this.selectedPermissions = this.selectedPermissions.filter(
                (name) => !names.includes(name) || this.requiredPermissions.includes(name),
            );
        },

        toggle(names, checked) {
            checked ? this.select(names) : this.clear(names);
        },

        toggleNames(names) {
            this.isSelected(names) ? this.clear(names) : this.select(names);
        },

        isSelected(names) {
            return names.length > 0 && names.every((name) => this.selectedPermissions.includes(name));
        },

        isPartiallySelected(names) {
            const selected = this.countSelected(names);
            return selected > 0 && selected < names.length;
        },

        countSelected(names) {
            return names.filter((name) => this.selectedPermissions.includes(name)).length;
        },

        countSelectedCells(cells) {
            return cells.filter((names) => names.some((name) => this.selectedPermissions.includes(name))).length;
        },

        rowMatches(searchText = '', allNames = []) {
            const query = (this.search || '').trim().toLocaleLowerCase();
            if (query !== '' && !String(searchText).toLocaleLowerCase().includes(query)) {
                return false;
            }

            if (this.statusFilter === 'selected') {
                return allNames.some((name) => this.selectedPermissions.includes(name));
            }
            if (this.statusFilter === 'unselected') {
                return allNames.some((name) => !this.selectedPermissions.includes(name));
            }

            return true;
        },

        sectionHasMatches(sectionKey) {
            const section = this.sections.find((s) => s.key === sectionKey);
            if (!section) {
                return false;
            }
            return (section.rows || []).some((row) => this.rowMatches(row.search, row.allNames));
        },

        hasAnyVisibleRow() {
            return this.rows.some((row) => this.rowMatches(row.search, row.allNames));
        },

        activeFilterCount() {
            return this.statusFilter !== 'all' ? 1 : 0;
        },

        statusFilterLabel() {
            if (this.statusFilter === 'selected') {
                return 'Dipilih';
            }
            if (this.statusFilter === 'unselected') {
                return 'Belum dipilih';
            }
            return 'Semua';
        },

        applyMobileFilter() {
            this.$dispatch('close-sheet', 'sa-perm-filter');
        },

        resetFilters() {
            this.search = '';
            this.statusFilter = 'all';
        },
    };
}
