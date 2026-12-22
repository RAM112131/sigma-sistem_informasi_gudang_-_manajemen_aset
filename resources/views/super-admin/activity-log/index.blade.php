@extends('layouts.app')

@section('title', 'Log Aktivitas — SIGMA')
@section('mobile_title', 'Log Aktivitas')

@section('content')
    <div class="sa-activity-log-page" x-data="{ changeModalId: null }" @keydown.escape.window="changeModalId = null">
        <header class="page-header sa-log-header">
            <div>
                <h1 class="page-title">Log Aktivitas</h1>
                <p class="page-subtitle">Riwayat perubahan akun, role, dan permission.</p>
            </div>
        </header>

        @if ($errors->any())
            <div class="alert-toast alert-toast-danger" role="alert">{{ $errors->first() }}</div>
        @endif

        <x-search.filter-bar :action="route('admin.activity-log.index')" target="#sa-activity-log-results" :search-value="$filters['search'] ?? ''"
            placeholder="Cari pelaku, aksi, atau ringkasan..." aria-label="Cari aktivitas" :reset-url="route('admin.activity-log.index')"
            :suggest-endpoint="route('admin.activity-log.search')" :suggest-min-length="3">
            <label class="sr-only" for="log-date-from">Tanggal mulai</label>
            <input id="log-date-from" type="date" name="date_from" data-filter-label="Dari" aria-label="Tanggal mulai"
                value="{{ $filters['date_from'] ?? '' }}">

            <label class="sr-only" for="log-date-to">Tanggal akhir</label>
            <input id="log-date-to" type="date" name="date_to" data-filter-label="Sampai" aria-label="Tanggal akhir"
                value="{{ $filters['date_to'] ?? '' }}">

            <label class="sr-only" for="log-action-filter">Filter aksi</label>
            <select id="log-action-filter" name="action" data-filter-label="Aksi" aria-label="Filter aksi">
                <option value="">Semua aksi</option>
                @foreach ($actions as $action)
                    <option value="{{ $action }}" @selected(($filters['action'] ?? '') === $action)>{{ $action }}</option>
                @endforeach
            </select>
        </x-search.filter-bar>

        @php
            $changeDetails = $logs->getCollection()->mapWithKeys(
                static fn($log): array => [
                    $log->id => \App\Support\ActivityLogChangeFormatter::format($log->changes),
                ],
            );

            $clientDetails = $logs->getCollection()->mapWithKeys(
                static fn($log): array => [
                    $log->id => [
                        'ip' => \App\Support\ClientInfo::ip($log->ip_address),
                        'device' => \App\Support\ClientInfo::device($log->user_agent),
                    ],
                ],
            );
        @endphp

        <section id="sa-activity-log-results" class="sa-log-panel">
            {{-- Mobile Activity Cards (< 1024px) --}}
            <div class="sa-log-cards" aria-label="Daftar log aktivitas">
                @forelse ($logs as $log)
                    @php
                        $changeDetail = $changeDetails[$log->id] ?? [
                            'rows' => [],
                            'field_count' => 0,
                            'summary' => '',
                        ];
                        $clientDetail = $clientDetails[$log->id] ?? [
                            'ip' => \App\Support\ClientInfo::ip(null),
                            'device' => \App\Support\ClientInfo::device(null),
                        ];
                    @endphp
                    <article class="sa-log-card">
                        <header class="sa-log-card-top">
                            <code class="sa-log-card-action">@include('components.search-highlight', [
                                'value' => $log->action,
                                'query' => $filters['search'] ?? '',
                            ])</code>
                            <time datetime="{{ $log->created_at?->toIso8601String() }}" class="sa-log-card-time">
                                {{ $log->created_at?->format('d M, H:i') }}
                            </time>
                        </header>

                        <p class="sa-log-card-desc">
                            @include('components.search-highlight', [
                                'value' => $log->description ?? 'Tanpa deskripsi',
                                'query' => $filters['search'] ?? '',
                            ])
                        </p>

                        <div class="sa-log-card-meta">
                            <span>
                                <strong>@include('components.search-highlight', [
                                    'value' => $log->causer?->name ?? 'Akun tidak tersedia',
                                    'query' => $filters['search'] ?? '',
                                ])</strong>
                            </span>
                            <span>
                                @include('components.search-highlight', [
                                    'value' => class_basename((string) $log->subject_type),
                                    'query' => $filters['search'] ?? '',
                                ]) #{{ $log->subject_id }}
                            </span>
                            <span>{{ $clientDetail['ip']['display'] }}</span>
                        </div>

                        @if ($changeDetail['field_count'] > 0)
                            <button type="button" class="sa-log-change-trigger sa-log-card-btn"
                                @click="changeModalId = {{ $log->id }}" aria-haspopup="dialog">
                                <svg viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01" />
                                </svg>
                                <span>Lihat rincian</span>
                                <span class="sa-log-change-count">{{ $changeDetail['summary'] }}</span>
                            </button>
                        @else
                            <span class="sa-log-change-none">Tanpa rincian perubahan</span>
                        @endif
                    </article>
                @empty
                    <div class="sa-log-empty-state">
                        <strong>Belum ada aktivitas yang cocok</strong>
                        <span>Coba ubah kata kunci atau rentang tanggal filter.</span>
                        <a href="{{ route('admin.activity-log.index') }}" class="btn btn-outline btn-sm sa-log-reset-btn">
                            Reset filter
                        </a>
                    </div>
                @endforelse
            </div>

            {{-- Desktop Table (>= 1024px) --}}
            <div class="table-responsive sa-log-table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>Pelaku</th>
                            <th>Aksi</th>
                            <th>Objek</th>
                            <th>Perubahan</th>
                            <th>Alamat IP</th>
                            <th>Perangkat</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($logs as $log)
                            @php
                                $changeDetail = $changeDetails[$log->id] ?? [
                                    'rows' => [],
                                    'field_count' => 0,
                                    'summary' => '',
                                ];
                                $clientDetail = $clientDetails[$log->id] ?? [
                                    'ip' => \App\Support\ClientInfo::ip(null),
                                    'device' => \App\Support\ClientInfo::device(null),
                                ];
                            @endphp
                            <tr>
                                <td class="whitespace-nowrap">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                                <td>@include('components.search-highlight', [
                                    'value' => $log->causer?->name ?? 'Akun tidak tersedia',
                                    'query' => $filters['search'] ?? '',
                                ])</td>
                                <td><code>@include('components.search-highlight', [
                                    'value' => $log->action,
                                    'query' => $filters['search'] ?? '',
                                ])</code></td>
                                <td>@include('components.search-highlight', [
                                    'value' => class_basename((string) $log->subject_type),
                                    'query' => $filters['search'] ?? '',
                                ]) #{{ $log->subject_id }}</td>
                                <td>
                                    <div class="sa-log-change-cell">
                                        <p class="sa-log-change-description">
                                            @include('components.search-highlight', [
                                                'value' => $log->description ?? 'Tanpa deskripsi',
                                                'query' => $filters['search'] ?? '',
                                            ])
                                        </p>
                                        @if ($changeDetail['field_count'] > 0)
                                            <button type="button" class="sa-log-change-trigger"
                                                @click="changeModalId = {{ $log->id }}" aria-haspopup="dialog">
                                                <svg viewBox="0 0 24 24" aria-hidden="true">
                                                    <path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01" />
                                                </svg>
                                                <span>Lihat rincian</span>
                                                <span class="sa-log-change-count">{{ $changeDetail['summary'] }}</span>
                                            </button>
                                        @else
                                            <span class="sa-log-change-none">Tanpa rincian perubahan</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <div class="sa-log-ip"
                                        @if ($clientDetail['ip']['raw']) title="{{ $clientDetail['ip']['raw'] }}" @endif>
                                        <span class="sa-log-ip-value">{{ $clientDetail['ip']['display'] }}</span>
                                        @if ($clientDetail['ip']['detail'])
                                            <span class="sa-log-ip-meta">{{ $clientDetail['ip']['detail'] }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <div class="sa-log-device">
                                        <span
                                            class="sa-log-device-name">{{ $clientDetail['device']['device'] ?? $clientDetail['device']['label'] }}</span>
                                        @if (
                                            $clientDetail['device']['device'] !== null &&
                                                ($clientDetail['device']['platform'] || $clientDetail['device']['browser']))
                                            <span class="sa-log-device-meta">
                                                {{ implode(' · ', array_filter([$clientDetail['device']['platform'], $clientDetail['device']['browser']])) }}
                                            </span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7">
                                    <div class="sa-log-empty-state">
                                        <strong>Belum ada aktivitas yang cocok</strong>
                                        <span>Coba ubah kata kunci atau rentang tanggal filter.</span>
                                        <a href="{{ route('admin.activity-log.index') }}"
                                            class="btn btn-outline btn-sm sa-log-reset-btn">
                                            Reset filter
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($logs->hasPages())
                <div class="sa-log-pagination">{{ $logs->links() }}</div>
            @endif
        </section>

        @foreach ($logs as $log)
            @php
                $changeDetail = $changeDetails[$log->id] ?? ['rows' => [], 'field_count' => 0, 'summary' => ''];
                $clientDetail = $clientDetails[$log->id] ?? [
                    'ip' => \App\Support\ClientInfo::ip(null),
                    'device' => \App\Support\ClientInfo::device(null),
                ];
            @endphp
            @if ($changeDetail['field_count'] > 0)
                <div class="sa-log-change-modal-backdrop" x-cloak x-show="changeModalId === {{ $log->id }}"
                    x-transition.opacity @click.self="changeModalId = null" role="presentation">
                    <section class="sa-log-change-modal" role="dialog" aria-modal="true"
                        aria-labelledby="sa-log-change-title-{{ $log->id }}" @click.stop>
                        <span class="sa-log-sheet-handle" aria-hidden="true"></span>
                        <header class="sa-log-change-modal-header">
                            <div>
                                <span class="sa-log-change-eyebrow">Rincian Perubahan</span>
                                <h2 id="sa-log-change-title-{{ $log->id }}">{{ $log->description ?? $log->action }}
                                </h2>
                                <code class="sa-log-change-action">{{ $log->action }}</code>
                            </div>
                            <button type="button" class="sa-log-change-close" @click="changeModalId = null"
                                aria-label="Tutup rincian perubahan">&times;</button>
                        </header>

                        <div class="sa-log-change-modal-body">
                            <dl class="sa-log-change-meta">
                                <div>
                                    <dt>Pelaku</dt>
                                    <dd>{{ $log->causer?->name ?? 'Akun tidak tersedia' }}</dd>
                                </div>
                                <div>
                                    <dt>Objek</dt>
                                    <dd>{{ class_basename((string) $log->subject_type) }} #{{ $log->subject_id }}</dd>
                                </div>
                                <div>
                                    <dt>Waktu</dt>
                                    <dd>{{ $log->created_at?->format('Y-m-d H:i:s') ?? '—' }}</dd>
                                </div>
                                <div>
                                    <dt>Alamat IP</dt>
                                    <dd @if ($clientDetail['ip']['raw']) title="{{ $clientDetail['ip']['raw'] }}" @endif>
                                        {{ $clientDetail['ip']['display'] }}
                                        @if ($clientDetail['ip']['detail'])
                                            <small class="sa-log-meta-note">{{ $clientDetail['ip']['detail'] }}</small>
                                        @endif
                                    </dd>
                                </div>
                                <div>
                                    <dt>Perangkat</dt>
                                    <dd>{{ $clientDetail['device']['label'] }}</dd>
                                </div>
                            </dl>

                            <div class="sa-log-change-list">
                                @foreach ($changeDetail['rows'] as $row)
                                    <article class="sa-log-change-item">
                                        <header class="sa-log-change-item-header">
                                            <h3>{{ $row['label'] }}</h3>
                                            <span class="sa-log-change-status is-{{ $row['status'] }}">
                                                {{ $row['status_label'] }}
                                            </span>
                                        </header>

                                        <div
                                            class="sa-log-change-compare {{ $row['before'] === null || $row['after'] === null ? 'is-single' : '' }}">
                                            @foreach (['before', 'after'] as $sideKey)
                                                @if ($row[$sideKey] !== null)
                                                    @if ($sideKey === 'after' && $row['before'] !== null)
                                                        <span class="sa-log-change-arrow" aria-hidden="true">&rarr;</span>
                                                    @endif

                                                    <div class="sa-log-change-side is-{{ $sideKey }}">
                                                        <span class="sa-log-change-side-label">
                                                            {{ $sideKey === 'before' ? 'Sebelum' : 'Sesudah' }}
                                                        </span>

                                                        @if ($row[$sideKey]['type'] === 'empty')
                                                            <span class="sa-log-change-empty">Kosong</span>
                                                        @elseif ($row[$sideKey]['type'] === 'list')
                                                            <div class="sa-log-change-chips">
                                                                @foreach ($row[$sideKey]['items'] as $item)
                                                                    <span
                                                                        class="sa-log-change-chip">{{ $item }}</span>
                                                                @endforeach
                                                            </div>
                                                        @elseif ($row[$sideKey]['type'] === 'boolean')
                                                            <span
                                                                class="sa-log-change-boolean is-{{ $row[$sideKey]['tone'] }}">
                                                                {{ $row[$sideKey]['items'][0] }}
                                                            </span>
                                                        @else
                                                            <span class="sa-log-change-value">
                                                                {{ $row[$sideKey]['items'][0] }}
                                                            </span>
                                                        @endif
                                                    </div>
                                                @endif
                                            @endforeach
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        </div>

                        <footer class="sa-log-change-modal-footer">
                            <button type="button" class="btn btn-outline sa-log-modal-close-btn"
                                @click="changeModalId = null">Tutup</button>
                        </footer>
                    </section>
                </div>
            @endif
        @endforeach
    </div>

    @push('styles')
        @vite('resources/css/pages/super-admin/activity-log/index.css')
    @endpush
@endsection
