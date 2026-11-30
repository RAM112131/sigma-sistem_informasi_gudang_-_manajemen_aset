@extends('layouts.app')

@section('title', 'Dashboard Super Admin — SIGMA')

@section('content')
    <div class="sa-dashboard">
        <header class="sa-page-heading">
            <h1>Dashboard Super Admin</h1>
            <p>Ringkasan akun, role, permission, dan aktivitas pengelolaan akses.</p>
        </header>

        <section class="sa-kpi-grid" aria-label="Ringkasan sistem">
            @foreach ([['Pengguna', $summary['total_users'], 'Akun terdaftar', 'primary', 'users'], ['Pengguna aktif', $summary['active_users'], 'Akun yang dapat masuk', 'success', 'active'], ['Role', $summary['total_roles'], 'Role pada guard web', 'accent', 'roles'], ['Permission', $summary['total_permissions'], 'Permission tersimpan', 'neutral', 'permissions'], ['Aktivitas hari ini', $summary['activity_today'], 'Catatan audit hari ini', 'warning', 'activity']] as [$label, $value, $description, $tone, $icon])
                <article class="sa-kpi-card sa-kpi-{{ $tone }}">
                    <span class="sa-kpi-icon" aria-hidden="true">
                        @switch($icon)
                            @case('users')
                                <svg viewBox="0 0 24 24">
                                    <path
                                        d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20M10 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Zm6-6a3 3 0 0 1 0 5.8M17 15h1a3 3 0 0 1 3 3v2" />
                                </svg>
                            @break

                            @case('active')
                                <svg viewBox="0 0 24 24">
                                    <circle cx="12" cy="12" r="9" />
                                    <path d="m8 12 2.5 2.5L16 9" />
                                </svg>
                            @break

                            @case('roles')
                                <svg viewBox="0 0 24 24">
                                    <path d="m12 3 9 5-9 5-9-5 9-5Zm-9 9 9 5 9-5m-18 4 9 5 9-5" />
                                </svg>
                            @break

                            @case('permissions')
                                <svg viewBox="0 0 24 24">
                                    <path d="M12 3 20 6v5c0 5-3.4 8.4-8 10-4.6-1.6-8-5-8-10V6l8-3Z" />
                                    <path d="m9 12 2 2 4-4" />
                                </svg>
                            @break

                            @default
                                <svg viewBox="0 0 24 24">
                                    <path d="M3 12a9 9 0 1 0 3-6.7M3 4v5h5M12 7v5l3 2" />
                                </svg>
                        @endswitch
                    </span>
                    <div class="sa-kpi-copy">
                        <span class="sa-kpi-label">{{ $label }}</span>
                        <strong class="sa-kpi-value">{{ number_format($value) }}</strong>
                        <span class="sa-kpi-foot">{{ $description }}</span>
                    </div>
                </article>
            @endforeach
        </section>

        <section class="sa-card" aria-labelledby="sa-access-title">
            <header class="sa-card-heading">
                <div>
                    <span class="sa-eyebrow">AKSES &amp; KONTROL</span>
                    <h2 id="sa-access-title">Administrasi akses</h2>
                    <p>Kelola akun dan kebijakan akses dari satu tempat.</p>
                </div>
            </header>

            <div class="sa-action-grid">
                @foreach ([['Pengguna', 'Kelola akun, status, dan penugasan gudang.', 'admin.users.index', 'users'], ['Role & Permission', 'Atur hak akses untuk setiap role.', 'admin.roles.index', 'permissions'], ['Katalog Permission', 'Periksa dan sinkronkan permission sistem.', 'admin.permissions.index', 'catalog'], ['Master Gudang', 'Kelola gudang untuk integrasi SIGMA2.', 'admin.gudang.index', 'warehouse'], ['Log Aktivitas', 'Tinjau riwayat perubahan akses.', 'admin.activity-log.index', 'activity']] as [$label, $description, $route, $icon])
                    <a class="sa-action-card" href="{{ route($route) }}">
                        <span class="sa-action-icon" aria-hidden="true">
                            @switch($icon)
                                @case('users')
                                    <svg viewBox="0 0 24 24">
                                        <path
                                            d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20M10 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Zm6-6a3 3 0 0 1 0 5.8M17 15h1a3 3 0 0 1 3 3v2" />
                                    </svg>
                                @break

                                @case('permissions')
                                    <svg viewBox="0 0 24 24">
                                        <path d="M12 3 20 6v5c0 5-3.4 8.4-8 10-4.6-1.6-8-5-8-10V6l8-3Z" />
                                        <path d="m9 12 2 2 4-4" />
                                    </svg>
                                @break

                                @case('catalog')
                                    <svg viewBox="0 0 24 24">
                                        <path d="M4 5h16M4 12h16M4 19h16" />
                                        <circle cx="8" cy="5" r="2" />
                                        <circle cx="15" cy="12" r="2" />
                                        <circle cx="10" cy="19" r="2" />
                                    </svg>
                                @break

                                @case('warehouse')
                                    <svg viewBox="0 0 24 24">
                                        <path d="m3 10 9-6 9 6v10H3V10Z" />
                                        <path d="M7 20v-6h10v6M7 10h.01M12 10h.01M17 10h.01" />
                                    </svg>
                                @break

                                @default
                                    <svg viewBox="0 0 24 24">
                                        <path d="M3 12a9 9 0 1 0 3-6.7M3 4v5h5M12 7v5l3 2" />
                                    </svg>
                            @endswitch
                        </span>
                        <span class="sa-action-copy">
                            <strong>{{ $label }}</strong>
                            <small>{{ $description }}</small>
                        </span>
                        <span class="sa-action-arrow" aria-hidden="true">&rarr;</span>
                    </a>
                @endforeach
            </div>

            <p class="sa-card-note">Akses operasional gudang tetap mengikuti role dan penugasan gudang masing-masing
                pengguna.</p>
        </section>
    </div>

    @push('styles')
        @vite('resources/css/pages/super-admin/dashboard.css')
    @endpush
@endsection
