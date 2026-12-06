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

    <x-search.filter-bar
        :action="route('admin.activity-log.index')"
        target="#sa-activity-log-results"
        :search-value="$filters['search'] ?? ''"
        placeholder="Cari pelaku, aksi, atau ringkasan..."
        aria-label="Cari aktivitas"
        :reset-url="route('admin.activity-log.index')"
        :suggest-endpoint="route('admin.activity-log.search')"
        :suggest-min-length="3">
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

    <section id="sa-activity-log-results" class="card">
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
@endsection
