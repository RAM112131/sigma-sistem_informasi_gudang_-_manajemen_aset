@extends('layouts.app')

@section('title', 'Dashboard Super Admin — SIGMA')

@section('content')
    <div class="sa-dashboard">
        <header class="sa-page-heading">
            <h1>Dashboard Super Admin</h1>
            <p>Kontrol global akun, hak akses, aktivitas, gudang, dan pemulihan sistem SIGMA2.</p>
        </header>

        <section class="sa-kpi-grid" aria-label="Ringkasan sistem">
            @foreach ([['Pengguna aktif', $summary['active_users'], 'Akun yang dapat masuk', 'success', 'active', 'admin.users.read'], ['Role', $summary['total_roles'], 'Role pada guard web', 'accent', 'roles', 'admin.roles.read'], ['Permission', $summary['total_permissions'], 'Permission tersimpan', 'neutral', 'permissions', 'admin.permissions.read'], ['Gudang aktif', $summary['active_warehouses'], 'Dari ' . number_format($summary['total_warehouses']) . ' gudang', 'accent', 'warehouse', 'admin.gudang.read'], ['Aktivitas hari ini', $summary['activity_today'], 'Catatan audit hari ini', 'warning', 'activity', 'admin.activity-log.read']] as [$label, $value, $description, $tone, $icon, $permission])
                @can($permission)
                    <article class="sa-kpi-card sa-kpi-{{ $tone }}">
                    <span class="sa-kpi-icon" aria-hidden="true">
                        @switch($icon)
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
                    <div class="sa-kpi-copy">
                        <span class="sa-kpi-label">{{ $label }}</span>
                        <strong class="sa-kpi-value">{{ number_format($value) }}</strong>
                        <span class="sa-kpi-foot">{{ $description }}</span>
                    </div>
                    </article>
                @endcan
            @endforeach
        </section>

        <section class="sa-dashboard-overview-grid" aria-label="Analitik akses sistem">
            @can('admin.activity-log.read')
            <article class="sa-card">
                <header class="sa-card-heading">
                    <div>
                        <span class="sa-eyebrow">Aktivitas Sistem</span>
                        <h2>Aktivitas 7 Hari Terakhir</h2>
                        <p>Jumlah catatan audit harian untuk perubahan dan akses sistem.</p>
                    </div>
                </header>
                @php
                    $maxActivity = max(1, collect($activity_by_day)->max('total') ?? 0);
                @endphp
                <div class="sa-activity-chart">
                    @foreach ($activity_by_day as $day)
                        <div class="sa-activity-row">
                            <span>{{ $day['label'] }}</span>
                            <progress value="{{ $day['total'] }}" max="{{ $maxActivity }}"
                                aria-label="{{ $day['date'] }}: {{ number_format($day['total']) }} aktivitas"></progress>
                            <strong>{{ number_format($day['total']) }}</strong>
                        </div>
                    @endforeach
                </div>
            </article>
            @endcan

            @can('admin.roles.read')
            <article class="sa-card">
                <header class="sa-card-heading">
                    <div>
                        <span class="sa-eyebrow">Akses Pengguna</span>
                        <h2>Distribusi Role</h2>
                        <p>Jumlah akun yang menggunakan setiap role.</p>
                    </div>
                </header>
                @php
                    $maxRoleUsers = max(1, $role_distribution->max('users_count') ?? 0);
                @endphp
                <div class="sa-role-list">
                    @forelse ($role_distribution as $role)
                        <div class="sa-role-item">
                            <span class="sa-role-name">{{ $role->name }}</span>
                            <progress value="{{ $role->users_count }}" max="{{ $maxRoleUsers }}"
                                aria-label="{{ $role->name }}: {{ number_format($role->users_count) }} pengguna"></progress>
                            <strong>{{ number_format($role->users_count) }}</strong>
                        </div>
                    @empty
                        <p class="sa-dashboard-empty">Belum ada role web yang terdaftar.</p>
                    @endforelse
                </div>
            </article>
            @endcan
        </section>

        <section class="sa-dashboard-detail-grid" aria-label="Aktivitas dan data terbaru">
            @can('admin.activity-log.read')
            <article class="sa-card">
                <header class="sa-card-heading">
                    <div>
                        <span class="sa-eyebrow">Jejak Audit</span>
                        <h2>Aktivitas Terbaru</h2>
                        <p>Perubahan dan akses terakhir di sistem.</p>
                    </div>
                    <a class="sa-card-link" href="{{ route('admin.activity-log.index') }}">Lihat semua</a>
                </header>
                <ol class="sa-recent-activity">
                    @forelse ($recent_activity as $activity)
                        <li>
                            <span class="sa-activity-marker" aria-hidden="true"></span>
                            <div class="sa-activity-copy">
                                <div class="sa-activity-title">
                                    <strong>{{ $activity->action }}</strong>
                                    <time datetime="{{ $activity->created_at?->toIso8601String() }}">
                                        {{ $activity->created_at?->format('d M Y, H:i') }}
                                    </time>
                                </div>
                                <p>{{ $activity->description ?? 'Aktivitas sistem' }}</p>
                                <small>{{ $activity->causer?->name ?? 'Sistem' }}</small>
                            </div>
                        </li>
                    @empty
                        <li class="sa-dashboard-empty">Belum ada catatan aktivitas.</li>
                    @endforelse
                </ol>
            </article>
            @endcan

            <div class="sa-dashboard-side-stack">
                @can('admin.users.read')
                <article class="sa-card">
                    <header class="sa-card-heading">
                        <div>
                            <span class="sa-eyebrow">Akun</span>
                            <h2>Pengguna Terbaru</h2>
                        </div>
                        <a class="sa-card-link" href="{{ route('admin.users.index') }}">Semua akun</a>
                    </header>
                    <ul class="sa-dashboard-list">
                        @forelse ($recent_users as $user)
                            <li>
                                <span class="sa-dashboard-avatar" aria-hidden="true">
                                    {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}
                                </span>
                                <span class="sa-dashboard-list-copy">
                                    <strong>{{ $user->name }}</strong>
                                    <small>{{ $user->roles->pluck('name')->join(', ') ?: 'Belum ada role' }}</small>
                                </span>
                                <span class="sa-dashboard-status {{ $user->is_aktif ? 'is-active' : 'is-inactive' }}">
                                    {{ $user->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </li>
                        @empty
                            <li class="sa-dashboard-empty">Belum ada akun pengguna.</li>
                        @endforelse
                    </ul>
                </article>
                @endcan

                @can('admin.gudang.read')
                <article class="sa-card">
                    <header class="sa-card-heading">
                        <div>
                            <span class="sa-eyebrow">Master Gudang</span>
                            <h2>Gudang Terdaftar</h2>
                        </div>
                        <a class="sa-card-link" href="{{ route('admin.gudang.index') }}">Kelola</a>
                    </header>
                    <ul class="sa-dashboard-list">
                        @forelse ($warehouses as $warehouse)
                            <li>
                                <span class="sa-dashboard-warehouse-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24">
                                        <path d="m3 10 9-6 9 6v10H3V10Z" />
                                        <path d="M7 20v-6h10v6" />
                                    </svg>
                                </span>
                                <span class="sa-dashboard-list-copy">
                                    <strong>{{ $warehouse->nama }}</strong>
                                    <small>{{ $warehouse->kode }} · {{ $warehouse->jenis_label }}</small>
                                </span>
                                <span class="sa-dashboard-status {{ $warehouse->is_aktif ? 'is-active' : 'is-inactive' }}">
                                    {{ $warehouse->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </li>
                        @empty
                            <li class="sa-dashboard-empty">Belum ada gudang terdaftar.</li>
                        @endforelse
                    </ul>
                </article>
                @endcan
            </div>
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
                @foreach ([['Pengguna', 'Kelola akun, status, dan penugasan gudang.', 'admin.users.index', 'users', 'admin.users.read'], ['Role & Permission', 'Atur hak akses untuk setiap role.', 'admin.roles.index', 'permissions', 'admin.roles.read'], ['Katalog Permission', 'Periksa dan sinkronkan permission sistem.', 'admin.permissions.index', 'catalog', 'admin.permissions.read'], ['Master Gudang', 'Kelola gudang untuk integrasi SIGMA2.', 'admin.gudang.index', 'warehouse', 'admin.gudang.read'], ['Log Aktivitas', 'Tinjau riwayat perubahan akses.', 'admin.activity-log.index', 'activity', 'admin.activity-log.read'], ['Pemulihan Database', 'Pulihkan database dari backup PostgreSQL.', 'admin.system-recovery.index', 'database', 'admin.system-recovery.restore']] as [$label, $description, $route, $icon, $permission])
                    @can($permission)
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

                                    @case('database')
                                        <svg viewBox="0 0 24 24">
                                            <ellipse cx="12" cy="5" rx="8" ry="3" />
                                            <path d="M4 5v14c0 1.7 3.6 3 8 3s8-1.3 8-3V5M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3" />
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
                    @endcan
                @endforeach
            </div>

            <p class="sa-card-note">Super Admin memiliki akses ke seluruh modul dan data. Pengguna lain tetap mengikuti permission dan penugasan gudang masing-masing.</p>
        </section>
    </div>

    @push('styles')
        @vite('resources/css/pages/super-admin/dashboard.css')
    @endpush
@endsection
