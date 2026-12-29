@extends('layouts.app')

@section('title', 'Pengaturan Format Cetak & Export — ' . $unit->nama)
@section('mobile_title', 'Format Cetak')

@section('content')
    <div class="sigma-stack">
        <x-ui.page-header title="Pengaturan Format Cetak &amp; Export" :subtitle="'Unit: ' .
            $unit->nama .
            ' · Konfigurasi header, orientasi, tanda tangan, dan footer PDF laporan Gudang Umum.'" :badge="$unit->nama" />

        <x-ui.card title="Profil Dokumen PDF Laporan">
            <form method="POST" action="{{ route('unit-bisnis.admin-gu.print-export-settings.update') }}" class="sigma-stack">
                @csrf
                @method('PUT')

                <div class="sigma-grid-4">
                    <div style="grid-column: span 2;">
                        <label class="sigma-label" for="pe-company">Nama Perusahaan</label>
                        <input id="pe-company" class="sigma-input" type="text" name="nama_perusahaan" maxlength="180"
                            value="{{ old('nama_perusahaan', $profile->nama_perusahaan) }}" required>
                    </div>
                    <div style="grid-column: span 2;">
                        <label class="sigma-label" for="pe-header">Judul Header Laporan</label>
                        <input id="pe-header" class="sigma-input" type="text" name="judul_header" maxlength="180"
                            value="{{ old('judul_header', $profile->judul_header) }}" required>
                    </div>
                </div>

                <div class="sigma-grid-4">
                    <div style="grid-column: span 3;">
                        <label class="sigma-label" for="pe-address">Alamat (Opsional)</label>
                        <input id="pe-address" class="sigma-input" type="text" name="alamat" maxlength="500"
                            value="{{ old('alamat', $profile->alamat) }}" placeholder="Jl. ...">
                    </div>
                    <div>
                        <label class="sigma-label" for="pe-orientasi">Orientasi Kertas PDF</label>
                        <select id="pe-orientasi" class="sigma-select" name="orientasi" required>
                            <option value="landscape" @selected(old('orientasi', $profile->orientasi) === 'landscape')>Landscape (Melebar)</option>
                            <option value="portrait" @selected(old('orientasi', $profile->orientasi) === 'portrait')>Portrait (Tegak)</option>
                        </select>
                    </div>
                </div>

                <div class="sigma-grid-4">
                    <div>
                        <label class="sigma-label" for="pe-kiri-label">Label Penanda Tangan Kiri</label>
                        <input id="pe-kiri-label" class="sigma-input" type="text" name="penandatangan_kiri_label"
                            maxlength="100"
                            value="{{ old('penandatangan_kiri_label', $profile->penandatangan_kiri_label) }}" required>
                    </div>
                    <div>
                        <label class="sigma-label" for="pe-kiri-nama">Nama Penanda Tangan Kiri</label>
                        <input id="pe-kiri-nama" class="sigma-input" type="text" name="penandatangan_kiri_nama"
                            maxlength="120" value="{{ old('penandatangan_kiri_nama', $profile->penandatangan_kiri_nama) }}"
                            placeholder="Kosongkan untuk garis tanda tangan">
                    </div>
                    <div>
                        <label class="sigma-label" for="pe-kanan-label">Label Penanda Tangan Kanan</label>
                        <input id="pe-kanan-label" class="sigma-input" type="text" name="penandatangan_kanan_label"
                            maxlength="100"
                            value="{{ old('penandatangan_kanan_label', $profile->penandatangan_kanan_label) }}" required>
                    </div>
                    <div>
                        <label class="sigma-label" for="pe-kanan-nama">Nama Penanda Tangan Kanan</label>
                        <input id="pe-kanan-nama" class="sigma-input" type="text" name="penandatangan_kanan_nama"
                            maxlength="120"
                            value="{{ old('penandatangan_kanan_nama', $profile->penandatangan_kanan_nama) }}"
                            placeholder="Kosongkan untuk garis tanda tangan">
                    </div>
                </div>

                <div>
                    <label class="sigma-label" for="pe-footer">Catatan Footer PDF (Opsional)</label>
                    <input id="pe-footer" class="sigma-input" type="text" name="footer_text" maxlength="500"
                        value="{{ old('footer_text', $profile->footer_text) }}"
                        placeholder="Contoh: Dokumen resmi internal — harap disimpan sebagai arsip.">
                </div>

                <div class="flex justify-end">
                    <button class="sigma-btn sigma-btn-primary" type="submit">Simpan Pengaturan</button>
                </div>
            </form>
        </x-ui.card>
    </div>
@endsection
