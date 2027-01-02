export function createExcelExportSettings() {
    return {
        company: '',
        title: '',
        address: '',
        orientation: 'landscape',
        paperSize: 'a4',
        fitToWidth: true,
        footer: '',
        submitting: false,
        savedSnapshot: '',

        init() {
            const form = this.$el.querySelector('form');
            this.company = form.elements.excel_nama_perusahaan.value;
            this.title = form.elements.excel_judul_header.value;
            this.address = form.elements.excel_alamat.value;
            this.orientation = form.elements.excel_orientasi.value;
            this.paperSize = 'a4';
            this.fitToWidth = true;
            this.footer = form.elements.excel_footer_text.value;
            this.savedSnapshot = JSON.stringify({
                company: this.$el.dataset.company || '',
                title: this.$el.dataset.title || '',
                address: this.$el.dataset.address || '',
                orientation: this.$el.dataset.orientation || 'landscape',
                paperSize: this.$el.dataset.paperSize || 'a4',
                fitToWidth: this.$el.dataset.fitToWidth === 'true',
                footer: this.$el.dataset.footer || '',
            });
        },

        values() {
            return {
                company: this.company,
                title: this.title,
                address: this.address,
                orientation: this.orientation,
                paperSize: this.paperSize,
                fitToWidth: this.fitToWidth,
                footer: this.footer,
            };
        },

        get dirty() {
            return JSON.stringify(this.values()) !== this.savedSnapshot;
        },

        resetToSaved() {
            const saved = JSON.parse(this.savedSnapshot);
            this.company = saved.company;
            this.title = saved.title;
            this.address = saved.address;
            this.orientation = saved.orientation;
            this.paperSize = saved.paperSize;
            this.fitToWidth = saved.fitToWidth;
            this.footer = saved.footer;
        },
    };
}
