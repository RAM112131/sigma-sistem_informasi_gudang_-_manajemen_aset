export function createSuperAdminRoleForm({
    selectedPermissions = [],
    requiredPermissions = [],
    rows = [],
} = {}) {
    return {
        selectedPermissions: Array.isArray(selectedPermissions) ? [...new Set(selectedPermissions)] : [],
        requiredPermissions: Array.isArray(requiredPermissions) ? requiredPermissions : [],
        rows: Array.isArray(rows) ? rows : [],
        search: '',
        statusFilter: 'all',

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

        hasAnyVisibleRow() {
            return this.rows.some((row) => this.rowMatches(row.search, row.allNames));
        },

        resetFilters() {
            this.search = '';
            this.statusFilter = 'all';
        },
    };
}
