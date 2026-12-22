@extends('layouts.app')

@section('title', 'Master Barang — ' . config('app.name', 'SIGMA'))

@push('styles')
    @vite('resources/css/pages/master-data/index.css')
@endpush

@section('content')
    @php
        $highlightCatalogText = static function (?string $value) use ($filters): \Illuminate\Support\HtmlString {
            $escapedText = e($value ?? '');
            $searchTerm = trim($filters['search'] ?? '');

            if ($searchTerm === '') {
                return new \Illuminate\Support\HtmlString($escapedText);
            }

            $escapedSearchTerm = preg_quote(e($searchTerm), '/');
            $highlightedText = preg_replace(
                '/(' . $escapedSearchTerm . ')/iu',
                '<mark class="catalog-search-match">$1</mark>',
                $escapedText,
            );

            return new \Illuminate\Support\HtmlString($highlightedText ?? $escapedText);
        };
    @endphp
    <div class="master-barang-page" x-data="{
        modal: @js($errors->any() ? old('_modal') : ($activeBarangView === 'add' ? 'create' : null)),
        deleteModal: false,
        deleteUrl: '',
        deleteTarget: '',
        actionSheet: null,
        openActionSheet(payload) {
            this.actionSheet = payload;
            document.body.classList.add('sheet-open');
        },
        closeActionSheet() {
            this.actionSheet = null;
            document.body.classList.remove('sheet-open');
        },
        submitSheetAction(url, method = 'PATCH', hidden = {}) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = url;
            form.style.display = 'none';
            form.dataset.turbo = 'false';
    
            const csrf = document.querySelector('meta[name=&quot;csrf-token&quot;]')?.content || '';
            const addInput = (name, value) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = value;
                form.appendChild(input);
            };
    
            addInput('_token', csrf);
            if (method && method.toUpperCase() !== 'POST') {
                addInput('_method', method.toUpperCase());
            }
            Object.entries(hidden || {}).forEach(([k, v]) => {
                if (v !== null && v !== undefined) addInput(k, String(v));
            });
    
            document.body.appendChild(form);
            this.closeActionSheet();
            form.submit();
        },
        catalogSearch: @js($filters['search'] ?? ''),
        unitAliases: @js($unitAliases),
        updateSatuanCreateFields(event) {
            const value = String(event.target.value ?? '').trim();
            const nameInput = document.getElementById('create-satuan-nama');
            const preview = document.getElementById('create-satuan-preview');
    
            if (!value) {
                nameInput.value = '';
                nameInput.readOnly = false;
                preview.textContent = 'Ketik nama panjang seperti “Liter” atau singkatannya seperti “ltr”; sistem akan menyimpan nama panjang bakunya.';
                return;
            }
    
            const normalized = value.toLocaleLowerCase('id-ID');
            const alias = this.unitAliases[normalized];
            const longName = alias?.nama_panjang ??
                value.toLocaleLowerCase('id-ID').replace(/(^|\s)\S/g, character => character.toLocaleUpperCase('id-ID'));
    
            nameInput.value = longName;
            nameInput.readOnly = Boolean(alias);
            preview.textContent = `Akan disimpan sebagai satuan ${longName}.`;
        },
        highlightCatalogMatch(value) {
            const text = String(value ?? '');
            const query = String(this.catalogSearch ?? '').trim();
            const escapeHtml = value => {
                const el = document.createElement('div');
                el.textContent = String(value ?? '');
                return el.innerHTML;
            };
    
            if (!query) return escapeHtml(text);
    
            const escapedQuery = query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            const matcher = new RegExp(escapedQuery, 'gi');
            let html = '';
            let lastIndex = 0;
            let match;
    
            while ((match = matcher.exec(text)) !== null) {
                html += escapeHtml(text.slice(lastIndex, match.index));
                html += `<mark class='catalog-search-match'>${escapeHtml(match[0])}</mark>`;
                lastIndex = match.index + match[0].length;
            }
    
            return html + escapeHtml(text.slice(lastIndex));
        }
    }" @live-filter:updated="catalogSearch = $event.detail.search"
        @keydown.escape.window="closeActionSheet(); modal = null; deleteModal = false"
        @turbo:before-cache.window="closeActionSheet(); modal = null; deleteModal = false">
        @if ($errors->any())
            <div class="alert-toast alert-toast-danger" role="alert" aria-labelledby="master-barang-error-title">
                <svg aria-hidden="true" class="icon-inline" width="20" height="20" viewBox="0 0 24 24" fill="none"
                    stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10" />
                    <line x1="12" y1="8" x2="12" y2="12" />
                    <line x1="12" y1="16" x2="12.01" y2="16" />
                </svg>
                <div>
                    <strong id="master-barang-error-title">Periksa kembali data berikut:</strong>
                    <ul style="margin: 8px 0 0; padding-left: 18px;">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        <nav class="master-data-tabs" aria-label="Navigasi Master Data Barang" x-init="$nextTick(() => $el.querySelector('[aria-current=page]')?.scrollIntoView({ inline: 'center', block: 'nearest' }))">
            @if ($canViewBarang)
                <a id="master-tab-barang" href="{{ route('master.barang.index', ['tab' => 'barang']) }}"
                    class="btn {{ $activeTab === 'barang' ? 'btn-primary' : 'btn-outline' }}"
                    @if ($activeTab === 'barang') aria-current="page" @endif>Master Barang</a>
            @endif
            @if ($canViewKategori)
                <a id="master-tab-kategori" href="{{ route('master.barang.index', ['tab' => 'kategori']) }}"
                    class="btn {{ $activeTab === 'kategori' ? 'btn-primary' : 'btn-outline' }}"
                    @if ($activeTab === 'kategori') aria-current="page" @endif>Kategori</a>
            @endif
            @if ($canViewSatuan)
                <a id="master-tab-satuan" href="{{ route('master.barang.index', ['tab' => 'satuan']) }}"
                    class="btn {{ $activeTab === 'satuan' ? 'btn-primary' : 'btn-outline' }}"
                    @if ($activeTab === 'satuan') aria-current="page" @endif>Satuan</a>
            @endif
            @if ($canViewArea)
                <a id="master-tab-area" href="{{ route('master.barang.index', ['tab' => 'area']) }}"
                    class="btn {{ $activeTab === 'area' ? 'btn-primary' : 'btn-outline' }}"
                    @if ($activeTab === 'area') aria-current="page" @endif>User Peminta / Area</a>
            @endif
            @if ($canViewSupplier)
                <a id="master-tab-supplier" href="{{ route('master.barang.index', ['tab' => 'supplier']) }}"
                    class="btn {{ $activeTab === 'supplier' ? 'btn-primary' : 'btn-outline' }}"
                    @if ($activeTab === 'supplier') aria-current="page" @endif>Supplier</a>
            @endif
        </nav>

        @if ($activeTab === 'barang')
            @if ($activeBarangView === 'import')
                <div class="catalog-create-toolbar">
                    <a href="{{ route('master.barang.index', ['tab' => 'barang']) }}" class="btn btn-outline">
                        Kembali ke Master Barang
                    </a>
                </div>
            @elseif ($canCreateMasterBarang || $canImportMasterBarang)
                <div class="catalog-create-toolbar catalog-create-toolbar--split">
                    @can('barang.create')
                        <button type="button" class="btn btn-primary catalog-create-button" @click="modal = 'create'">
                            <svg aria-hidden="true" class="icon-inline" width="16" height="16" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="2.2">
                                <line x1="12" y1="5" x2="12" y2="19" />
                                <line x1="5" y1="12" x2="19" y2="12" />
                            </svg>
                            Tambah Barang
                        </button>
                    @endcan
                    @can('barang.import')
                        <a href="{{ route('master.barang.index', ['tab' => 'barang', 'barang_view' => 'import']) }}"
                            class="btn btn-outline catalog-import-button">
                            <svg aria-hidden="true" class="icon-inline" width="16" height="16" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                stroke-linejoin="round">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                                <polyline points="17 8 12 3 7 8" />
                                <line x1="12" y1="3" x2="12" y2="15" />
                            </svg>
                            Impor
                        </a>
                    @endcan
                </div>
            @endif
        @elseif ($activeTab === 'kategori')
            @can('kategori.create')
                <div class="catalog-create-toolbar">
                    <button type="button" class="btn btn-primary catalog-create-button" @click="modal = 'kategori-create'">
                        <svg aria-hidden="true" class="icon-inline" width="16" height="16" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2.2">
                            <line x1="12" y1="5" x2="12" y2="19" />
                            <line x1="5" y1="12" x2="19" y2="12" />
                        </svg>
                        Tambah Kategori
                    </button>
                </div>
            @endcan
        @elseif($activeTab === 'satuan')
            @can('satuan.create')
                <div class="catalog-create-toolbar">
                    <button type="button" class="btn btn-primary catalog-create-button" @click="modal = 'satuan-create'">
                        <svg aria-hidden="true" class="icon-inline" width="16" height="16" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2.2">
                            <line x1="12" y1="5" x2="12" y2="19" />
                            <line x1="5" y1="12" x2="19" y2="12" />
                        </svg>
                        Tambah Satuan
                    </button>
                </div>
            @endcan
        @elseif($activeTab === 'area')
            @if ($canCreateArea)
                <div class="catalog-create-toolbar">
                    <button type="button" class="btn btn-primary catalog-create-button" @click="modal = 'area-create'">
                        <svg aria-hidden="true" class="icon-inline" width="16" height="16" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2.2">
                            <line x1="12" y1="5" x2="12" y2="19" />
                            <line x1="5" y1="12" x2="19" y2="12" />
                        </svg>
                        Tambah Area / User
                    </button>
                </div>
            @endif
        @elseif($activeTab === 'supplier')
            @can('supplier.create')
                <div class="catalog-create-toolbar">
                    <button type="button" class="btn btn-primary catalog-create-button" @click="modal = 'supplier-create'">
                        <svg aria-hidden="true" class="icon-inline" width="16" height="16" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2.2">
                            <line x1="12" y1="5" x2="12" y2="19" />
                            <line x1="5" y1="12" x2="19" y2="12" />
                        </svg>
                        Tambah Supplier
                    </button>
                </div>
            @endcan
        @endif

        @if ($activeTab === 'barang')
            @include('master-data.barang._panel')
        @endif
        @if ($activeTab === 'kategori')
            @include('master-data.kategori._panel')
        @endif
        @if ($activeTab === 'satuan')
            @include('master-data.satuan._panel')
        @endif
        @if ($activeTab === 'area')
            @include('master-data.area._panel')
        @endif
        @if ($activeTab === 'supplier')
            @include('master-data.supplier._panel')
        @endif

        @include('super-admin.partials.delete-modal', [
            'title' => 'Hapus Data Master?',
            'description' => 'Tindakan ini tidak dapat dibatalkan. Anda akan menghapus:',
        ])

        <template x-teleport="body">
            <div class="md-action-sheet-root" x-show="actionSheet !== null" x-cloak role="presentation">
                <div class="md-action-sheet-backdrop" x-show="actionSheet !== null" x-transition.opacity.duration.180ms
                    @click="closeActionSheet()"></div>
                <section class="md-action-sheet-panel" x-show="actionSheet !== null"
                    x-transition:enter="sigma-sheet-enter" x-transition:enter-start="sigma-sheet-enter-start"
                    x-transition:enter-end="sigma-sheet-enter-end" x-transition:leave="sigma-sheet-leave"
                    x-transition:leave-start="sigma-sheet-leave-start" x-transition:leave-end="sigma-sheet-leave-end"
                    role="dialog" aria-modal="true" aria-labelledby="md-action-sheet-title">
                    <span class="sigma-sheet-handle" aria-hidden="true"></span>
                    <header class="md-action-sheet-header">
                        <div class="md-action-sheet-heading">
                            <div class="md-action-sheet-title-row">
                                <h2 id="md-action-sheet-title" class="md-action-sheet-title"
                                    x-text="actionSheet?.title || 'Detail & Aksi'"></h2>
                                <span x-show="actionSheet?.status" class="status-badge md-sheet-status"
                                    :class="actionSheet?.statusActive ? 'status-active' : 'status-inactive'"
                                    x-text="actionSheet?.status"></span>
                            </div>
                            <p class="md-action-sheet-subtitle" x-show="actionSheet?.subtitle"
                                x-text="actionSheet?.subtitle"></p>
                        </div>
                        <button type="button" class="sigma-sheet-close" aria-label="Tutup panel"
                            @click="closeActionSheet()">&times;</button>
                    </header>

                    <div class="md-action-sheet-body"
                        x-show="(actionSheet?.details && actionSheet.details.length > 0) || (actionSheet?.chips && actionSheet.chips.length > 0) || actionSheet?.description">
                        <dl class="md-sheet-details" x-show="actionSheet?.details && actionSheet.details.length > 0">
                            <template x-for="(detail, idx) in (actionSheet?.details || [])" :key="idx">
                                <div class="md-sheet-detail-item" :class="{ 'is-full': detail.full }">
                                    <dt x-text="detail.label"></dt>
                                    <dd>
                                        <template x-if="detail.href">
                                            <a :href="detail.href" class="md-card-meta-link" x-text="detail.value"></a>
                                        </template>
                                        <template x-if="!detail.href">
                                            <span x-text="detail.value || '—'"></span>
                                        </template>
                                    </dd>
                                </div>
                            </template>
                        </dl>

                        <div class="md-sheet-chips-wrap" x-show="actionSheet?.chips && actionSheet.chips.length > 0">
                            <span class="md-sheet-section-label"
                                x-text="actionSheet?.chipsLabel || 'Lingkup Unit Bisnis'"></span>
                            <div class="md-card-chips">
                                <template x-for="(chip, cIdx) in (actionSheet?.chips || [])" :key="cIdx">
                                    <span class="badge badge-brand" x-text="chip"></span>
                                </template>
                            </div>
                        </div>

                        <div class="md-sheet-desc-wrap" x-show="actionSheet?.description">
                            <span class="md-sheet-section-label"
                                x-text="actionSheet?.descriptionLabel || 'Deskripsi'"></span>
                            <p class="md-sheet-desc" x-text="actionSheet?.description"></p>
                        </div>
                    </div>

                    <div class="md-action-sheet-list">
                        <template x-if="actionSheet?.editModal">
                            <button type="button" class="md-action-sheet-item"
                                @click="const target = actionSheet.editModal; closeActionSheet(); modal = target;">
                                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"
                                    fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                    stroke-linejoin="round">
                                    <path d="M12 20h9" />
                                    <path d="M16.5 3.5a2.12 2.12 0 1 1 3 3L7 19l-4 1 1-4Z" />
                                </svg>
                                <span>Edit Data</span>
                            </button>
                        </template>
                        <template x-if="actionSheet?.viewUrl">
                            <a class="md-action-sheet-item" :href="actionSheet.viewUrl" @click="closeActionSheet()">
                                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"
                                    fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                    stroke-linejoin="round">
                                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" />
                                    <circle cx="12" cy="12" r="3" />
                                </svg>
                                <span x-text="actionSheet.viewLabel || 'Lihat Barang'"></span>
                            </a>
                        </template>
                        <template x-if="actionSheet?.toggleModal">
                            <button type="button" class="md-action-sheet-item is-warning"
                                @click="const target = actionSheet.toggleModal; closeActionSheet(); modal = target;">
                                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"
                                    fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                    stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="9" />
                                    <line x1="9" y1="9" x2="15" y2="15" />
                                </svg>
                                <span x-text="actionSheet.toggleLabel || 'Nonaktifkan'"></span>
                            </button>
                        </template>
                        <template x-if="!actionSheet?.toggleModal && actionSheet?.toggleUrl">
                            <button type="button" class="md-action-sheet-item"
                                @click="submitSheetAction(actionSheet.toggleUrl, 'PATCH', actionSheet.toggleHidden || {})">
                                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"
                                    fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                    stroke-linejoin="round">
                                    <path d="M18.36 6.64a9 9 0 1 1-12.73 0" />
                                    <line x1="12" y1="2" x2="12" y2="12" />
                                </svg>
                                <span x-text="actionSheet.toggleLabel || 'Ubah Status'"></span>
                            </button>
                        </template>
                        <template x-if="actionSheet?.deleteUrl">
                            <button type="button" class="md-action-sheet-item is-danger"
                                @click="const url = actionSheet.deleteUrl; const target = actionSheet.deleteTarget; closeActionSheet(); deleteUrl = url; deleteTarget = target; deleteModal = true;">
                                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"
                                    fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                    stroke-linejoin="round">
                                    <polyline points="3 6 5 6 21 6" />
                                    <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6" />
                                    <path d="M10 11v6M14 11v6" />
                                    <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2" />
                                </svg>
                                <span>Hapus</span>
                            </button>
                        </template>
                    </div>
                </section>
            </div>
        </template>
    </div>
@endsection
