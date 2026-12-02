@extends('layouts.app')

@section('title', 'Katalog Permission — SIGMA')

@section('content')
    <div class="sa-access-page">
        <header class="sa-access-heading">
            <div>
                <span class="sa-access-eyebrow">Administrasi Sistem</span>
                <h1>Katalog Permission</h1>
                <p>Kelola hak akses yang terdeteksi dari middleware route dan menu SIGMA.</p>
            </div>
            @can('admin.permissions.sync')
                <form method="POST" action="{{ route('admin.permissions.sync') }}">
                    @csrf
                    <button type="submit" class="btn btn-primary sa-access-heading-action">Sinkronkan Permission</button>
                </form>
            @endcan
        </header>

        @error('permission')
            <div class="alert-toast alert-toast-danger" role="alert">{{ $message }}</div>
        @enderror

        <section class="sa-access-stats-grid" aria-label="Statistik permission">
            @foreach ([['Terdeteksi', $stats['detected'], 'primary'], ['Sudah tersimpan', $stats['saved'], 'success'], ['Belum disinkronkan', $stats['pending'], 'warning']] as [$label, $value, $tone])
                <article class="sa-access-stat-card sa-access-stat-{{ $tone }}">
                    <span class="sa-access-stat-label">{{ $label }}</span>
                    <strong class="sa-access-stat-value">{{ number_format($value) }}</strong>
                </article>
            @endforeach
        </section>

        <div class="sa-access-groups">
            @foreach ($groups as $group)
                <section class="sa-access-panel" aria-label="Permission {{ $group['label'] }}">
                    <header class="sa-access-panel-heading">
                        <div>
                            <span class="sa-access-eyebrow">Modul Sistem</span>
                            <h2>{{ $group['label'] }}</h2>
                            @if ($group['navigation_group'])
                                <p>{{ $group['navigation_group'] }}</p>
                            @endif
                        </div>
                        <span class="sa-access-count">{{ number_format(count($group['permissions'])) }} permission</span>
                    </header>

                    <div class="table-responsive sa-access-table-wrap">
                        <table class="data-table sa-access-table sa-access-permission-table">
                            <thead>
                                <tr>
                                    <th>Permission</th>
                                    <th>Aksi</th>
                                    <th>Sumber</th>
                                    <th>Role menggunakan</th>
                                    <th>User langsung</th>
                                    <th>Tindakan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($group['permissions'] as $permission)
                                    <tr>
                                        <td><code class="sa-access-code">{{ $permission['name'] }}</code></td>
                                        <td>{{ $permission['action_label'] }}</td>
                                        <td>
                                            @if ($permission['discovered'])
                                                <span class="badge badge-brand">Menu / route</span>
                                            @else
                                                <span class="badge badge-neutral">Tersimpan lama</span>
                                            @endif
                                            @if (!$permission['exists'])
                                                <span class="badge badge-warning">Belum disinkronkan</span>
                                            @endif
                                        </td>
                                        <td>{{ number_format($permission['roles_count']) }}</td>
                                        <td>{{ number_format($permission['users_count']) }}</td>
                                        <td>
                                            @if (
                                                $permission['exists'] &&
                                                    !$permission['discovered'] &&
                                                    $permission['roles_count'] === 0 &&
                                                    $permission['users_count'] === 0)
                                                @can('admin.permissions.delete')
                                                    <form method="POST"
                                                        action="{{ route('admin.permissions.destroy', ['permission' => $permission['id']]) }}">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button class="btn btn-outline btn-sm" type="submit">
                                                            Hapus usang
                                                        </button>
                                                    </form>
                                                @else
                                                    <span class="sa-access-muted">Tidak diizinkan</span>
                                                @endcan
                                            @else
                                                <span class="sa-access-muted">Masih digunakan</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endforeach
        </div>
    </div>

    @push('styles')
        @vite('resources/css/pages/super-admin/access.css')
    @endpush
@endsection
