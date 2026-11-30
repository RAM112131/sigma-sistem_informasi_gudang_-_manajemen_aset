@extends('layouts.app')

@section('title', $title.' — Admin GU')

@section('content')
    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <header><p class="text-xs font-bold uppercase tracking-[.18em] text-[#145C54]">Monitoring Gudang</p><h1 class="mt-2 text-2xl font-bold text-slate-900">{{ $title }}</h1><p class="mt-1 text-sm text-slate-500">{{ $description }}</p></header>
        @include('unit-bisnis.admin-gudang-umum.monitoring._filters')
        <section class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200"><div class="overflow-x-auto"><table class="min-w-full text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Surat Jalan</th><th class="px-5 py-3">Barang</th><th class="px-5 py-3">Qty Dikirim</th><th class="px-5 py-3">Qty Diterima</th><th class="px-5 py-3">Status</th></tr></thead><tbody class="divide-y divide-slate-100">@forelse ($records as $record)<tr><td class="px-5 py-3 font-semibold">{{ $record->nomor_sj }}</td><td class="px-5 py-3">{{ $record->barang?->nama ?? '—' }}</td><td class="px-5 py-3">{{ $record->qty_dikirim }} {{ $record->barang?->satuan?->nama }}</td><td class="px-5 py-3">{{ $record->qty_diterima }} {{ $record->barang?->satuan?->nama }}</td><td class="px-5 py-3">{{ ucfirst($record->status) }}</td></tr>@empty<tr><td colspan="5" class="px-5 py-10 text-center text-slate-500">Belum ada pengiriman Store.</td></tr>@endforelse</tbody></table></div><div class="border-t border-slate-200 p-4">{{ $records->links() }}</div></section>
    </div>
@endsection
