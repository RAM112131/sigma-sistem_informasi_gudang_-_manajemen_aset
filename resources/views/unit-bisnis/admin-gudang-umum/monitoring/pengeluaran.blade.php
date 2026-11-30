@extends('layouts.app')

@section('title', $title.' — Admin GU')

@section('content')
    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <header><p class="text-xs font-bold uppercase tracking-[.18em] text-[#145C54]">Monitoring Gudang</p><h1 class="mt-2 text-2xl font-bold text-slate-900">{{ $title }}</h1><p class="mt-1 text-sm text-slate-500">{{ $description }}</p></header>
        @include('unit-bisnis.admin-gudang-umum.monitoring._filters')
        <section class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200"><div class="overflow-x-auto"><table class="min-w-full text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Nomor BPB</th><th class="px-5 py-3">Divisi/Pemakai</th><th class="px-5 py-3">Tanggal</th><th class="px-5 py-3">Petugas</th><th class="px-5 py-3">Status</th></tr></thead><tbody class="divide-y divide-slate-100">@forelse ($records as $record)<tr><td class="px-5 py-3 font-semibold">{{ $record->nomor_bpb }}</td><td class="px-5 py-3">{{ $record->bagian_peminta }}</td><td class="px-5 py-3">{{ $record->tanggal?->format('d/m/Y') }}</td><td class="px-5 py-3">{{ $record->pencatat?->name ?? '—' }}</td><td class="px-5 py-3">{{ str_replace('_', ' ', ucfirst($record->status_verifikasi)) }}</td></tr>@empty<tr><td colspan="5" class="px-5 py-10 text-center text-slate-500">Belum ada data pengeluaran.</td></tr>@endforelse</tbody></table></div><div class="border-t border-slate-200 p-4">{{ $records->links() }}</div></section>
    </div>
@endsection
