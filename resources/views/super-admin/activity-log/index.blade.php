@extends('layouts.app')

@section('title', 'Log Aktivitas — SIGMA')

@section('content')
    <header class="page-header">
        <div>
            <h1 class="page-title">Log Aktivitas</h1>
            <p class="page-subtitle">Riwayat perubahan akun, role, dan permission.</p>
        </div>
    </header>

    @if ($errors->any())
        <div class="alert-toast alert-toast-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="sa-vector-search" x-data="superAdminSearch" data-search-endpoint="{{ route('admin.activity-log.search') }}"
        @click.outside="open = false" @keydown.escape="open = false">
        <form class="toolbar" method="GET" action="{{ route('admin.activity-log.index') }}" x-ref="form">
            <label class="search-box">
                <span class="sr-only">Cari aktivitas</span>
                <input class="search-input" type="search" name="search" value="{{ $filters['search'] ?? '' }}"
                    x-model="query" autocomplete="off" placeholder="Cari pelaku, aksi, atau ringkasan">
            </label>
            <div class="filter-actions">
                <input class="form-control" type="date" name="date_from" aria-label="Tanggal mulai"
                    value="{{ $filters['date_from'] ?? '' }}">
                <input class="form-control" type="date" name="date_to" aria-label="Tanggal akhir"
                    value="{{ $filters['date_to'] ?? '' }}">
                <select class="select-filter" name="action" aria-label="Filter aksi">
                    <option value="">Semua aksi</option>
                    @foreach ($actions as $action)
                        <option value="{{ $action }}" @selected(($filters['action'] ?? '') === $action)>{{ $action }}</option>
                    @endforeach
                </select>
                <button class="btn btn-outline" type="submit">Filter</button>
                <a class="btn btn-outline" href="{{ route('admin.activity-log.index') }}">Reset</a>
            </div>
        </form>

        <div class="sa-vector-search-results" x-cloak x-show="open" role="listbox" aria-label="Saran aktivitas">
            <template x-for="item in results" :key="item.id">
                <button class="sa-vector-search-option" type="button" role="option" @click="choose(item)">
                    <strong>
                        <template x-for="(segment, index) in segments(item.primary)" :key="index">
                            <span>
                                <mark class="sa-search-match" x-show="segment.match" x-text="segment.text"></mark>
                                <span x-show="!segment.match" x-text="segment.text"></span>
                            </span>
                        </template>
                    </strong>
                    <small>
                        <template x-for="(segment, index) in segments(item.secondary)" :key="index">
                            <span>
                                <mark class="sa-search-match" x-show="segment.match" x-text="segment.text"></mark>
                                <span x-show="!segment.match" x-text="segment.text"></span>
                            </span>
                        </template>
                    </small>
                </button>
            </template>
            <p class="sa-vector-search-message" x-cloak x-show="message && !loading" role="alert" x-text="message"></p>
            <p class="sa-vector-search-loading" x-cloak x-show="loading">Mencari…</p>
        </div>
    </div>

    <section class="card">
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Pelaku</th>
                        <th>Aksi</th>
                        <th>Objek</th>
                        <th>Perubahan</th>
                        <th>Alamat IP</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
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
                                <details>
                                    <summary class="cursor-pointer text-sm text-teal-800">
                                        @include('components.search-highlight', [
                                            'value' => $log->description ?? 'Lihat detail',
                                            'query' => $filters['search'] ?? '',
                                        ])</summary>
                                    <pre class="mt-2 max-w-xl overflow-x-auto whitespace-pre-wrap text-xs">{{ json_encode($log->changes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                                </details>
                            </td>
                            <td>{{ $log->ip_address ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-slate-500">Belum ada aktivitas yang cocok.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $logs->links() }}</div>
    </section>

    @push('styles')
        @vite('resources/css/pages/super-admin/search.css')
    @endpush
@endsection
