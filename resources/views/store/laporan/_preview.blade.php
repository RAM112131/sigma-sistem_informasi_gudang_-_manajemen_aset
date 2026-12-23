<div data-laporan-preview class="laporan-preview">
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
        <nav class="laporan-sheet-tabs" aria-label="Pilih tanggal laporan">
            @for ($hari = 1; $hari <= $jumlahHari; $hari++)
                <a href="{{ route('store.laporan.export.preview', ['jenis' => $jenis, 'periode' => $periode, 'tanggal' => $hari, 'hanya_perlu_restock' => $hanyaPerluRestock ? 1 : null]) }}"
                    data-review-tanggal="{{ $hari }}"
                    class="laporan-sheet-tab{{ $hari === $tanggal ? ' is-active' : '' }}"
                    @if ($hari === $tanggal) aria-current="page" @endif>{{ sprintf('%02d', $hari) }}</a>
            @endfor
        </nav>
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
                    'Saldo' => 'Saldo',
                    'Satuan' => 'Satuan',
                    'Total harga' => 'Total Harga',
                ],
                'badge' => 'Status',
            ],
        };
        $mobilePrimaryHeadings = array_values(
            array_unique(
                array_merge(
                    ['Nama Barang'],
                    $mobileConfig['subtitle'],
                    array_keys($mobileConfig['metrics']),
                    $mobileConfig['badge'] ? [$mobileConfig['badge']] : [],
                ),
            ),
        );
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

    <div class="laporan-mobile-list">
        @forelse($baris as $barisLaporan)
            @php
                $statusValue = $mobileConfig['badge']
                    ? (string) ($barisLaporan[$kolomIndex[$mobileConfig['badge']] ?? -1] ?? '')
                    : '';
                $isRestock = $jenis === 'persediaan' && strtolower($statusValue) === 'perlu restock';
            @endphp
            <article class="laporan-mobile-card">
                <div class="laporan-mobile-card-head">
                    <div class="laporan-mobile-card-copy">
                        <h3 class="laporan-mobile-card-title">
                            {{ $barisLaporan[$kolomIndex['Nama Barang'] ?? 0] ?? '-' }}
                        </h3>
                        <span class="laporan-mobile-card-sub">
                            @foreach ($mobileConfig['subtitle'] as $heading)
                                @if (!$loop->first)
                                    ·
                                @endif
                                {{ $barisLaporan[$kolomIndex[$heading] ?? -1] ?? '-' }}
                            @endforeach
                        </span>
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

                <details class="laporan-mobile-detail">
                    <summary>Detail</summary>
                    <dl class="laporan-mobile-detail-grid">
                        @foreach ($kolom as $index => $heading)
                            @if (in_array($heading, $mobilePrimaryHeadings, true))
                                @continue
                            @endif
                            <div class="laporan-mobile-detail-row">
                                <dt>{{ $heading }}</dt>
                                <dd>{{ $barisLaporan[$index] ?? '-' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </details>
            </article>
        @empty
            <p class="laporan-mobile-empty">Tidak ada data laporan untuk tanggal ini.</p>
        @endforelse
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
