@extends('layouts.app')

@section('title', 'Purchase Order — Admin GU')

@section('content')
    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <header class="flex flex-col gap-4 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[.18em] text-[#145C54]">Purchase Order</p>
                <h1 class="mt-2 text-2xl font-bold text-slate-900">Daftar Purchase Order</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $activeGudang->nama }} · PO supplier dan permintaan ke Store.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('unit-bisnis.admin-gu.po.supplier.create') }}" class="rounded-lg bg-[#145C54] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#0f4740]">Buat PO Supplier</a>
                <a href="{{ route('unit-bisnis.admin-gu.po.store.create') }}" class="rounded-lg border border-[#145C54] px-4 py-2.5 text-sm font-semibold text-[#145C54] hover:bg-[#145C54]/5">Buat PO ke Store</a>
            </div>
        </header>

        <form method="GET" class="grid gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:grid-cols-4">
            <input name="q" value="{{ $search }}" placeholder="Cari nomor PO atau supplier" class="rounded-lg border-slate-300 text-sm">
            <select name="jenis" class="rounded-lg border-slate-300 text-sm">
                @foreach (['semua' => 'Semua jenis', 'supplier' => 'PO Supplier', 'store' => 'PO ke Store'] as $key => $label)
                    <option value="{{ $key }}" @selected($jenis === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                @foreach (['semua' => 'Semua status', 'menunggu_approval' => 'Menunggu Approval', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak', 'selesai' => 'Selesai'] as $key => $label)
                    <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white">Terapkan Filter</button>
        </form>

        <section class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
            <div class="border-b border-slate-200 px-5 py-4">
                <h2 class="font-semibold text-slate-900">PO Supplier</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr><th class="px-5 py-3">Nomor</th><th class="px-5 py-3">Supplier</th><th class="px-5 py-3">Tanggal</th><th class="px-5 py-3">Status</th><th class="px-5 py-3"></th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($orders as $order)
                            <tr>
                                <td class="px-5 py-3 font-semibold text-slate-900">{{ $order->nomor_po }}</td>
                                <td class="px-5 py-3">{{ $order->supplier?->nama ?? '—' }}</td>
                                <td class="px-5 py-3">{{ $order->tanggal?->format('d/m/Y') }}</td>
                                <td class="px-5 py-3"><span class="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700">{{ str_replace('_', ' ', ucfirst($order->status)) }}</span></td>
                                <td class="px-5 py-3 text-right"><a class="font-semibold text-[#145C54] hover:underline" href="{{ route('unit-bisnis.admin-gu.po.show', $order) }}">Detail</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-5 py-10 text-center text-slate-500">Belum ada PO supplier.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="border-t border-slate-200 px-5 py-3">{{ $orders->links() }}</div>
        </section>

        <section class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
            <div class="border-b border-slate-200 px-5 py-4">
                <h2 class="font-semibold text-slate-900">PO ke Store / Permintaan Barang</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr><th class="px-5 py-3">Nomor PR</th><th class="px-5 py-3">Item</th><th class="px-5 py-3">Tanggal</th><th class="px-5 py-3">Status</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($storeRequests as $request)
                            <tr><td class="px-5 py-3 font-semibold">{{ $request->nomor_pr }}</td><td class="px-5 py-3">{{ $request->details_count }} item</td><td class="px-5 py-3">{{ $request->created_at?->format('d/m/Y H:i') }}</td><td class="px-5 py-3">{{ ucfirst($request->status) }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="px-5 py-10 text-center text-slate-500">Belum ada permintaan ke Store.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="border-t border-slate-200 px-5 py-3">{{ $storeRequests->links() }}</div>
        </section>
    </div>
@endsection
