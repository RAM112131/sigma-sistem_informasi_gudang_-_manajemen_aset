<div data-laporan-preview data-jumlah-hari="{{ $jumlahHari }}" data-jumlah-data="{{ $jumlah_data }}"
    data-laporan-jenis="{{ $jenis }}" class="laporan-preview">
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
                <button type="button" data-review-tanggal="{{ $hari }}"
                    class="laporan-sheet-tab{{ $hari === $tanggal ? ' is-active' : '' }}"
                    @if ($hari === $tanggal) aria-current="page" @endif>{{ sprintf('%02d', $hari) }}</button>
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
                    'Qty Diterima' => 'Qty Diterima',
                    'Kondisi' => 'Kondisi',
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
                    'Harga Satuan' => 'Harga Satuan',
                    'Total Harga' => 'Total Harga',
                ],
                'badge' => 'Status',
            ],
        };
    @endphp

    @php
        $isReceiptReport = $jenis === 'penerimaan';
        $isExpenseReport = $jenis === 'pengeluaran';
        $formatMobileNumber = static function (mixed $value): string {
            $number = round((float) $value, 2);

            return rtrim(rtrim(number_format($number, 2, ',', '.'), '0'), ',');
        };
        $formatMobileCurrency = static function (mixed $value): string {
            $number = round((float) $value, 2);
            $hasFraction = abs($number - floor($number)) >= 0.005;

            return 'Rp ' . number_format($number, $hasFraction ? 2 : 0, ',', '.');
        };
        $qtyHeadings = [
            'Qty Diterima',
            'Qty Rusak',
            'Qty Kurang',
            'Qty Lebih',
            'Qty Keluar',
            'Qty Awal',
            'Qty Masuk',
            'Qty Akhir',
        ];
        $priceHeadings = ['Harga per unit', 'Total harga', 'Harga Satuan', 'Total Harga'];
        $formatDesktopCell = static function (string $heading, mixed $value) use (
            $formatMobileNumber,
            $formatMobileCurrency,
            $qtyHeadings,
            $priceHeadings,
        ): string {
            if ($value === null || $value === '') {
                return '';
            }
            if (is_numeric($value) && in_array($heading, $priceHeadings, true)) {
                return $formatMobileCurrency($value);
            }
            if (is_numeric($value) && in_array($heading, $qtyHeadings, true)) {
                return $formatMobileNumber($value);
            }

            return (string) $value;
        };
        $nomorDokumenHeading = match (true) {
            $isReceiptReport => 'Nomor Penerimaan',
            $isExpenseReport => 'Nomor Pengeluaran',
            default => null,
        };
        $nomorDokumenIndex = $nomorDokumenHeading === null ? 0 : $kolomIndex[$nomorDokumenHeading] ?? 0;
        $mobileGroups =
            $isReceiptReport || $isExpenseReport
                ? collect($baris)
                    ->groupBy(fn(array $row): string => (string) ($row[$nomorDokumenIndex] ?? '-'))
                    ->map(fn($rows): array => $rows->values()->all())
                    ->values()
                    ->all()
                : collect($baris)->map(fn(array $row): array => [$row])->values()->all();
    @endphp

    <div class="laporan-desktop-table">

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
                                <td>{{ $formatDesktopCell($kolomJudul, $barisLaporan[$index] ?? '') }}</td>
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
        <div class="laporan-mobile-pagination" x-show="previewSearch.trim() === '' && previewPageCount() > 1" x-cloak>
            <span class="laporan-mobile-pagination-label">
                Preview <strong x-text="previewPageStart()"></strong>–<strong x-text="previewPageEnd()"></strong>
                dari <strong x-text="previewCardCount()"></strong>
                {{ $isReceiptReport ? 'penerimaan' : ($isExpenseReport ? 'pengeluaran' : 'baris') }}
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
        @forelse($mobileGroups as $mobileItemRows)
            @php
                $barisLaporan = $mobileItemRows[0];
                $detailFields = [];
                $detailItems = [];
                $mobileMetrics = [];

                if ($isReceiptReport) {
                    $supplier = (string) ($barisLaporan[$kolomIndex['Supplier / Sumber'] ?? -1] ?? '-');
                    $titleValue = (string) ($barisLaporan[$nomorDokumenIndex] ?? '-');
                    $subtitleValue = $supplier;
                    $qtyDiterima = collect($mobileItemRows)->sum(
                        fn(array $row): float => (float) ($row[$kolomIndex['Qty Diterima'] ?? -1] ?? 0),
                    );
                    $qtyBersih = collect($mobileItemRows)->sum(
                        fn(array $row): float => (float) ($row[$kolomIndex['Qty Bersih'] ?? -1] ?? 0),
                    );
                    $mobileMetrics = [
                        ['label' => 'Barang', 'value' => (string) count($mobileItemRows)],
                        ['label' => 'Qty Diterima', 'value' => $formatMobileNumber($qtyDiterima)],
                        ['label' => 'Qty Bersih', 'value' => $formatMobileNumber($qtyBersih)],
                    ];
                    $detailFields = [
                        ['label' => 'Nomor Penerimaan', 'value' => $titleValue],
                        ['label' => 'Supplier / Sumber', 'value' => $supplier],
                        [
                            'label' => 'Jenis Pembayaran',
                            'value' => (string) ($barisLaporan[$kolomIndex['Jenis Pembayaran'] ?? -1] ?? '-'),
                        ],
                        [
                            'label' => 'Pemesan',
                            'value' => (string) ($barisLaporan[$kolomIndex['Pemesan'] ?? -1] ?? '-'),
                        ],
                        [
                            'label' => 'Pengambil / Kurir',
                            'value' => (string) ($barisLaporan[$kolomIndex['Pengambil / Kurir'] ?? -1] ?? '-'),
                        ],
                        ['label' => 'Jumlah Barang', 'value' => (string) count($mobileItemRows)],
                        ['label' => 'Total Qty Diterima', 'value' => $formatMobileNumber($qtyDiterima)],
                        ['label' => 'Total Qty Bersih', 'value' => $formatMobileNumber($qtyBersih)],
                    ];

                    foreach ($mobileItemRows as $itemRow) {
                        $kodeBarang = (string) ($itemRow[$kolomIndex['Kode Barang'] ?? -1] ?? '-');
                        $namaBarang = (string) ($itemRow[$kolomIndex['Nama Barang'] ?? -1] ?? '-');
                        $satuan = (string) ($itemRow[$kolomIndex['Satuan'] ?? -1] ?? '-');
                        $detailItems[] = [
                            'title' => $namaBarang,
                            'subtitle' => implode(' · ', array_filter([$kodeBarang, $satuan])),
                            'fields' => [
                                [
                                    'label' => 'Qty Diterima',
                                    'value' => (string) ($itemRow[$kolomIndex['Qty Diterima'] ?? -1] ?? '-'),
                                ],
                                [
                                    'label' => 'Qty Real',
                                    'value' => (string) ($itemRow[$kolomIndex['Qty Real'] ?? -1] ?? '-'),
                                ],
                                [
                                    'label' => 'Qty Return',
                                    'value' => (string) ($itemRow[$kolomIndex['Qty Return'] ?? -1] ?? '-'),
                                ],
                                [
                                    'label' => 'Qty Bersih',
                                    'value' => (string) ($itemRow[$kolomIndex['Qty Bersih'] ?? -1] ?? '-'),
                                ],
                                [
                                    'label' => 'Harga per unit',
                                    'value' => (string) ($itemRow[$kolomIndex['Harga per unit'] ?? -1] ?? '-'),
                                ],
                                [
                                    'label' => 'Total harga',
                                    'value' => (string) ($itemRow[$kolomIndex['Total harga'] ?? -1] ?? '-'),
                                ],
                                [
                                    'label' => 'User / Pemakai',
                                    'value' => (string) ($itemRow[$kolomIndex['User / Pemakai'] ?? -1] ?? '-'),
                                ],
                            ],
                        ];
                    }
                } elseif ($isExpenseReport) {
                    $penerima = (string) ($barisLaporan[$kolomIndex['Penerima / Bagian'] ?? -1] ?? '-');
                    $titleValue = (string) ($barisLaporan[$nomorDokumenIndex] ?? '-');
                    $subtitleValue = $penerima;
                    $qtyKeluar = collect($mobileItemRows)->sum(
                        fn(array $row): float => (float) ($row[$kolomIndex['Qty Keluar'] ?? -1] ?? 0),
                    );
                    $totalHarga = collect($mobileItemRows)->sum(
                        fn(array $row): float => (float) ($row[$kolomIndex['Total harga'] ?? -1] ?? 0),
                    );
                    $mobileMetrics = [
                        ['label' => 'Barang', 'value' => (string) count($mobileItemRows)],
                        ['label' => 'Qty Keluar', 'value' => $formatMobileNumber($qtyKeluar)],
                        ['label' => 'Total Harga', 'value' => $formatMobileCurrency($totalHarga)],
                    ];
                    $detailFields = [
                        ['label' => 'Nomor Pengeluaran', 'value' => $titleValue],
                        ['label' => 'Penerima / Bagian', 'value' => $penerima],
                        [
                            'label' => 'Jenis Barang',
                            'value' => (string) ($barisLaporan[$kolomIndex['Jenis Barang'] ?? -1] ?? '-'),
                        ],
                        [
                            'label' => 'Sumber Pencatatan',
                            'value' => (string) ($barisLaporan[$kolomIndex['Sumber Pencatatan'] ?? -1] ?? '-'),
                        ],
                        [
                            'label' => 'No. Bukti Asal',
                            'value' => (string) ($barisLaporan[$kolomIndex['No. Bukti Asal'] ?? -1] ?? '-'),
                        ],
                        ['label' => 'Jumlah Barang', 'value' => (string) count($mobileItemRows)],
                        ['label' => 'Total Qty Keluar', 'value' => $formatMobileNumber($qtyKeluar)],
                        ['label' => 'Total Harga', 'value' => $formatMobileCurrency($totalHarga)],
                    ];

                    foreach ($mobileItemRows as $itemRow) {
                        $kodeBarang = (string) ($itemRow[$kolomIndex['Kode Barang'] ?? -1] ?? '-');
                        $namaBarang = (string) ($itemRow[$kolomIndex['Nama Barang'] ?? -1] ?? '-');
                        $jenisBarang = (string) ($itemRow[$kolomIndex['Jenis Barang'] ?? -1] ?? '-');
                        $satuan = (string) ($itemRow[$kolomIndex['Satuan'] ?? -1] ?? '-');
                        $detailItems[] = [
                            'title' => $namaBarang,
                            'subtitle' => implode(' · ', array_filter([$kodeBarang, $jenisBarang, $satuan])),
                            'fields' => [
                                [
                                    'label' => 'Qty Keluar',
                                    'value' => (string) ($itemRow[$kolomIndex['Qty Keluar'] ?? -1] ?? '-'),
                                ],
                                ['label' => 'Satuan', 'value' => $satuan],
                                [
                                    'label' => 'Harga per unit',
                                    'value' => $formatMobileCurrency(
                                        $itemRow[$kolomIndex['Harga per unit'] ?? -1] ?? 0,
                                    ),
                                ],
                                [
                                    'label' => 'Total harga',
                                    'value' => $formatMobileCurrency($itemRow[$kolomIndex['Total harga'] ?? -1] ?? 0),
                                ],
                                [
                                    'label' => 'Sumber Pencatatan',
                                    'value' => (string) ($itemRow[$kolomIndex['Sumber Pencatatan'] ?? -1] ?? '-'),
                                ],
                                [
                                    'label' => 'No. Bukti Asal',
                                    'value' => (string) ($itemRow[$kolomIndex['No. Bukti Asal'] ?? -1] ?? '-'),
                                ],
                                [
                                    'label' => 'Keterangan',
                                    'value' => (string) ($itemRow[$kolomIndex['Keterangan'] ?? -1] ?? '-'),
                                ],
                            ],
                        ];
                    }
                } else {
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
                    foreach ($kolom as $index => $heading) {
                        $detailFields[] = [
                            'label' => $heading,
                            'value' => (string) ($barisLaporan[$index] ?? '-'),
                        ];
                    }
                    foreach ($mobileConfig['metrics'] as $heading => $label) {
                        $mobileMetrics[] = [
                            'label' => $label,
                            'value' => (string) ($barisLaporan[$kolomIndex[$heading] ?? -1] ?? '-'),
                        ];
                    }
                }

                $statusValue = $isReceiptReport
                    ? ''
                    : (string) ($barisLaporan[$kolomIndex[$mobileConfig['badge'] ?? ''] ?? -1] ?? '');
                $isRestock = $jenis === 'persediaan' && strtolower($statusValue) === 'perlu restock';
                $searchParts = [$titleValue, $subtitleValue];
                foreach ($mobileItemRows as $itemRow) {
                    $searchParts[] = (string) ($itemRow[$kolomIndex['Kode Barang'] ?? -1] ?? '');
                    $searchParts[] = (string) ($itemRow[$kolomIndex['Nama Barang'] ?? -1] ?? '');
                }
                $rowPayload = [
                    'title' => $titleValue,
                    'subtitle' => $subtitleValue,
                    'badge' => $isReceiptReport ? null : ($mobileConfig['badge'] ? $statusValue : null),
                    'isRestock' => $isRestock,
                    'fields' => $detailFields,
                    'items' => $detailItems,
                    'itemsTitle' => $isReceiptReport
                        ? 'Barang dalam penerimaan'
                        : ($isExpenseReport
                            ? 'Barang dalam pengeluaran'
                            : null),
                ];
                $searchText = mb_strtolower(implode(' ', array_filter($searchParts)));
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
                    @foreach ($mobileMetrics as $metric)
                        <div class="laporan-mobile-metric">
                            <dt>{{ $metric['label'] }}</dt>
                            <dd>{{ $metric['value'] }}</dd>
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
                <strong>
                    {{ $isReceiptReport ? 'Tidak ada penerimaan yang cocok' : ($isExpenseReport ? 'Tidak ada pengeluaran yang cocok' : 'Tidak ada barang yang cocok') }}
                </strong>
                <p>Tidak ditemukan hasil untuk "<span x-text="previewSearch"></span>" di pratinjau tanggal ini.</p>
                <button type="button" class="btn btn-outline laporan-empty-btn" @click="resetPreviewSearch()">
                    Reset pencarian
                </button>
            </div>
        @endif
    </div>

    <div class="laporan-sheet-status">
        <span>
            @if ($isReceiptReport)
                {{ number_format(count($mobileGroups), 0, ',', '.') }} penerimaan
            @elseif ($isExpenseReport)
                {{ number_format(count($mobileGroups), 0, ',', '.') }} pengeluaran
            @else
                {{ number_format($jumlah_data, 0, ',', '.') }} baris data
            @endif
            · Tanggal {{ sprintf('%02d', $tanggal) }}
        </span>
        @if ($jumlah_data > $batas_preview)
            <span>Pratinjau {{ number_format($batas_preview, 0, ',', '.') }} baris pertama · File Excel memuat seluruh
                data</span>
        @endif
    </div>
</div>
