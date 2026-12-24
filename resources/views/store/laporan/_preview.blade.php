<div data-laporan-preview data-jumlah-hari="{{ $jumlahHari }}" data-jumlah-data="{{ $jumlah_data }}"
    class="laporan-preview">
    <div class="laporan-preview-heading">
        <div class="laporan-preview-copy">
            <h2 class="laporan-preview-title">{{ $judul }}</h2>
            <p class="laporan-preview-meta">{{ $subjudul }} · Gudang {{ $gudang->nama }}</p>
        </div>
        <span class="laporan-sheet-badge">
            {{ sprintf('%02d', $tanggal) }}
            {{ \Carbon\Carbon::parse($periode . '-' . $tanggal)->locale((string) config('app.locale'))->translatedFormat('F Y') }}
        </span>
    </div>

    <div class="laporan-date-bar">
        <button type="button" class="laporan-date-arrow" data-review-prev aria-label="Hari sebelumnya"
            @if ($tanggal <= 1) disabled @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="m15 18-6-6 6-6" />
            </svg>
        </button>

        <nav class="laporan-sheet-tabs" aria-label="Pilih tanggal laporan">
            @for ($hari = 1; $hari <= $jumlahHari; $hari++)
                <a href="{{ route('store.laporan.export.preview', ['jenis' => $jenis, 'periode' => $periode, 'tanggal' => $hari, 'hanya_perlu_restock' => $hanyaPerluRestock ? 1 : null]) }}"
                    data-review-tanggal="{{ $hari }}"
                    class="laporan-sheet-tab{{ $hari === $tanggal ? ' is-active' : '' }}"
                    @if ($hari === $tanggal) aria-current="page" @endif>{{ sprintf('%02d', $hari) }}</a>
            @endfor
        </nav>

        <button type="button" class="laporan-date-arrow" data-review-next aria-label="Hari berikutnya"
            @if ($tanggal >= $jumlahHari) disabled @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="m9 18 6-6-6-6" />
            </svg>
        </button>
    </div>

    @php
        $kolomIndex = array_flip($kolom);
        $mobileConfig = match ($jenis) {
            'penerimaan' => [
                'subtitle' => ['Kode Barang', 'Nomor Penerimaan'],
                'metrics' => [
                    'Supplier / Sumber' => 'Supplier',
                    'Qty Bersih' => 'Qty Bersih',
                    'Total harga' => 'Total Harga',
                ],
                'badge' => null,
            ],
            'pengeluaran' => [
                'subtitle' => ['Kode Barang', 'Nomor Pengeluaran'],
                'metrics' => [
                    'Penerima / Bagian' => 'Penerima',
                    'Qty Keluar' => 'Qty Keluar',
                    'Total harga' => 'Total Harga',
                ],
                'badge' => null,
            ],
            default => [
                'subtitle' => ['Kode Barang', 'Kategori'],
                'metrics' => [
                    'Qty Akhir' => 'Qty Akhir',
                    'HPP Akhir' => 'HPP Akhir',
                    'Nilai Akhir' => 'Nilai Akhir',
                ],
                'badge' => 'Status',
            ],
        };
    @endphp

    <div class="laporan-desktop-table">
        <div class="laporan-table-hint" role="note">
            <span>Semua kolom laporan ditampilkan.</span>
            <span class="laporan-table-hint-actions">
                <span class="laporan-table-hint-action">Geser horizontal untuk melihat kolom lainnya</span>
                <button type="button" class="laporan-table-scroll-button" data-table-scroll="left"
                    aria-label="Geser tabel ke kiri">&larr;</button>
                <button type="button" class="laporan-table-scroll-button" data-table-scroll="right"
                    aria-label="Geser tabel ke kanan">&rarr;</button>
            </span>
        </div>
        <div class="laporan-table-scroll">
            <table class="laporan-data-table">
                <thead>
                    <tr>
                        @foreach ($kolom as $kolomJudul)
                            <th scope="col">{{ $kolomJudul }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse($baris as $barisLaporan)
                        <tr>
                            @foreach ($kolom as $index => $kolomJudul)
                                <td>{{ $barisLaporan[$index] ?? '' }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ max(count($kolom), 1) }}" class="laporan-empty">
                                Tidak ada data laporan untuk tanggal ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if (count($baris) > 0)
        <div class="laporan-mobile-search-wrap">
            <div class="laporan-mobile-search">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <circle cx="11" cy="11" r="7" />
                    <path d="m20 20-3.5-3.5" />
                </svg>
                <input type="search" x-model="previewSearch" placeholder="Cari di pratinjau (nama, kode, nomor)..."
                    aria-label="Cari di pratinjau laporan" class="form-control laporan-mobile-search-input">
                <button type="button" x-show="previewSearch !== ''" x-cloak @click="resetPreviewSearch()"
                    class="laporan-mobile-search-clear" aria-label="Hapus pencarian">&times;</button>
            </div>
        </div>
    @endif

    @if (count($baris) > 0)
        <div class="laporan-mobile-pagination" x-show="previewSearch.trim() === '' && previewPageCount() > 1"
            x-cloak>
            <span class="laporan-mobile-pagination-label">
                Preview <strong x-text="previewPageStart()"></strong>–<strong x-text="previewPageEnd()"></strong>
                dari <strong x-text="previewCardCount()"></strong> baris
            </span>
            <span class="laporan-mobile-pagination-actions">
                <button type="button" class="laporan-page-button" @click="changePreviewPage(-1)"
                    :disabled="previewPage <= 1" aria-label="Halaman sebelumnya">&larr;</button>
                <span class="laporan-mobile-pagination-number"><strong x-text="previewPage"></strong>/<strong
                        x-text="previewPageCount()"></strong></span>
                <button type="button" class="laporan-page-button" @click="changePreviewPage(1)"
                    :disabled="previewPage >= previewPageCount()" aria-label="Halaman berikutnya">&rarr;</button>
            </span>
        </div>
    @endif

    <div class="laporan-mobile-list">
        @forelse($baris as $barisLaporan)
            @php
                $titleValue = (string) ($barisLaporan[$kolomIndex['Nama Barang'] ?? 0] ?? '-');
                $subtitleParts = [];
                foreach ($mobileConfig['subtitle'] as $heading) {
                    $subtitleParts[] = (string) ($barisLaporan[$kolomIndex[$heading] ?? -1] ?? '-');
                }
                $subtitleValue = implode(' · ', $subtitleParts);
                $statusValue = $mobileConfig['badge']
                    ? (string) ($barisLaporan[$kolomIndex[$mobileConfig['badge']] ?? -1] ?? '')
                    : '';
                $isRestock = $jenis === 'persediaan' && strtolower($statusValue) === 'perlu restock';
                $detailFields = [];
                foreach ($kolom as $index => $heading) {
                    $detailFields[] = [
                        'label' => $heading,
                        'value' => (string) ($barisLaporan[$index] ?? '-'),
                    ];
                }
                $rowPayload = [
                    'title' => $titleValue,
                    'subtitle' => $subtitleValue,
                    'badge' => $mobileConfig['badge'] ? $statusValue : null,
                    'isRestock' => $isRestock,
                    'fields' => $detailFields,
                ];
                $searchText = mb_strtolower($titleValue . ' ' . $subtitleValue);
            @endphp
            <button type="button" class="laporan-mobile-card" data-preview-search-text="{{ $searchText }}"
                data-laporan-detail="{{ json_encode($rowPayload) }}"
                x-show="previewCardVisible(@js($searchText), {{ $loop->index }})"
                aria-label="Lihat detail {{ $titleValue }}">
                <div class="laporan-mobile-card-head">
                    <div class="laporan-mobile-card-copy">
                        <h3 class="laporan-mobile-card-title">{{ $titleValue }}</h3>
                        <span class="laporan-mobile-card-sub">{{ $subtitleValue }}</span>
                    </div>
                    @if ($mobileConfig['badge'])
                        <span class="laporan-status-badge {{ $isRestock ? 'is-restock' : 'is-safe' }}">
                            {{ $statusValue }}
                        </span>
                    @endif
                </div>

                <dl class="laporan-mobile-metrics">
                    @foreach ($mobileConfig['metrics'] as $heading => $label)
                        <div class="laporan-mobile-metric">
                            <dt>{{ $label }}</dt>
                            <dd>{{ $barisLaporan[$kolomIndex[$heading] ?? -1] ?? '-' }}</dd>
                        </div>
                    @endforeach
                </dl>

                <span class="laporan-mobile-card-foot">
                    <span>Ketuk untuk detail lengkap</span>
                    <span aria-hidden="true">&rsaquo;</span>
                </span>
            </button>
        @empty
            <div class="laporan-mobile-empty">
                <strong>Tidak ada data untuk tanggal ini</strong>
                <p>Pilih tanggal atau periode lain untuk melihat pratinjau laporan.</p>
                @if ($tanggal > 1)
                    <button type="button" class="btn btn-outline laporan-empty-btn" data-review-prev>
                        &larr; Hari sebelumnya
                    </button>
                @endif
            </div>
        @endforelse

        @if (count($baris) > 0)
            <div class="laporan-mobile-empty" x-show="previewSearch.trim() !== '' && visibleCardCount() === 0" x-cloak>
                <strong>Tidak ada barang yang cocok</strong>
                <p>Tidak ditemukan hasil untuk "<span x-text="previewSearch"></span>" di pratinjau tanggal ini.</p>
                <button type="button" class="btn btn-outline laporan-empty-btn" @click="resetPreviewSearch()">
                    Reset pencarian
                </button>
            </div>
        @endif
    </div>

    <div class="laporan-sheet-status">
        <span>{{ number_format($jumlah_data, 0, ',', '.') }} baris data · Tanggal
            {{ sprintf('%02d', $tanggal) }}</span>
        @if ($jumlah_data > $batas_preview)
            <span>Pratinjau {{ number_format($batas_preview, 0, ',', '.') }} baris pertama · File Excel memuat seluruh
                data</span>
        @endif
    </div>
</div>
