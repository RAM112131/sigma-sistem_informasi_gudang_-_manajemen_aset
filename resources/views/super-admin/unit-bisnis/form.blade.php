@extends('layouts.app')

@section('title', ($unitBisnis !== null ? 'Ubah' : 'Tambah') . ' Unit Bisnis — SIGMA')

@section('content')
    @php
        $isEditing = $unitBisnis !== null;
        $selectedUserIds = collect(old('user_ids', $assignedUserIds))
            ->map(static fn ($id): int => (int) $id)
            ->all();
    @endphp

    <header class="page-header">
        <div>
            <h1 class="page-title">{{ $isEditing ? 'Ubah Unit Bisnis' : 'Tambah Unit Bisnis' }}</h1>
            <p class="page-subtitle">Atur identitas unit bisnis, status aktif, dan penempatan pengguna operasional.</p>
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

        <div class="grid grid-cols-1 gap-x-6 md:grid-cols-2">
            <div class="form-group">
                <label class="form-label" for="kode">Kode Unit Bisnis <span class="text-red-700">*</span></label>
                <input class="form-control" id="kode" name="kode" value="{{ old('kode', $unitBisnis?->kode) }}"
                    placeholder="Contoh: STORE, SUKAHATI" maxlength="50" required>
                @error('kode')
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>

            <div class="form-group">
                <label class="form-label" for="nama">Nama Unit Bisnis <span class="text-red-700">*</span></label>
                <input class="form-control" id="nama" name="nama" value="{{ old('nama', $unitBisnis?->nama) }}"
                    placeholder="Contoh: Tamanhati Store" required>
                @error('nama')
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>

            <div class="form-group">
                <label class="form-label" for="jenis">Jenis Unit <span class="text-red-700">*</span></label>
                <select class="form-control" id="jenis" name="jenis" required>
                    @foreach ($jenisOptions as $key => $label)
                        <option value="{{ $key }}" @selected(old('jenis', $unitBisnis?->jenis ?? 'operasional') === $key)>
                            {{ $label }}
                        </option>
                    @endforeach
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

            <div class="form-group md:col-span-2">
                <label class="form-label" for="alamat">Alamat</label>
                <input class="form-control" id="alamat" name="alamat" value="{{ old('alamat', $unitBisnis?->alamat) }}"
                    placeholder="Alamat lokasi unit bisnis (opsional)">
                @error('alamat')
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>

            <div class="form-group md:col-span-2">
                <label class="form-label" for="keterangan">Keterangan</label>
                <textarea class="form-control" id="keterangan" name="keterangan" rows="3"
                    placeholder="Catatan singkat cakupan operasional unit bisnis">{{ old('keterangan', $unitBisnis?->keterangan) }}</textarea>
                @error('keterangan')
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <fieldset class="mb-6">
            <legend class="mb-2 text-base font-bold">Penempatan Pengguna</legend>
            <p class="mb-3 text-sm text-slate-600">Pilih pengguna yang bertugas pada unit bisnis ini.</p>
            @error('user_ids')
                <p class="mb-2 text-sm text-red-700">{{ $message }}</p>
            @enderror
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-3">
                @forelse ($users as $user)
                    <label class="flex items-start gap-2 rounded border border-slate-200 p-3">
                        <input type="checkbox" name="user_ids[]" value="{{ $user->id }}" @checked(in_array((int) $user->id, $selectedUserIds, true))>
                        <span class="min-w-0">
                            <span class="block font-medium text-slate-800">{{ $user->name }}</span>
                            <span class="block text-xs text-slate-500">
                                {{ $user->username }}
                                @if ($user->roles->isNotEmpty())
                                    · {{ $user->roles->pluck('name')->join(', ') }}
                                @endif
                            </span>
                        </span>
                    </label>
                @empty
                    <p class="text-sm text-slate-500">Belum ada pengguna aktif yang tersedia.</p>
                @endforelse
            </div>
        </fieldset>

        <div class="flex flex-wrap gap-3">
            <button class="btn btn-primary" type="submit">{{ $isEditing ? 'Simpan Perubahan' : 'Buat Unit Bisnis' }}</button>
            @can('admin.unit-bisnis.read')
                <a class="btn btn-outline" href="{{ route('admin.unit-bisnis.index') }}">Batal</a>
            @endcan
        </div>
    </form>
@endsection

