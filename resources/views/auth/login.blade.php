@extends('layouts.guest')

@section('title', 'Masuk — ' . config('app.name', 'SIGMA'))
@section('body_class', 'login-page')

@push('styles')
    @vite('resources/css/pages/auth/login.css')
@endpush

@section('content')
    <div class="login-shell" x-data="{
        username: @js(old('username', '')),
        showPassword: false,
        capsLock: false,
        submitting: false,
        helpOpen: false,
        lastFocus: null,
        openHelp(el) {
            this.lastFocus = el || null;
            this.helpOpen = true;
            this.$nextTick(() => this.$refs.helpClose?.focus());
        },
        closeHelp() {
            if (!this.helpOpen) return;
            this.helpOpen = false;
            this.$nextTick(() => this.lastFocus?.focus());
        },
    }" @pageshow.window="submitting = false"
        @turbo:before-cache.window="submitting = false; helpOpen = false" @keydown.escape.window="closeHelp()">

        <header class="login-topbar">
            <a href="{{ route('welcome') }}" class="login-back-btn" aria-label="Kembali ke beranda">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"
                    stroke-linejoin="round" aria-hidden="true">
                    <path d="M19 12H5" />
                    <path d="m12 19-7-7 7-7" />
                </svg>
            </a>
            <a href="{{ route('welcome') }}" class="login-topbar-brand" aria-label="{{ $appName }} — Beranda">
                <svg class="login-cube" viewBox="0 0 32 36" aria-hidden="true">
                    <path d="M16 1 31 9.5 16 18 1 9.5Z" fill="#F5A12A" />
                    <path d="M1 9.5 16 18v17L1 26.5Z" fill="#0A8877" />
                    <path d="M31 9.5 16 18v17l15-8.5Z" fill="#07564E" />
                </svg>
                <span>{{ $appName }}</span>
            </a>
            <span class="login-topbar-spacer" aria-hidden="true"></span>
        </header>

        <div class="login-card">
            <aside class="login-brand-panel" aria-label="Identitas {{ $appName }}">
                <a href="{{ route('welcome') }}" class="login-panel-brand">
                    <svg class="login-cube" viewBox="0 0 32 36" aria-hidden="true">
                        <path d="M16 1 31 9.5 16 18 1 9.5Z" fill="#F5A12A" />
                        <path d="M1 9.5 16 18v17L1 26.5Z" fill="#0A9B87" />
                        <path d="M31 9.5 16 18v17l15-8.5Z" fill="#07564E" />
                    </svg>
                    <span>{{ $appName }}</span>
                </a>
                <h1 class="login-hero-title">Masuk ke Sistem</h1>
                <p class="login-hero-subtitle">Sistem Informasi Gudang &amp; Manajemen Aset</p>
                <p class="login-panel-note">
                    Satu aplikasi untuk pencatatan stok, penerimaan, pengeluaran, dan laporan persediaan multi-unit
                    bisnis.
                </p>
            </aside>

            <section class="login-form-panel" aria-labelledby="login-heading">
                <div class="login-form-head">
                    <h2 id="login-heading" class="login-title">Selamat datang</h2>
                    <p class="login-subtitle">Silakan masuk menggunakan akun internal Anda.</p>
                </div>

                @if (session('status'))
                    <div class="login-alert login-alert-success" role="status" aria-live="polite">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14" />
                            <polyline points="22 4 12 14.01 9 11.01" />
                        </svg>
                        <span>{{ session('status') }}</span>
                    </div>
                @endif

                @if ($errors->any())
                    <div class="login-alert login-alert-danger" role="alert" aria-live="assertive">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <circle cx="12" cy="12" r="10" />
                            <line x1="12" y1="8" x2="12" y2="12" />
                            <line x1="12" y1="16" x2="12.01" y2="16" />
                        </svg>
                        <span>
                            @if ($errors->count() === 1)
                                <strong>{{ $errors->first() }}</strong>
                            @else
                                <strong>Gagal masuk:</strong> Periksa kembali username dan kata sandi Anda.
                            @endif
                        </span>
                    </div>
                @endif

                <form method="POST" action="{{ route('login') }}" class="login-form" @submit="submitting = true"
                    :aria-busy="submitting ? 'true' : 'false'">
                    @csrf

                    <div class="login-field">
                        <label for="username" class="login-label">Username</label>
                        <div class="login-input-wrap">
                            <span class="login-input-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" />
                                    <circle cx="12" cy="7" r="4" />
                                </svg>
                            </span>
                            <input id="username" type="text" name="username" x-model="username" required
                                autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false"
                                enterkeyhint="next" aria-required="true"
                                aria-invalid="{{ $errors->has('username') ? 'true' : 'false' }}"
                                @error('username') aria-describedby="username-error" @enderror
                                placeholder="Masukkan username akun"
                                class="login-input @error('username') is-invalid @enderror">
                            <button type="button" class="login-input-action" x-show="username.length > 0" x-cloak
                                @click="username = ''; $nextTick(() => document.getElementById('username')?.focus())"
                                aria-label="Hapus username">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                                    stroke-linecap="round" aria-hidden="true">
                                    <path d="M18 6 6 18M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                        @error('username')
                            <p id="username-error" class="login-error" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="login-field">
                        <label for="password" class="login-label">Kata Sandi</label>
                        <div class="login-input-wrap">
                            <span class="login-input-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2" />
                                    <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                                </svg>
                            </span>
                            <input id="password" :type="showPassword ? 'text' : 'password'" name="password" required
                                autocomplete="current-password" enterkeyhint="go" aria-required="true"
                                aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                                @error('password') aria-describedby="password-error" @enderror
                                @keydown="capsLock = $event.getModifierState && $event.getModifierState('CapsLock')"
                                @keyup="capsLock = $event.getModifierState && $event.getModifierState('CapsLock')"
                                @blur="capsLock = false" placeholder="Masukkan kata sandi"
                                class="login-input @error('password') is-invalid @enderror">
                            <button type="button" class="login-input-action" @click="showPassword = !showPassword"
                                :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                                :aria-pressed="showPassword ? 'true' : 'false'">
                                <svg x-show="!showPassword" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="2" aria-hidden="true">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                                    <circle cx="12" cy="12" r="3" />
                                </svg>
                                <svg x-show="showPassword" x-cloak viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path
                                        d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24" />
                                    <line x1="1" y1="1" x2="23" y2="23" />
                                </svg>
                            </button>
                        </div>
                        <p class="login-hint-warning" x-show="capsLock" x-cloak role="status">
                            Caps Lock sedang aktif.
                        </p>
                        @error('password')
                            <p id="password-error" class="login-error" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <label for="remember" class="login-remember">
                        <input id="remember" type="checkbox" name="remember" class="login-checkbox"
                            {{ old('remember') ? 'checked' : '' }}>
                        <span>Ingat saya di perangkat ini</span>
                    </label>

                    <button type="submit" class="login-submit" :disabled="submitting">
                        <span class="login-submit-content" x-show="!submitting">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4" />
                                <polyline points="10 17 15 12 10 7" />
                                <line x1="15" y1="12" x2="3" y2="12" />
                            </svg>
                            Masuk ke Sistem
                        </span>
                        <span class="login-submit-content" x-show="submitting" x-cloak role="status"
                            aria-live="polite">
                            <span class="login-spinner" aria-hidden="true"></span>
                            Memverifikasi akun...
                        </span>
                    </button>
                </form>

                <div class="login-footer">
                    <button type="button" class="login-help-trigger" @click="openHelp($event.currentTarget)">
                        Butuh bantuan masuk?
                    </button>
                    <a href="{{ route('welcome') }}" class="login-desktop-back">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="19" y1="12" x2="5" y2="12" />
                            <polyline points="12 19 5 12 12 5" />
                        </svg>
                        Kembali ke Beranda
                    </a>
                </div>
            </section>
        </div>

        <div class="login-sheet-backdrop" x-show="helpOpen" x-cloak x-transition.opacity @click.self="closeHelp()">
            <section class="login-sheet" role="dialog" aria-modal="true" aria-labelledby="login-help-title"
                x-show="helpOpen" x-transition:enter="login-sheet-enter"
                x-transition:enter-start="login-sheet-enter-start" x-transition:enter-end="login-sheet-enter-end"
                x-transition:leave="login-sheet-leave" x-transition:leave-start="login-sheet-enter-end"
                x-transition:leave-end="login-sheet-enter-start">
                <div class="login-sheet-handle" aria-hidden="true"></div>
                <header class="login-sheet-header">
                    <h3 id="login-help-title">Bantuan Masuk</h3>
                    <button type="button" class="login-sheet-close" x-ref="helpClose" @click="closeHelp()"
                        aria-label="Tutup bantuan masuk">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                            stroke-linecap="round" aria-hidden="true">
                            <path d="M18 6 6 18M6 6l12 12" />
                        </svg>
                    </button>
                </header>
                <div class="login-sheet-body">
                    <p>Akun {{ $appName }} dikelola secara internal oleh administrator sistem.</p>
                    <ul>
                        <li><strong>Belum punya akun?</strong> Hubungi Super Admin atau administrator unit Anda.</li>
                        <li><strong>Lupa kata sandi?</strong> Minta reset kata sandi melalui administrator sistem.</li>
                        <li><strong>Perangkat bersama:</strong> Jangan centang <em>Ingat saya</em> jika memakai komputer
                            umum.</li>
                    </ul>
                </div>
                <button type="button" class="login-submit" @click="closeHelp()">Mengerti</button>
            </section>
        </div>
    </div>
@endsection
