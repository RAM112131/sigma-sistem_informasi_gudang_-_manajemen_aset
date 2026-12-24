<div id="sigma-printable-surat-jalan" aria-hidden="true"></div>

<style>
    @page {
        size: A4 landscape;
        margin: 10mm 12mm;
    }

    @media screen {
        #sigma-printable-surat-jalan {
            display: none !important;
        }
    }

    @media print {

        html,
        body {
            background: #FFFFFF !important;
            color: #000000 !important;
            margin: 0 !important;
            padding: 0 !important;
            width: 100% !important;
            height: auto !important;
            overflow: visible !important;
        }

        body>*:not(#sigma-printable-surat-jalan) {
            display: none !important;
            visibility: hidden !important;
        }

        #sigma-printable-surat-jalan {
            display: block !important;
            visibility: visible !important;
            position: static !important;
            width: 100% !important;
            max-width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
            background: #FFFFFF !important;
            color: #000000 !important;
            font-family: Arial, Helvetica, sans-serif !important;
            font-size: 10pt !important;
            line-height: 1.45 !important;
            box-sizing: border-box !important;
        }

        #sigma-printable-surat-jalan * {
            visibility: visible !important;
            box-sizing: border-box !important;
        }

        #sigma-printable-surat-jalan .sj-document {
            width: 100% !important;
            color: #0F172A !important;
            font-size: 10pt !important;
            line-height: 1.45 !important;
        }

        #sigma-printable-surat-jalan .sj-header {
            display: flex !important;
            align-items: flex-start !important;
            justify-content: space-between !important;
            gap: 12mm !important;
            margin-bottom: 7mm !important;
            padding-bottom: 4mm !important;
            border-bottom: 1.5pt solid #145C54 !important;
        }

        #sigma-printable-surat-jalan .sj-brand {
            min-width: 0 !important;
        }

        #sigma-printable-surat-jalan .sj-kicker {
            margin: 0 0 2mm !important;
            color: #52616F !important;
            font-size: 8pt !important;
            font-weight: 700 !important;
            letter-spacing: 1pt !important;
            text-transform: uppercase !important;
        }

        #sigma-printable-surat-jalan .sj-title {
            margin: 0 !important;
            color: #111827 !important;
            font-size: 22pt !important;
            font-weight: 800 !important;
            letter-spacing: 0.4pt !important;
            line-height: 1.05 !important;
        }

        #sigma-printable-surat-jalan .sj-subtitle {
            margin: 2mm 0 0 !important;
            color: #52616F !important;
            font-size: 9pt !important;
        }

        #sigma-printable-surat-jalan .sj-meta {
            display: grid !important;
            min-width: 76mm !important;
            grid-template-columns: auto auto !important;
            gap: 1.5mm 4mm !important;
            margin: 0 !important;
            font-size: 9.5pt !important;
        }

        #sigma-printable-surat-jalan .sj-meta dt {
            color: #52616F !important;
            font-weight: 500 !important;
        }

        #sigma-printable-surat-jalan .sj-meta dd {
            margin: 0 !important;
            color: #111827 !important;
            font-weight: 700 !important;
            text-align: right !important;
        }

        #sigma-printable-surat-jalan .sj-routing {
            display: grid !important;
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            gap: 6mm !important;
            margin-bottom: 7mm !important;
        }

        #sigma-printable-surat-jalan .sj-routing-block {
            min-width: 0 !important;
            padding: 3.5mm 4mm !important;
            border: 0.75pt solid #CBD5E1 !important;
            border-radius: 1.5mm !important;
        }

        #sigma-printable-surat-jalan .sj-section-label {
            display: block !important;
            margin: 0 0 2mm !important;
            color: #52616F !important;
            font-size: 7.5pt !important;
            font-weight: 800 !important;
            letter-spacing: 0.8pt !important;
            text-transform: uppercase !important;
        }

        #sigma-printable-surat-jalan .sj-routing-value {
            margin: 0 !important;
            color: #111827 !important;
            font-size: 10pt !important;
        }

        #sigma-printable-surat-jalan .sj-routing-value + .sj-routing-value {
            margin-top: 1mm !important;
        }

        #sigma-printable-surat-jalan .sj-routing-value span {
            display: inline-block !important;
            min-width: 24mm !important;
            color: #52616F !important;
        }

        #sigma-printable-surat-jalan .sj-items-table {
            display: table !important;
            width: 100% !important;
            margin: 0 !important;
            border-collapse: collapse !important;
            table-layout: fixed !important;
        }

        #sigma-printable-surat-jalan .sj-items-table thead {
            display: table-header-group !important;
        }

        #sigma-printable-surat-jalan .sj-items-table tbody {
            display: table-row-group !important;
        }

        #sigma-printable-surat-jalan .sj-items-table tr {
            display: table-row !important;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }

        #sigma-printable-surat-jalan .sj-items-table th,
        #sigma-printable-surat-jalan .sj-items-table td {
            display: table-cell !important;
            padding: 2.5mm 2mm !important;
            border: 0.75pt solid #B8C7D4 !important;
            vertical-align: middle !important;
            overflow-wrap: anywhere !important;
        }

        #sigma-printable-surat-jalan .sj-items-table th {
            background: #EAF1F4 !important;
            color: #263746 !important;
            font-size: 7.5pt !important;
            font-weight: 800 !important;
            letter-spacing: 0.25pt !important;
            text-align: left !important;
            text-transform: uppercase !important;
        }

        #sigma-printable-surat-jalan .sj-items-table td {
            font-size: 9.5pt !important;
        }

        #sigma-printable-surat-jalan .sj-items-table tbody tr:nth-child(even) {
            background: #F8FAFC !important;
        }

        #sigma-printable-surat-jalan .sj-col-no {
            width: 4% !important;
            text-align: center !important;
        }

        #sigma-printable-surat-jalan .sj-col-code {
            width: 11% !important;
        }

        #sigma-printable-surat-jalan .sj-col-name {
            width: 25% !important;
        }

        #sigma-printable-surat-jalan .sj-col-category {
            width: 13% !important;
        }

        #sigma-printable-surat-jalan .sj-col-unit {
            width: 8% !important;
            text-align: center !important;
        }

        #sigma-printable-surat-jalan .sj-col-qty {
            width: 9% !important;
            text-align: center !important;
        }

        #sigma-printable-surat-jalan .sj-col-price {
            width: 14% !important;
            text-align: right !important;
        }

        #sigma-printable-surat-jalan .sj-col-total {
            width: 16% !important;
            text-align: right !important;
        }

        #sigma-printable-surat-jalan .sj-no-wrap {
            white-space: nowrap !important;
        }

        #sigma-printable-surat-jalan .sj-summary {
            display: flex !important;
            align-items: stretch !important;
            justify-content: flex-end !important;
            gap: 0 !important;
            margin: 4mm 0 8mm !important;
        }

        #sigma-printable-surat-jalan .sj-summary-item {
            min-width: 35mm !important;
            padding: 2mm 4mm !important;
            border-left: 0.75pt solid #CBD5E1 !important;
        }

        #sigma-printable-surat-jalan .sj-summary-item:first-child {
            border-left: 0 !important;
        }

        #sigma-printable-surat-jalan .sj-summary-item span {
            display: block !important;
            margin-bottom: 1mm !important;
            color: #52616F !important;
            font-size: 7.5pt !important;
            font-weight: 700 !important;
            text-transform: uppercase !important;
        }

        #sigma-printable-surat-jalan .sj-summary-item strong {
            color: #111827 !important;
            font-size: 10.5pt !important;
        }

        #sigma-printable-surat-jalan .sj-summary-total strong {
            color: #145C54 !important;
            font-size: 12pt !important;
        }

        #sigma-printable-surat-jalan .sj-signatures {
            display: grid !important;
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            gap: 12mm !important;
            margin-top: 10mm !important;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }

        #sigma-printable-surat-jalan .sj-signature {
            text-align: center !important;
        }

        #sigma-printable-surat-jalan .sj-signature-role {
            margin: 0 !important;
            color: #111827 !important;
            font-size: 9.5pt !important;
            font-weight: 700 !important;
        }

        #sigma-printable-surat-jalan .sj-signature-space {
            height: 22mm !important;
        }

        #sigma-printable-surat-jalan .sj-signature-name {
            display: inline-block !important;
            min-width: 60mm !important;
            padding-top: 2mm !important;
            border-top: 0.75pt solid #64748B !important;
            color: #111827 !important;
            font-size: 9pt !important;
            font-weight: 600 !important;
        }
    }
</style>

<script>
    (function() {
        window._sigmaActiveDoc = null;


        function ensureContainerInBody() {
            const el = document.getElementById('sigma-printable-surat-jalan');
            if (el && el.parentElement !== document.body) {
                document.body.appendChild(el);
            }
            return el;
        }

        if (!window._sigmaPrintLifecycleInstalled) {
            window._sigmaPrintLifecycleInstalled = true;
            document.addEventListener('turbo:load', ensureContainerInBody);

            window.addEventListener('beforeprint', function() {
                ensureContainerInBody();
                if (window._sigmaActiveDoc) {
                    const el = document.getElementById('sigma-printable-surat-jalan');
                    if (el && !el.innerHTML.trim()) {
                        el.innerHTML = window.buildSuratJalanHtml(window._sigmaActiveDoc);
                    }
                }
            });
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', ensureContainerInBody, {
                once: true
            });
        } else if (!document.documentElement.hasAttribute('aria-busy')) {
            ensureContainerInBody();
        }




        window.buildSuratJalanHtml = function(doc) {
            if (!doc) {
                return '';
            }

            const esc = function(value) {
                return String(value ?? '').replace(/[&<>"']/g, function(character) {
                    return {
                        '&': '&amp;',
                        '<': '&lt;',
                        '>': '&gt;',
                        '"': '&quot;',
                        "'": '&#039;'
                    } [character];
                });
            };

            const rupiah = function(value) {
                return 'Rp ' + Math.round(Number(value || 0)).toLocaleString('id-ID');
            };

            const number = function(value) {
                return new Intl.NumberFormat('id-ID', {
                    maximumFractionDigits: 4
                }).format(Number(value || 0));
            };

            const rows = (doc.items || []).map(function(item, idx) {
                const hargaSatuan = Number(item.harga_satuan || 0);
                const totalHarga = Number(item.total_harga || 0);

                return '<tr>' +
                    '<td class="sj-col-no">' +
                    esc(item.no || (idx + 1)) + '</td>' +
                    '<td class="sj-col-code"><strong>' +
                    esc(item.kode || '—') + '</strong></td>' +
                    '<td class="sj-col-name">' +
                    esc(item.nama || '—') + '</td>' +
                    '<td class="sj-col-category">' +
                    esc(item.kategori || '—') + '</td>' +
                    '<td class="sj-col-unit">' +
                    esc(item.satuan || '—') + '</td>' +
                    '<td class="sj-col-qty"><strong>' +
                    number(item.qty) + '</strong></td>' +
                    '<td class="sj-col-price sj-no-wrap">' +
                    (hargaSatuan > 0 ? rupiah(hargaSatuan) : '—') + '</td>' +
                    '<td class="sj-col-total sj-no-wrap"><strong>' +
                    (totalHarga > 0 ? rupiah(totalHarga) : '—') + '</strong></td>' +
                    '</tr>';
            }).join('');

            const recipientBlock = doc.showKepada ?
                '<div class="sj-routing-block">' +
                '<span class="sj-section-label">Kepada / Penerima</span>' +
                '<p class="sj-routing-value"><strong>' + esc(doc.tujuan || '—') + '</strong></p>' +
                '</div>' :
                '';

            const totalQty = Number(doc.totalQty ?? (doc.items || []).reduce(function(total, item) {
                return total + (Number(item.qty) || 0);
            }, 0));
            const totalJenis = Number(doc.totalJenis ?? (doc.items || []).length);
            const totalHarga = (doc.items || []).reduce(function(a, it) {
                return a + Number(it.total_harga || 0);
            }, 0);
            const documentType = doc.nomorPr ?
                '<dt>No. Req</dt><dd>' + esc(doc.nomorPr) + '</dd>' :
                '<dt>Jenis</dt><dd>Pengeluaran Langsung</dd>';

            return '<article class="sj-document">' +
                '<header class="sj-header">' +
                '<div class="sj-brand">' +
                '<p class="sj-kicker">Gudang Store · SIGMA Warehouse System</p>' +
                '<h1 class="sj-title">SURAT JALAN</h1>' +
                '<p class="sj-subtitle">Dokumen pengeluaran barang</p>' +
                '</div>' +
                '<dl class="sj-meta">' +
                '<dt>No. Out</dt><dd>' + esc(doc.nomorKeluar || '—') + '</dd>' +
                '<dt>Tanggal</dt><dd>' + esc(doc.waktu || '—') + '</dd>' +
                documentType +
                '</dl>' +
                '</header>' +
                '<section class="sj-routing">' +
                '<div class="sj-routing-block">' +
                '<span class="sj-section-label">Dari</span>' +
                '<p class="sj-routing-value"><strong>Gudang Store</strong></p>' +
                '<p class="sj-routing-value"><span>Petugas</span><strong>' +
                esc(doc.petugas || 'Admin Store') + '</strong></p>' +
                '</div>' +
                recipientBlock +
                '</section>' +
                '<table class="sj-items-table">' +
                '<thead><tr>' +
                '<th class="sj-col-no">No</th>' +
                '<th class="sj-col-code">Kode</th>' +
                '<th class="sj-col-name">Nama Barang</th>' +
                '<th class="sj-col-category">Kategori</th>' +
                '<th class="sj-col-unit">Satuan</th>' +
                '<th class="sj-col-qty">Jumlah</th>' +
                '<th class="sj-col-price sj-no-wrap">Harga per unit</th>' +
                '<th class="sj-col-total sj-no-wrap">Total harga</th>' +
                '</tr></thead>' +
                '<tbody>' + rows + '</tbody>' +
                '</table>' +
                '<section class="sj-summary">' +
                '<div class="sj-summary-item"><span>Total jenis</span><strong>' +
                totalJenis + ' jenis</strong></div>' +
                '<div class="sj-summary-item"><span>Total kuantitas</span><strong>' +
                number(totalQty) + '</strong></div>' +
                '<div class="sj-summary-item sj-summary-total"><span>Total harga</span><strong>' +
                rupiah(totalHarga) + '</strong></div>' +
                '</section>' +
                '<section class="sj-signatures">' +
                '<div class="sj-signature">' +
                '<p class="sj-signature-role">Pengirim (Petugas Store)</p>' +
                '<div class="sj-signature-space"></div>' +
                '<span class="sj-signature-name">' + esc(doc.petugas || 'Admin Store') + '</span>' +
                '</div>' +
                '<div class="sj-signature">' +
                '<p class="sj-signature-role">Penerima / Bagian</p>' +
                '<div class="sj-signature-space"></div>' +
                '<span class="sj-signature-name">' + esc(doc.tujuan || '—') + '</span>' +
                '</div>' +
                '</section>' +
                '</article>';
        };




        window.printSuratJalanDirect = function(doc) {
            if (!doc) {
                return;
            }
            window._sigmaActiveDoc = doc;

            const container = ensureContainerInBody();
            if (container) {
                container.innerHTML = window.buildSuratJalanHtml(doc);
            }


            setTimeout(function() {
                window.focus();
                window.print();
            }, 120);
        };

    })();
</script>
