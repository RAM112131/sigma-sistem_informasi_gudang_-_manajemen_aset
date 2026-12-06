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
        catalogSearch: @js($filters['search'] ?? ''),
        liveSearchLoading: false,
        liveSearchError: '',
        liveSearchController: null,
        unitAliases: @js($unitAliases),
        async submitLiveFilter(form, targetSelector) {
            if (!form) return;
            this.liveSearchController?.abort();

            const searchInput = form.querySelector('input[name=search]');
            const searchValue = searchInput ? String(searchInput.value ?? '').trim() : '';
            if (searchValue.length > 255) {
                this.liveSearchError = 'Kata kunci pencarian maksimal 255 karakter.';
                return;
            }

            const controller = new AbortController();
            this.liveSearchController = controller;
            const url = new URL(form.action, window.location.origin);

            for (const [key, value] of new FormData(form).entries()) {
                if (typeof value === 'string' && value.trim() !== '') {
                    url.searchParams.set(key, value.trim());
                } else {
                    url.searchParams.delete(key);
                }
            }
            url.searchParams.delete('page');
            url.searchParams.delete('kategori_page');
            url.searchParams.delete('drawer_page');

            this.liveSearchLoading = true;
            this.liveSearchError = '';

            try {
                const response = await fetch(url, {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'text/html, application/json',
                    },
                    signal: controller.signal,
                });

                if (response.status === 422) {
                    const payload = await response.json().catch(() => null);
                    const firstError = payload?.errors
                        ? Object.values(payload.errors).flat()[0]
                        : null;
                    this.liveSearchError = firstError || payload?.message || 'Filter pencarian tidak valid.';
                    return;
                }

                if (!response.ok) {
                    throw new Error('Pencarian gagal dimuat.');
                }

                const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
                const source = doc.querySelector(targetSelector);
                const target = document.querySelector(targetSelector);
                if (!source || !target) {
                    throw new Error('Hasil pencarian tidak ditemukan.');
                }

                this.catalogSearch = url.searchParams.get('search') || '';
                target.innerHTML = source.innerHTML;
                window.history.replaceState({}, '', url);
                if (window.Alpine) {
                    window.Alpine.initTree(target);
                }
            } catch (error) {
                if (error.name !== 'AbortError') {
                    this.liveSearchError = error.message || 'Terjadi kesalahan saat mencari data.';
                }
            } finally {
                if (this.liveSearchController === controller) {
                    this.liveSearchLoading = false;
                    this.liveSearchController = null;
                }
            }
        },
        updateSatuanCreateFields(event) {
            const value = String(event.target.value ?? '').trim();
            const codeInput = document.getElementById('create-satuan-kode');
            const nameInput = document.getElementById('create-satuan-nama');
            const preview = document.getElementById('create-satuan-preview');
    
            if (!value) {
                codeInput.value = '';
                nameInput.value = '';
                nameInput.readOnly = false;
                preview.textContent = 'Kode singkat dan nama panjang akan terisi otomatis.';
                return;
            }
    
            const normalized = value.toLocaleLowerCase('id-ID');
            const alias = this.unitAliases[normalized];
            const slug = value.normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                .toLocaleLowerCase('id-ID').replace(/[^a-z0-9]+/g, '');
            const unit = alias ?? {
                kode: slug,
                nama: value.toLocaleLowerCase('id-ID').replace(/(^|\s)\S/g, character => character.toLocaleUpperCase('id-ID')),
            };
    
            codeInput.value = unit.kode;
            nameInput.value = unit.nama;
            nameInput.readOnly = Boolean(alias);
            preview.textContent = `Akan disimpan sebagai ${unit.kode} — ${unit.nama}.`;
        },
        updateSatuanEditFields(event, satuanId) {
            const value = String(event.target.value ?? '').trim();
            const alias = this.unitAliases[value.toLocaleLowerCase('id-ID')];
            const nameInput = document.getElementById(`edit-satuan-nama-${satuanId}`);
            const generatedName = alias?.nama ??
                value.toLocaleLowerCase('id-ID').replace(/(^|\s)\S/g, character => character.toLocaleUpperCase('id-ID'));
    
            nameInput.value = generatedName;
            nameInput.readOnly = Boolean(alias);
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
    }" @keydown.escape.window="modal = null">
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

        <nav class="master-data-tabs" aria-label="Navigasi Master Data Barang">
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
                <a id="master-tab-area"
                    href="{{ route('master.barang.index', ['tab' => 'area']) }}"
                    class="btn {{ $activeTab === 'area' ? 'btn-primary' : 'btn-outline' }}"
                    @if ($activeTab === 'area') aria-current="page" @endif>User Peminta / Area</a>
            @endif
            @if ($canViewSupplier)
                <a id="master-tab-supplier"
                    href="{{ route('master.barang.index', ['tab' => 'supplier']) }}"
                    class="btn {{ $activeTab === 'supplier' ? 'btn-primary' : 'btn-outline' }}"
                    @if ($activeTab === 'supplier') aria-current="page" @endif>Supplier</a>
            @endif
        </nav>

        <div x-show="liveSearchError" x-cloak class="form-error" role="alert" style="margin-bottom: 12px;"
            x-text="liveSearchError"></div>

        @if ($activeTab === 'barang')
            @if ($activeBarangView === 'import')
                <div class="catalog-create-toolbar">
                    <a href="{{ route('master.barang.index', ['tab' => 'barang']) }}" class="btn btn-outline">
                        Kembali ke Master Barang
                    </a>
                </div>
            @elseif ($canCreateMasterBarang || $canImportMasterBarang)
                <div class="catalog-create-toolbar" style="display: flex; gap: 8px; flex-wrap: wrap;">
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
                            class="btn btn-outline">
                            Impor Barang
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

        <div x-show="liveSearchError" x-cloak class="form-error" role="alert" style="margin-bottom: 12px;"
            x-text="liveSearchError"></div>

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
    </div>
@endsection
