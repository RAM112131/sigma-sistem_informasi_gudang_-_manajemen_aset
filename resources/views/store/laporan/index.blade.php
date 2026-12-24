@extends('layouts.app')

@section('title', 'Laporan Store — SIGMA Armada')
@section('mobile_title', 'Laporan Store')

@push('styles')
    @vite('resources/css/pages/store/laporan/index.css')
@endpush

@section('content')
    <header class="laporan-page-header">
        <h1 class="laporan-page-title">Laporan Store</h1>
    </header>

    @if (\App\Support\Authorization\PermissionAccess::allows(auth()->user(), ['store_laporan.read', 'store_laporan.export']))
        <section class="laporan-page" x-data="storeLaporanPage({
            periode: @js($periode),
            laporanAktif: @js($jenisAktif),
            tanggalAktif: @js($tanggalAktif),
            hanyaPerluRestock: @js($hanyaPerluRestock),
            daftarLaporan: @js($menuLaporan),
            defaultPeriode: @js(now()->format('Y-m')),
            defaultDay: @js(now()->day),
            urls: {
                penerimaan: @js(route('store.laporan.export.preview', ['jenis' => 'penerimaan'])),
                pengeluaran: @js(route('store.laporan.export.preview', ['jenis' => 'pengeluaran'])),
                persediaan: @js(route('store.laporan.export.preview', ['jenis' => 'persediaan'])),
                exportJenis: @js(route('store.laporan.export.generate', ['jenis' => '__JENIS__', 'periode' => '__PERIODE__'])),
                exportSemua: @js(route('store.laporan.export.semua', ['periode' => '__PERIODE__'])),
            },
        })" @click.capture="navigasiReview($event)"
            @resize.window="if (window.matchMedia('(min-width: 1024px)').matches) { $dispatch('close-sheet', 'laporan-row-detail'); $dispatch('close-sheet', 'laporan-export-sheet'); }">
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
                    <label class="laporan-restock-filter" :class="{ 'is-checked': hanyaPerluRestock }"
                        x-show="laporanAktif === 'persediaan'" x-cloak>
                        <input type="checkbox" x-model="hanyaPerluRestock" @change="ubahFilterRestock()">
                        <span>Hanya perlu restock</span>
                    </label>

                    @if ($canExport)
                        <div class="laporan-export-area" @keydown.escape.window="exportOpen = false">
                            <div class="laporan-export-menu" @click.outside="exportOpen = false">
                                <button type="button" class="btn btn-primary laporan-export-toggle"
                                    :disabled="exportProses" :aria-expanded="exportOpen ? 'true' : 'false'"
                                    aria-haspopup="menu" @click="openExportMenu()">
                                    <span x-text="exportProses ? 'Menyiapkan file...' : 'Export Excel'">Export
                                        Excel</span>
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

            <section class="card laporan-preview-panel" aria-label="Pratinjau laporan"
                :class="{ 'is-loading': sedangMemuat && htmlReview }" :aria-busy="sedangMemuat ? 'true' : 'false'">
                <div class="laporan-preview-loading" x-show="sedangMemuat && !htmlReview" role="status"
                    aria-live="polite">
                    <div class="laporan-skeleton-list" aria-hidden="true">
                        <div class="laporan-skeleton-card"></div>
                        <div class="laporan-skeleton-card"></div>
                        <div class="laporan-skeleton-card"></div>
                    </div>
                    <div class="laporan-loading-desktop">
                        <span class="laporan-loading-indicator" aria-hidden="true"></span>
                        <span>Memuat pratinjau laporan...</span>
                    </div>
                </div>

                <div class="laporan-preview-error" x-show="!sedangMemuat && pesanError" x-cloak role="alert">
                    <span x-text="pesanError"></span>
                    <button type="button" class="btn btn-outline laporan-retry-btn"
                        @click="muatReview(laporanAktif, tanggalAktif)">Coba lagi</button>
                </div>

                <div class="laporan-preview-content" x-show="!pesanError && htmlReview"
                    x-ref="previewContent" x-html="htmlReview"></div>
            </section>

            {{-- Mobile Bottom Sheets (< 1024px) --}}
            <div class="laporan-sheet-wrap">
                @if ($canExport)
                    <x-ui.bottom-sheet name="laporan-export-sheet" title="Export Excel" maxWidth="480px">
                        <div class="laporan-export-sheet">
                            <button type="button" class="laporan-export-sheet-option" :disabled="exportProses"
                                @click="exportLaporan(laporanAktif)">
                                <strong>Export laporan ini</strong>
                                <span x-text="namaLaporan(laporanAktif)"></span>
                            </button>
                            <button type="button" class="laporan-export-sheet-option" :disabled="exportProses"
                                @click="exportLaporan('semua')">
                                <strong>Export semua laporan</strong>
                                <span>Penerimaan, Pengeluaran, dan Persediaan</span>
                            </button>
                        </div>
                    </x-ui.bottom-sheet>
                @endif

                <x-ui.bottom-sheet name="laporan-row-detail" title="Detail Laporan" maxWidth="540px">
                    <div class="laporan-detail-sheet" x-show="selectedRow">
                        <header class="laporan-detail-sheet-head">
                            <div>
                                <h3 class="laporan-detail-sheet-title" x-text="selectedRow?.title"></h3>
                                <p class="laporan-detail-sheet-sub" x-text="selectedRow?.subtitle"></p>
                            </div>
                            <span class="laporan-status-badge" x-show="selectedRow?.badge"
                                :class="selectedRow?.isRestock ? 'is-restock' : 'is-safe'"
                                x-text="selectedRow?.badge"></span>
                        </header>

                        <dl class="laporan-detail-sheet-list">
                            <template x-for="(field, idx) in (selectedRow?.fields || [])" :key="idx">
                                <div class="laporan-detail-sheet-row">
                                    <dt x-text="field.label"></dt>
                                    <dd x-text="field.value"></dd>
                                </div>
                            </template>
                        </dl>

                        <section class="laporan-detail-items" x-show="selectedRow?.items?.length" x-cloak>
                            <h3 class="laporan-detail-items-title" x-text="selectedRow?.itemsTitle || 'Detail Barang'">
                                Detail Barang
                            </h3>
                            <div class="laporan-detail-items-list">
                                <template x-for="(item, itemIdx) in (selectedRow?.items || [])" :key="itemIdx">
                                    <article class="laporan-detail-item">
                                        <header class="laporan-detail-item-head">
                                            <strong class="laporan-detail-item-title" x-text="item.title"></strong>
                                            <span class="laporan-detail-item-sub" x-text="item.subtitle"></span>
                                        </header>
                                        <dl class="laporan-detail-item-fields">
                                            <template x-for="(field, fieldIdx) in (item.fields || [])"
                                                :key="fieldIdx">
                                                <div class="laporan-detail-item-field">
                                                    <dt x-text="field.label"></dt>
                                                    <dd x-text="field.value"></dd>
                                                </div>
                                            </template>
                                        </dl>
                                    </article>
                                </template>
                            </div>
                        </section>
                    </div>
                </x-ui.bottom-sheet>
            </div>
        </section>
    @else
        <div class="card">
            <div class="card-body">
                <p style="margin:0;">Anda tidak memiliki izin untuk melihat laporan Store.</p>
            </div>
        </div>
    @endif
@endsection
