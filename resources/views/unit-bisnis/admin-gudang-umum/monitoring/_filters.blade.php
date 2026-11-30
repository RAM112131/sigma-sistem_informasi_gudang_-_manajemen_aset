<form method="GET" class="grid gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:grid-cols-5">
    <input name="q" value="{{ request('q') }}" placeholder="Cari nomor, barang, atau divisi" class="rounded-lg border-slate-300 text-sm">
    <input type="date" name="tanggal_mulai" value="{{ request('tanggal_mulai') }}" class="rounded-lg border-slate-300 text-sm" aria-label="Tanggal mulai">
    <input type="date" name="tanggal_selesai" value="{{ request('tanggal_selesai') }}" class="rounded-lg border-slate-300 text-sm" aria-label="Tanggal selesai">
    <select name="status" class="rounded-lg border-slate-300 text-sm"><option value="">Semua status</option><option value="menunggu_verifikasi">Menunggu Verifikasi</option><option value="terverifikasi">Terverifikasi</option><option value="dikirim">Dikirim</option><option value="diterima">Diterima</option></select>
    <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white">Filter</button>
</form>
