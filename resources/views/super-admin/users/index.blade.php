@extends('layouts.app')

@section('title', 'Manajemen Pengguna — SIGMA')

@section('content')
    <div class="sa-users-page" x-data="{ deleteModal: false, deleteUrl: '', deleteTarget: '' }">
        <header class="sa-users-heading">
            <div>
                <span class="sa-users-eyebrow">Administrasi Sistem</span>
                <h1>Manajemen Pengguna</h1>
                <p>Kelola akun, status, role, dan penugasan gudang dalam satu tempat.</p>
            </div>
            @can('admin.users.create')
                <a class="btn btn-primary sa-users-add" href="{{ route('admin.users.create') }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M12 5v14M5 12h14" />
                    </svg>
                    Tambah Pengguna
                </a>
            @endcan
        </header>

        @error('user')
            <div class="alert-toast alert-toast-danger" role="alert">{{ $message }}</div>
        @enderror
        @error('roles')
            <div class="alert-toast alert-toast-danger" role="alert">{{ $message }}</div>
        @enderror

        <section class="sa-users-panel" aria-labelledby="sa-users-panel-title">
            <header class="sa-users-panel-heading">
                <div>
                    <span class="sa-users-eyebrow">Direktori Akun</span>
                    <h2 id="sa-users-panel-title">Pengguna Sistem</h2>
                    <p>Menampilkan {{ number_format($users->total()) }} akun yang sesuai dengan filter.</p>
                </div>
                <span class="sa-users-count">{{ number_format($users->total()) }} akun</span>
            </header>

            <div class="sa-vector-search" x-data="superAdminSearch" data-search-endpoint="{{ route('admin.users.search') }}"
                @click.outside="open = false" @keydown.escape="open = false">
                <form class="sa-users-toolbar" method="GET" action="{{ route('admin.users.index') }}" x-ref="form">
                    <label class="sa-users-search">
                        <span class="sr-only">Cari pengguna</span>
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="11" cy="11" r="7" />
                            <path d="m16 16 4 4" />
                        </svg>
                        <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" x-model="query"
                            autocomplete="off" placeholder="Cari nama, username, role, atau gudang">
                    </label>

                    <div class="sa-users-filters">
                        <label class="sr-only" for="users-role-filter">Filter role</label>
                        <select class="select-filter" id="users-role-filter" name="role">
                            <option value="">Semua role</option>
                            @foreach ($roles as $role)
                                <option value="{{ $role->name }}" @selected(($filters['role'] ?? '') === $role->name)>
                                    {{ $role->name }}
                                </option>
                            @endforeach
                        </select>

                        <label class="sr-only" for="users-status-filter">Filter status akun</label>
                        <select class="select-filter" id="users-status-filter" name="status">
                            <option value="">Semua status</option>
                            <option value="active" @selected(($filters['status'] ?? '') === 'active')>Aktif</option>
                            <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Nonaktif</option>
                        </select>

                        <button class="btn btn-primary" type="submit">Terapkan</button>
                        <a class="btn btn-outline" href="{{ route('admin.users.index') }}">Reset</a>
                    </div>
                </form>

                <div class="sa-vector-search-results" x-cloak x-show="open" role="listbox" aria-label="Saran pengguna">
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
                            <th>Pengguna</th>
                            <th>Role</th>
                            <th>Gudang</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($users as $user)
                            <tr>
                                <td>
                                    <div class="sa-users-identity">
                                        <span class="sa-users-avatar" aria-hidden="true">
                                            {{ strtoupper(substr($user->name, 0, 1)) }}
                                        </span>
                                        <span>
                                            <strong>@include('components.search-highlight', [
                                                'value' => $user->name,
                                                'query' => $filters['search'] ?? '',
                                            ])</strong>
                                            <small>@include('components.search-highlight', [
                                                'value' => $user->username,
                                                'query' => $filters['search'] ?? '',
                                            ])</small>
                                        </span>
                                    </div>
                                </td>
                                <td>
                                    <div class="sa-users-badges">
                                        @forelse ($user->roles as $role)
                                            <span class="sa-users-role">@include('components.search-highlight', [
                                                'value' => $role->name,
                                                'query' => $filters['search'] ?? '',
                                            ])</span>
                                        @empty
                                            <span class="sa-users-empty">Belum ada role</span>
                                        @endforelse
                                    </div>
                                </td>
                                <td>
                                    @if ($user->gudang->isNotEmpty())
                                        <div class="sa-users-warehouses">
                                            @foreach ($user->gudang as $gudang)
                                                <span>@include('components.search-highlight', [
                                                    'value' => $gudang->nama,
                                                    'query' => $filters['search'] ?? '',
                                                ])</span>
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="sa-users-empty">Belum ditugaskan</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="sa-users-status {{ $user->is_aktif ? 'is-active' : 'is-inactive' }}">
                                        <span aria-hidden="true"></span>
                                        {{ $user->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td>
                                    <div class="sa-users-actions">
                                        @can('admin.users.update')
                                            <a class="btn btn-outline btn-sm"
                                                href="{{ route('admin.users.edit', $user) }}">Ubah</a>
                                        @endcan
                                        @can('admin.users.delete')
                                            @if (auth()->id() !== $user->id)
                                                <button
                                                    type="button"
                                                    class="btn btn-danger btn-sm"
                                                    @click="deleteModal = true; deleteUrl = @js(route('admin.users.destroy', $user)); deleteTarget = @js($user->username)"
                                                >
                                                    Hapus
                                                </button>
                                            @else
                                                <span class="sa-users-empty">Akun sendiri</span>
                                            @endif
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5">
                                    <div class="sa-users-empty-state">
                                        <strong>Tidak ada pengguna yang cocok</strong>
                                        <span>Coba ubah kata kunci atau filter pencarian.</span>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($users->hasPages())
                <div class="sa-users-pagination">{{ $users->links() }}</div>
            @endif
        </section>

        @include('super-admin.partials.delete-modal', [
            'title' => 'Hapus Akun Pengguna?',
            'description' => 'Tindakan ini tidak dapat dibatalkan. Anda akan menghapus akun:',
        ])
    </div>

    @push('styles')
        @vite('resources/css/pages/super-admin/users/index.css')
        @vite('resources/css/pages/super-admin/search.css')
    @endpush
@endsection
