@extends('layouts.app')

@section('title', 'Dashboard Super Admin — SIGMA')

@section('content')
    <div class="sa-dashboard" data-sa-dashboard>
        <header class="sa-page-heading">
            <h1>Dashboard Super Admin</h1>
            <p>Ringkasan penggunaan sistem: pengguna, unit bisnis, hak akses, dan aktivitas administrasi.</p>
        </header>

        <section class="sa-kpi-grid" aria-label="Ringkasan penggunaan sistem">
            @can('admin.users.read')
                <article class="sa-kpi-card sa-kpi-success">
                    <span class="sa-kpi-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <path d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20M10 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Zm6-6a3 3 0 0 1 0 5.8M17 15h1a3 3 0 0 1 3 3v2" />
                        </svg>
                    </span>
                    <div class="sa-kpi-copy">
                        <span class="sa-kpi-label">Pengguna Aktif</span>
                        <strong class="sa-kpi-value">{{ number_format($summary['active_users']) }}</strong>
                        <span class="sa-kpi-foot">{{ number_format($summary['total_users']) }} akun terdaftar</span>
                    </div>
                </article>
            @endcan

            @can('admin.unit-bisnis.read')
                <article class="sa-kpi-card sa-kpi-primary">
                    <span class="sa-kpi-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <path d="m3 10 9-6 9 6v10H3V10Z" />
                            <path d="M7 20v-6h10v6M7 10h.01M12 10h.01M17 10h.01" />
                        </svg>
                    </span>
                    <div class="sa-kpi-copy">
                        <span class="sa-kpi-label">Unit Bisnis Aktif</span>
                        <strong class="sa-kpi-value">{{ number_format($summary['active_units']) }}</strong>
                        <span class="sa-kpi-foot">{{ number_format($summary['total_units']) }} unit terdaftar</span>
                    </div>
                </article>
            @endcan

            @can('admin.roles.read')
                <article class="sa-kpi-card sa-kpi-accent">
                    <span class="sa-kpi-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <path d="M12 3 20 6v5c0 5-3.4 8.4-8 10-4.6-1.6-8-5-8-10V6l8-3Z" />
                            <path d="m9 12 2 2 4-4" />
                        </svg>
                    </span>
                    <div class="sa-kpi-copy">
                        <span class="sa-kpi-label">Role &amp; Permission</span>
                        <strong class="sa-kpi-value">{{ number_format($summary['total_roles']) }}</strong>
                        <span class="sa-kpi-foot">{{ number_format($summary['total_permissions']) }} permission terdaftar</span>
                    </div>
                </article>
            @endcan

            @can('admin.activity-log.read')
                <article class="sa-kpi-card sa-kpi-warning">
                    <span class="sa-kpi-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <path d="M3 12a9 9 0 1 0 3-6.7M3 4v5h5M12 7v5l3 2" />
                        </svg>
                    </span>
                    <div class="sa-kpi-copy">
                        <span class="sa-kpi-label">Aktivitas Audit 7 Hari</span>
                        <strong class="sa-kpi-value">{{ number_format($summary['activity_7_days']) }}</strong>
                        <span class="sa-kpi-foot">{{ number_format($summary['activity_today']) }} aktivitas hari ini</span>
                    </div>
                </article>
            @endcan
        </section>

        <script type="application/json" data-sa-chart-data>@json($charts)</script>

        <section class="sa-dashboard-overview-grid" aria-label="Analitik aktivitas dan akses">
            @can('admin.activity-log.read')
                <article class="sa-card">
                    <header class="sa-card-heading">
                        <div>
                            <span class="sa-eyebrow">Aktivitas Administrasi</span>
                            <h2>Aktivitas Audit 7 Hari Terakhir</h2>
                            <p>Jumlah catatan aktivitas administrasi dan akses pengguna setiap hari.</p>
                        </div>
                    </header>
                    @if ($charts['activity']['has_data'])
                        <div class="sa-chart-box">
                            <canvas data-sa-activity-chart role="img" aria-label="Grafik aktivitas audit 7 hari terakhir"></canvas>
                        </div>
                    @else
                        <p class="sa-dashboard-empty">Belum ada aktivitas audit dalam 7 hari terakhir.</p>
                    @endif
                </article>
            @endcan

            @can('admin.roles.read')
                <article class="sa-card">
                    <header class="sa-card-heading">
                        <div>
                            <span class="sa-eyebrow">Akses Pengguna</span>
                            <h2>Distribusi Role</h2>
                            <p>Proporsi akun yang menggunakan setiap role aplikasi.</p>
                        </div>
                    </header>
                    @if ($charts['roles']['has_data'])
                        <div class="sa-chart-box">
                            <canvas data-sa-roles-chart role="img" aria-label="Grafik distribusi role pengguna"></canvas>
                        </div>
                    @else
                        <p class="sa-dashboard-empty">Belum ada role web yang memiliki pengguna.</p>
                    @endif
                </article>
            @endcan
        </section>

        @can('admin.activity-log.read')
            <section class="sa-dashboard-overview-grid" aria-label="Rincian aktivitas administrator">
                <article class="sa-card">
                    <header class="sa-card-heading">
                        <div>
                            <span class="sa-eyebrow">Jenis Aktivitas</span>
                            <h2>Aktivitas per Jenis Aksi (7 Hari)</h2>
                            <p>Komposisi aksi yang tercatat pada log audit.</p>
                        </div>
                    </header>
                    @if ($charts['actions']['has_data'])
                        <div class="sa-chart-box-sm">
                            <canvas data-sa-actions-chart role="img" aria-label="Grafik komposisi jenis aktivitas audit"></canvas>
                        </div>
                    @else
                        <p class="sa-dashboard-empty">Belum ada aktivitas audit dalam 7 hari terakhir.</p>
                    @endif
                </article>

                <article class="sa-card">
                    <header class="sa-card-heading">
                        <div>
                            <span class="sa-eyebrow">Kontributor</span>
                            <h2>Pengguna Paling Aktif (7 Hari)</h2>
                            <p>Jumlah aktivitas tercatat per pengguna pada log audit.</p>
                        </div>
                    </header>
                    @if ($charts['top_users']['has_data'])
                        <div class="sa-chart-box-sm">
                            <canvas data-sa-top-users-chart role="img" aria-label="Grafik pengguna paling aktif di log audit"></canvas>
                        </div>
                    @else
                        <p class="sa-dashboard-empty">Belum ada aktivitas pengguna dalam 7 hari terakhir.</p>
                    @endif
                </article>
            </section>
        @endcan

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
                                        <small>{{ $user->roles->pluck('name')->unique()->join(', ') ?: 'Belum ada role' }}</small>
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
            </div>
        </section>

        <section class="sa-card" aria-labelledby="sa-access-title">
            <header class="sa-card-heading">
                <div>
                    <span class="sa-eyebrow">AKSES &amp; KONTROL</span>
                    <h2 id="sa-access-title">Administrasi &amp; Master Global</h2>
                    <p>Kelola unit bisnis, pengguna, hak akses, master data, dan audit.</p>
                </div>
            </header>

            <div class="sa-action-grid">
                @foreach ([['Unit Bisnis', 'Kelola daftar unit bisnis operasional.', 'admin.unit-bisnis.index', 'warehouse', 'admin.unit-bisnis.read'], ['Pengguna', 'Kelola akun, status, dan role pengguna.', 'admin.users.index', 'users', 'admin.users.read'], ['Role & Permission', 'Atur hak akses untuk setiap role.', 'admin.roles.index', 'permissions', 'admin.roles.read'], ['Master Data Global', 'Kelola barang, kategori, satuan, dan supplier.', 'master.barang.index', 'catalog', 'barang.read'], ['Log Aktivitas', 'Tinjau riwayat perubahan akses.', 'admin.activity-log.index', 'activity', 'admin.activity-log.read']] as [$label, $description, $route, $icon, $permission])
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

            <p class="sa-card-note">Super Admin memiliki akses ke seluruh modul dan data. Pengguna lain tetap mengikuti
                permission dan penugasan gudang masing-masing.</p>
        </section>
    </div>

    @push('styles')
        @vite('resources/css/pages/super-admin/dashboard.css')
    @endpush

    @push('scripts')
        <script>
            (() => {
                window._saChartInstances ??= [];

                function destroySaCharts() {
                    while (window._saChartInstances.length > 0) {
                        window._saChartInstances.pop()?.destroy();
                    }
                }

                function mountSaCharts() {
                    const dashboard = document.querySelector('[data-sa-dashboard]');
                    if (!dashboard || typeof window.Chart !== 'function') {
                        return;
                    }

                    destroySaCharts();

                    const dataEl = dashboard.querySelector('[data-sa-chart-data]');
                    if (!dataEl) {
                        return;
                    }

                    const chartData = JSON.parse(dataEl.textContent || '{}');
                    const Chart = window.Chart;
                    const noAnim = { animation: false };

                    const actCanvas = dashboard.querySelector('[data-sa-activity-chart]');
                    if (actCanvas && chartData.activity?.has_data) {
                        window._saChartInstances.push(new Chart(actCanvas, {
                            type: 'bar',
                            data: {
                                labels: chartData.activity.labels || [],
                                datasets: [{
                                    label: 'Log Audit',
                                    data: chartData.activity.values || [],
                                    backgroundColor: 'rgba(20, 92, 84, 0.85)',
                                    borderRadius: 5,
                                    maxBarThickness: 28,
                                }],
                            },
                            options: {
                                ...noAnim,
                                responsive: true,
                                maintainAspectRatio: false,
                                plugins: { legend: { display: false } },
                                scales: {
                                    x: { grid: { display: false }, ticks: { color: '#5B6B79', font: { size: 10 } } },
                                    y: { beginAtZero: true, ticks: { color: '#5B6B79', precision: 0, font: { size: 10 } } },
                                },
                            },
                        }));
                    }

                    const rolesCanvas = dashboard.querySelector('[data-sa-roles-chart]');
                    if (rolesCanvas && chartData.roles?.has_data) {
                        window._saChartInstances.push(new Chart(rolesCanvas, {
                            type: 'doughnut',
                            data: {
                                labels: chartData.roles.labels || [],
                                datasets: [{
                                    data: chartData.roles.values || [],
                                    backgroundColor: ['#145C54', '#C97A2B', '#2F6F95', '#5B6B79', '#8A5A2B', '#3E8E7E'],
                                    borderWidth: 2,
                                    borderColor: '#ffffff',
                                }],
                            },
                            options: {
                                ...noAnim,
                                responsive: true,
                                maintainAspectRatio: false,
                                cutout: '62%',
                                plugins: {
                                    legend: {
                                        position: 'bottom',
                                        labels: { boxWidth: 10, boxHeight: 10, padding: 12, color: '#5B6B79', font: { size: 11 } },
                                    },
                                },
                            },
                        }));
                    }

                    const actionsCanvas = dashboard.querySelector('[data-sa-actions-chart]');
                    if (actionsCanvas && chartData.actions?.has_data) {
                        window._saChartInstances.push(new Chart(actionsCanvas, {
                            type: 'doughnut',
                            data: {
                                labels: chartData.actions.labels || [],
                                datasets: [{
                                    data: chartData.actions.values || [],
                                    backgroundColor: ['#145C54', '#C97A2B', '#2F6F95', '#5B6B79', '#8A5A2B', '#3E8E7E'],
                                    borderWidth: 2,
                                    borderColor: '#ffffff',
                                }],
                            },
                            options: {
                                ...noAnim,
                                responsive: true,
                                maintainAspectRatio: false,
                                cutout: '62%',
                                plugins: {
                                    legend: {
                                        position: 'bottom',
                                        labels: { boxWidth: 10, boxHeight: 10, padding: 12, color: '#5B6B79', font: { size: 11 } },
                                    },
                                },
                            },
                        }));
                    }

                    const topUsersCanvas = dashboard.querySelector('[data-sa-top-users-chart]');
                    if (topUsersCanvas && chartData.top_users?.has_data) {
                        window._saChartInstances.push(new Chart(topUsersCanvas, {
                            type: 'bar',
                            data: {
                                labels: chartData.top_users.labels || [],
                                datasets: [{
                                    label: 'Jumlah Aktivitas',
                                    data: chartData.top_users.values || [],
                                    backgroundColor: 'rgba(20, 92, 84, 0.85)',
                                    borderRadius: 6,
                                    maxBarThickness: 26,
                                }],
                            },
                            options: {
                                ...noAnim,
                                responsive: true,
                                maintainAspectRatio: false,
                                indexAxis: 'y',
                                plugins: {
                                    legend: { display: false },
                                    tooltip: {
                                        callbacks: {
                                            label: (ctx) => `${new Intl.NumberFormat('id-ID').format(ctx.parsed.x || 0)} aktivitas`,
                                        },
                                    },
                                },
                                scales: {
                                    x: { beginAtZero: true, ticks: { color: '#5B6B79', precision: 0, font: { size: 10 } } },
                                    y: { grid: { display: false }, ticks: { color: '#5B6B79', font: { size: 11 } } },
                                },
                            },
                        }));
                    }
                }

                if (!window._saDashboardChartsBound) {
                    window._saDashboardChartsBound = true;
                    document.addEventListener('turbo:before-cache', destroySaCharts);
                    document.addEventListener('turbo:load', mountSaCharts);
                }

                mountSaCharts();
            })();
        </script>
    @endpush
@endsection
