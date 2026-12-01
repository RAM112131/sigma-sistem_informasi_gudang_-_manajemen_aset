@extends('layouts.app')

@section('title', 'Role & Permission — SIGMA')

@section('content')
    <div class="sa-access-page">
        <header class="sa-access-heading">
            <div>
                <span class="sa-access-eyebrow">Administrasi Sistem</span>
                <h1>Role &amp; Permission</h1>
                <p>Atur matriks akses sistem berdasarkan kebutuhan setiap role.</p>
            </div>
            <a class="btn btn-primary sa-access-heading-action" href="{{ route('admin.roles.create') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M12 5v14M5 12h14" />
                </svg>
                Tambah Role
            </a>
        </header>

        <section class="sa-access-panel" aria-labelledby="sa-roles-title">
            <header class="sa-access-panel-heading">
                <div>
                    <span class="sa-access-eyebrow">Kontrol Akses</span>
                    <h2 id="sa-roles-title">Daftar Role</h2>
                    <p>Permission, keterangan, dan jumlah pengguna untuk setiap role.</p>
                </div>
            </header>

            <div class="table-responsive sa-access-table-wrap">
                <table class="data-table sa-access-table">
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
                                    <span class="sa-access-role-name">{{ $role->name }}</span>
                                    @if ($role->description)
                                        <small class="sa-access-muted block">{{ $role->description }}</small>
                                    @endif
                                    @if ($protected)
                                        <span class="badge badge-warning">Role sistem</span>
                                    @endif
                                </td>
                                <td><span class="sa-access-count">{{ number_format($role->users_count) }}</span></td>
                                <td>
                                    @if ($protected)
                                        <span class="sa-access-count">Semua modul</span>
                                        <small class="sa-access-muted block">Akses penuh sistem</small>
                                    @else
                                        <span class="sa-access-count">{{ number_format($role->permissions_count) }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($protected)
                                        <div class="sa-access-row-actions">
                                            <a class="btn btn-outline btn-sm"
                                                href="{{ route('admin.roles.edit', $role) }}">Ubah</a>
                                            <span class="sa-access-muted">Tidak dapat dihapus</span>
                                        </div>
                                    @else
                                        <div class="sa-access-row-actions">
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
                                <td colspan="4">
                                    <div class="sa-access-empty">
                                        <strong>Belum ada role</strong>
                                        <span>Buat role untuk mulai mengatur hak akses sistem.</span>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($roles->hasPages())
                <div class="sa-access-pagination">{{ $roles->links() }}</div>
            @endif
        </section>
    </div>

    @push('styles')
        @vite('resources/css/pages/super-admin/access.css')
    @endpush
@endsection
