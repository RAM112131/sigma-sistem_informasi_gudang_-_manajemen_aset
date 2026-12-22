@extends('layouts.app')

@section('title', 'Manajemen Pengguna — SIGMA')
@section('mobile_title', 'Pengguna')

@php
    $currentStatus = (string) ($filters['status'] ?? '');
    $baseQuery = collect($filters ?? [])
        ->reject(static fn(mixed $val): bool => $val === null || $val === '')
        ->all();
    $statusChips = [
        [
            'label' => 'Semua',
            'value' => '',
            'url' => route('admin.users.index', collect($baseQuery)->except('status')->all()),
        ],
        [
            'label' => 'Aktif',
            'value' => 'active',
            'url' => route('admin.users.index', [...$baseQuery, 'status' => 'active']),
        ],
        [
            'label' => 'Nonaktif',
            'value' => 'inactive',
            'url' => route('admin.users.index', [...$baseQuery, 'status' => 'inactive']),
        ],
    ];
@endphp

@section('content')
    <div class="sa-users-page" x-data="{
        deleteModal: false,
        deleteUrl: '',
        deleteTarget: '',
        selectedUser: null,
        openUserDetail(payload) {
            if (!window.matchMedia('(max-width: 1023px)').matches) {
                return;
            }
            this.selectedUser = payload;
            this.$dispatch('open-sheet', 'sa-user-detail');
        },
        requestDelete(url, username) {
            this.$dispatch('close-sheet', 'sa-user-detail');
            this.deleteUrl = url;
            this.deleteTarget = username;
            this.deleteModal = true;
        }
    }"
        @resize.window="if (window.matchMedia('(min-width: 1024px)').matches) $dispatch('close-sheet', 'sa-user-detail')">
        <header class="sa-users-heading">
            <div>
                <span class="sa-users-eyebrow">Administrasi Sistem</span>
                <h1>Manajemen Pengguna</h1>
                <p>Kelola akun, status, dan role pengguna dalam satu tempat.</p>
            </div>
            @can('admin.users.create')
                <a class="btn btn-primary sa-users-add" href="{{ route('admin.users.create') }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M12 5v14M5 12h14" />
                    </svg>
                    Tambah Pengguna
                </a>
            @endcan
        </header>

        @error('user')
            <div class="alert-toast alert-toast-danger" role="alert">{{ $message }}</div>
        @enderror
        @error('roles')
            <div class="alert-toast alert-toast-danger" role="alert">{{ $message }}</div>
        @enderror

        <section class="sa-users-panel" aria-labelledby="sa-users-panel-title">
            <header id="sa-users-panel-heading" class="sa-users-panel-heading">
                <div>
                    <span class="sa-users-eyebrow">Direktori Akun</span>
                    <h2 id="sa-users-panel-title">Pengguna Sistem</h2>
                    <p>Menampilkan {{ number_format($users->total()) }} akun yang sesuai dengan filter.</p>
                </div>
                <span class="sa-users-count">{{ number_format($users->total()) }} akun</span>
            </header>

            <x-search.filter-bar :action="route('admin.users.index')" target="#sa-users-results" sync-targets="#sa-users-panel-heading"
                :search-value="$filters['search'] ?? ''" placeholder="Cari nama, username, role, atau gudang..." aria-label="Cari pengguna"
                :reset-url="route('admin.users.index')" :suggest-endpoint="route('admin.users.search')" :suggest-min-length="3">
                <label class="sr-only" for="users-role-filter">Filter role</label>
                <select id="users-role-filter" name="role" data-filter-label="Role" aria-label="Filter role">
                    <option value="">Semua role</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role->name }}" @selected(($filters['role'] ?? '') === $role->name)>
                            {{ $role->name }}
                        </option>
                    @endforeach
                </select>

                <label class="sr-only" for="users-status-filter">Filter status akun</label>
                <select id="users-status-filter" name="status" data-filter-label="Status" aria-label="Filter status akun">
                    <option value="">Semua status</option>
                    <option value="active" @selected($currentStatus === 'active')>Aktif</option>
                    <option value="inactive" @selected($currentStatus === 'inactive')>Nonaktif</option>
                </select>
            </x-search.filter-bar>

            <nav class="sa-users-status-chips" aria-label="Filter cepat status pengguna">
                @foreach ($statusChips as $chip)
                    <a href="{{ $chip['url'] }}"
                        class="sa-users-status-chip {{ $currentStatus === $chip['value'] ? 'is-active' : '' }}"
                        @if ($currentStatus === $chip['value']) aria-current="true" @endif>
                        {{ $chip['label'] }}
                    </a>
                @endforeach
            </nav>

            <div id="sa-users-results">
                <div class="sa-users-cards" aria-label="Daftar pengguna">
                    @forelse ($users as $user)
                        @php
                            $isSuperAdminUser = $user->hasAnyRole(['Super Admin', 'super_admin']);
                            $roleLabels = $user->roles
                                ->map(static function ($role): string {
                                    $isGlobal = in_array($role->name, ['Super Admin', 'super_admin'], true);

                                    return $isGlobal ? $role->name . ' — Global' : $role->name;
                                })
                                ->values()
                                ->all();
                            $scopeLabels = [];
                            foreach ($user->allowedRecordingKategoriPenggunaan() as $katScope) {
                                $scopeLabels[] = 'Cakupan: ' . ucfirst($katScope);
                            }
                            if ($user->allowedRecordingDivisiIds() !== []) {
                                $scopeLabels[] = count($user->allowedRecordingDivisiIds()) . ' Divisi/Area Khusus';
                            }
                            $unitLabels = $isSuperAdminUser
                                ? ['Global — seluruh unit bisnis']
                                : array_values($user->allowed_unit_names ?? []);
                            $primaryRole = $user->roles->first()?->name ?? 'Belum ada role';
                            $extraRoleCount = max(0, $user->roles->count() - 1);
                            $detailPayload = [
                                'name' => (string) $user->name,
                                'username' => (string) $user->username,
                                'initial' => strtoupper(substr((string) $user->name, 0, 1)),
                                'is_active' => (bool) $user->is_aktif,
                                'roles' => $roleLabels,
                                'scopes' => $scopeLabels,
                                'units' => $unitLabels,
                                'edit_url' => auth()->user()?->can('admin.users.update')
                                    ? route('admin.users.edit', $user)
                                    : null,
                                'delete_url' =>
                                    auth()->user()?->can('admin.users.delete') && auth()->id() !== $user->id
                                        ? route('admin.users.destroy', $user)
                                        : null,
                                'is_self' => auth()->id() === $user->id,
                            ];
                        @endphp
                        <button type="button" class="sa-user-card" @click="openUserDetail(@js($detailPayload))"
                            aria-label="Lihat detail {{ $user->name }}">
                            <span class="sa-users-avatar" aria-hidden="true">
                                {{ strtoupper(substr($user->name, 0, 1)) }}
                            </span>
                            <span class="sa-user-card-body">
                                <span class="sa-user-card-top">
                                    <strong>@include('components.search-highlight', [
                                        'value' => $user->name,
                                        'query' => $filters['search'] ?? '',
                                    ])</strong>
                                    <span class="sa-users-status {{ $user->is_aktif ? 'is-active' : 'is-inactive' }}">
                                        <span aria-hidden="true"></span>
                                        {{ $user->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </span>
                                <small class="sa-user-card-username">@<span></span>@include('components.search-highlight', [
                                    'value' => $user->username,
                                    'query' => $filters['search'] ?? '',
                                ])</small>
                                <span class="sa-user-card-meta">
                                    <span class="sa-users-role">{{ $primaryRole }}</span>
                                    @if ($extraRoleCount > 0)
                                        <span class="sa-users-role">+{{ $extraRoleCount }}</span>
                                    @endif
                                </span>
                            </span>
                            <span class="sa-user-card-chevron" aria-hidden="true">&rsaquo;</span>
                        </button>
                    @empty
                        <div class="sa-users-empty-state">
                            <strong>Tidak ada pengguna yang cocok</strong>
                            <span>Coba ubah kata kunci atau filter pencarian.</span>
                            <a href="{{ route('admin.users.index') }}" class="btn btn-outline btn-sm sa-users-reset-link">
                                Reset filter
                            </a>
                        </div>
                    @endforelse
                </div>

                <div class="table-responsive sa-users-table-wrap">
                    <table class="data-table sa-users-table">
                        <thead>
                            <tr>
                                <th>Pengguna</th>
                                <th>Role</th>
                                <th>Unit Bisnis</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($users as $user)
                                <tr>
                                    <td>
                                        <div class="sa-users-identity">
                                            <span class="sa-users-avatar" aria-hidden="true">
                                                {{ strtoupper(substr($user->name, 0, 1)) }}
                                            </span>
                                            <span>
                                                <strong>@include('components.search-highlight', [
                                                    'value' => $user->name,
                                                    'query' => $filters['search'] ?? '',
                                                ])</strong>
                                                <small>@include('components.search-highlight', [
                                                    'value' => $user->username,
                                                    'query' => $filters['search'] ?? '',
                                                ])</small>
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="sa-users-badges">
                                            @forelse ($user->roles as $role)
                                                @php
                                                    $isGlobalRole = in_array(
                                                        $role->name,
                                                        ['Super Admin', 'super_admin'],
                                                        true,
                                                    );
                                                @endphp
                                                <span class="sa-users-role">
                                                    @include('components.search-highlight', [
                                                        'value' => $role->name,
                                                        'query' => $filters['search'] ?? '',
                                                    ])
                                                    @if ($isGlobalRole)
                                                        — Global
                                                    @endif
                                                </span>
                                            @empty
                                                <span class="sa-users-empty">Belum ada role</span>
                                            @endforelse
                                            @foreach ($user->allowedRecordingKategoriPenggunaan() as $katScope)
                                                <span class="sa-users-role">Cakupan: {{ ucfirst($katScope) }}</span>
                                            @endforeach
                                            @if ($user->allowedRecordingDivisiIds() !== [])
                                                <span class="sa-users-role">{{ count($user->allowedRecordingDivisiIds()) }}
                                                    Divisi/Area Khusus</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        <div class="sa-users-badges">
                                            @if ($user->hasAnyRole(['Super Admin', 'super_admin']))
                                                <span class="sa-users-role">Global — seluruh unit bisnis</span>
                                            @else
                                                @forelse ($user->allowed_unit_names ?? [] as $unitName)
                                                    <span class="sa-users-role">{{ $unitName }}</span>
                                                @empty
                                                    <span class="sa-users-role">Belum ditetapkan</span>
                                                @endforelse
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        <span class="sa-users-status {{ $user->is_aktif ? 'is-active' : 'is-inactive' }}">
                                            <span aria-hidden="true"></span>
                                            {{ $user->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                        </span>
                                    </td>
                                    <td>
                                        <div class="sa-users-actions">
                                            @can('admin.users.update')
                                                <a class="btn btn-outline btn-sm"
                                                    href="{{ route('admin.users.edit', $user) }}">Ubah</a>
                                            @endcan
                                            @can('admin.users.delete')
                                                @if (auth()->id() !== $user->id)
                                                    <button type="button" class="btn btn-danger btn-sm"
                                                        @click="deleteModal = true; deleteUrl = @js(route('admin.users.destroy', $user)); deleteTarget = @js($user->username)">
                                                        Hapus
                                                    </button>
                                                @else
                                                    <span class="sa-users-empty">Akun sendiri</span>
                                                @endif
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5">
                                        <div class="sa-users-empty-state">
                                            <strong>Tidak ada pengguna yang cocok</strong>
                                            <span>Coba ubah kata kunci atau filter pencarian.</span>
                                            <a href="{{ route('admin.users.index') }}"
                                                class="btn btn-outline btn-sm sa-users-reset-link">
                                                Reset filter
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($users->hasPages())
                    <div class="sa-users-pagination">{{ $users->links() }}</div>
                @endif
            </div>
        </section>

        <div class="sa-user-detail-sheet-wrap">
            <x-ui.bottom-sheet name="sa-user-detail" title="Detail Pengguna">
                <div class="sa-user-sheet" x-show="selectedUser">
                    <div class="sa-user-sheet-head">
                        <span class="sa-users-avatar sa-user-sheet-avatar" aria-hidden="true"
                            x-text="selectedUser?.initial"></span>
                        <div class="sa-user-sheet-id">
                            <strong x-text="selectedUser?.name"></strong>
                            <small x-text="'@' + (selectedUser?.username || '')"></small>
                        </div>
                        <span class="sa-users-status" :class="selectedUser?.is_active ? 'is-active' : 'is-inactive'">
                            <span aria-hidden="true"></span>
                            <span x-text="selectedUser?.is_active ? 'Aktif' : 'Nonaktif'"></span>
                        </span>
                    </div>

                    <dl class="sa-user-sheet-details">
                        <div>
                            <dt>Role</dt>
                            <dd class="sa-users-badges">
                                <template x-for="(role, idx) in (selectedUser?.roles || [])" :key="idx">
                                    <span class="sa-users-role" x-text="role"></span>
                                </template>
                                <span class="sa-users-empty" x-show="(selectedUser?.roles || []).length === 0">Belum ada
                                    role</span>
                            </dd>
                        </div>

                        <div x-show="(selectedUser?.scopes || []).length > 0">
                            <dt>Cakupan Tambahan</dt>
                            <dd class="sa-users-badges">
                                <template x-for="(scope, idx) in (selectedUser?.scopes || [])" :key="idx">
                                    <span class="sa-users-role" x-text="scope"></span>
                                </template>
                            </dd>
                        </div>

                        <div>
                            <dt>Unit Bisnis</dt>
                            <dd class="sa-users-badges">
                                <template x-for="(unit, idx) in (selectedUser?.units || [])" :key="idx">
                                    <span class="sa-users-role" x-text="unit"></span>
                                </template>
                                <span class="sa-users-empty" x-show="(selectedUser?.units || []).length === 0">Belum
                                    ditetapkan</span>
                            </dd>
                        </div>
                    </dl>

                    <div class="sa-user-sheet-actions">
                        <template x-if="selectedUser?.edit_url">
                            <a :href="selectedUser.edit_url" class="btn btn-primary sa-user-sheet-btn">Ubah Pengguna</a>
                        </template>
                        <template x-if="selectedUser?.delete_url">
                            <button type="button" class="btn btn-danger sa-user-sheet-btn"
                                @click="requestDelete(selectedUser.delete_url, selectedUser.username)">
                                Hapus Akun
                            </button>
                        </template>
                        <p class="sa-users-empty" x-show="selectedUser?.is_self">Ini adalah akun Anda sendiri.</p>
                    </div>
                </div>
            </x-ui.bottom-sheet>
        </div>

        @include('super-admin.partials.delete-modal', [
            'title' => 'Hapus Akun Pengguna?',
            'description' => 'Tindakan ini tidak dapat dibatalkan. Anda akan menghapus akun:',
        ])
    </div>

    @push('styles')
        @vite('resources/css/pages/super-admin/users/index.css')
    @endpush
@endsection
