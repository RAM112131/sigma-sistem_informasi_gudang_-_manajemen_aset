@extends('layouts.app')

@section('title', ($gudang ? 'Ubah' : 'Tambah') . ' Gudang — SIGMA')

@section('content')
    @php
        $isEditing = $gudang !== null;
    @endphp

    <header class="page-header">
        <div>
            <h1 class="page-title">{{ $isEditing ? 'Ubah Gudang' : 'Tambah Gudang' }}</h1>
            <p class="page-subtitle">Integrasi SIGMA2 untuk pengelolaan master gudang.</p>
        </div>
        @can('admin.gudang.read')
            <a class="btn btn-outline" href="{{ route('admin.gudang.index') }}">Kembali</a>
        @endcan
    </header>

    <form class="card" method="POST"
        action="{{ $isEditing ? route('admin.gudang.update', $gudang) : route('admin.gudang.store') }}">
        @csrf
        @if ($isEditing)
            @method('PUT')
        @endif

        <div class="form-grid">
            <div class="form-group">
                <label class="form-label" for="kode">Kode gudang</label>
                <input class="form-control" id="kode" name="kode" value="{{ old('kode', $gudang?->kode) }}"
                    maxlength="50" required>
                @error('kode')
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>
            <div class="form-group">
                <label class="form-label" for="nama">Nama gudang</label>
                <input class="form-control" id="nama" name="nama" value="{{ old('nama', $gudang?->nama) }}"
                    maxlength="255" required>
                @error('nama')
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>
            <div class="form-group">
                <label class="form-label" for="jenis">Jenis gudang</label>
                <select class="form-control" id="jenis" name="jenis" required>
                    @foreach (['holding' => 'Holding', 'global_master' => 'Master Global', 'gudang_store' => 'Gudang Store', 'unit_bisnis' => 'Unit Bisnis', 'gudang_sukahati' => 'Gudang Sukahati', 'gudang_umum' => 'Gudang Umum'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('jenis', $gudang?->jenis) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('jenis')
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>
            <div class="form-group">
                <label class="form-label" for="is_aktif">Status</label>
                <select class="form-control" id="is_aktif" name="is_aktif" required>
                    <option value="1" @selected((string) old('is_aktif', (int) ($gudang?->is_aktif ?? true)) === '1')>Aktif</option>
                    <option value="0" @selected((string) old('is_aktif', (int) ($gudang?->is_aktif ?? true)) === '0')>Nonaktif</option>
                </select>
                @error('is_aktif')
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="mt-6 flex flex-wrap gap-3">
            <button class="btn btn-primary" type="submit">
                {{ $isEditing ? 'Simpan Perubahan' : 'Buat Gudang' }}
            </button>
            @can('admin.gudang.read')
                <a class="btn btn-outline" href="{{ route('admin.gudang.index') }}">Batal</a>
            @endcan
        </div>
    </form>
@endsection
