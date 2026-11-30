@extends('layouts.app')

@section('title', 'Detail PO — Admin GU')

@section('content')
    <div class="mx-auto max-w-5xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <header class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200"><p class="text-xs font-bold uppercase tracking-[.18em] text-[#145C54]">Detail Purchase Order</p><h1 class="mt-2 text-2xl font-bold text-slate-900">{{ $order->nomor_po }}</h1><p class="mt-1 text-sm text-slate-500">{{ $order->supplier?->nama }} · {{ $order->tanggal?->format('d F Y') }}</p></header>
        <section class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200"><div class="overflow-x-auto"><table class="min-w-full text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Barang</th><th class="px-5 py-3">Qty</th><th class="px-5 py-3">Harga</th><th class="px-5 py-3">Subtotal</th></tr></thead><tbody class="divide-y divide-slate-100">@foreach ($order->details as $detail)<tr><td class="px-5 py-3"><strong>{{ $detail->nama_barang }}</strong><small class="block text-slate-500">{{ $detail->kode_barang }}</small></td><td class="px-5 py-3">{{ $detail->qty }} {{ $detail->satuan }}</td><td class="px-5 py-3">Rp {{ number_format((float) $detail->harga_satuan, 0, ',', '.') }}</td><td class="px-5 py-3">Rp {{ number_format((float) $detail->subtotal, 0, ',', '.') }}</td></tr>@endforeach</tbody></table></div><div class="flex justify-end border-t border-slate-200 p-5"><strong>Total: Rp {{ number_format((float) $order->details->sum('subtotal'), 0, ',', '.') }}</strong></div></section>
        <a href="{{ route('unit-bisnis.admin-gu.po.index') }}" class="inline-flex rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700">Kembali ke Daftar PO</a>
    </div>
@endsection
