export function createMobileMenuLauncher({ groups = [] } = {}) {
    return {
        groups,
        query: '',
        activeGroup: 'all',

        normalizedQuery() {
            return (this.query || '').trim().toLowerCase();
        },

        itemMatches(groupKey, itemLabel = '', groupLabel = '') {
            if (this.activeGroup !== 'all' && this.activeGroup !== groupKey) {
                return false;
            }

            const q = this.normalizedQuery();
            if (!q) {
                return true;
            }

            return (
                String(itemLabel).toLowerCase().includes(q) ||
                String(groupLabel).toLowerCase().includes(q)
            );
        },

        groupHasMatches(groupKey) {
            const group = this.groups.find((g) => g.key === groupKey);
            if (!group) {
                return false;
            }

            return (group.items || []).some((item) =>
                this.itemMatches(group.key, item.label, group.label),
            );
        },

        isEmpty() {
            return !this.groups.some((group) => this.groupHasMatches(group.key));
        },

        resetFilter() {
            this.query = '';
            this.activeGroup = 'all';
        },
    };
}
