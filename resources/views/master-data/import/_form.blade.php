@push('styles')
    @vite('resources/css/pages/master-data/import/_form.css')
@endpush

@php
    $isSuperAdmin = (bool) ($isSuperAdminMasterActor ?? false);
    $assignedNames = is_array($assignedUnitBisnisNames ?? null) ? $assignedUnitBisnisNames : [];
    $selectedUnitIds = old('unit_bisnis_ids', $importPreview['unit_bisnis_ids'] ?? []);
    $selectedUnitIds = array_map('intval', is_array($selectedUnitIds) ? $selectedUnitIds : []);
    $previewRows = is_array($importPreview['rows'] ?? null) ? $importPreview['rows'] : [];
    $previewSummary = is_array($importPreview['summary'] ?? null) ? $importPreview['summary'] : [];
    $readyCount = (int) ($previewSummary['new'] ?? 0) + (int) ($previewSummary['reused'] ?? 0);
    $problemCount =
        (int) ($previewSummary['duplicate'] ?? 0) +
        (int) ($previewSummary['conflict'] ?? 0) +
        (int) ($previewSummary['invalid'] ?? 0);
    $displayRows = array_slice($previewRows, 0, 200);
@endphp

<div class="mbi-page" id="master-barang-import">
    @if (request()->filled('import_token') && $importPreview === null)
        <div class="mbi-alert" aria-hidden="false" role="alert">
            Sesi pratinjau impor sudah berakhir atau tidak ditemukan. Silakan unggah ulang file Excel Anda.
        </div>
    @endif

    <section class="mbi-card" aria-labelledby="excel-heading">
        <div class="mbi-section-heading">
            <div>
                <h2 id="excel-heading">Unggah File Excel (.xlsx)</h2>
                <p class="mbi-muted">
                    Gunakan template resmi dengan sheet <strong>Master Barang</strong>, lalu klik
                    <strong>Periksa File Excel</strong> untuk memvalidasi isi sebelum disimpan.
                </p>
            </div>
            <a class="btn btn-outline" href="{{ route('master.barang.import.template') }}" data-turbo="false">
                Unduh template .xlsx
            </a>
        </div>

        <form method="POST" action="{{ route('master.barang.import.excel') }}" enctype="multipart/form-data"
            data-turbo="false">
            @csrf
            <div class="mbi-actions">
                <input class="mbi-file" id="master-barang-excel" name="file" type="file" required
                    aria-label="Pilih file .xlsx"
                    accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet">
                <button class="btn btn-primary" type="submit">Periksa File Excel</button>
            </div>

            @if ($isSuperAdmin && $unitBisnisList->isNotEmpty())
                <fieldset class="mbi-targets mbi-targets-spaced">
                    <legend>Akses Unit Bisnis <span class="mbi-required">*</span></legend>
                    <div class="mbi-target-options" aria-label="Akses Unit Bisnis">
                        @foreach ($unitBisnisList as $ub)
                            <label class="mbi-target-option">
                                <input type="checkbox" name="unit_bisnis_ids[]" value="{{ $ub->id }}"
                                    @checked(in_array((int) $ub->id, $selectedUnitIds, true))>
                                <span>{{ $ub->nama }}</span>
                            </label>
                        @endforeach
                    </div>
                    <p class="mbi-muted">Super Admin wajib memilih minimal satu Unit Bisnis.</p>
                </fieldset>
            @elseif (!$isSuperAdmin && $assignedNames !== [])
                <p class="mbi-muted">
                    Unit Bisnis otomatis mengikuti unit aktif Anda:
                    <strong>{{ implode(', ', $assignedNames) }}</strong>.
                </p>
            @endif
        </form>
    </section>

    @if ($importPreview !== null)
        <section class="mbi-card" aria-labelledby="preview-heading">
            <div class="mbi-section-heading mbi-section-heading-wrap">
                <div>
                    <h2 id="preview-heading">Hasil Pemeriksaan: {{ $importPreview['file_name'] ?? 'template.xlsx' }}
                    </h2>
                    <p class="mbi-muted">
                        @if ($problemCount > 0)
                            Baris berstatus bermasalah atau sudah terdaftar akan otomatis dilewati saat penyimpanan,
                            atau
                            dapat dihapus dari tabel pratinjau.
                        @else
                            Seluruh baris valid siap disimpan ke Master Barang.
                        @endif
                    </p>
                </div>
                <a class="btn btn-outline"
                    href="{{ route('master.barang.index', ['tab' => 'barang', 'barang_view' => 'import']) }}">
                    Bersihkan Pratinjau
                </a>
            </div>

            <div class="mbi-summary" aria-live="polite">
                <div class="mbi-stat">
                    <span>Total Baris</span>
                    <strong>{{ (int) ($previewSummary['total'] ?? count($previewRows)) }}</strong>
                </div>
                <div class="mbi-stat">
                    <span>Master Baru</span>
                    <strong>{{ (int) ($previewSummary['new'] ?? 0) }}</strong>
                </div>
                <div class="mbi-stat">
                    <span>Pakai Ulang Master</span>
                    <strong>{{ (int) ($previewSummary['reused'] ?? 0) }}</strong>
                </div>
                <div class="mbi-stat">
                    <span>Sudah Terdaftar</span>
                    <strong>{{ (int) ($previewSummary['registered'] ?? 0) }}</strong>
                </div>
                <div class="mbi-stat">
                    <span>Bermasalah</span>
                    <strong>{{ $problemCount }}</strong>
                </div>
                <div class="mbi-stat">
                    <span>Baris Kosong</span>
                    <strong>{{ (int) ($previewSummary['ignored'] ?? 0) }}</strong>
                </div>
            </div>

            @if (count($previewRows) > count($displayRows))
                <p class="mbi-muted">
                    Menampilkan {{ count($displayRows) }} dari {{ count($previewRows) }} baris pertama pada tabel.
                    Seluruh {{ $readyCount }} baris valid tetap akan diproses saat tombol simpan diklik.
                </p>
            @endif

            <div class="mbi-grid-wrap mbi-grid-wrap-spaced">
                <table class="mbi-grid mbi-preview-table" aria-label="Pratinjau Hasil Pemeriksaan Master Barang">
                    <colgroup>
                        <col class="col-row">
                        <col class="col-kode">
                        <col class="col-nama">
                        <col class="col-kat">
                        <col class="col-sat">
                        <col class="col-status">
                        <col class="col-aksi">
                    </colgroup>
                    <thead>
                        <tr>
                            <th scope="col" class="mbi-col-center">Baris</th>
                            <th scope="col">Kode barang</th>
                            <th scope="col">Nama barang</th>
                            <th scope="col">Kategori</th>
                            <th scope="col">Satuan</th>
                            <th scope="col">Status / catatan pemeriksaan</th>
                            <th scope="col" class="mbi-col-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($displayRows as $rowIndex => $row)
                            <tr>
                                <td>{{ $row['line'] ?? '-' }}</td>
                                <td class="mbi-preview-cell">
                                    {{ ($row['kode_barang'] ?? '') !== '' ? $row['kode_barang'] : '-' }}</td>
                                <td class="mbi-preview-cell">
                                    {{ ($row['nama_barang'] ?? '') !== '' ? $row['nama_barang'] : '-' }}</td>
                                <td class="mbi-preview-cell">
                                    {{ ($row['kategori'] ?? '') !== '' ? $row['kategori'] : '-' }}</td>
                                <td class="mbi-preview-cell">{{ ($row['satuan'] ?? '') !== '' ? $row['satuan'] : '-' }}
                                </td>
                                <td class="mbi-result-cell">
                                    <span class="mbi-status mbi-status-{{ $row['status'] ?? 'invalid' }}">
                                        {{ $row['status_label'] ?? 'Status tidak diketahui' }}
                                    </span>
                                    @foreach ($row['issues'] ?? [] as $issue)
                                        <p class="mbi-result-note">{{ $issue }}</p>
                                    @endforeach
                                    @foreach ($row['preparation_notes'] ?? [] as $note)
                                        <p class="mbi-result-note mbi-preparation-note">{{ $note }}</p>
                                    @endforeach
                                </td>
                                <td>
                                    <form method="POST" action="{{ route('master.barang.import.remove-row') }}"
                                        data-turbo="false">
                                        @csrf
                                        <input type="hidden" name="preview_token"
                                            value="{{ $importPreview['token'] }}">
                                        <input type="hidden" name="row_index" value="{{ $rowIndex }}">
                                        <button type="submit" class="btn btn-outline btn-sm"
                                            style="color: var(--status-critical, #e53e3e);">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <form method="POST" action="{{ route('master.barang.import.confirm') }}" data-turbo="false"
                class="mbi-confirm-form">
                @csrf
                <input type="hidden" name="preview_token" value="{{ $importPreview['token'] }}">

                @if ($isSuperAdmin && $unitBisnisList->isNotEmpty())
                    <fieldset class="mbi-targets mbi-targets-spaced">
                        <legend>Konfirmasi Akses Unit Bisnis Saat Simpan <span class="mbi-required">*</span></legend>
                        <div class="mbi-target-options" aria-label="Konfirmasi Akses Unit Bisnis">
                            @foreach ($unitBisnisList as $ub)
                                <label class="mbi-target-option">
                                    <input type="checkbox" name="unit_bisnis_ids[]" value="{{ $ub->id }}"
                                        @checked(in_array((int) $ub->id, $selectedUnitIds, true))>
                                    <span>{{ $ub->nama }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                <div class="mbi-confirm">
                    <p class="mbi-muted">
                        @if ($readyCount > 0)
                            Siap menyimpan <strong>{{ $readyCount }}</strong> barang valid ke Master Barang.
                        @else
                            Tidak ada baris valid yang dapat disimpan. Perbaiki file Excel lalu unggah kembali.
                        @endif
                    </p>
                    <button class="btn btn-primary" type="submit" @disabled($readyCount === 0)>
                        Simpan {{ $readyCount }} Barang Valid
                    </button>
                </div>
            </form>
        </section>
    @endif
</div>
