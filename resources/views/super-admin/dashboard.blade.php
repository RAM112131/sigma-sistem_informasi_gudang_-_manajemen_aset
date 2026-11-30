@extends('layouts.app')

@section('title', 'Dashboard Super Admin — SIGMA')

@section('content')
    <header class="page-header">
        <div>
            <h1 class="page-title">Dashboard Super Admin</h1>
            <p class="page-subtitle">Ringkasan akun, role, permission, dan aktivitas pengelolaan akses.</p>
        </div>
    </header>

    <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-label="Ringkasan sistem">
        @foreach ([['Pengguna', $summary['total_users'], 'Akun terdaftar'], ['Pengguna aktif', $summary['active_users'], 'Akun yang dapat masuk'], ['Role', $summary['total_roles'], 'Role pada guard web'], ['Permission', $summary['total_permissions'], 'Permission tersimpan'], ['Aktivitas hari ini', $summary['activity_today'], 'Catatan audit hari ini']] as [$label, $value, $description])
            <article class="card !mb-0">
                <p class="text-sm font-semibold text-slate-500">{{ $label }}</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ number_format($value) }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ $description }}</p>
            </article>
        @endforeach
    </section>

    <section class="card mt-6">
        <div class="card-header">
            <div>
                <h2 class="card-title">Administrasi akses</h2>
                <p class="mt-1 text-sm text-slate-500">Kelola akun, matriks role, katalog permission, dan audit perubahan.
                </p>
            </div>
        </div>
        <div class="flex flex-wrap gap-3">
            <a class="btn btn-primary" href="{{ route('admin.users.index') }}">Kelola Pengguna</a>
            <a class="btn btn-outline" href="{{ route('admin.roles.index') }}">Role &amp; Permission</a>
            <a class="btn btn-outline" href="{{ route('admin.permissions.index') }}">Katalog Permission</a>
            <a class="btn btn-outline" href="{{ route('admin.gudang.index') }}">Gudang (integrasi SIGMA2)</a>
            <a class="btn btn-outline" href="{{ route('admin.activity-log.index') }}">Log Aktivitas</a>
        </div>
    </section>
@endsection
