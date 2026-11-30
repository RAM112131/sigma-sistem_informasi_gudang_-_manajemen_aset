@extends('layouts.app')

@section('title', 'Pencatatan KWH — Admin GU')

@section('content')
    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"><div><p class="text-xs font-bold uppercase tracking-[.18em] text-[#145C54]">Utilitas</p><h1 class="mt-2 text-2xl font-bold text-slate-900">Pencatatan KWH</h1><p class="mt-1 text-sm text-slate-500">{{ $activeGudang->nama }} · Meter dicatat satu kali per tanggal.</p></div><a href="{{ route('unit-bisnis.admin-gu.kwh.laporan') }}" class="rounded-lg border border-[#145C54] px-4 py-2.5 text-sm font-semibold text-[#145C54]">Laporan KWH</a></header>
        <form method="POST" action="{{ route('unit-bisnis.admin-gu.kwh.store') }}" class="grid gap-4 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200 sm:grid-cols-2 lg:grid-cols-4">@csrf
            <label class="text-sm font-semibold text-slate-700">Tanggal<input name="tanggal" type="date" required max="{{ today()->toDateString() }}" value="{{ old('tanggal', today()->toDateString()) }}" class="mt-2 w-full rounded-lg border-slate-300 text-sm"></label>
            <label class="text-sm font-semibold text-slate-700">Meter LWBP<input name="lwbp_meter" type="number" step="0.01" min="0" required class="mt-2 w-full rounded-lg border-slate-300 text-sm"></label>
            <label class="text-sm font-semibold text-slate-700">Meter WBP<input name="wbp_meter" type="number" step="0.01" min="0" required class="mt-2 w-full rounded-lg border-slate-300 text-sm"></label>
            <label class="text-sm font-semibold text-slate-700">CT Factor<input name="ct_factor" type="number" step="0.01" min="0.01" value="60" required class="mt-2 w-full rounded-lg border-slate-300 text-sm"></label>
            <label class="text-sm font-semibold text-slate-700">Tarif LWBP<input name="tarif_lwbp" type="number" step="0.01" min="0" value="972" required class="mt-2 w-full rounded-lg border-slate-300 text-sm"></label>
            <label class="text-sm font-semibold text-slate-700">Tarif WBP<input name="tarif_wbp" type="number" step="0.01" min="0" value="1458" required class="mt-2 w-full rounded-lg border-slate-300 text-sm"></label>
            <label class="text-sm font-semibold text-slate-700 sm:col-span-2">Keterangan<textarea name="keterangan" rows="2" class="mt-2 w-full rounded-lg border-slate-300 text-sm"></textarea></label>
            <div class="flex items-end"><button class="w-full rounded-lg bg-[#145C54] px-4 py-2.5 text-sm font-semibold text-white">Simpan Pencatatan</button></div>
        </form>
        <section class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200"><div class="overflow-x-auto"><table class="min-w-full text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Tanggal</th><th class="px-5 py-3">Selisih LWBP</th><th class="px-5 py-3">Selisih WBP</th><th class="px-5 py-3">Total Biaya</th><th class="px-5 py-3">Pencatat</th></tr></thead><tbody class="divide-y divide-slate-100">@forelse ($records as $record)<tr><td class="px-5 py-3 font-semibold">{{ $record->tanggal?->format('d/m/Y') }}</td><td class="px-5 py-3">{{ $record->selisih_lwbp }}</td><td class="px-5 py-3">{{ $record->selisih_wbp }}</td><td class="px-5 py-3">Rp {{ number_format((float) $record->total_biaya, 0, ',', '.') }}</td><td class="px-5 py-3">{{ $record->pencatat?->name ?? '—' }}</td></tr>@empty<tr><td colspan="5" class="px-5 py-10 text-center text-slate-500">Belum ada pencatatan KWH.</td></tr>@endforelse</tbody></table></div><div class="border-t border-slate-200 p-4">{{ $records->links() }}</div></section>
    </div>
@endsection
