<aside id="app-navigation" class="app-sidebar" :class="{ 'show': sidebarOpen }" x-cloak>
    {{-- Sidebar Header --}}
    <div class="sidebar-header">
        <a href="{{ route('welcome') }}" class="sidebar-brand">
            <svg style="width: 26px; height: 26px;" width="26" height="26" viewBox="0 0 32 32" aria-hidden="true"
                class="icon-inline">
                <polygon points="16,2 29,9 29,23 16,30 3,23 3,9" fill="#145C54" />
                <polygon points="16,2 29,9 16,16 3,9" fill="#C97A2B" />
            </svg>
            <div class="sidebar-brand-text">
                <span class="brand-title">SIGMA</span>
                <span class="brand-subtitle">Sistem Informasi Gudang &amp; Manajemen Aset</span>
            </div>
        </a>
        <button type="button" class="sidebar-close-btn" @click="sidebarOpen = false"
            aria-label="Tutup navigasi">&times;</button>
    </div>

    @php
        $u = Auth::user();
        $visibleMenus =
            $u instanceof \App\Models\User ? app(\App\Support\Navigation\MenuRegistry::class)->visibleFor($u) : [];
    @endphp

    <nav class="sidebar-nav" @click="sidebarOpen = false">
        @include('components.permission-sidebar-nav')
    </nav>

    {{-- Sidebar Footer --}}
    <div class="sidebar-footer">
        <div class="user-profile-widget">
            <div class="user-avatar">
                {{ strtoupper(substr(Auth::user()->name ?? 'U', 0, 2)) }}
            </div>
            <div class="user-info">
                <span class="user-name">{{ Auth::user()->name ?? 'User' }}</span>
                <span class="user-role">
                    {{ Auth::user()->roles->first()->name ?? 'Pegawai' }}
                </span>
            </div>
        </div>
    </div>
</aside>
