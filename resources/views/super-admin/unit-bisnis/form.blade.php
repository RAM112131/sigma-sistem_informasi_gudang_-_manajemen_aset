@extends('layouts.app')

@section('title', ($unitBisnis !== null ? 'Ubah' : 'Tambah') . ' Unit Bisnis — SIGMA')
@section('mobile_title', $unitBisnis !== null ? 'Ubah Unit' : 'Tambah Unit')
@section('back_url', route('admin.unit-bisnis.index'))
@section('hide_bottom_nav', '1')

@section('content')
    @php
        $isEditing = $unitBisnis !== null;
    @endphp

    <header class="page-header sa-unit-form-header">
        <div>
            <h1 class="page-title">{{ $isEditing ? 'Ubah Unit Bisnis' : 'Tambah Unit Bisnis' }}</h1>
            <p class="page-subtitle">Atur kode, nama, status operasional, dan keterangan unit bisnis.</p>
        </div>
        @can('admin.unit-bisnis.read')
            <a class="btn btn-outline sa-unit-form-back" href="{{ route('admin.unit-bisnis.index') }}">Kembali</a>
        @endcan
    </header>

    <form class="card sa-unit-form" method="POST" x-data="{
        kode: @js(old('kode', $unitBisnis?->kode ?? '')),
        nama: @js(old('nama', $unitBisnis?->nama ?? '')),
        isStoreScope() {
            return String(this.nama || '').toLowerCase().includes('store');
        }
    }"
        action="{{ $isEditing ? route('admin.unit-bisnis.update', $unitBisnis) : route('admin.unit-bisnis.store') }}">
        @csrf
        @if ($isEditing)
            @method('PUT')
        @endif

        <div class="sa-unit-form-fields">
            <div class="form-group">
                <label class="form-label" for="kode">Kode Unit Bisnis <span class="text-red-700">*</span></label>
                <input class="form-control sa-unit-code-input" id="kode" name="kode" maxlength="30" x-model="kode"
                    value="{{ old('kode', $unitBisnis?->kode) }}" placeholder="Contoh: TMH-STORE atau GU-SUKAHATI"
                    autocapitalize="characters" required>
                @error('kode')
                    <p class="sa-unit-form-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="form-group">
                <label class="form-label" for="nama">Nama Unit Bisnis <span class="text-red-700">*</span></label>
                <input class="form-control" id="nama" name="nama" maxlength="150" x-model="nama"
                    value="{{ old('nama', $unitBisnis?->nama) }}" placeholder="Contoh: Tamanhati Store" required>
                <p class="sa-unit-scope-preview" :class="isStoreScope() ? 'is-store' : 'is-gu'" x-show="nama.trim() !== ''"
                    x-cloak aria-live="polite">
                    <span aria-hidden="true"></span>
                    <span>
                        Scope otomatis:
                        <strong x-text="isStoreScope() ? 'Store' : 'Gudang Umum'"></strong>
                    </span>
                </p>
                @error('nama')
                    <p class="sa-unit-form-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="form-group">
                <label class="form-label" for="is_aktif">Status Operasional</label>
                <select class="form-control" id="is_aktif" name="is_aktif" required>
                    <option value="1" @selected((string) old('is_aktif', (int) ($unitBisnis?->is_aktif ?? true)) === '1')>Aktif</option>
                    <option value="0" @selected((string) old('is_aktif', (int) ($unitBisnis?->is_aktif ?? true)) === '0')>Nonaktif</option>
                </select>
                @error('is_aktif')
                    <p class="sa-unit-form-error">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="form-group sa-unit-form-notes">
            <label class="form-label" for="keterangan">Keterangan</label>
            <textarea class="form-control" id="keterangan" name="keterangan" rows="3"
                placeholder="Catatan singkat cakupan operasional unit bisnis">{{ old('keterangan', $unitBisnis?->keterangan) }}</textarea>
            @error('keterangan')
                <p class="sa-unit-form-error">{{ $message }}</p>
            @enderror
        </div>

        <div class="sa-unit-form-actions">
            @can('admin.unit-bisnis.read')
                <a class="btn btn-outline sa-unit-form-btn" href="{{ route('admin.unit-bisnis.index') }}">Batal</a>
            @endcan
            <button class="btn btn-primary sa-unit-form-btn"
                type="submit">{{ $isEditing ? 'Simpan Perubahan' : 'Buat Unit Bisnis' }}</button>
        </div>
    </form>

    @push('styles')
        @vite('resources/css/pages/super-admin/unit-bisnis/form.css')
    @endpush
@endsection
