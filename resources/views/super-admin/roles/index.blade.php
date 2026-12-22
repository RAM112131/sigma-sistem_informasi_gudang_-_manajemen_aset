@extends('layouts.app')

@section('title', 'Role & Permission — SIGMA')
@section('mobile_title', 'Role & Izin')

@section('content')
    <div class="sa-access-page" x-data="{
        deleteModal: false,
        deleteUrl: '',
        deleteTarget: '',
        selectedRole: null,
        openRoleDetail(payload) {
            if (!window.matchMedia('(max-width: 1023px)').matches) {
                return;
            }
            this.selectedRole = payload;
            this.$dispatch('open-sheet', 'sa-role-detail');
        },
        requestDelete(url, name) {
            this.$dispatch('close-sheet', 'sa-role-detail');
            this.deleteUrl = url;
            this.deleteTarget = name;
            this.deleteModal = true;
        }
    }"
        @resize.window="if (window.matchMedia('(min-width: 1024px)').matches) $dispatch('close-sheet', 'sa-role-detail')">
        <header class="sa-access-heading">
            <div>
                <span class="sa-access-eyebrow">Administrasi Sistem</span>
                <h1>Role &amp; Permission</h1>
                <p>Atur matriks akses sistem berdasarkan kebutuhan setiap role.</p>
            </div>
            @can('admin.roles.create')
                <a class="btn btn-primary sa-access-heading-action" href="{{ route('admin.roles.create') }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M12 5v14M5 12h14" />
                    </svg>
                    Tambah Role
                </a>
            @endcan
        </header>

        @error('role')
            <div class="alert-toast alert-toast-danger" role="alert">{{ $message }}</div>
        @enderror

        <section class="sa-access-panel" aria-labelledby="sa-roles-title">
            <header class="sa-access-panel-heading">
                <div>
                    <span class="sa-access-eyebrow">Kontrol Akses</span>
                    <h2 id="sa-roles-title">Daftar Role</h2>
                    <p>Permission, keterangan, dan jumlah pengguna untuk setiap role.</p>
                </div>
                <span class="sa-access-count">{{ number_format($roles->total()) }} role</span>
            </header>

            <div class="sa-role-cards" aria-label="Daftar role">
                @forelse ($roles as $role)
                    @php
                        $protected = in_array($role->name, ['Super Admin', 'super_admin'], true);
                        $detailPayload = [
                            'name' => (string) $role->name,
                            'description' => (string) ($role->description ?? ''),
                            'protected' => $protected,
                            'users_count' => (int) $role->users_count,
                            'permissions_count' => (int) $role->permissions_count,
                            'edit_url' => auth()->user()?->can('admin.roles.update')
                                ? route('admin.roles.edit', $role)
                                : null,
                            'delete_url' =>
                                !$protected && auth()->user()?->can('admin.roles.delete')
                                    ? route('admin.roles.destroy', $role)
                                    : null,
                        ];
                    @endphp
                    <button type="button" class="sa-role-card" @click="openRoleDetail(@js($detailPayload))"
                        aria-label="Lihat detail role {{ $role->name }}">
                        <span class="sa-role-card-body">
                            <span class="sa-role-card-top">
                                <strong class="sa-access-role-name">{{ $role->name }}</strong>
                                @if ($protected)
                                    <span class="badge badge-warning">Role sistem</span>
                                @endif
                            </span>
                            @if ($role->description)
                                <small class="sa-role-card-desc">{{ $role->description }}</small>
                            @endif
                            <span class="sa-role-card-meta">
                                <span class="sa-access-count">{{ number_format($role->users_count) }} user</span>
                                <span class="sa-access-count">{{ number_format($role->permissions_count) }}
                                    permission</span>
                            </span>
                        </span>
                        <span class="sa-role-card-chevron" aria-hidden="true">&rsaquo;</span>
                    </button>
                @empty
                    <div class="sa-access-empty">
                        <strong>Belum ada role</strong>
                        <span>Buat role untuk mulai mengatur hak akses sistem.</span>
                        @can('admin.roles.create')
                            <a href="{{ route('admin.roles.create') }}" class="btn btn-primary btn-sm sa-access-empty-cta">
                                Tambah Role
                            </a>
                        @endcan
                    </div>
                @endforelse
            </div>

            <div class="table-responsive sa-access-table-wrap">
                <table class="data-table sa-access-table">
                    <thead>
                        <tr>
                            <th>Role</th>
                            <th>Pengguna</th>
                            <th>Permission</th>
                            <th>Pengelolaan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($roles as $role)
                            @php
                                $protected = in_array($role->name, ['Super Admin', 'super_admin'], true);
                            @endphp
                            <tr>
                                <td>
                                    <span class="sa-access-role-name">{{ $role->name }}</span>
                                    @if ($role->description)
                                        <small class="sa-access-muted block">{{ $role->description }}</small>
                                    @endif
                                    @if ($protected)
                                        <span class="badge badge-warning">Role sistem</span>
                                    @endif
                                </td>
                                <td><span class="sa-access-count">{{ number_format($role->users_count) }}</span></td>
                                <td>
                                    <span class="sa-access-count">{{ number_format($role->permissions_count) }}</span>
                                    @if ($protected)
                                        <small class="sa-access-muted block">Sesuai permission admin yang diberikan</small>
                                    @endif
                                </td>
                                <td>
                                    <div class="sa-access-row-actions">
                                        @can('admin.roles.update')
                                            <a class="btn btn-outline btn-sm"
                                                href="{{ route('admin.roles.edit', $role) }}">Ubah</a>
                                        @endcan
                                        @if ($protected)
                                            <span class="sa-access-muted">Tidak dapat dihapus</span>
                                        @else
                                            @can('admin.roles.delete')
                                                <button type="button" class="btn btn-danger btn-sm"
                                                    @click="deleteModal = true; deleteUrl = @js(route('admin.roles.destroy', $role)); deleteTarget = @js($role->name)">
                                                    Hapus
                                                </button>
                                            @endcan
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4">
                                    <div class="sa-access-empty">
                                        <strong>Belum ada role</strong>
                                        <span>Buat role untuk mulai mengatur hak akses sistem.</span>
                                        @can('admin.roles.create')
                                            <a href="{{ route('admin.roles.create') }}"
                                                class="btn btn-primary btn-sm sa-access-empty-cta">
                                                Tambah Role
                                            </a>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($roles->hasPages())
                <div class="sa-access-pagination">{{ $roles->links() }}</div>
            @endif
        </section>

        <div class="sa-role-detail-sheet-wrap">
            <x-ui.bottom-sheet name="sa-role-detail" title="Detail Role">
                <div class="sa-role-sheet" x-show="selectedRole">
                    <div class="sa-role-sheet-head">
                        <strong x-text="selectedRole?.name"></strong>
                        <span class="badge badge-warning" x-show="selectedRole?.protected">Role sistem</span>
                    </div>

                    <dl class="sa-role-sheet-details">
                        <div x-show="(selectedRole?.description || '').trim() !== ''">
                            <dt>Keterangan</dt>
                            <dd x-text="selectedRole?.description"></dd>
                        </div>
                        <div class="sa-role-sheet-metrics">
                            <div>
                                <dt>Pengguna</dt>
                                <dd
                                    x-text="new Intl.NumberFormat('id-ID').format(selectedRole?.users_count || 0) + ' user'">
                                </dd>
                            </div>
                            <div>
                                <dt>Permission</dt>
                                <dd
                                    x-text="new Intl.NumberFormat('id-ID').format(selectedRole?.permissions_count || 0) + ' izin'">
                                </dd>
                            </div>
                        </div>
                    </dl>

                    <div class="sa-role-sheet-actions">
                        <template x-if="selectedRole?.edit_url">
                            <a :href="selectedRole.edit_url" class="btn btn-primary sa-role-sheet-btn">Ubah Role</a>
                        </template>
                        <template x-if="selectedRole?.delete_url">
                            <button type="button" class="btn btn-danger sa-role-sheet-btn"
                                @click="requestDelete(selectedRole.delete_url, selectedRole.name)">
                                Hapus Role
                            </button>
                        </template>
                        <p class="sa-access-muted" x-show="selectedRole?.protected">
                            Role sistem tidak dapat dihapus.
                        </p>
                    </div>
                </div>
            </x-ui.bottom-sheet>
        </div>

        @include('super-admin.partials.delete-modal', [
            'title' => 'Hapus Role?',
            'description' => 'Tindakan ini tidak dapat dibatalkan. Anda akan menghapus role:',
        ])
    </div>

    @push('styles')
        @vite('resources/css/pages/super-admin/access.css')
    @endpush
@endsection
