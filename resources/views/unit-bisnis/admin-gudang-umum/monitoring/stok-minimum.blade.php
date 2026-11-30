@extends('layouts.app')

@section('title', $title.' — Admin GU')

@section('content')
    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <header><p class="text-xs font-bold uppercase tracking-[.18em] text-[#145C54]">Monitoring Gudang</p><h1 class="mt-2 text-2xl font-bold text-slate-900">{{ $title }}</h1><p class="mt-1 text-sm text-slate-500">{{ $description }}</p></header>
        @include('unit-bisnis.admin-gudang-umum.monitoring._filters')
        <section class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200"><div class="overflow-x-auto"><table class="min-w-full text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Barang</th><th class="px-5 py-3">Stok Aktual</th><th class="px-5 py-3">Minimum</th><th class="px-5 py-3">Selisih</th><th class="px-5 py-3">Status</th></tr></thead><tbody class="divide-y divide-slate-100">@forelse ($records as $row)<tr><td class="px-5 py-3"><strong>{{ $row['barang']->nama }}</strong><small class="block text-slate-500">{{ $row['barang']->kode }}</small></td><td class="px-5 py-3">{{ $row['stok_aktual'] }}</td><td class="px-5 py-3">{{ $row['barang']->minimum_stok }}</td><td class="px-5 py-3">{{ $row['selisih'] }}</td><td class="px-5 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $row['status'] === 'kritis' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700' }}">{{ ucfirst($row['status']) }}</span></td></tr>@empty<tr><td colspan="5" class="px-5 py-10 text-center text-slate-500">Tidak ada barang di bawah stok minimum.</td></tr>@endforelse</tbody></table></div></section>
    </div>
@endsection
