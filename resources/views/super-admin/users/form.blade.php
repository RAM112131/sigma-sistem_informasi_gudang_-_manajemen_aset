@extends('layouts.app')

@section('title', ($user !== null ? 'Ubah' : 'Tambah') . ' Pengguna — SIGMA')

@section('content')
    @php
        $isEditing = $user !== null;
        $selectedRoles = old('roles', $user?->roles?->pluck('name')->all() ?? []);
        $selectedRoles = is_array($selectedRoles) ? $selectedRoles : [];
        $selectedUnitId = old('unit_bisnis_id', $user?->unitBisnis?->first()?->id);
        $recordingScopes = is_array($user?->recording_scopes) ? $user->recording_scopes : [];
        $selectedKategoriPenggunaan = old(
            'recording_kategori_penggunaan',
            $recordingScopes['kategori_penggunaan'] ?? [],
        );
        $selectedKategoriPenggunaan = is_array($selectedKategoriPenggunaan) ? $selectedKategoriPenggunaan : [];
        $selectedDivisiIds = array_map(
            'intval',
            is_array(old('recording_divisi_peminta_ids', $recordingScopes['divisi_peminta_ids'] ?? []))
                ? old('recording_divisi_peminta_ids', $recordingScopes['divisi_peminta_ids'] ?? [])
                : [],
        );
    @endphp

    <header class="page-header">
        <div>
            <h1 class="page-title">{{ $isEditing ? 'Ubah Pengguna' : 'Tambah Pengguna' }}</h1>
            <p class="page-subtitle">Tentukan kredensial, role, dan status akun pengguna.</p>
        </div>
        @can('admin.users.read')
            <a class="btn btn-outline" href="{{ route('admin.users.index') }}">Kembali</a>
        @endcan
    </header>

    <form class="card" method="POST"
        action="{{ $isEditing ? route('admin.users.update', $user) : route('admin.users.store') }}">
        @csrf
        @if ($isEditing)
            @method('PUT')
        @endif

        <div class="grid grid-cols-1 gap-x-6 md:grid-cols-2">
            <div class="form-group">
                <label class="form-label" for="name">Nama</label>
                <input class="form-control" id="name" name="name" value="{{ old('name', $user?->name) }}" required>
                @error('name')
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>
            <div class="form-group">
                <label class="form-label" for="username">Username</label>
                <input class="form-control" id="username" name="username" value="{{ old('username', $user?->username) }}"
                    autocomplete="username" required>
                @error('username')
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>
            <div class="form-group">
                <label class="form-label"
                    for="password">{{ $isEditing ? 'Kata sandi baru (opsional)' : 'Kata sandi' }}</label>
                <input class="form-control" id="password" type="password" name="password" @required(!$isEditing)
                    autocomplete="new-password">
                @error('password')
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>
            <div class="form-group">
                <label class="form-label" for="password_confirmation">Konfirmasi kata sandi</label>
                <input class="form-control" id="password_confirmation" type="password" name="password_confirmation"
                    @required(!$isEditing) autocomplete="new-password">
            </div>
            <div class="form-group">
                <label class="form-label" for="is_aktif">Status akun</label>
                <select class="form-control" id="is_aktif" name="is_aktif" required>
                    <option value="1" @selected((string) old('is_aktif', (int) ($user?->is_aktif ?? true)) === '1')>Aktif</option>
                    <option value="0" @selected((string) old('is_aktif', (int) ($user?->is_aktif ?? true)) === '0')>Nonaktif</option>
                </select>
                @error('is_aktif')
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>
            <div class="form-group">
                <label class="form-label" for="unit_bisnis_id">Penempatan Unit Bisnis</label>
                <select class="form-control" id="unit_bisnis_id" name="unit_bisnis_id">
                    <option value="">Global / Lintas Unit (Super Admin / SVP)</option>
                    @foreach ($unitBisnisList as $unit)
                        <option value="{{ $unit->id }}" @selected((string) $selectedUnitId === (string) $unit->id)>
                            {{ $unit->kode }} — {{ $unit->nama }}
                        </option>
                    @endforeach
                </select>
                @error('unit_bisnis_id')
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <fieldset class="mb-6">
            <legend class="mb-2 text-base font-bold">Role <span class="text-red-700">*</span></legend>
            @error('roles')
                <p class="mb-2 text-sm text-red-700">{{ $message }}</p>
            @enderror
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($roles as $role)
                    <label class="flex items-center gap-2 rounded border border-slate-200 p-3">
                        <input type="checkbox" name="roles[]" value="{{ $role->name }}" @checked(in_array($role->name, $selectedRoles, true))>
                        <span>{{ $role->name }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <fieldset class="mb-6 rounded border border-slate-200 p-4">
            <legend class="px-2 text-base font-bold">Cakupan Recording GU (Opsional — Multi-Recording)</legend>
            <p class="mb-3 text-sm text-slate-600">
                Khusus untuk role <strong>Recording Gudang Umum</strong> (misal: Recording Es Tube, Recording Teknisi,
                Recording Produksi).
                Kosongkan semua bila akun Recording boleh mencatat seluruh kategori &amp; divisi.
            </p>

            <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                <div>
                    <p class="mb-2 text-sm font-semibold">Kategori Penggunaan yang Diizinkan</p>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach (['produksi' => 'Produksi', 'teknisi' => 'Teknisi', 'operasional' => 'Operasional', 'lainnya' => 'Lainnya'] as $katKey => $katLabel)
                            <label class="flex items-center gap-2 rounded border border-slate-200 p-2 text-sm">
                                <input type="checkbox" name="recording_kategori_penggunaan[]" value="{{ $katKey }}"
                                    @checked(in_array($katKey, $selectedKategoriPenggunaan, true))>
                                <span>{{ $katLabel }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div>
                    <p class="mb-2 text-sm font-semibold">Divisi / Area Peminta yang Diizinkan</p>
                    <div class="max-h-44 space-y-1 overflow-y-auto rounded border border-slate-200 p-2">
                        @forelse ($divisiList as $divisi)
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" name="recording_divisi_peminta_ids[]" value="{{ $divisi->id }}"
                                    @checked(in_array((int) $divisi->id, $selectedDivisiIds, true))>
                                <span>{{ $divisi->nama }} <span
                                        class="text-xs text-slate-500">({{ $divisi->unitBisnis?->nama ?? '-' }})</span></span>
                            </label>
                        @empty
                            <p class="text-xs text-slate-500">Belum ada data divisi/area.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </fieldset>

        <div class="flex flex-wrap gap-3">
            <button class="btn btn-primary" type="submit">{{ $isEditing ? 'Simpan Perubahan' : 'Buat Pengguna' }}</button>
            @can('admin.users.read')
                <a class="btn btn-outline" href="{{ route('admin.users.index') }}">Batal</a>
            @endcan
        </div>
    </form>
@endsection
