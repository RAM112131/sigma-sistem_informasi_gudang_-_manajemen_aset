@extends('layouts.app')

@section('title', 'Buat PO Supplier — Admin GU')

@section('content')
    <div class="mx-auto max-w-5xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <header><p class="text-xs font-bold uppercase tracking-[.18em] text-[#145C54]">Purchase Order</p><h1 class="mt-2 text-2xl font-bold text-slate-900">Buat PO Supplier</h1><p class="mt-1 text-sm text-slate-500">PO akan tersimpan sebagai menunggu approval. Penerimaan fisik tetap dilakukan Recording.</p></header>
        <form method="POST" action="{{ route('unit-bisnis.admin-gu.po.supplier.store') }}" class="space-y-6 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="text-sm font-semibold text-slate-700">Supplier<select name="supplier_id" required class="mt-2 w-full rounded-lg border-slate-300 text-sm"><option value="">Pilih supplier</option>@foreach ($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected(old('supplier_id') == $supplier->id)>{{ $supplier->kode }} — {{ $supplier->nama }}</option>@endforeach</select></label>
                <label class="text-sm font-semibold text-slate-700">Tanggal<input type="date" name="tanggal" value="{{ old('tanggal', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required class="mt-2 w-full rounded-lg border-slate-300 text-sm"></label>
            </div>
            <label class="block text-sm font-semibold text-slate-700">Catatan<textarea name="catatan" rows="3" class="mt-2 w-full rounded-lg border-slate-300 text-sm">{{ old('catatan') }}</textarea></label>
            <div class="overflow-x-auto rounded-xl border border-slate-200">
                <table class="min-w-full text-sm"><thead class="bg-slate-50 text-left text-xs uppercase text-slate-500"><tr><th class="px-3 py-3">Barang</th><th class="px-3 py-3">Qty</th><th class="px-3 py-3">Harga Satuan</th></tr></thead><tbody class="divide-y divide-slate-100">
                    @foreach ($barangs as $index => $barang)
                        <tr><td class="px-3 py-3"><label class="flex items-center gap-3"><input type="checkbox" name="items[{{ $index }}][barang_id]" value="{{ $barang->id }}" class="rounded border-slate-300"><span>{{ $barang->kode }} — {{ $barang->nama }} <small class="block text-slate-400">{{ $barang->satuan?->nama ?? 'unit' }}</small></span></label></td><td class="px-3 py-3"><input name="items[{{ $index }}][qty]" type="number" min="0.001" step="0.001" class="w-28 rounded-lg border-slate-300 text-sm"></td><td class="px-3 py-3"><input name="items[{{ $index }}][harga_satuan]" type="number" min="0" step="0.01" value="{{ $barang->harga_satuan }}" class="w-36 rounded-lg border-slate-300 text-sm"></td></tr>
                    @endforeach
                </tbody></table>
            </div>
            @error('items')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            <div class="flex justify-end gap-3"><a href="{{ route('unit-bisnis.admin-gu.po.index') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700">Batal</a><button class="rounded-lg bg-[#145C54] px-4 py-2.5 text-sm font-semibold text-white">Simpan PO</button></div>
        </form>
    </div>
@endsection
