@extends('layouts.app')

@section('title', ($unitBisnis !== null ? 'Ubah' : 'Tambah') . ' Unit Bisnis — SIGMA')

@section('content')
    @php
        $isEditing = $unitBisnis !== null;
        $selectedUserIds = collect(old('user_ids', $assignedUserIds))->map(static fn($id): int => (int) $id)->all();
        $selectedJenis = (string) old('jenis', $unitBisnis?->jenis ?? 'gudang_umum');
    @endphp

    <header class="page-header">
        <div>
            <h1 class="page-title">{{ $isEditing ? 'Ubah Unit Bisnis' : 'Tambah Unit Bisnis' }}</h1>
            <p class="page-subtitle">Atur identitas unit bisnis, kode, jenis operasional, status aktif, dan penempatan pengguna.</p>
        </div>
        @can('admin.unit-bisnis.read')
            <a class="btn btn-outline" href="{{ route('admin.unit-bisnis.index') }}">Kembali</a>
        @endcan
    </header>

    <form class="card" method="POST"
        action="{{ $isEditing ? route('admin.unit-bisnis.update', $unitBisnis) : route('admin.unit-bisnis.store') }}">
        @csrf
        @if ($isEditing)
            @method('PUT')
        @endif

        <div class="sigma-grid-2">
            <div class="form-group">
                <label class="form-label" for="kode">Kode Unit Bisnis <span class="text-red-700">*</span></label>
                <input class="form-control" id="kode" name="kode" maxlength="30"
                    value="{{ old('kode', $unitBisnis?->kode) }}" placeholder="Contoh: TMH-STORE atau GU-SUKAHATI"
                    required>
                @error('kode')
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>

            <div class="form-group">
                <label class="form-label" for="nama">Nama Unit Bisnis <span class="text-red-700">*</span></label>
                <input class="form-control" id="nama" name="nama" maxlength="150"
                    value="{{ old('nama', $unitBisnis?->nama) }}" placeholder="Contoh: Tamanhati Store" required>
                @error('nama')
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>

            <div class="form-group">
                <label class="form-label" for="jenis">Jenis Unit Bisnis <span class="text-red-700">*</span></label>
                <select class="form-control" id="jenis" name="jenis" required>
                    <option value="store" @selected($selectedJenis === 'store')>Store (Tamanhati Store)</option>
                    <option value="gudang_umum" @selected($selectedJenis === 'gudang_umum')>Gudang Umum (Unit Bisnis)</option>
                </select>
                @error('jenis')
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>

            <div class="form-group">
                <label class="form-label" for="is_aktif">Status Operasional</label>
                <select class="form-control" id="is_aktif" name="is_aktif" required>
                    <option value="1" @selected((string) old('is_aktif', (int) ($unitBisnis?->is_aktif ?? true)) === '1')>Aktif</option>
                    <option value="0" @selected((string) old('is_aktif', (int) ($unitBisnis?->is_aktif ?? true)) === '0')>Nonaktif</option>
                </select>
                @error('is_aktif')
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="form-group">
            <label class="form-label" for="alamat">Alamat</label>
            <input class="form-control" id="alamat" name="alamat" value="{{ old('alamat', $unitBisnis?->alamat) }}"
                placeholder="Alamat lokasi unit bisnis (opsional)">
            @error('alamat')
                <p class="text-sm text-red-700">{{ $message }}</p>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="keterangan">Keterangan</label>
            <textarea class="form-control" id="keterangan" name="keterangan" rows="3"
                placeholder="Catatan singkat cakupan operasional unit bisnis">{{ old('keterangan', $unitBisnis?->keterangan) }}</textarea>
            @error('keterangan')
                <p class="text-sm text-red-700">{{ $message }}</p>
            @enderror
        </div>

        <fieldset class="mb-6">
            <legend class="mb-2 text-base font-bold">Penempatan Pengguna</legend>
            <p class="sigma-meta-line mb-3">Pilih pengguna (yang sudah memiliki role) untuk bertugas pada unit bisnis ini.</p>
            @error('user_ids')
                <p class="mb-2 text-sm text-red-700">{{ $message }}</p>
            @enderror
            @error('user_ids.*')
                <p class="mb-2 text-sm text-red-700">{{ $message }}</p>
            @enderror
            <div class="sigma-grid-3">
                @forelse ($users as $user)
                    <label class="sigma-list-row" style="border: 1px solid var(--surface-border); border-radius: var(--radius); cursor: pointer;">
                        <input type="checkbox" name="user_ids[]" value="{{ $user->id }}" @checked(in_array((int) $user->id, $selectedUserIds, true))>
                        <span class="min-w-0">
                            <span class="block font-semibold">{{ $user->name }}</span>
                            <span class="sigma-meta-line block">
                                {{ $user->username }}
                                @if ($user->roles->isNotEmpty())
                                    &middot; {{ $user->roles->pluck('name')->join(', ') }}
                                @else
                                    &middot; Belum ada role
                                @endif
                            </span>
                        </span>
                    </label>
                @empty
                    <p class="sigma-meta-line">Belum ada pengguna aktif yang tersedia.</p>
                @endforelse
            </div>
        </fieldset>

        <div class="sigma-actions-row">
            <button class="btn btn-primary"
                type="submit">{{ $isEditing ? 'Simpan Perubahan' : 'Buat Unit Bisnis' }}</button>
            @can('admin.unit-bisnis.read')
                <a class="btn btn-outline" href="{{ route('admin.unit-bisnis.index') }}">Batal</a>
            @endcan
        </div>
    </form>
@endsection
