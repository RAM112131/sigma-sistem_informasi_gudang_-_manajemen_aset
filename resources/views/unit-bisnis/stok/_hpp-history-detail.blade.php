<details class="hpp-daily-detail">
    <summary>Jejak kalkulasi</summary>
    <div class="hpp-daily-detail-content">
        <p class="hpp-daily-method">
            Metode workbook GU: total Qty Real harian dikalikan Cost dari baris penerimaan cocok pertama
            (VLOOKUP), lalu dibagi dengan qty tersedia.
        </p>

        @if ($history->has_multi_cost_warning)
            <p class="hpp-daily-detail-warning" role="note">
                Harga penerimaan berbeda dalam satu hari. HPP mengikuti Cost baris pertama sesuai rumus Excel.
            </p>
        @endif

        <dl>
            <div>
                <dt>Status tanggal</dt>
                <dd>
                    @if ($history->is_carry_forward)
                        Saldo dibawa dari {{ $history->tanggal_efektif->translatedFormat('d F Y') }}
                    @else
                        Dihitung pada tanggal yang dipilih
                    @endif
                </dd>
            </div>
            <div>
                <dt>Cost VLOOKUP</dt>
                <dd>
                    @if ($history->cost_vlookup !== null)
                        Rp {{ $formatMoney($history->cost_vlookup, 4) }}
                    @else
                        Tidak ada penerimaan pada tanggal kalkulasi
                    @endif
                </dd>
            </div>
            <div>
                <dt>Sumber Cost</dt>
                <dd>
                    @if ($history->costSourceDetail)
                        {{ $history->costSourceDetail->penerimaan?->nomor_penerimaan ?? 'Penerimaan #' . $history->costSourceDetail->penerimaan_id }}
                        @if ($history->costSourceDetail->source_sheet || $history->costSourceDetail->source_row_number)
                            · Sumber
                            {{ $history->costSourceDetail->source_sheet ?? 'web' }}
                            @if ($history->costSourceDetail->source_row_number)
                                baris {{ $history->costSourceDetail->source_row_number }}
                            @endif
                        @endif
                    @else
                        —
                    @endif
                </dd>
            </div>
            <div>
                <dt>Versi</dt>
                <dd>v{{ $history->versi_kalkulasi }}</dd>
            </div>
            <div>
                <dt>Dihitung</dt>
                <dd>{{ $history->calculated_at?->translatedFormat('d F Y, H:i') ?? 'Waktu tidak tercatat' }}</dd>
            </div>
            <div>
                <dt>Oleh</dt>
                <dd>{{ $history->calculatedBy?->name ?? 'Sistem / pengguna tidak tercatat' }}</dd>
            </div>
        </dl>

        @php
            $koreksiBreakdown = $history->getAttribute('koreksi_breakdown') ?? [];
            $koreksiLabels = [
                'penyesuaian_opname' => 'Opname',
                'retur' => 'Retur',
                'reversal' => 'Reversal',
            ];
        @endphp
        @if ($koreksiBreakdown !== [])
            <div class="hpp-daily-detail-breakdown">
                <strong>Rincian Koreksi</strong>
                <dl>
                    @foreach ($koreksiBreakdown as $jenis => $totals)
                        <div>
                            <dt>{{ $koreksiLabels[$jenis] ?? ucfirst(str_replace('_', ' ', $jenis)) }}</dt>
                            <dd>
                                Qty {{ rtrim(rtrim(number_format((float) $totals['qty'], 4, ',', '.'), '0'), ',') }}
                                · Rp {{ $formatMoney($totals['nilai']) }}
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        @endif

        @if ($canRecalculate)
            <form class="hpp-daily-recalculate-form" action="{{ route('unit-bisnis.stok.hpp-harian.recalculate') }}"
                method="POST">
                @csrf
                <input type="hidden" name="barang_id" value="{{ $history->barang_id }}">
                <input type="hidden" name="tanggal" value="{{ $history->source_history_date }}">
                <input type="hidden" name="tanggal_tampilan" value="{{ $tanggal }}">
                <p>Hitung ulang dari tanggal sumber ini dan perbarui tanggal setelahnya yang terdampak. Periode tertutup
                    tidak dapat dihitung ulang.</p>
                <button class="btn btn-secondary" type="submit">Hitung ulang HPP</button>
            </form>
        @endif
    </div>
</details>
