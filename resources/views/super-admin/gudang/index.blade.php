@extends('layouts.app')

@section('title', 'Master Gudang (Integrasi SIGMA2) — SIGMA')

@section('content')
    <div x-data="{ deleteModal: false, deleteUrl: '', deleteTarget: '' }">
    <header class="page-header">
        <div>
            <h1 class="page-title">Master Gudang</h1>
            <p class="page-subtitle">Integrasi SIGMA2 untuk penugasan pengguna dan pembatasan data operasional.</p>
        </div>
        @can('admin.gudang.create')
            <a class="btn btn-primary" href="{{ route('admin.gudang.create') }}">Tambah Gudang</a>
        @endcan
    </header>

    @error('gudang')
        <div class="alert-toast alert-toast-danger" role="alert">{{ $message }}</div>
    @enderror

    <div class="sa-vector-search" x-data="superAdminSearch" data-search-endpoint="{{ route('admin.gudang.search') }}"
        @click.outside="open = false" @keydown.escape="open = false">
        <form class="toolbar" method="GET" action="{{ route('admin.gudang.index') }}" x-ref="form">
            <label class="search-box">
                <span class="sr-only">Cari gudang</span>
                <input class="search-input" type="search" name="search" value="{{ $filters['search'] ?? '' }}"
                    x-model="query" autocomplete="off" placeholder="Cari kode, nama, atau jenis gudang">
            </label>
            <div class="filter-actions">
                <select class="select-filter" name="jenis" aria-label="Filter jenis gudang">
                    <option value="">Semua jenis</option>
                    @foreach (['holding' => 'Holding', 'global_master' => 'Master Global', 'gudang_store' => 'Gudang Store', 'unit_bisnis' => 'Unit Bisnis', 'gudang_sukahati' => 'Gudang Sukahati', 'gudang_umum' => 'Gudang Umum'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['jenis'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <select class="select-filter" name="status" aria-label="Filter status gudang">
                    <option value="">Semua status</option>
                    <option value="active" @selected(($filters['status'] ?? '') === 'active')>Aktif</option>
                    <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Nonaktif</option>
                </select>
                <button class="btn btn-outline" type="submit">Filter</button>
                <a class="btn btn-outline" href="{{ route('admin.gudang.index') }}">Reset</a>
            </div>
        </form>

        <div class="sa-vector-search-results" x-cloak x-show="open" role="listbox" aria-label="Saran gudang">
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
                        <th>Kode</th>
                        <th>Nama</th>
                        <th>Jenis</th>
                        <th>Pengguna</th>
                        <th>Barang</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($gudangs as $gudang)
                        <tr>
                            <td><code>@include('components.search-highlight', [
                                'value' => $gudang->kode,
                                'query' => $filters['search'] ?? '',
                            ])</code></td>
                            <td>@include('components.search-highlight', [
                                'value' => $gudang->nama,
                                'query' => $filters['search'] ?? '',
                            ])</td>
                            <td>@include('components.search-highlight', [
                                'value' => $gudang->jenis_label,
                                'query' => $filters['search'] ?? '',
                            ])</td>
                            <td>{{ number_format($gudang->users_count) }}</td>
                            <td>{{ number_format($gudang->items_count) }}</td>
                            <td>
                                <span class="badge {{ $gudang->is_aktif ? 'badge-success' : 'badge-critical' }}">
                                    {{ $gudang->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td>
                                <div class="flex flex-wrap gap-2">
                                    @can('admin.gudang.update')
                                        <a class="btn btn-outline btn-sm"
                                            href="{{ route('admin.gudang.edit', $gudang) }}">Ubah</a>
                                    @endcan
                                    @can('admin.gudang.delete')
                                        <button
                                            type="button"
                                            class="btn btn-danger btn-sm"
                                            @click="deleteModal = true; deleteUrl = @js(route('admin.gudang.destroy', $gudang)); deleteTarget = @js($gudang->nama)"
                                        >
                                            Hapus
                                        </button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-slate-500">Belum ada gudang yang cocok.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $gudangs->links() }}</div>
    </section>

    @include('super-admin.partials.delete-modal', [
        'title' => 'Hapus Master Gudang?',
        'description' => 'Tindakan ini tidak dapat dibatalkan. Anda akan menghapus gudang:',
    ])
    </div>

    @push('styles')
        @vite('resources/css/pages/super-admin/search.css')
    @endpush
@endsection
