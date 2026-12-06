@push('styles')
    @vite('resources/css/pages/master-data/import/_form.css')
@endpush

<div class="mbi-page" id="master-barang-import" data-import-mode="input" data-user-id="{{ auth()->id() }}"
    data-parse-url="{{ route('master.barang.import.excel') }}"
    data-analyze-url="{{ route('master.barang.import.analyze') }}"
    data-confirm-url="{{ route('master.barang.import.confirm') }}"
    data-template-url="{{ route('master.barang.import.template') }}">
    <div class="mbi-alert" data-message role="alert" aria-live="polite" aria-hidden="true"></div>
    <datalist id="mbi-category-suggestions">
        @foreach ($categorySuggestions as $categorySuggestion)
            <option value="{{ $categorySuggestion }}"></option>
        @endforeach
    </datalist>
    <datalist id="mbi-unit-suggestions">
        @foreach ($unitSuggestions as $unitSuggestion)
            <option value="{{ $unitSuggestion }}"></option>
        @endforeach
    </datalist>

    <section class="mbi-card" aria-labelledby="excel-heading">
        <div class="mbi-section-heading">
            <h2 id="excel-heading">Unggah file Excel</h2>
            <a class="btn btn-outline" href="{{ route('master.barang.import.template') }}" data-turbo="false">Unduh
                template .xlsx</a>
        </div>
        <div class="mbi-actions">
            <input class="mbi-file" id="master-barang-excel" type="file" aria-label="Pilih file .xlsx"
                accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet">
            <button class="btn btn-primary" type="button" data-parse-excel>Periksa file</button>
        </div>
        <div class="mbi-busy" data-busy aria-hidden="true">
            <div class="mbi-progress-row"><span data-progress-label>Menyiapkan file…</span><span
                    data-progress-value></span></div>
            <progress class="mbi-progress" data-progress max="100" value="0"></progress>
        </div>
        <p class="mbi-file-feedback" data-file-feedback role="status" aria-live="polite" aria-hidden="true"></p>
    </section>

    <section class="mbi-card" aria-labelledby="paste-heading">
        <div class="mbi-section-heading" style="align-items: center; gap: 12px; flex-wrap: wrap;">
            <div>
                <h2 id="paste-heading">Tempel dari Excel</h2>
                <p class="sr-only" id="mbi-reference-hint">Saat mengetik kategori atau satuan, pilih saran yang muncul
                    jika tersedia. Nilai baru tetap dapat dimasukkan.</p>
            </div>
            @if (isset($unitBisnisList) && $unitBisnisList->isNotEmpty())
                @php
                    $userUnitIds =
                        auth()
                            ->user()
                            ?->unitBisnis()
                            ->pluck('unit_bisnis.id')
                            ->map(static fn($id): int => (int) $id)
                            ->all() ?? [];
                @endphp
                <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 8px;"
                    aria-label="Akses Unit Bisnis">
                    <span class="mbi-muted" style="font-size: 0.85rem; font-weight: 600;">Akses Unit Bisnis:</span>
                    @foreach ($unitBisnisList as $ub)
                        <label
                            style="display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border: 1px solid #d7ddd9; border-radius: 6px; cursor: pointer; background: #fff; font-size: 0.875rem;">
                            <input type="checkbox" name="unit_bisnis_ids[]" value="{{ $ub->id }}"
                                data-unit-bisnis-option data-unit-bisnis-name="{{ $ub->nama }}"
                                @checked(count($userUnitIds) === 1 && in_array((int) $ub->id, $userUnitIds, true))>
                            <span>{{ $ub->nama }}</span>
                        </label>
                    @endforeach
                </div>
            @endif
        </div>
        <div class="mbi-grid-wrap">
            <table class="mbi-grid" aria-label="Grid tempel Master Barang">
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
                        <th scope="col" style="text-align:center">Baris</th>
                        <th scope="col">Kode barang <span class="mbi-required">*</span></th>
                        <th scope="col">Nama barang <span class="mbi-required">*</span></th>
                        <th scope="col">Kategori <span class="mbi-required">*</span></th>
                        <th scope="col">Satuan <span class="mbi-required">*</span></th>
                        <th scope="col">Status / catatan pemeriksaan</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody data-grid>
                    {{-- Rows are populated by master-barang-import.js (createGrid). --}}
                    {{-- Static SSR rows removed to avoid a flash-of-cleared-content on JS init. --}}
                </tbody>
            </table>
        </div>
        <section class="mbi-review-results" data-review-results aria-label="Hasil pemeriksaan" hidden>
            <div class="mbi-summary" data-summary aria-live="polite"></div>
            <nav class="mbi-pagination" data-review-pagination aria-label="Halaman data yang diperiksa">
                <button class="btn btn-outline" type="button" data-previous-page disabled>Sebelumnya</button>
                <span data-page-label aria-live="polite">Halaman 1</span>
                <button class="btn btn-outline" type="button" data-next-page disabled>Berikutnya</button>
            </nav>
            <div class="mbi-confirm">
                <p class="mbi-muted" data-import-feedback>Hasil pemeriksaan otomatis akan tampil di sini.</p>
            </div>
            <div class="mbi-busy" data-confirm-progress-wrap aria-hidden="true">
                <div class="mbi-progress-row"><span data-confirm-label>Menyiapkan impor…</span><span
                        data-confirm-value></span></div>
                <progress class="mbi-progress" data-confirm-progress max="100" value="0"></progress>
            </div>
        </section>
        <div class="mbi-busy" data-paste-busy aria-hidden="true">
            <div class="mbi-progress-row"><span data-paste-label>Memeriksa data…</span><span data-paste-value></span>
            </div>
            <progress class="mbi-progress" data-paste-progress max="100" value="0"></progress>
        </div>
    </section>
    <footer class="mbi-action-footer" aria-label="Aksi impor Master Barang">
        <button class="btn btn-outline" type="button" data-clear-grid>Kosongkan grid</button>
        <button class="btn btn-primary" type="button" data-confirm-import disabled>Simpan</button>
    </footer>
</div>
