@extends('layouts.app')

@section('title', 'Manajemen Pengguna — SIGMA')

@section('content')
    <div class="sa-users-page" x-data="{ deleteModal: false, deleteUrl: '', deleteTarget: '' }">
        <header class="sa-users-heading">
            <div>
                <span class="sa-users-eyebrow">Administrasi Sistem</span>
                <h1>Manajemen Pengguna</h1>
                <p>Kelola akun, status, dan role pengguna dalam satu tempat.</p>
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
            <header id="sa-users-panel-heading" class="sa-users-panel-heading">
                <div>
                    <span class="sa-users-eyebrow">Direktori Akun</span>
                    <h2 id="sa-users-panel-title">Pengguna Sistem</h2>
                    <p>Menampilkan {{ number_format($users->total()) }} akun yang sesuai dengan filter.</p>
                </div>
                <span class="sa-users-count">{{ number_format($users->total()) }} akun</span>
            </header>

            <x-search.filter-bar :action="route('admin.users.index')" target="#sa-users-results" sync-targets="#sa-users-panel-heading"
                :search-value="$filters['search'] ?? ''" placeholder="Cari nama, username, role, atau gudang..." aria-label="Cari pengguna"
                :reset-url="route('admin.users.index')" :suggest-endpoint="route('admin.users.search')" :suggest-min-length="3">
                <label class="sr-only" for="users-role-filter">Filter role</label>
                <select id="users-role-filter" name="role" data-filter-label="Role" aria-label="Filter role">
                    <option value="">Semua role</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role->name }}" @selected(($filters['role'] ?? '') === $role->name)>
                            {{ $role->name }}
                        </option>
                    @endforeach
                </select>

                <label class="sr-only" for="users-status-filter">Filter status akun</label>
                <select id="users-status-filter" name="status" data-filter-label="Status" aria-label="Filter status akun">
                    <option value="">Semua status</option>
                    <option value="active" @selected(($filters['status'] ?? '') === 'active')>Aktif</option>
                    <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Nonaktif</option>
                </select>
            </x-search.filter-bar>

            <div id="sa-users-results">
                <div class="table-responsive sa-users-table-wrap">
                    <table class="data-table sa-users-table">
                        <thead>
                            <tr>
                                <th>Pengguna</th>
                                <th>Role</th>
                                <th>Unit Bisnis</th>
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
                                                @php
                                                    $isGlobalRole = in_array(
                                                        $role->name,
                                                        ['Super Admin', 'super_admin'],
                                                        true,
                                                    );
                                                @endphp
                                                <span class="sa-users-role">
                                                    @include('components.search-highlight', [
                                                        'value' => $role->name,
                                                        'query' => $filters['search'] ?? '',
                                                    ])
                                                    @if ($isGlobalRole)
                                                        — Global
                                                    @endif
                                                </span>
                                            @empty
                                                <span class="sa-users-empty">Belum ada role</span>
                                            @endforelse
                                            @foreach ($user->allowedRecordingKategoriPenggunaan() as $katScope)
                                                <span class="sa-users-role">Cakupan: {{ ucfirst($katScope) }}</span>
                                            @endforeach
                                            @if ($user->allowedRecordingDivisiIds() !== [])
                                                <span class="sa-users-role">{{ count($user->allowedRecordingDivisiIds()) }}
                                                    Divisi/Area Khusus</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        <div class="sa-users-badges">
                                            @if ($user->hasAnyRole(['Super Admin', 'super_admin']))
                                                <span class="sa-users-role">Global — seluruh unit bisnis</span>
                                            @else
                                                @forelse ($user->allowed_unit_names ?? [] as $unitName)
                                                    <span class="sa-users-role">{{ $unitName }}</span>
                                                @empty
                                                    <span class="sa-users-role">Belum ditetapkan</span>
                                                @endforelse
                                            @endif
                                        </div>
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
                                                    <button type="button" class="btn btn-danger btn-sm"
                                                        @click="deleteModal = true; deleteUrl = @js(route('admin.users.destroy', $user)); deleteTarget = @js($user->username)">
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
            </div>
        </section>

        @include('super-admin.partials.delete-modal', [
            'title' => 'Hapus Akun Pengguna?',
            'description' => 'Tindakan ini tidak dapat dibatalkan. Anda akan menghapus akun:',
        ])
    </div>

    @push('styles')
        @vite('resources/css/pages/super-admin/users/index.css')
    @endpush
@endsection
