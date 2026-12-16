@extends('layouts.app')

@section('title', ($unitBisnis !== null ? 'Ubah' : 'Tambah') . ' Unit Bisnis — SIGMA')

@section('content')
    @php
        $isEditing = $unitBisnis !== null;
    @endphp

    <header class="page-header">
        <div>
            <h1 class="page-title">{{ $isEditing ? 'Ubah Unit Bisnis' : 'Tambah Unit Bisnis' }}</h1>
            <p class="page-subtitle">Atur kode, nama, status operasional, dan keterangan unit bisnis.</p>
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

        <div class="sigma-grid-3">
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
            <label class="form-label" for="keterangan">Keterangan</label>
            <textarea class="form-control" id="keterangan" name="keterangan" rows="3"
                placeholder="Catatan singkat cakupan operasional unit bisnis">{{ old('keterangan', $unitBisnis?->keterangan) }}</textarea>
            @error('keterangan')
                <p class="text-sm text-red-700">{{ $message }}</p>
            @enderror
        </div>

        <div class="sigma-actions-row">
            <button class="btn btn-primary"
                type="submit">{{ $isEditing ? 'Simpan Perubahan' : 'Buat Unit Bisnis' }}</button>
            @can('admin.unit-bisnis.read')
                <a class="btn btn-outline" href="{{ route('admin.unit-bisnis.index') }}">Batal</a>
            @endcan
        </div>
    </form>
@endsection
