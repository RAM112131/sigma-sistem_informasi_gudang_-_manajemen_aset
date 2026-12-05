@extends('layouts.app')

@section('title', 'Unit Bisnis — SIGMA')

@section('content')
    <div class="sa-users-page" x-data="{ deleteModal: false, deleteUrl: '', deleteTarget: '' }">
        <header class="sa-users-heading">
            <div>
                <span class="sa-users-eyebrow">Administrasi Sistem</span>
                <h1>Unit Bisnis</h1>
                <p>Kelola unit bisnis, status operasional, dan penempatan pengguna per unit bisnis.</p>
            </div>
            @can('admin.unit-bisnis.create')
                <a class="btn btn-primary sa-users-add" href="{{ route('admin.unit-bisnis.create') }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M12 5v14M5 12h14" />
                    </svg>
                    Tambah Unit Bisnis
                </a>
            @endcan
        </header>

        @error('unit_bisnis')
            <div class="alert-toast alert-toast-danger" role="alert">{{ $message }}</div>
        @enderror

        <section class="sa-users-panel" aria-labelledby="sa-unit-bisnis-panel-title">
            <header class="sa-users-panel-heading">
                <div>
                    <span class="sa-users-eyebrow">Direktori Unit</span>
                    <h2 id="sa-unit-bisnis-panel-title">Daftar Unit Bisnis</h2>
                    <p>Menampilkan {{ number_format($unitBisnisList->total()) }} unit bisnis.</p>
                </div>
                <span class="sa-users-count">{{ number_format($unitBisnisList->total()) }} unit</span>
            </header>

            <div class="sa-vector-search" x-data="superAdminSearch" data-search-endpoint="{{ route('admin.unit-bisnis.search') }}"
                data-min-length="1" @click.outside="open = false" @keydown.escape="open = false">
                <form class="sa-users-toolbar" method="GET" action="{{ route('admin.unit-bisnis.index') }}" x-ref="form">
                    <label class="sa-users-search">
                        <span class="sr-only">Cari unit bisnis</span>
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="11" cy="11" r="7" />
                            <path d="m16 16 4 4" />
                        </svg>
                        <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" x-model="query"
                            autocomplete="off" placeholder="Cari nama atau alamat unit bisnis">
                    </label>

                    <div class="sa-users-filters">
                        <label class="sr-only" for="unit-status-filter">Filter status</label>
                        <select class="select-filter" id="unit-status-filter" name="status">
                            <option value="">Semua status</option>
                            <option value="active" @selected(($filters['status'] ?? '') === 'active')>Aktif</option>
                            <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Nonaktif</option>
                        </select>

                        <button class="btn btn-primary" type="submit">Terapkan</button>
                        <a class="btn btn-outline" href="{{ route('admin.unit-bisnis.index') }}">Reset</a>
                    </div>
                </form>

                <div class="sa-vector-search-results" x-cloak x-show="open" role="listbox" aria-label="Saran unit bisnis">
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
                    <p class="sa-vector-search-message" x-cloak x-show="message && !loading" role="alert"
                        x-text="message"></p>
                    <p class="sa-vector-search-loading" x-cloak x-show="loading">Mencari…</p>
                </div>
            </div>

            <div class="table-responsive sa-users-table-wrap">
                <table class="data-table sa-users-table">
                    <thead>
                        <tr>
                            <th>Nama Unit Bisnis</th>
                            <th>Pengguna</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($unitBisnisList as $unit)
                            <tr>
                                <td>
                                    <div class="sa-users-identity">
                                        <span class="sa-users-avatar" aria-hidden="true">
                                            {{ strtoupper(substr($unit->nama, 0, 2)) }}
                                        </span>
                                        <span>
                                            <strong>{{ $unit->nama }}</strong>
                                            @if ($unit->alamat)
                                                <small>{{ $unit->alamat }}</small>
                                            @endif
                                        </span>
                                    </div>
                                </td>
                                <td>
                                    <span class="text-sm font-medium text-slate-700">{{ number_format($unit->users_count) }} user</span>
                                </td>
                                <td>
                                    <span class="sa-users-status {{ $unit->is_aktif ? 'is-active' : 'is-inactive' }}">
                                        <span aria-hidden="true"></span>
                                        {{ $unit->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td>
                                    <div class="sa-users-actions">
                                        @can('admin.unit-bisnis.update')
                                            <a class="btn btn-outline btn-sm"
                                                href="{{ route('admin.unit-bisnis.edit', $unit) }}">Ubah</a>
                                        @endcan
                                        @can('admin.unit-bisnis.delete')
                                            <button type="button" class="btn btn-danger btn-sm"
                                                @click="deleteModal = true; deleteUrl = @js(route('admin.unit-bisnis.destroy', $unit)); deleteTarget = @js($unit->nama)">
                                                Hapus
                                            </button>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4">
                                    <div class="sa-users-empty-state">
                                        <strong>Belum ada unit bisnis</strong>
                                        <span>Tambahkan unit bisnis baru atau ubah filter pencarian.</span>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($unitBisnisList->hasPages())
                <div class="sa-users-pagination">{{ $unitBisnisList->links() }}</div>
            @endif
        </section>

        @include('super-admin.partials.delete-modal', [
            'title' => 'Hapus Unit Bisnis?',
            'description' => 'Unit bisnis yang dihapus tidak dapat digunakan lagi. Anda akan menghapus:',
        ])
    </div>

    @push('styles')
        @vite('resources/css/pages/super-admin/users/index.css')
    @endpush
@endsection
