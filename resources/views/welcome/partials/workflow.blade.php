<section class="workflow-section" id="alur">
    <div class="workflow-panel">
        <div class="workflow-bg-media" aria-hidden="true">
            <img src="{{ asset('images/image.avif') }}" alt="" loading="lazy">
            <div class="workflow-bg-fade"></div>
        </div>

        <div class="workflow-heading">
            <div class="section-kicker">Alur Sistem</div>
            <h2>Alur Kerja SIGMA</h2>
        </div>

        <div class="stepper-tabs" role="tablist" aria-label="Langkah alur kerja SIGMA">
            <button type="button" class="stepper-tab is-active" data-step-tab="0" role="tab" aria-selected="true"
                aria-controls="workflow-step-1">
                <span>1</span>
            </button>
            <span class="stepper-line" aria-hidden="true"></span>
            <button type="button" class="stepper-tab" data-step-tab="1" role="tab" aria-selected="false"
                aria-controls="workflow-step-2">
                <span>2</span>
            </button>
            <span class="stepper-line" aria-hidden="true"></span>
            <button type="button" class="stepper-tab" data-step-tab="2" role="tab" aria-selected="false"
                aria-controls="workflow-step-3">
                <span>3</span>
            </button>
        </div>

        <div class="workflow-steps" data-workflow-steps>
            <article class="workflow-step is-active" id="workflow-step-1" data-step-panel="0">
                <span class="step-number" aria-hidden="true">1</span>
                <div class="step-icon" aria-hidden="true">
                    <svg viewBox="0 0 36 36">
                        <path d="M6 5h16v23H6zM10 11h8M10 16h8M10 21h5" />
                        <path d="m22 24 8-8 3 3-8 8-5 2zM25 18l3 3" />
                    </svg>
                </div>
                <h3>PO GU &amp; Persetujuan SVP</h3>
                <p>Admin GU atau Recording GU membuat PO ke Store maupun supplier, lalu ditinjau dan disetujui SVP
                    sebelum barang dipersiapkan dan dikirim.</p>
                <span class="step-connector" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round">
                        <path d="M4 12h15m-6-6 6 6-6 6" />
                    </svg>
                </span>
            </article>

            <article class="workflow-step" id="workflow-step-2" data-step-panel="1">
                <span class="step-number" aria-hidden="true">2</span>
                <div class="step-icon" aria-hidden="true">
                    <svg viewBox="0 0 36 36">
                        <path d="M29 13a12 12 0 0 0-21-5L5 11" />
                        <path d="M5 5v6h6M7 23a12 12 0 0 0 21 5l3-3" />
                        <path d="M31 30v-6h-6" />
                    </svg>
                </div>
                <h3>Pencatatan Multi-Recording</h3>
                <p>Setiap Recording mencatat pengeluaran lapangan (BPB) dan pemeriksaan fisik sesuai cakupannya
                    tanpa mengubah saldo stok.</p>
                <span class="step-connector" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round">
                        <path d="M4 12h15m-6-6 6 6-6 6" />
                    </svg>
                </span>
            </article>

            <article class="workflow-step" id="workflow-step-3" data-step-panel="2">
                <span class="step-number" aria-hidden="true">3</span>
                <div class="step-icon" aria-hidden="true">
                    <svg viewBox="0 0 36 36">
                        <path d="M18 3 30 8v9c0 8-5 13-12 16C11 30 6 25 6 17V8z" />
                        <path d="m12 18 4 4 8-9" />
                    </svg>
                </div>
                <h3>Rekonsiliasi &amp; Posting HPP</h3>
                <p>Admin GU merekonsiliasi catatan Recording dengan kertas BPB, melengkapi harga/faktur, lalu
                    mem-posting stok &amp; HPP harian.</p>
            </article>
        </div>

        <div class="stepper-nav">
            <button type="button" class="button button-secondary" data-step-prev disabled>Sebelumnya</button>
            <button type="button" class="button button-primary" data-step-next>Berikutnya</button>
        </div>
    </div>
</section>
