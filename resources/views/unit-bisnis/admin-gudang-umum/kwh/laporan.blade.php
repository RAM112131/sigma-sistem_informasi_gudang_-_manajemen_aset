@extends('layouts.app')

@section('title', 'Laporan KWH — Admin GU')

@section('content')
    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <header class="flex items-end justify-between"><div><p class="text-xs font-bold uppercase tracking-[.18em] text-[#145C54]">Utilitas</p><h1 class="mt-2 text-2xl font-bold text-slate-900">Laporan KWH</h1><p class="mt-1 text-sm text-slate-500">{{ $activeGudang->nama }}</p></div><a href="{{ route('unit-bisnis.admin-gu.kwh.index') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700">Pencatatan KWH</a></header>
        <form method="GET" class="flex gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200"><input type="month" name="bulan" value="{{ request('bulan', now()->format('Y-m')) }}" class="rounded-lg border-slate-300 text-sm"><button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white">Tampilkan</button></form>
        <section class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200"><div class="overflow-x-auto"><table class="min-w-full text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Tanggal</th><th class="px-5 py-3">LWBP</th><th class="px-5 py-3">WBP</th><th class="px-5 py-3">Total Biaya</th></tr></thead><tbody class="divide-y divide-slate-100">@forelse ($records as $record)<tr><td class="px-5 py-3">{{ $record->tanggal?->format('d/m/Y') }}</td><td class="px-5 py-3">{{ $record->selisih_lwbp }}</td><td class="px-5 py-3">{{ $record->selisih_wbp }}</td><td class="px-5 py-3 font-semibold">Rp {{ number_format((float) $record->total_biaya, 0, ',', '.') }}</td></tr>@empty<tr><td colspan="4" class="px-5 py-10 text-center text-slate-500">Belum ada data pada periode ini.</td></tr>@endforelse</tbody></table></div><div class="border-t border-slate-200 p-4">{{ $records->links() }}</div></section>
    </div>
@endsection
