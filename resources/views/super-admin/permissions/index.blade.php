@extends('layouts.app')

@section('title', 'Katalog Permission — SIGMA')

@section('content')
    <header class="page-header">
        <div>
            <h1 class="page-title">Katalog Permission</h1>
            <p class="page-subtitle">Ditemukan dari middleware route dan menu SIGMA. Permission lama yang tidak terdeteksi
                tetap disimpan.</p>
        </div>
        <form method="POST" action="{{ route('admin.permissions.sync') }}">
            @csrf
            <button type="submit" class="btn btn-primary">Sinkronkan Permission</button>
        </form>
    </header>

    @error('permission')
        <div class="alert-toast alert-toast-danger" role="alert">{{ $message }}</div>
    @enderror

    <section class="grid grid-cols-1 gap-4 sm:grid-cols-3" aria-label="Statistik permission">
        @foreach ([['Terdeteksi', $stats['detected']], ['Sudah tersimpan', $stats['saved']], ['Belum disinkronkan', $stats['pending']]] as [$label, $value])
            <article class="card !mb-0">
                <p class="text-sm font-semibold text-slate-500">{{ $label }}</p>
                <p class="mt-2 text-2xl font-bold text-slate-900">{{ number_format($value) }}</p>
            </article>
        @endforeach
    </section>

    @foreach ($groups as $group)
        <section class="card mt-6">
            <div class="card-header">
                <div>
                    <h2 class="card-title">{{ $group['label'] }}</h2>
                    @if ($group['navigation_group'])
                        <p class="mt-1 text-sm text-slate-500">{{ $group['navigation_group'] }}</p>
                    @endif
                </div>
            </div>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Permission</th>
                            <th>Aksi</th>
                            <th>Sumber</th>
                            <th>Role lain menggunakan</th>
                            <th>User langsung</th>
                            <th>Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($group['permissions'] as $permission)
                            <tr>
                                <td><code>{{ $permission['name'] }}</code></td>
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
                                        <form method="POST"
                                            action="{{ route('admin.permissions.destroy', ['permission' => $permission['id']]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-outline" type="submit">Hapus usang</button>
                                        </form>
                                    @else
                                        <span class="text-sm text-slate-500">Masih digunakan</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endforeach
@endsection
