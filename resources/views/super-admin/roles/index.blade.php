@extends('layouts.app')

@section('title', 'Role & Permission — SIGMA')

@section('content')
    <header class="page-header">
        <div>
            <h1 class="page-title">Role &amp; Permission</h1>
            <p class="page-subtitle">Atur matriks akses berdasarkan permission yang ditemukan di sistem.</p>
        </div>
        <a class="btn btn-primary" href="{{ route('admin.roles.create') }}">Tambah Role</a>
    </header>

    <section class="card">
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Role</th>
                        <th>Pengguna</th>
                        <th>Permission</th>
                        <th>Pengelolaan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($roles as $role)
                        @php($protected = in_array($role->name, ['Super Admin', 'super_admin'], true))
                        <tr>
                            <td>
                                <strong>{{ $role->name }}</strong>
                                @if ($protected)
                                    <span class="badge badge-warning">Dilindungi</span>
                                @endif
                            </td>
                            <td>{{ number_format($role->users_count) }}</td>
                            <td>{{ number_format($role->permissions_count) }}</td>
                            <td>
                                @if ($protected)
                                    <span class="text-sm text-slate-500">Role sistem</span>
                                @else
                                    <div class="flex flex-wrap gap-2">
                                        <a class="btn btn-outline btn-sm"
                                            href="{{ route('admin.roles.edit', $role) }}">Ubah</a>
                                        <form method="POST" action="{{ route('admin.roles.destroy', $role) }}"
                                            onsubmit="return confirm('Hapus role {{ addslashes($role->name) }}?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-danger btn-sm" type="submit">Hapus</button>
                                        </form>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="text-center text-slate-500">Belum ada role.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $roles->links() }}</div>
    </section>
@endsection
