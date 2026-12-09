@props([
    'action',
    'target',
    'searchName' => 'search',
    'searchValue' => '',
    'placeholder' => 'Cari data...',
    'ariaLabel' => 'Pencarian dan filter',
    'resetUrl' => null,
    'hidden' => [],
    'minLength' => 0,
    'maxLength' => 255,
    'suggestEndpoint' => '',
    'suggestMinLength' => 2,
    'syncTargets' => '',
    'sortName' => 'sort',
    'sortValue' => '',
    'sortOptions' => [],
    'showFilterButton' => true,
])

@php
    $inputId = 'sf-input-' . substr(md5($action . '|' . $target . '|' . $searchName), 0, 8);
    $hasSlotContent = trim($slot ?? '') !== '' || !empty($sortOptions);
@endphp

<div class="sf-container" x-data="liveFilter" data-target="{{ $target }}" data-sync-targets="{{ $syncTargets }}"
    data-reset-url="{{ $resetUrl ?? $action }}" data-search-name="{{ $searchName }}"
    data-min-length="{{ $minLength }}" data-max-length="{{ $maxLength }}"
    data-suggest-endpoint="{{ $suggestEndpoint }}" data-suggest-min-length="{{ $suggestMinLength }}"
    @click.outside="suggestOpen = false; mobileSortOpen = false"
    @keydown.escape="suggestOpen = false; mobileFilterOpen = false; mobileSortOpen = false" {{ $attributes }}>
    <div class="sf-card">
        <form method="GET" action="{{ $action }}" x-ref="form" class="sf-form"
            aria-label="{{ $ariaLabel }}" @submit.prevent="applyFilters({ allowShortSearch: true })">
            @foreach ($hidden as $key => $value)
                @if ($value !== null && $value !== '')
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endif
            @endforeach

            <div class="sf-search-wrap">
                <label for="{{ $inputId }}" class="sr-only">{{ $ariaLabel }}</label>
                <svg aria-hidden="true" class="sf-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2">
                    <circle cx="11" cy="11" r="7" />
                    <path d="m20 20-4-4" />
                </svg>
                <input id="{{ $inputId }}" type="search" name="{{ $searchName }}" x-ref="searchInput"
                    x-model="query" value="{{ $searchValue }}" maxlength="{{ $maxLength }}" autocomplete="off"
                    class="sf-search-input" placeholder="{{ $placeholder }}" @input="onSearchInput()"
                    @keydown.enter.prevent="applyFilters({ allowShortSearch: true })">

                @if ($suggestEndpoint !== '')
                    <div class="sf-suggest-results" x-cloak x-show="suggestOpen" role="listbox"
                        aria-label="Saran pencarian">
                        <template x-for="item in suggestResults" :key="item.id">
                            <button class="sf-suggest-option" type="button" role="option"
                                @click="chooseSuggestion(item)">
                                <strong>
                                    <template x-for="(segment, index) in segments(item.primary)" :key="index">
                                        <span>
                                            <mark class="sf-search-match" x-show="segment.match"
                                                x-text="segment.text"></mark>
                                            <span x-show="!segment.match" x-text="segment.text"></span>
                                        </span>
                                    </template>
                                </strong>
                                <small x-show="item.secondary">
                                    <template x-for="(segment, index) in segments(item.secondary)"
                                        :key="index">
                                        <span>
                                            <mark class="sf-search-match" x-show="segment.match"
                                                x-text="segment.text"></mark>
                                            <span x-show="!segment.match" x-text="segment.text"></span>
                                        </span>
                                    </template>
                                </small>
                            </button>
                        </template>
                        <p class="sf-feedback-error" style="padding: 8px 10px; margin: 0;" x-cloak
                            x-show="suggestMessage && !suggestLoading" role="alert" x-text="suggestMessage"></p>
                        <p class="sf-feedback-loading" style="padding: 8px 10px; margin: 0;" x-cloak
                            x-show="suggestLoading">Mencari…</p>
                    </div>
                @endif
            </div>

            @if ($hasSlotContent && $showFilterButton)
                <div class="sf-mobile-actions">
                    @if (trim($slot ?? '') !== '')
                        <button type="button" class="sf-mobile-filter-btn"
                            :aria-expanded="mobileFilterOpen ? 'true' : 'false'"
                            @click="mobileFilterOpen = !mobileFilterOpen; mobileSortOpen = false">
                            <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2">
                                <line x1="4" y1="6" x2="20" y2="6" />
                                <line x1="7" y1="12" x2="17" y2="12" />
                                <line x1="10" y1="18" x2="14" y2="18" />
                            </svg>
                            <span>Filter</span>
                            <span class="sf-badge-count" x-cloak x-show="activeFilters.length > 0"
                                x-text="activeFilters.length"></span>
                        </button>
                    @endif

                    @if (!empty($sortOptions))
                        <button type="button" class="sf-mobile-sort-btn"
                            :aria-expanded="mobileSortOpen ? 'true' : 'false'"
                            @click="mobileSortOpen = !mobileSortOpen; mobileFilterOpen = false">
                            <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="2">
                                <path d="m3 16 4 4 4-4" />
                                <path d="M7 20V4" />
                                <path d="m21 8-4-4-4 4" />
                                <path d="M17 4v16" />
                            </svg>
                            <span>Urutkan</span>
                        </button>
                    @endif
                </div>
            @endif

            @if (!empty($sortOptions))
                <div class="sf-sort-popover" x-cloak x-show="mobileSortOpen" role="menu" aria-label="Urutkan">
                    @foreach ($sortOptions as $optValue => $optLabel)
                        <button type="button" class="sf-sort-option"
                            :class="{
                                'is-active': ($refs.form?.querySelector('[data-sort-control]')?.value ||
                                    '') === '{{ $optValue }}'
                            }"
                            @click="onSortSelect('{{ $optValue }}')">
                            <span>{{ $optLabel }}</span>
                        </button>
                    @endforeach
                </div>
            @endif

            @if ($hasSlotContent)
                <div class="sf-desktop-filters" :class="{ 'is-mobile-open': mobileFilterOpen }"
                    @change="onFilterChange()">
                    <div class="sf-drawer-header">
                        <span>Filter Data</span>
                        <button type="button" class="btn btn-outline btn-sm"
                            @click="mobileFilterOpen = false">Tutup</button>
                    </div>

                    {{ $slot }}

                    @if (!empty($sortOptions))
                        <label class="sr-only" for="{{ $inputId }}-sort">Urutkan</label>
                        <select id="{{ $inputId }}-sort" name="{{ $sortName }}" class="sf-control"
                            data-sort-control data-filter-label="Urutan" aria-label="Urutkan">
                            @foreach ($sortOptions as $optValue => $optLabel)
                                <option value="{{ $optValue }}" @selected($sortValue === (string) $optValue)>{{ $optLabel }}
                                </option>
                            @endforeach
                        </select>
                    @endif

                    <button type="button" class="sf-reset-btn" x-cloak x-show="hasActiveFilters"
                        @click="resetAll()" title="Reset filter" aria-label="Reset filter">
                        <svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M3 12a9 9 0 1 0 2.64-6.36L3 8" />
                            <path d="M3 3v5h5" />
                        </svg>
                        <span>Reset</span>
                    </button>

                    <div class="sf-drawer-footer">
                        <button type="button" class="btn btn-outline btn-sm" style="flex: 1;"
                            x-show="hasActiveFilters" @click="resetAll()">Reset</button>
                        <button type="button" class="btn btn-primary btn-sm" style="flex: 1;"
                            @click="applyMobileFilters()">Terapkan</button>
                    </div>
                </div>
            @else
                <button type="button" class="sf-reset-btn" x-cloak x-show="hasActiveFilters" @click="resetAll()"
                    title="Reset filter" aria-label="Reset filter">
                    <svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 12a9 9 0 1 0 2.64-6.36L3 8" />
                        <path d="M3 3v5h5" />
                    </svg>
                    <span>Reset</span>
                </button>
            @endif

            <div class="sf-chips" x-cloak x-show="activeFilters.length > 0" aria-label="Filter aktif">
                <template x-for="chip in activeFilters" :key="chip.name">
                    <button type="button" class="sf-chip" @click="removeFilter(chip.name)">
                        <span x-text="chip.valueLabel"></span>
                        <span aria-hidden="true">&times;</span>
                    </button>
                </template>
            </div>
        </form>
    </div>

    <div class="sf-feedback" aria-live="polite" x-cloak x-show="loading || errorMessage">
        <span class="sf-feedback-loading" x-show="loading" role="status">Memuat data…</span>
        <span class="sf-feedback-error" x-show="errorMessage" x-text="errorMessage" role="alert"></span>
    </div>
</div>
