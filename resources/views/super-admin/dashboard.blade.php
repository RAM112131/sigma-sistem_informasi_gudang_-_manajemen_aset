@extends('layouts.app')

@section('title', 'Dashboard Super Admin — SIGMA')

@section('content')
    <div class="super-admin-dashboard">
        <header class="sa-dashboard-header">
            <div>
                <span class="sa-eyebrow">ADMINISTRASI SISTEM</span>
                <h1>Dashboard Super Admin</h1>
                <p>Ringkasan akun, role, permission, dan aktivitas pengelolaan akses.</p>
            </div>
            <a class="btn btn-primary sa-dashboard-action" href="{{ route('admin.users.create') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M12 5v14M5 12h14" />
                </svg>
                Tambah Pengguna
            </a>
        </header>

        <section class="sa-stat-grid" aria-label="Ringkasan sistem">
            <article class="sa-stat-card sa-stat-primary">
                <span class="sa-stat-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <path
                            d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20M10 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Zm6-6a3 3 0 0 1 0 5.8M17 15h1a3 3 0 0 1 3 3v2" />
                    </svg>
                </span>
                <div class="sa-stat-copy">
                    <span class="sa-stat-label">Pengguna</span>
                    <strong class="sa-stat-value">{{ number_format($summary['total_users']) }}</strong>
                    <span class="sa-stat-description">Akun terdaftar</span>
                </div>
            </article>

            <article class="sa-stat-card sa-stat-success">
                <span class="sa-stat-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <path d="M20 7 10 17l-5-5" />
                        <circle cx="12" cy="12" r="9" />
                    </svg>
                </span>
                <div class="sa-stat-copy">
                    <span class="sa-stat-label">Pengguna Aktif</span>
                    <strong class="sa-stat-value">{{ number_format($summary['active_users']) }}</strong>
                    <span class="sa-stat-description">Akun yang dapat masuk</span>
                </div>
            </article>

            <article class="sa-stat-card sa-stat-accent">
                <span class="sa-stat-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <path d="m12 3 9 5-9 5-9-5 9-5Zm-9 9 9 5 9-5m-18 4 9 5 9-5" />
                    </svg>
                </span>
                <div class="sa-stat-copy">
                    <span class="sa-stat-label">Role</span>
                    <strong class="sa-stat-value">{{ number_format($summary['total_roles']) }}</strong>
                    <span class="sa-stat-description">Role pada guard web</span>
                </div>
            </article>

            <article class="sa-stat-card sa-stat-neutral">
                <span class="sa-stat-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <path d="M12 3 20 6v5c0 5-3.4 8.4-8 10-4.6-1.6-8-5-8-10V6l8-3Z" />
                        <path d="m9 12 2 2 4-4" />
                    </svg>
                </span>
                <div class="sa-stat-copy">
                    <span class="sa-stat-label">Permission</span>
                    <strong class="sa-stat-value">{{ number_format($summary['total_permissions']) }}</strong>
                    <span class="sa-stat-description">Permission tersimpan</span>
                </div>
            </article>

            <article class="sa-stat-card sa-stat-warning">
                <span class="sa-stat-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <path d="M3 12a9 9 0 1 0 3-6.7M3 4v5h5M12 7v5l3 2" />
                    </svg>
                </span>
                <div class="sa-stat-copy">
                    <span class="sa-stat-label">Aktivitas Hari Ini</span>
                    <strong class="sa-stat-value">{{ number_format($summary['activity_today']) }}</strong>
                    <span class="sa-stat-description">Catatan audit hari ini</span>
                </div>
            </article>
        </section>

        <section class="sa-management-panel" aria-labelledby="sa-management-title">
            <header class="sa-management-heading">
                <div>
                    <span class="sa-eyebrow">AKSES &amp; KONTROL</span>
                    <h2 id="sa-management-title">Administrasi Sistem</h2>
                    <p>Kelola akun dan kebijakan akses dari satu tempat.</p>
                </div>
            </header>

            <div class="sa-action-grid">
                <a class="sa-action-card" href="{{ route('admin.users.index') }}">
                    <span class="sa-action-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <path
                                d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20M10 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Zm6-6a3 3 0 0 1 0 5.8M17 15h1a3 3 0 0 1 3 3v2" />
                        </svg>
                    </span>
                    <span class="sa-action-copy">
                        <strong>Pengguna</strong>
                        <small>Kelola akun, status, dan penugasan gudang.</small>
                    </span>
                    <span class="sa-action-arrow" aria-hidden="true">→</span>
                </a>

                <a class="sa-action-card" href="{{ route('admin.roles.index') }}">
                    <span class="sa-action-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <path d="M12 3 20 6v5c0 5-3.4 8.4-8 10-4.6-1.6-8-5-8-10V6l8-3Z" />
                            <path d="m9 12 2 2 4-4" />
                        </svg>
                    </span>
                    <span class="sa-action-copy">
                        <strong>Role &amp; Permission</strong>
                        <small>Atur hak akses untuk setiap role.</small>
                    </span>
                    <span class="sa-action-arrow" aria-hidden="true">→</span>
                </a>

                <a class="sa-action-card" href="{{ route('admin.permissions.index') }}">
                    <span class="sa-action-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <path d="M4 5h16M4 12h16M4 19h16" />
                            <circle cx="8" cy="5" r="2" />
                            <circle cx="15" cy="12" r="2" />
                            <circle cx="10" cy="19" r="2" />
                        </svg>
                    </span>
                    <span class="sa-action-copy">
                        <strong>Katalog Permission</strong>
                        <small>Periksa dan sinkronkan permission sistem.</small>
                    </span>
                    <span class="sa-action-arrow" aria-hidden="true">→</span>
                </a>

                <a class="sa-action-card" href="{{ route('admin.gudang.index') }}">
                    <span class="sa-action-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <path d="m3 10 9-6 9 6v10H3V10Z" />
                            <path d="M7 20v-6h10v6M7 10h.01M12 10h.01M17 10h.01" />
                        </svg>
                    </span>
                    <span class="sa-action-copy">
                        <strong>Master Gudang</strong>
                        <small>Kelola gudang untuk integrasi SIGMA2.</small>
                    </span>
                    <span class="sa-action-arrow" aria-hidden="true">→</span>
                </a>

                <a class="sa-action-card" href="{{ route('admin.activity-log.index') }}">
                    <span class="sa-action-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <path d="M3 12a9 9 0 1 0 3-6.7M3 4v5h5M12 7v5l3 2" />
                        </svg>
                    </span>
                    <span class="sa-action-copy">
                        <strong>Log Aktivitas</strong>
                        <small>Tinjau riwayat perubahan akses.</small>
                    </span>
                    <span class="sa-action-arrow" aria-hidden="true">→</span>
                </a>
            </div>

            <p class="sa-management-note">
                Akses operasional gudang tetap mengikuti role dan penugasan gudang masing-masing pengguna.
            </p>
        </section>
    </div>

    @push('styles')
        @vite('resources/css/pages/super-admin/dashboard.css')
    @endpush
@endsection
