@extends('layouts.app')

@section('title', 'Master Supplier — Admin GU')

@section('content')
    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <header><p class="text-xs font-bold uppercase tracking-[.18em] text-[#145C54]">Master Data</p><h1 class="mt-2 text-2xl font-bold text-slate-900">Master Supplier</h1><p class="mt-1 text-sm text-slate-500">{{ $activeGudang->nama }} · Supplier yang aktif digunakan untuk PO supplier.</p></header>
        <form method="POST" action="{{ route('master.supplier.store') }}" class="grid gap-3 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200 sm:grid-cols-3 lg:grid-cols-6">
            @csrf
            <input name="kode" required placeholder="Kode" class="rounded-lg border-slate-300 text-sm">
            <input name="nama" required placeholder="Nama supplier" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <input name="kontak" placeholder="Kontak" class="rounded-lg border-slate-300 text-sm">
            <input name="telepon" placeholder="Telepon" class="rounded-lg border-slate-300 text-sm">
            <button class="rounded-lg bg-[#145C54] px-4 py-2 text-sm font-semibold text-white">Tambah Supplier</button>
        </form>
        <form method="GET" class="flex gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200"><input name="q" value="{{ request('q') }}" placeholder="Cari supplier..." class="flex-1 rounded-lg border-slate-300 text-sm"><button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white">Cari</button></form>
        <section class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200"><div class="overflow-x-auto"><table class="min-w-full text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Kode</th><th class="px-5 py-3">Nama</th><th class="px-5 py-3">Kontak</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">Aksi</th></tr></thead><tbody class="divide-y divide-slate-100">@forelse ($suppliers as $supplier)<tr><td class="px-5 py-3 font-semibold">{{ $supplier->kode }}</td><td class="px-5 py-3">{{ $supplier->nama }}</td><td class="px-5 py-3">{{ $supplier->kontak ?? '—' }} {{ $supplier->telepon ? '· '.$supplier->telepon : '' }}</td><td class="px-5 py-3">{{ $supplier->is_aktif ? 'Aktif' : 'Nonaktif' }}</td><td class="px-5 py-3"><form method="POST" action="{{ route('master.supplier.toggle', $supplier) }}">@csrf @method('PATCH')<button class="text-sm font-semibold text-[#145C54]">{{ $supplier->is_aktif ? 'Nonaktifkan' : 'Aktifkan' }}</button></form></td></tr>@empty<tr><td colspan="5" class="px-5 py-10 text-center text-slate-500">Belum ada supplier.</td></tr>@endforelse</tbody></table></div><div class="border-t border-slate-200 p-4">{{ $suppliers->links() }}</div></section>
    </div>
@endsection
