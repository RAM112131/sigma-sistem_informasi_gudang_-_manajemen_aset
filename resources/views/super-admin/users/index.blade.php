@extends('layouts.app')

@section('title', 'Manajemen Pengguna — SIGMA')

@section('content')
    <header class="page-header">
        <div>
            <h1 class="page-title">Manajemen Pengguna</h1>
            <p class="page-subtitle">Kelola akun, status, dan role. Penugasan gudang dipertahankan untuk integrasi SIGMA2.
            </p>
        </div>
        <a class="btn btn-primary" href="{{ route('admin.users.create') }}">Tambah Pengguna</a>
    </header>

    <form class="toolbar" method="GET" action="{{ route('admin.users.index') }}">
        <label class="search-box">
            <span class="sr-only">Cari pengguna</span>
            <input class="search-input" type="search" name="search" value="{{ $filters['search'] ?? '' }}"
                placeholder="Cari nama atau username">
        </label>
        <div class="filter-actions">
            <select class="select-filter" name="role" aria-label="Filter role">
                <option value="">Semua role</option>
                @foreach ($roles as $role)
                    <option value="{{ $role->name }}" @selected(($filters['role'] ?? '') === $role->name)>{{ $role->name }}</option>
                @endforeach
            </select>
            <select class="select-filter" name="status" aria-label="Filter status">
                <option value="">Semua status</option>
                <option value="active" @selected(($filters['status'] ?? '') === 'active')>Aktif</option>
                <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Nonaktif</option>
            </select>
            <button class="btn btn-outline" type="submit">Filter</button>
            <a class="btn btn-outline" href="{{ route('admin.users.index') }}">Reset</a>
        </div>
    </form>

    @error('user')
        <div class="alert-toast alert-toast-danger" role="alert">{{ $message }}</div>
    @enderror
    @error('roles')
        <div class="alert-toast alert-toast-danger" role="alert">{{ $message }}</div>
    @enderror

    <section class="card">
        <div class="table-responsive">
            <table class="data-table">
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
                            <td><strong>{{ $user->name }}</strong><small
                                    class="block text-slate-500">{{ $user->username }}</small></td>
                            <td>{{ $user->roles->pluck('name')->join(', ') ?: '—' }}</td>
                            <td>{{ $user->gudang->pluck('nama')->join(', ') ?: '—' }}</td>
                            <td>
                                <span class="badge {{ $user->is_aktif ? 'badge-success' : 'badge-critical' }}">
                                    {{ $user->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td>
                                <div class="flex flex-wrap gap-2">
                                    <a class="btn btn-outline btn-sm"
                                        href="{{ route('admin.users.edit', $user) }}">Ubah</a>
                                    <form method="POST" action="{{ route('admin.users.destroy', $user) }}"
                                        onsubmit="return confirm('Hapus akun {{ addslashes($user->username) }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-danger btn-sm" type="submit">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-slate-500">Tidak ada pengguna yang cocok.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $users->links() }}</div>
    </section>
@endsection
