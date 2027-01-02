@extends('layouts.app')

@section('title', 'Pengaturan Ekspor Excel & Cetak — ' . $unit->nama)
@section('mobile_title', 'Ekspor Excel')

@push('styles')
    @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/print-export-settings.css')
@endpush

@section('content')
    <div class="sigma-stack excel-settings-page" x-data="excelExportSettings" data-company="{{ $profile->nama_perusahaan }}"
        data-title="{{ $profile->judul_header }}" data-address="{{ $profile->alamat }}"
        data-orientation="{{ $profile->orientasi }}" data-paper-size="a4" data-fit-to-width="true"
        data-footer="{{ $profile->footer_text }}">
        <x-ui.page-header title="Pengaturan Ekspor Excel &amp; Cetak" :subtitle="'Atur identitas dan tata letak workbook untuk unit ' .
            $unit->nama .
            '. Pengaturan diterapkan pada ekspor Excel yang tersedia.'" :badge="$unit->nama" />

        @if (session('success'))
            <div class="excel-settings-alert" role="status">{{ session('success') }}</div>
        @endif

        <div class="excel-settings-layout">
            <x-ui.card title="Pengaturan Workbook">
                <form method="POST" action="{{ route('unit-bisnis.admin-gu.print-export-settings.update') }}"
                    class="sigma-stack" @submit="submitting = true">
                    @csrf
                    @method('PUT')

                    <fieldset class="excel-settings-fieldset">
                        <legend>Identitas saat dicetak dari Excel</legend>
                        <p class="excel-settings-help">
                            Informasi ini tampil pada header atau footer saat workbook dibuka melalui pratinjau cetak.
                            Data dan susunan tabel ekspor tidak diubah.
                        </p>

                        <div class="sigma-grid-2">
                            <div>
                                <label class="sigma-label" for="excel-company">Nama Perusahaan</label>
                                <input id="excel-company" class="sigma-input" type="text" name="excel_nama_perusahaan"
                                    maxlength="180" required x-model="company"
                                    value="{{ old('excel_nama_perusahaan', $profile->nama_perusahaan) }}"
                                    @error('excel_nama_perusahaan') aria-invalid="true" aria-describedby="excel-company-error" @enderror>
                                @error('excel_nama_perusahaan')
                                    <p id="excel-company-error" class="form-error" role="alert">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label class="sigma-label" for="excel-title">Judul Umum Header</label>
                                <input id="excel-title" class="sigma-input" type="text" name="excel_judul_header"
                                    maxlength="180" required x-model="title"
                                    value="{{ old('excel_judul_header', $profile->judul_header) }}"
                                    @error('excel_judul_header') aria-invalid="true" aria-describedby="excel-title-error" @enderror>
                                @error('excel_judul_header')
                                    <p id="excel-title-error" class="form-error" role="alert">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="sigma-grid-2">
                            <div>
                                <label class="sigma-label" for="excel-address">Alamat</label>
                                <input id="excel-address" class="sigma-input" type="text" name="excel_alamat"
                                    maxlength="500" x-model="address" value="{{ old('excel_alamat', $profile->alamat) }}">
                                @error('excel_alamat')
                                    <p class="form-error" role="alert">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label class="sigma-label" for="excel-footer">Catatan Footer</label>
                                <input id="excel-footer" class="sigma-input" type="text" name="excel_footer_text"
                                    maxlength="500" x-model="footer"
                                    value="{{ old('excel_footer_text', $profile->footer_text) }}">
                                @error('excel_footer_text')
                                    <p class="form-error" role="alert">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    </fieldset>

                    <fieldset class="excel-settings-fieldset">
                        <legend>Tata letak halaman cetak</legend>
                        <p class="excel-settings-help">
                            Ukuran A4, penyesuaian lebar satu halaman, dan pengulangan judul kolom digunakan sebagai
                            standar tetap. Orientasi dapat diatur di bawah.
                        </p>

                        <div>
                            <label class="sigma-label" for="excel-orientation">Orientasi</label>
                            <select id="excel-orientation" class="sigma-select" name="excel_orientasi" x-model="orientation"
                                required>
                                <option value="landscape" @selected(old('excel_orientasi', $profile->orientasi) === 'landscape')>Landscape (melebar)</option>
                                <option value="portrait" @selected(old('excel_orientasi', $profile->orientasi) === 'portrait')>Portrait (tegak)</option>
                            </select>
                            @error('excel_orientasi')
                                <p class="form-error" role="alert">{{ $message }}</p>
                            @enderror
                        </div>
                    </fieldset>

                    <div class="excel-settings-actions">
                        <span class="excel-settings-dirty" role="status" aria-live="polite" x-cloak x-show="dirty">
                            Ada perubahan yang belum disimpan.
                        </span>
                        <button class="sigma-btn sigma-btn-secondary" type="button" @click="resetToSaved()"
                            :disabled="!dirty || submitting">
                            Kembalikan perubahan
                        </button>
                        <button class="sigma-btn sigma-btn-primary" type="submit" :disabled="submitting">
                            <span x-show="!submitting">Simpan Pengaturan</span>
                            <span x-cloak x-show="submitting">Menyimpan…</span>
                        </button>
                    </div>
                </form>
            </x-ui.card>

            <x-ui.card title="Pratinjau Cetak">
                <div class="excel-settings-preview-wrap">
                    <div class="excel-settings-paper" :class="orientation === 'portrait' ? 'is-portrait' : 'is-landscape'"
                        aria-live="polite">
                        <header class="excel-settings-paper-header">
                            <strong x-text="company || 'Nama perusahaan'"></strong>
                            <span x-text="title || 'Judul umum header'"></span>
                            <small x-show="address" x-text="address"></small>
                        </header>
                        <div class="excel-settings-paper-content">
                            <span class="excel-settings-preview-chip" x-text="paperSize.toUpperCase()"></span>
                            <strong x-text="orientation === 'portrait' ? 'Portrait' : 'Landscape'"></strong>
                            <div class="excel-settings-preview-table" aria-hidden="true">
                                <span></span><span></span><span></span>
                                <span></span><span></span><span></span>
                                <span></span><span></span><span></span>
                            </div>
                            <small
                                x-text="fitToWidth ? 'Lebar tabel disesuaikan ke satu halaman' : 'Lebar tabel mengikuti ukuran kolom'"></small>
                        </div>
                        <footer class="excel-settings-paper-footer">
                            <span x-text="footer || 'Catatan footer (opsional)'"></span>
                            <span>Halaman 1 dari 1</span>
                        </footer>
                    </div>
                </div>
                <p class="excel-settings-help excel-settings-preview-note">
                    Pratinjau ini menunjukkan identitas dan tata letak. Tampilan tabel tetap mengikuti jenis ekspor.
                </p>
            </x-ui.card>
        </div>
    </div>
@endsection
