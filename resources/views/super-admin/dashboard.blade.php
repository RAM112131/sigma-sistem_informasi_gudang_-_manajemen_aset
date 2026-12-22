@extends('layouts.app')

@section('title', 'Dashboard Super Admin — SIGMA')
@section('mobile_title', 'Dashboard')

@php
    $canUsers = auth()->user()?->can('admin.users.read') ?? false;
    $canUnits = auth()->user()?->can('admin.unit-bisnis.read') ?? false;
    $canRoles = auth()->user()?->can('admin.roles.read') ?? false;
    $canActivity = auth()->user()?->can('admin.activity-log.read') ?? false;

    $chartTabs = [];
    if ($canActivity) {
        $chartTabs[] = ['id' => 'activity', 'label' => 'Aktivitas'];
    }
    if ($canRoles) {
        $chartTabs[] = ['id' => 'roles', 'label' => 'Role'];
    }
    if ($canActivity) {
        $chartTabs[] = ['id' => 'actions', 'label' => 'Jenis Aksi'];
        $chartTabs[] = ['id' => 'top_users', 'label' => 'Top User'];
    }
    $defaultChartTab = $chartTabs[0]['id'] ?? null;
@endphp

@section('content')
    <div class="sa-dashboard" data-sa-dashboard x-data="superAdminDashboard({ defaultTab: @js($defaultChartTab) })">
        <header class="sa-page-heading">
            <h1>Dashboard Super Admin</h1>
            <p>Ringkasan penggunaan sistem, hak akses, dan aktivitas administrasi.</p>
        </header>

        @if ($canUsers || $canUnits || $canRoles || $canActivity)
            <nav class="sa-quick-actions" aria-label="Aksi cepat Super Admin">
                @if ($canUsers)
                    <a href="{{ route('admin.users.index') }}" class="sa-quick-chip">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20" />
                            <circle cx="10" cy="7.5" r="3.5" />
                        </svg>
                        <span>Kelola Pengguna</span>
                    </a>
                @endif
                @if ($canUnits)
                    <a href="{{ route('admin.unit-bisnis.index') }}" class="sa-quick-chip">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="m3 10 9-6 9 6v10H3V10Z" />
                            <path d="M9 20v-6h6v6" />
                        </svg>
                        <span>Unit Bisnis</span>
                    </a>
                @endif
                @if ($canRoles)
                    <a href="{{ route('admin.roles.index') }}" class="sa-quick-chip">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M12 3 20 6v5c0 5-3.4 8.4-8 10-4.6-1.6-8-5-8-10V6l8-3Z" />
                            <path d="m9 12 2 2 4-4" />
                        </svg>
                        <span>Role &amp; Izin</span>
                    </a>
                @endif
                @if ($canActivity)
                    <a href="{{ route('admin.activity-log.index') }}" class="sa-quick-chip">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M3 12a9 9 0 1 0 3-6.7M3 4v5h5M12 7v5l3 2" />
                        </svg>
                        <span>Log Audit</span>
                    </a>
                @endif
            </nav>
        @endif

        <section class="sa-kpi-grid" aria-label="Ringkasan penggunaan sistem">
            @can('admin.users.read')
                <a href="{{ route('admin.users.index') }}" class="sa-kpi-card sa-kpi-success">
                    <span class="sa-kpi-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <path
                                d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20M10 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Zm6-6a3 3 0 0 1 0 5.8M17 15h1a3 3 0 0 1 3 3v2" />
                        </svg>
                    </span>
                    <div class="sa-kpi-copy">
                        <span class="sa-kpi-label">Pengguna Aktif</span>
                        <strong class="sa-kpi-value">{{ number_format($summary['active_users']) }}</strong>
                        <span class="sa-kpi-foot">{{ number_format($summary['total_users']) }} terdaftar</span>
                    </div>
                    <span class="sa-kpi-chevron" aria-hidden="true">&rsaquo;</span>
                </a>
            @endcan

            @can('admin.unit-bisnis.read')
                <a href="{{ route('admin.unit-bisnis.index') }}" class="sa-kpi-card sa-kpi-primary">
                    <span class="sa-kpi-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <path d="m3 10 9-6 9 6v10H3V10Z" />
                            <path d="M7 20v-6h10v6M7 10h.01M12 10h.01M17 10h.01" />
                        </svg>
                    </span>
                    <div class="sa-kpi-copy">
                        <span class="sa-kpi-label">Unit Aktif</span>
                        <strong class="sa-kpi-value">{{ number_format($summary['active_units']) }}</strong>
                        <span class="sa-kpi-foot">{{ number_format($summary['total_units']) }} terdaftar</span>
                    </div>
                    <span class="sa-kpi-chevron" aria-hidden="true">&rsaquo;</span>
                </a>
            @endcan

            @can('admin.roles.read')
                <a href="{{ route('admin.roles.index') }}" class="sa-kpi-card sa-kpi-accent">
                    <span class="sa-kpi-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <path d="M12 3 20 6v5c0 5-3.4 8.4-8 10-4.6-1.6-8-5-8-10V6l8-3Z" />
                            <path d="m9 12 2 2 4-4" />
                        </svg>
                    </span>
                    <div class="sa-kpi-copy">
                        <span class="sa-kpi-label">Role &amp; Izin</span>
                        <strong class="sa-kpi-value">{{ number_format($summary['total_roles']) }}</strong>
                        <span class="sa-kpi-foot">{{ number_format($summary['total_permissions']) }} permission</span>
                    </div>
                    <span class="sa-kpi-chevron" aria-hidden="true">&rsaquo;</span>
                </a>
            @endcan

            @can('admin.activity-log.read')
                <a href="{{ route('admin.activity-log.index') }}" class="sa-kpi-card sa-kpi-warning">
                    <span class="sa-kpi-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <path d="M3 12a9 9 0 1 0 3-6.7M3 4v5h5M12 7v5l3 2" />
                        </svg>
                    </span>
                    <div class="sa-kpi-copy">
                        <span class="sa-kpi-label">Audit 7 Hari</span>
                        <strong class="sa-kpi-value">{{ number_format($summary['activity_7_days']) }}</strong>
                        <span class="sa-kpi-foot">{{ number_format($summary['activity_today']) }} hari ini</span>
                    </div>
                    <span class="sa-kpi-chevron" aria-hidden="true">&rsaquo;</span>
                </a>
            @endcan
        </section>

        @if ($chartTabs !== [])
            <script type="application/json" data-sa-chart-data>@json($charts)</script>

            <section class="sa-analytics-section" aria-label="Analitik aktivitas dan akses">
                <div class="sa-chart-tabs" role="tablist" aria-label="Pilih grafik analitik">
                    @foreach ($chartTabs as $tab)
                        <button type="button" role="tab" id="sa-tab-{{ $tab['id'] }}"
                            aria-controls="sa-panel-{{ $tab['id'] }}"
                            :aria-selected="(activeTab === @js($tab['id'])).toString()"
                            :class="{ 'is-active': activeTab === @js($tab['id']) }" class="sa-chart-tab"
                            @click="switchTab(@js($tab['id']))">
                            {{ $tab['label'] }}
                        </button>
                    @endforeach
                </div>

                <p x-show="chartError" x-cloak class="sa-chart-error" role="alert">
                    Grafik tidak dapat dimuat saat ini. Silakan muat ulang halaman.
                </p>

                <div class="sa-analytics-grid">
                    @if ($canActivity)
                        <article id="sa-panel-activity" role="tabpanel" aria-labelledby="sa-tab-activity"
                            :class="{ 'is-tab-active': activeTab === 'activity' }" class="sa-card sa-chart-panel">
                            <header class="sa-card-heading">
                                <div>
                                    <span class="sa-eyebrow">Aktivitas Administrasi</span>
                                    <h2>Aktivitas Audit 7 Hari Terakhir</h2>
                                    <p>Catatan aktivitas administrasi dan akses pengguna setiap hari.</p>
                                </div>
                            </header>
                            @if ($charts['activity']['has_data'])
                                <div class="sa-chart-box">
                                    <canvas data-sa-activity-chart role="img"
                                        aria-label="Grafik aktivitas audit 7 hari terakhir"></canvas>
                                </div>
                            @else
                                <div class="sa-dashboard-empty">
                                    <p>Belum ada aktivitas audit dalam 7 hari terakhir.</p>
                                    <a class="sa-empty-link" href="{{ route('admin.activity-log.index') }}">Buka Log
                                        Audit</a>
                                </div>
                            @endif
                        </article>
                    @endif

                    @if ($canRoles)
                        <article id="sa-panel-roles" role="tabpanel" aria-labelledby="sa-tab-roles"
                            :class="{ 'is-tab-active': activeTab === 'roles' }" class="sa-card sa-chart-panel">
                            <header class="sa-card-heading">
                                <div>
                                    <span class="sa-eyebrow">Akses Pengguna</span>
                                    <h2>Distribusi Role</h2>
                                    <p>Proporsi akun yang menggunakan setiap role aplikasi.</p>
                                </div>
                            </header>
                            @if ($charts['roles']['has_data'])
                                <div class="sa-chart-box">
                                    <canvas data-sa-roles-chart role="img"
                                        aria-label="Grafik distribusi role pengguna"></canvas>
                                </div>
                            @else
                                <div class="sa-dashboard-empty">
                                    <p>Belum ada role web yang memiliki pengguna.</p>
                                    <a class="sa-empty-link" href="{{ route('admin.roles.index') }}">Kelola Role</a>
                                </div>
                            @endif
                        </article>
                    @endif

                    @if ($canActivity)
                        <article id="sa-panel-actions" role="tabpanel" aria-labelledby="sa-tab-actions"
                            :class="{ 'is-tab-active': activeTab === 'actions' }" class="sa-card sa-chart-panel">
                            <header class="sa-card-heading">
                                <div>
                                    <span class="sa-eyebrow">Jenis Aktivitas</span>
                                    <h2>Aktivitas per Jenis Aksi (7 Hari)</h2>
                                    <p>Komposisi aksi yang tercatat pada log audit.</p>
                                </div>
                            </header>
                            @if ($charts['actions']['has_data'])
                                <div class="sa-chart-box">
                                    <canvas data-sa-actions-chart role="img"
                                        aria-label="Grafik komposisi jenis aktivitas audit"></canvas>
                                </div>
                            @else
                                <div class="sa-dashboard-empty">
                                    <p>Belum ada aktivitas audit dalam 7 hari terakhir.</p>
                                    <a class="sa-empty-link" href="{{ route('admin.activity-log.index') }}">Buka Log
                                        Audit</a>
                                </div>
                            @endif
                        </article>

                        <article id="sa-panel-top_users" role="tabpanel" aria-labelledby="sa-tab-top_users"
                            :class="{ 'is-tab-active': activeTab === 'top_users' }" class="sa-card sa-chart-panel">
                            <header class="sa-card-heading">
                                <div>
                                    <span class="sa-eyebrow">Kontributor</span>
                                    <h2>Pengguna Paling Aktif (7 Hari)</h2>
                                    <p>Jumlah aktivitas tercatat per pengguna pada log audit.</p>
                                </div>
                            </header>
                            @if ($charts['top_users']['has_data'])
                                <div class="sa-chart-box">
                                    <canvas data-sa-top-users-chart role="img"
                                        aria-label="Grafik pengguna paling aktif di log audit"></canvas>
                                </div>
                            @else
                                <div class="sa-dashboard-empty">
                                    <p>Belum ada aktivitas pengguna dalam 7 hari terakhir.</p>
                                    <a class="sa-empty-link" href="{{ route('admin.activity-log.index') }}">Buka Log
                                        Audit</a>
                                </div>
                            @endif
                        </article>
                    @endif
                </div>
            </section>
        @endif

        @if ($canActivity)
            <section aria-label="Aktivitas audit terbaru">
                <article class="sa-card">
                    <header class="sa-card-heading">
                        <div>
                            <span class="sa-eyebrow">Jejak Audit</span>
                            <h2>Aktivitas Terbaru</h2>
                            <p>Ketuk baris untuk melihat detail ringkas.</p>
                        </div>
                        <a class="sa-card-link" href="{{ route('admin.activity-log.index') }}">Lihat semua</a>
                    </header>
                    <ol class="sa-recent-activity">
                        @forelse ($recent_activity as $activity)
                            @php
                                $activityPayload = [
                                    'action' => (string) $activity->action,
                                    'description' => (string) ($activity->description ?? 'Aktivitas sistem'),
                                    'causer' => (string) ($activity->causer?->name ?? 'Sistem'),
                                    'time' => (string) ($activity->created_at?->format('d M Y, H:i') ?? '-'),
                                    'iso' => (string) ($activity->created_at?->toIso8601String() ?? ''),
                                ];
                            @endphp
                            <li>
                                <button type="button" class="sa-activity-item"
                                    @click="openActivity(@js($activityPayload))"
                                    aria-label="Lihat detail aktivitas {{ $activity->action }}">
                                    <span class="sa-activity-marker" aria-hidden="true"></span>
                                    <div class="sa-activity-copy">
                                        <div class="sa-activity-title">
                                            <strong>{{ $activity->action }}</strong>
                                            <time datetime="{{ $activity->created_at?->toIso8601String() }}">
                                                {{ $activity->created_at?->format('d M, H:i') }}
                                            </time>
                                        </div>
                                        <p>{{ $activity->description ?? 'Aktivitas sistem' }}</p>
                                        <small>{{ $activity->causer?->name ?? 'Sistem' }}</small>
                                    </div>
                                    <span class="sa-activity-chevron" aria-hidden="true">&rsaquo;</span>
                                </button>
                            </li>
                        @empty
                            <li class="sa-dashboard-empty">
                                <p>Belum ada catatan aktivitas.</p>
                            </li>
                        @endforelse
                    </ol>
                </article>
            </section>

            <x-ui.bottom-sheet name="sa-activity-detail" title="Detail Aktivitas">
                <div class="sa-sheet-detail" x-show="selectedActivity">
                    <div class="sa-sheet-detail-head">
                        <span class="badge badge-brand" x-text="selectedActivity?.action"></span>
                        <time class="sa-sheet-detail-time" x-text="selectedActivity?.time"></time>
                    </div>

                    <dl class="sa-sheet-detail-list">
                        <div>
                            <dt>Deskripsi</dt>
                            <dd x-text="selectedActivity?.description"></dd>
                        </div>
                        <div>
                            <dt>Pelaku</dt>
                            <dd x-text="selectedActivity?.causer"></dd>
                        </div>
                    </dl>

                    <div class="sa-sheet-detail-actions">
                        <a href="{{ route('admin.activity-log.index') }}" class="btn btn-primary sa-sheet-cta">
                            Buka Log Audit
                        </a>
                    </div>
                </div>
            </x-ui.bottom-sheet>
        @endif
    </div>

    @push('styles')
        @vite('resources/css/pages/super-admin/dashboard.css')
    @endpush
@endsection
