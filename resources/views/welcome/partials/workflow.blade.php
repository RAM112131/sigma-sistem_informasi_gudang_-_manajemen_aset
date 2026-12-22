@php
    $steps = [
        [
            'judul' => 'Master Data & Akses Unit',
            'deskripsi' =>
                'Kelola master barang global, kategori, satuan, supplier, dan penerima, lalu aktifkan akses serta minimum stok per unit bisnis.',
            'ikon' => 'database',
        ],
        [
            'judul' => 'Kebutuhan & Referensi Pengadaan',
            'deskripsi' =>
                'Pantau stok minimum dan susun laporan kebutuhan untuk pengajuan PR/PO di sistem perusahaan; simpan nomor referensinya tanpa mengubah stok.',
            'ikon' => 'document',
        ],
        [
            'judul' => 'Penerimaan Aktual & Posting Masuk',
            'deskripsi' =>
                'Periksa fisik barang datang dari supplier atau pengiriman Store, catat dokumen penerimaan aktual, lalu posting untuk menambah saldo satu kali.',
            'ikon' => 'truck-in',
        ],
        [
            'judul' => 'Pengeluaran & Pengembalian Barang',
            'deskripsi' =>
                'Serahkan barang ke divisi/area, karyawan, atau unit lain, lalu catat bukti pengeluaran dan pengembalian sisa dalam satu entri sistem.',
            'ikon' => 'truck-out',
        ],
        [
            'judul' => 'Kalkulasi HPP & Stok Opname',
            'deskripsi' =>
                'Jalankan kalkulasi stok dan HPP harian, catat hasil hitung fisik untuk meninjau selisih, serta sesuaikan saldo hanya dengan izin khusus.',
            'ikon' => 'scale',
        ],
        [
            'judul' => 'Penutupan Periode & Laporan',
            'deskripsi' =>
                'Tinjau kelengkapan transaksi dan saldo harian, tutup periode agar terkunci dari perubahan mundur, lalu sajikan rekap dan ekspor laporan.',
            'ikon' => 'shield',
        ],
    ];
@endphp

<section class="workflow-section" id="alur">
    <div class="workflow-panel">
        <div class="workflow-bg-media" aria-hidden="true">
            <img src="{{ asset('images/image.avif') }}" alt="" loading="lazy" decoding="async">
            <div class="workflow-bg-fade"></div>
        </div>

        <div class="workflow-heading">
            <div class="section-kicker">Alur Sistem</div>
            <h2>Alur Kerja SIGMA</h2>
        </div>

        <div class="stepper-tabs" role="tablist" aria-label="Langkah alur kerja SIGMA">
            @foreach ($steps as $index => $step)
                <button type="button" class="stepper-tab {{ $index === 0 ? 'is-active' : '' }}"
                    data-step-tab="{{ $index }}" role="tab"
                    aria-selected="{{ $index === 0 ? 'true' : 'false' }}"
                    aria-controls="workflow-step-{{ $index + 1 }}"
                    aria-label="Langkah {{ $index + 1 }}: {{ $step['judul'] }}">
                    <span>{{ $index + 1 }}</span>
                </button>
                @if (!$loop->last)
                    <span class="stepper-line" aria-hidden="true"></span>
                @endif
            @endforeach
        </div>

        <div class="workflow-steps" data-workflow-steps>
            @foreach ($steps as $index => $step)
                <article class="workflow-step {{ $index === 0 ? 'is-active' : '' }}"
                    id="workflow-step-{{ $index + 1 }}" data-step-panel="{{ $index }}">
                    <span class="step-number" aria-hidden="true">{{ $index + 1 }}</span>
                    <div class="step-icon" aria-hidden="true">
                        <svg viewBox="0 0 36 36">
                            @switch($step['ikon'])
                                @case('database')
                                    <ellipse cx="18" cy="8" rx="12" ry="4.5" />
                                    <path
                                        d="M6 8v20c0 2.5 24 2.5 24 0V8M6 15c0 2.5 24 2.5 24 0M6 22c0 2.5 24 2.5 24 0" />
                                @break

                                @case('document')
                                    <path d="M8 5h14l6 6v20H8zM22 5v6h6M12 16h12M12 22h8" />
                                @break

                                @case('truck-in')
                                    <path d="M4 10h18v16H4zM22 15h6l4 5v6H22z" />
                                    <circle cx="10" cy="28" r="3" />
                                    <circle cx="27" cy="28" r="3" />
                                @break

                                @case('truck-out')
                                    <path d="m18 4 12 7v14l-12 7-12-7V11l12-7Z" />
                                    <path d="m6 11 12 7 12-7M18 18v14" />
                                @break

                                @case('scale')
                                    <path d="M29 13a12 12 0 0 0-21-5L5 11" />
                                    <path d="M5 5v6h6M7 23a12 12 0 0 0 21 5l3-3" />
                                    <path d="M31 30v-6h-6" />
                                @break

                                @default
                                    <path d="M18 3 30 8v9c0 8-5 13-12 16C11 30 6 25 6 17V8z" />
                                    <path d="m12 18 4 4 8-9" />
                            @endswitch
                        </svg>
                    </div>
                    <h3>{{ $step['judul'] }}</h3>
                    <p>{{ $step['deskripsi'] }}</p>
                    @if ($index % 3 !== 2 && !$loop->last)
                        <span class="step-connector" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round">
                                <path d="M4 12h15m-6-6 6 6-6 6" />
                            </svg>
                        </span>
                    @endif
                </article>
            @endforeach
        </div>

        <div class="stepper-nav">
            <button type="button" class="button button-secondary" data-step-prev disabled>Sebelumnya</button>
            <button type="button" class="button button-primary" data-step-next>Berikutnya</button>
        </div>
    </div>
</section>
