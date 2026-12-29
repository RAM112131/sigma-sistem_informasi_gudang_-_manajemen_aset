<div class="hpp-audit-modal-backdrop" x-show="selectedHistory !== null" x-cloak
    @click.self="closeDetail()" role="dialog" aria-modal="true" aria-labelledby="hpp-detail-modal-title">
    <div class="hpp-audit-modal" @click.stop>
        <header class="hpp-audit-modal-header">
            <div class="min-w-0">
                <p class="hpp-audit-modal-eyebrow" x-text="selectedHistory?.kode || ''"></p>
                <h3 id="hpp-detail-modal-title" class="hpp-audit-modal-title"
                    x-text="selectedHistory?.nama || 'Detail HPP'"></h3>
                <p class="hpp-audit-modal-subtitle"
                    x-text="selectedHistory ? `${selectedHistory.kategori} · ${selectedHistory.status_label}` : ''"></p>
            </div>
            <button type="button" class="hpp-audit-modal-close" x-ref="detailCloseBtn" @click="closeDetail()"
                aria-label="Tutup detail">&times;</button>
        </header>

        <div class="hpp-audit-modal-body" x-show="selectedHistory !== null">
            <template x-if="selectedHistory?.multi_cost?.warning">
                <x-ui.alert type="warning" title="Beberapa harga beli dalam satu hari">
                    Terdapat lebih dari satu harga penerimaan pada tanggal ini. Perhitungan memakai rata-rata tertimbang
                    harian agar cocok dengan total dokumen penerimaan.
                </x-ui.alert>
            </template>

            <template x-if="selectedHistory?.has_stok_drift">
                <x-ui.alert type="danger" title="Selisih dengan saldo stok terkini">
                    <span
                        x-text="`Qty akhir HPP (${formatQty(selectedHistory.akhir.qty)}) berbeda dari saldo stok unit (${formatQty(selectedHistory.unit_stok_aktual)}). Jalankan hitung ulang jika diperlukan.`"></span>
                </x-ui.alert>
            </template>

            <div class="hpp-audit-flow-wrap">
                <table class="hpp-audit-flow-table">
                    <thead>
                        <tr>
                            <th>Komponen</th>
                            <th class="is-num">Qty</th>
                            <th class="is-num">Harga / HPP</th>
                            <th class="is-num">Nilai</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Saldo Awal</td>
                            <td class="is-num" x-text="formatQty(selectedHistory?.awal?.qty)"></td>
                            <td class="is-num" x-text="formatMoney(selectedHistory?.awal?.hpp, 2)"></td>
                            <td class="is-num" x-text="formatMoney(selectedHistory?.awal?.nilai)"></td>
                        </tr>
                        <tr>
                            <td>+ Masuk</td>
                            <td class="is-num" x-text="formatQty(selectedHistory?.masuk?.qty)"></td>
                            <td class="is-num" x-text="formatMoney(selectedHistory?.masuk?.harga_rata, 2)"></td>
                            <td class="is-num" x-text="formatMoney(selectedHistory?.masuk?.nilai)"></td>
                        </tr>
                        <template x-if="hasKoreksi(selectedHistory)">
                            <tr>
                                <td>± Koreksi / Retur</td>
                                <td class="is-num" x-text="formatQty(selectedHistory?.koreksi?.qty)"></td>
                                <td class="is-num">—</td>
                                <td class="is-num" x-text="formatMoney(selectedHistory?.koreksi?.nilai)"></td>
                            </tr>
                        </template>
                        <tr class="is-subtotal">
                            <td>= Tersedia</td>
                            <td class="is-num" x-text="formatQty(selectedHistory?.tersedia?.qty)"></td>
                            <td class="is-num" x-text="formatMoney(selectedHistory?.akhir?.hpp, 2)"></td>
                            <td class="is-num" x-text="formatMoney(selectedHistory?.tersedia?.nilai)"></td>
                        </tr>
                        <tr>
                            <td>- Keluar</td>
                            <td class="is-num" x-text="formatQty(selectedHistory?.keluar?.qty)"></td>
                            <td class="is-num" x-text="formatMoney(selectedHistory?.akhir?.hpp, 2)"></td>
                            <td class="is-num" x-text="formatMoney(selectedHistory?.keluar?.nilai)"></td>
                        </tr>
                        <tr class="is-total">
                            <td>= Saldo Akhir</td>
                            <td class="is-num" x-text="formatQty(selectedHistory?.akhir?.qty)"></td>
                            <td class="is-num hpp-audit-cell-strong" x-text="formatMoney(selectedHistory?.akhir?.hpp, 2)"></td>
                            <td class="is-num hpp-audit-cell-strong" x-text="formatMoney(selectedHistory?.akhir?.nilai)"></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <template x-if="selectedHistory?.koreksi?.rincian?.length">
                <section class="hpp-audit-modal-section">
                    <h4>Rincian Koreksi</h4>
                    <dl class="hpp-audit-detail-grid">
                        <template x-for="(item, idx) in selectedHistory.koreksi.rincian" :key="idx">
                            <div>
                                <dt x-text="item.label"></dt>
                                <dd x-text="`Qty ${formatQty(item.qty)} · ${formatMoney(item.nilai)}`"></dd>
                            </div>
                        </template>
                    </dl>
                </section>
            </template>

            <template x-if="hasOpname(selectedHistory)">
                <section class="hpp-audit-modal-section">
                    <h4>Stok Opname</h4>
                    <dl class="hpp-audit-detail-grid cols-3">
                        <div>
                            <dt>Qty Fisik</dt>
                            <dd x-text="formatQty(selectedHistory?.opname?.fisik)"></dd>
                        </div>
                        <div>
                            <dt>Selisih Qty</dt>
                            <dd x-text="formatQty(selectedHistory?.opname?.selisih_qty)"></dd>
                        </div>
                        <div>
                            <dt>Nilai Selisih</dt>
                            <dd x-text="formatMoney(selectedHistory?.opname?.nilai_selisih)"></dd>
                        </div>
                    </dl>
                    <p class="hpp-audit-modal-subtitle" x-show="selectedHistory?.opname?.nomor"
                        x-text="`Dokumen: ${selectedHistory?.opname?.nomor}`"></p>
                </section>
            </template>

            <template x-if="selectedHistory?.audit?.sumber_dokumen">
                <p class="hpp-audit-modal-subtitle"
                    x-text="`Referensi penerimaan: ${selectedHistory.audit.sumber_dokumen}`"></p>
            </template>
        </div>

        <footer class="hpp-audit-modal-footer">
            @if ($canRecalculate)
                <form action="{{ route('unit-bisnis.stok.hpp-harian.recalculate') }}" method="POST"
                    @submit="if (!confirm('Hitung ulang HPP untuk barang ini dari tanggal tersebut?')) $event.preventDefault()">
                    @csrf
                    <input type="hidden" name="barang_id" :value="selectedHistory?.barang_id">
                    <input type="hidden" name="tanggal" :value="selectedHistory?.tanggal_sumber">
                    <input type="hidden" name="tanggal_tampilan" :value="selectedHistory?.tanggal_tampilan">
                    <button type="submit" class="btn btn-outline btn-sm">
                        Hitung ulang HPP
                    </button>
                </form>
            @else
                <span></span>
            @endif
            <button type="button" class="btn btn-primary btn-sm" @click="closeDetail()">
                Tutup
            </button>
        </footer>
    </div>
</div>
