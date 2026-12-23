@extends('layouts.app')

@section('title', 'Laporan Store — SIGMA Armada')

@push('styles')
    @vite('resources/css/pages/store/laporan/index.css')
@endpush

@section('content')
    <div class="laporan-page-header">
        <h1 class="laporan-page-title">Laporan Store</h1>
    </div>

    @if (\App\Support\Authorization\PermissionAccess::allows(auth()->user(), ['store_laporan.read', 'store_laporan.export']))
        <section class="laporan-page" x-data="{
            periode: @js($periode),
            laporanAktif: @js($jenisAktif),
            tanggalAktif: @js($tanggalAktif),
            hanyaPerluRestock: @js($hanyaPerluRestock),
            daftarLaporan: @js($menuLaporan),
            sedangMemuat: true,
            htmlReview: '',
            pesanError: '',
            nomorPermintaanPreview: 0,
            exportOpen: false,
            exportProses: false,
            exportPesan: '',
            exportGagal: false,
            urls: {
                penerimaan: @js(route('store.laporan.export.preview', ['jenis' => 'penerimaan'])),
                pengeluaran: @js(route('store.laporan.export.preview', ['jenis' => 'pengeluaran'])),
                persediaan: @js(route('store.laporan.export.preview', ['jenis' => 'persediaan'])),
                exportJenis: @js(route('store.laporan.export.generate', ['jenis' => '__JENIS__', 'periode' => '__PERIODE__'])),
                exportSemua: @js(route('store.laporan.export.semua', ['periode' => '__PERIODE__']))
            },
            tanggalDefault() {
                return this.periode === @js(now()->format('Y-m')) ? @js(now()->day) : 1;
            },
            namaLaporan(jenis) {
                const laporan = this.daftarLaporan.find((item) => item.jenis === jenis);
                return laporan ? `Laporan ${laporan.nama} Store` : 'Laporan Store';
            },
            async toggleLaporan(jenis) {
                if (this.laporanAktif === jenis) {
                    return;
                }

                this.laporanAktif = jenis;
                this.tanggalAktif = null;
                if (jenis !== 'persediaan') {
                    this.hanyaPerluRestock = false;
                }
                this.muatReview(jenis);
            },
            async muatReview(jenis, tanggal = null) {
                const nomorPermintaan = ++this.nomorPermintaanPreview;
                this.sedangMemuat = true;
                this.htmlReview = '';
                this.pesanError = '';
                const url = new URL(this.urls[jenis], window.location.origin);
                url.searchParams.set('periode', this.periode);
                const tanggalReview = Number(tanggal ?? this.tanggalAktif ?? this.tanggalDefault());
                url.searchParams.set('tanggal', tanggalReview);
                if (jenis === 'persediaan' && this.hanyaPerluRestock) {
                    url.searchParams.set('hanya_perlu_restock', '1');
                }

                try {
                    const response = await fetch(url, {
                        headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin'
                    });
                    if (!response.ok) {
                        throw new Error(`Pratinjau laporan gagal dimuat (HTTP ${response.status}).`);
                    }

                    const html = await response.text();
                    if (nomorPermintaan !== this.nomorPermintaanPreview || this.laporanAktif !== jenis) {
                        return;
                    }
                    if (!html.includes('data-laporan-preview')) {
                        throw new Error('Respons pratinjau tidak sesuai. Muat ulang halaman dan coba lagi.');
                    }
                    this.htmlReview = html;
                    this.tanggalAktif = tanggalReview;
                    this.sinkronQueryString();
                    this.$nextTick(() => this.gulirTabTanggalAktif());
                } catch (error) {
                    if (nomorPermintaan === this.nomorPermintaanPreview && this.laporanAktif === jenis) {
                        this.pesanError = error.message || 'Pratinjau laporan gagal dimuat. Silakan coba lagi.';
                    }
                } finally {
                    if (nomorPermintaan === this.nomorPermintaanPreview) {
                        this.sedangMemuat = false;
                    }
                }
            },
            gulirTabTanggalAktif() {
                const active = this.$refs.previewContent?.querySelector('.laporan-sheet-tab.is-active');
                const nav = active?.closest('.laporan-sheet-tabs');
                if (active && nav) {
                    nav.scrollLeft = Math.max(0, active.offsetLeft - nav.clientWidth / 2 + active.offsetWidth / 2);
                }
            },
            ubahPeriode() {
                this.tanggalAktif = null;
                this.muatReview(this.laporanAktif);
            },
            ubahFilterRestock() {
                if (this.laporanAktif === 'persediaan') {
                    this.muatReview(this.laporanAktif, this.tanggalAktif);
                }
            },
            sinkronQueryString() {
                const params = new URLSearchParams(window.location.search);
                params.set('periode', this.periode);
                params.set('jenis', this.laporanAktif);
                if (this.tanggalAktif) {
                    params.set('tanggal', String(this.tanggalAktif));
                } else {
                    params.delete('tanggal');
                }
                if (this.hanyaPerluRestock && this.laporanAktif === 'persediaan') {
                    params.set('hanya_perlu_restock', '1');
                } else {
                    params.delete('hanya_perlu_restock');
                }
                window.history.replaceState({}, '', `${window.location.pathname}?${params.toString()}`);
            },
            navigasiReview(event) {
                const tab = event.target.closest('[data-review-tanggal]');
                if (!tab) {
                    return;
                }
                event.preventDefault();
                this.muatReview(this.laporanAktif, Number(tab.dataset.reviewTanggal));
            },
            async exportLaporan(jenis) {
                if (this.exportProses) {
                    return;
                }

                const jenisTarget = jenis === 'semua' ? 'semua' : (jenis || this.laporanAktif);
                let url;
                let filename;
                if (jenisTarget === 'semua') {
                    url = new URL(this.urls.exportSemua.replace('__PERIODE__', encodeURIComponent(this.periode)), window.location.origin);
                    url.searchParams.set('periode', this.periode);
                    if (this.hanyaPerluRestock) {
                        url.searchParams.set('hanya_perlu_restock', '1');
                    }
                    filename = `laporan-store-${this.periode}.xlsx`;
                } else {
                    url = new URL(
                        this.urls.exportJenis
                        .replace('__JENIS__', encodeURIComponent(jenisTarget))
                        .replace('__PERIODE__', encodeURIComponent(this.periode)),
                        window.location.origin
                    );
                    url.searchParams.set('periode', this.periode);
                    if (jenisTarget === 'persediaan' && this.hanyaPerluRestock) {
                        url.searchParams.set('hanya_perlu_restock', '1');
                    }
                    filename = `laporan-${jenisTarget}-${this.periode}.xlsx`;
                }

                this.exportOpen = false;
                this.exportProses = true;
                this.exportPesan = '';
                this.exportGagal = false;

                try {
                    if (!window.showSaveFilePicker) {
                        const link = document.createElement('a');
                        link.href = url.toString();
                        link.download = filename;
                        document.body.append(link);
                        link.click();
                        link.remove();
                        this.exportPesan = 'Unduhan laporan dimulai.';
                        return;
                    }

                    const handle = await window.showSaveFilePicker({
                        suggestedName: filename,
                        types: [{
                            description: 'Excel Workbook',
                            accept: { 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet': ['.xlsx'] }
                        }]
                    });
                    const response = await fetch(url.toString(), { credentials: 'same-origin' });
                    if (!response.ok || !response.headers.get('content-type')?.includes('spreadsheetml')) {
                        throw new Error(`File Excel gagal disiapkan (HTTP ${response.status}). Silakan coba lagi.`);
                    }

                    const writable = await handle.createWritable();
                    await writable.write(await response.blob());
                    await writable.close();
                    this.exportPesan = 'File laporan berhasil disimpan.';
                } catch (error) {
                    if (error.name !== 'AbortError') {
                        this.exportGagal = true;
                        this.exportPesan = error.message || 'File laporan gagal disimpan. Silakan coba lagi.';
                    }
                } finally {
                    this.exportProses = false;
                }
            }
        }" x-init="muatReview(laporanAktif, tanggalAktif)" @click="navigasiReview($event)">
            <div class="laporan-toolbar">
                <div class="laporan-toolbar-top">
                    <div class="laporan-period-field">
                        <label class="sr-only" for="laporan-periode">Periode laporan</label>
                        <input id="laporan-periode" type="month" class="form-control laporan-period-input"
                            x-model="periode" @change="ubahPeriode()" max="{{ now()->format('Y-m') }}">
                    </div>

                    <div class="laporan-tabs" role="tablist" aria-label="Jenis laporan">
                        @foreach ($menuLaporan as $laporan)
                            <button type="button" class="laporan-tab" role="tab"
                                :class="{ 'is-active': laporanAktif === @js($laporan['jenis']) }"
                                :aria-selected="laporanAktif === @js($laporan['jenis']) ? 'true' : 'false'"
                                @click="toggleLaporan(@js($laporan['jenis']))">
                                <span aria-hidden="true">{{ $laporan['nama'] }}</span>
                                <span class="sr-only">Laporan {{ $laporan['nama'] }} Store</span>
                            </button>
                        @endforeach
                    </div>
                </div>

                <div class="laporan-toolbar-actions">
                    <label class="laporan-restock-filter" x-show="laporanAktif === 'persediaan'" x-cloak>
                        <input type="checkbox" x-model="hanyaPerluRestock" @change="ubahFilterRestock()">
                        <span>Hanya perlu restock</span>
                    </label>

                    @if ($canExport)
                        <div class="laporan-export-area" @keydown.escape.window="exportOpen = false">
                            <div class="laporan-export-menu" @click.outside="exportOpen = false">
                                <button type="button" class="btn btn-primary laporan-export-toggle"
                                    :disabled="exportProses" :aria-expanded="exportOpen ? 'true' : 'false'"
                                    aria-haspopup="menu" @click="exportOpen = !exportOpen">
                                    <span x-text="exportProses ? 'Menyiapkan file...' : 'Export Excel'">Export Excel</span>
                                    <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none"
                                        stroke="currentColor" stroke-width="2.4" stroke-linecap="round"
                                        stroke-linejoin="round">
                                        <path d="m6 9 6 6 6-6" />
                                    </svg>
                                </button>
                                <div class="laporan-export-dropdown" x-show="exportOpen" x-cloak role="menu">
                                    <button type="button" class="laporan-export-option" role="menuitem"
                                        :disabled="exportProses" @click="exportLaporan(laporanAktif)">
                                        <strong>Export laporan ini</strong>
                                        <span x-text="namaLaporan(laporanAktif)"></span>
                                    </button>
                                    <button type="button" class="laporan-export-option" role="menuitem"
                                        :disabled="exportProses" @click="exportLaporan('semua')">
                                        <strong>Export semua laporan</strong>
                                        <span>Penerimaan, Pengeluaran, Persediaan</span>
                                    </button>
                                </div>
                            </div>
                            <span class="laporan-export-message" data-export-status role="status" aria-live="polite"
                                :data-error="exportGagal ? 'true' : null" x-text="exportPesan"></span>
                        </div>
                    @endif
                </div>
            </div>

            <section class="card laporan-preview-panel" aria-label="Pratinjau laporan">
                <div class="laporan-preview-loading" x-show="sedangMemuat" role="status" aria-live="polite">
                    <span class="laporan-loading-indicator" aria-hidden="true"></span>
                    <span>Memuat pratinjau laporan...</span>
                </div>

                <div class="laporan-preview-error" x-show="!sedangMemuat && pesanError" role="alert">
                    <span x-text="pesanError"></span>
                    <button type="button" class="btn btn-outline btn-sm"
                        @click="muatReview(laporanAktif, tanggalAktif)">Coba lagi</button>
                </div>

                <div class="laporan-preview-content" x-show="!sedangMemuat && !pesanError && htmlReview"
                    x-ref="previewContent" x-html="htmlReview"></div>
            </section>
        </section>
    @else
        <div class="card">
            <div class="card-body">
                <p style="margin:0;">Anda tidak memiliki izin untuk melihat laporan Store.</p>
            </div>
        </div>
    @endif
@endsection
