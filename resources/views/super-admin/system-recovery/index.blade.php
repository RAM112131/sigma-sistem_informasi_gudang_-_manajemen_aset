@extends('layouts.app')

@section('title', 'Pemulihan Database — SIGMA')

@section('content')
    <div class="sa-access-page sa-recovery-page">
        <header class="sa-access-heading">
            <div>
                <span class="sa-access-eyebrow">Administrasi Sistem</span>
                <h1>Pemulihan Database</h1>
                <p>Pulihkan data SIGMA2 dari backup PostgreSQL yang sudah diverifikasi.</p>
            </div>
        </header>

        <section class="sa-recovery-warning" role="alert">
            <strong>Operasi ini mengganti data database saat ini.</strong>
            <p>
                Perubahan setelah waktu backup dapat hilang. Setelah restore berhasil, sesi Anda akan diakhiri dan
                Anda harus masuk kembali memakai akun yang tersedia di dalam backup.
            </p>
        </section>

        <section class="sa-access-panel" aria-labelledby="sa-recovery-title">
            <header class="sa-access-panel-heading">
                <div>
                    <span class="sa-access-eyebrow">Pemulihan Sistem</span>
                    <h2 id="sa-recovery-title">Unggah backup database</h2>
                    <p>Restore hanya berjalan pada PostgreSQL dan memerlukan binary PostgreSQL di server.</p>
                </div>
            </header>

            <ul class="sa-recovery-requirements">
                <li>File <code>.dump</code> harus berupa custom archive dari <code>pg_dump</code>.</li>
                <li>File <code>.sql</code> harus berasal dari <code>pg_dump --clean --if-exists --no-owner --no-acl</code>.</li>
                <li>Untuk koneksi transaction pooler, server wajib memiliki koneksi langsung melalui <code>DB_DIRECT_HOST</code>.</li>
                <li>File yang diunggah hanya diproses sementara dan tidak disimpan sebagai backup baru.</li>
            </ul>

            <form
                id="database-restore-form"
                class="sa-recovery-form"
                method="POST"
                action="{{ route('admin.system-recovery.restore') }}"
                enctype="multipart/form-data"
                x-data="{ confirmOpen: false }"
                @keydown.escape.window="confirmOpen = false"
            >
                @csrf

                <div class="sa-recovery-field">
                    <label for="backup_file">File backup PostgreSQL</label>
                    <input
                        id="backup_file"
                        name="backup_file"
                        type="file"
                        accept=".sql,.dump"
                        required
                    >
                    @error('backup_file')
                        <p class="sa-access-field-error" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div class="sa-recovery-field">
                    <label for="confirmation">Ketik <code>PULIHKAN DATABASE</code> untuk melanjutkan</label>
                    <input
                        id="confirmation"
                        name="confirmation"
                        type="text"
                        autocomplete="off"
                        required
                        value="{{ old('confirmation') }}"
                        aria-describedby="confirmation-help"
                    >
                    <small id="confirmation-help">Konfirmasi ini wajib sama persis dengan teks di atas.</small>
                    @error('confirmation')
                        <p class="sa-access-field-error" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <button class="btn btn-danger" type="button" @click="confirmOpen = true">
                    Pulihkan Database
                </button>

                <div
                    class="sa-recovery-modal-backdrop"
                    x-cloak
                    x-show="confirmOpen"
                    x-transition.opacity
                    @click.self="confirmOpen = false"
                    role="presentation"
                >
                    <section
                        class="sa-recovery-modal"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="sa-recovery-confirm-title"
                        @click.stop
                    >
                        <h2 id="sa-recovery-confirm-title">Konfirmasi pemulihan database</h2>
                        <p>Data database saat ini akan diganti oleh isi file backup. Lanjutkan hanya jika file dan target database sudah benar.</p>
                        <div class="sa-recovery-modal-actions">
                            <button class="btn btn-outline" type="button" @click="confirmOpen = false">Batal</button>
                            <button class="btn btn-danger" type="submit" form="database-restore-form">Ya, pulihkan database</button>
                        </div>
                    </section>
                </div>
            </form>
        </section>
    </div>

    @push('styles')
        @vite('resources/css/pages/super-admin/access.css')
        @vite('resources/css/pages/super-admin/system-recovery.css')
    @endpush
@endsection
