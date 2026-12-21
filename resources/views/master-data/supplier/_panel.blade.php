<section class="catalog-section" aria-label="Master data supplier">
    <x-search.filter-bar :action="route('master.barang.index')" target="#master-supplier-results" :search-value="$filters['search'] ?? ''"
        placeholder="Cari nama, kontak, telepon, email, atau alamat supplier..." aria-label="Cari dan filter supplier"
        :reset-url="route('master.barang.index', ['tab' => 'supplier'])" :hidden="['tab' => 'supplier']">
        <label for="supplier-status-filter" class="sr-only">Status</label>
        <select id="supplier-status-filter" name="status" data-filter-label="Status" aria-label="Status">
            <option value="">Semua status</option>
            <option value="1" @selected(($filters['status'] ?? '') === '1')>Aktif</option>
            <option value="0" @selected(($filters['status'] ?? '') === '0')>Nonaktif</option>
        </select>
    </x-search.filter-bar>

    <div id="master-supplier-results">
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID Supplier</th>
                        <th>Nama Supplier</th>
                        <th>Kontak</th>
                        <th>Telepon</th>
                        <th>Email</th>
                        <th>Alamat</th>
                        <th>Status</th>
                        @if ($canUpdateSupplier || $canDeleteSupplier)
                            <th>Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($suppliers as $supplier)
                        <tr>
                            <td>{{ $supplier->id_supplier }}</td>
                            <td><strong>{{ $supplier->nama }}</strong></td>
                            <td>{{ $supplier->kontak ?: '—' }}</td>
                            <td>{{ $supplier->telepon ?: '—' }}</td>
                            <td>{{ $supplier->email ?: '—' }}</td>
                            <td>{{ $supplier->alamat ?: '—' }}</td>
                            <td>
                                <span
                                    class="status-badge {{ $supplier->is_aktif ? 'status-active' : 'status-inactive' }}">
                                    {{ $supplier->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            @if ($canUpdateSupplier || $canDeleteSupplier)
                                <td>
                                    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                        @if ($canUpdateSupplier)
                                            <button type="button" class="btn btn-outline btn-sm"
                                                @click="modal = 'supplier-edit-{{ $supplier->id_supplier }}'">Edit</button>
                                            <form action="{{ route('master.supplier.toggle', $supplier) }}"
                                                method="POST" style="display:inline;">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="btn btn-outline btn-sm">
                                                    {{ $supplier->is_aktif ? 'Nonaktifkan' : 'Aktifkan' }}
                                                </button>
                                            </form>
                                        @endif
                                        @if ($canDeleteSupplier)
                                            <button type="button" class="btn btn-danger btn-sm"
                                                @click="deleteModal = true; deleteUrl = @js(route('master.supplier.destroy', $supplier)); deleteTarget = @js($supplier->nama)">Hapus</button>
                                        @endif
                                    </div>
                                </td>
                            @endif
                        </tr>

                        @if ($canUpdateSupplier)
                            <template x-teleport="body">
                                <div class="modal-backdrop master-barang-modal-scope"
                                    x-show="modal === 'supplier-edit-{{ $supplier->id_supplier }}'" x-cloak
                                    x-transition @click.self="modal = null">
                                    <section class="modal-card" role="dialog" aria-modal="true"
                                        aria-labelledby="edit-supplier-title-{{ $supplier->id_supplier }}"
                                        style="max-width: 540px; width: 100%;">
                                        <header class="modal-header">
                                            <h2 id="edit-supplier-title-{{ $supplier->id_supplier }}"
                                                class="modal-title">
                                                Edit
                                                Supplier</h2>
                                            <button type="button" class="modal-close" aria-label="Tutup dialog"
                                                @click="modal = null">&times;</button>
                                        </header>
                                        <form action="{{ route('master.supplier.update', $supplier) }}" method="POST">
                                            @csrf
                                            @method('PUT')
                                            <div class="modal-body">
                                                <div class="grid grid-cols-1 gap-x-4 md:grid-cols-2">
                                                    <div class="form-group md:col-span-2">
                                                        <label class="form-label"
                                                            for="edit-supplier-nama-{{ $supplier->id_supplier }}">Nama
                                                            Supplier <span aria-hidden="true">*</span></label>
                                                        <input id="edit-supplier-nama-{{ $supplier->id_supplier }}"
                                                            name="nama" class="form-control"
                                                            value="{{ $supplier->nama }}" maxlength="180" required>
                                                    </div>
                                                    <div class="form-group">
                                                        <label class="form-label"
                                                            for="edit-supplier-kontak-{{ $supplier->id_supplier }}">Kontak</label>
                                                        <input id="edit-supplier-kontak-{{ $supplier->id_supplier }}"
                                                            name="kontak" class="form-control"
                                                            value="{{ $supplier->kontak }}" maxlength="120">
                                                    </div>
                                                    <div class="form-group">
                                                        <label class="form-label"
                                                            for="edit-supplier-telepon-{{ $supplier->id_supplier }}">Telepon</label>
                                                        <input id="edit-supplier-telepon-{{ $supplier->id_supplier }}"
                                                            name="telepon" class="form-control"
                                                            value="{{ $supplier->telepon }}" maxlength="40">
                                                    </div>
                                                    <div class="form-group md:col-span-2">
                                                        <label class="form-label"
                                                            for="edit-supplier-email-{{ $supplier->id_supplier }}">Email</label>
                                                        <input id="edit-supplier-email-{{ $supplier->id_supplier }}"
                                                            type="email" name="email" class="form-control"
                                                            value="{{ $supplier->email }}" maxlength="150">
                                                    </div>
                                                    <div class="form-group md:col-span-2">
                                                        <label class="form-label"
                                                            for="edit-supplier-alamat-{{ $supplier->id_supplier }}">Alamat</label>
                                                        <textarea id="edit-supplier-alamat-{{ $supplier->id_supplier }}" name="alamat" class="form-control" rows="2"
                                                            maxlength="1000">{{ $supplier->alamat }}</textarea>
                                                    </div>
                                                </div>
                                            </div>
                                            <footer class="modal-footer">
                                                <button type="button" class="btn btn-outline"
                                                    @click="modal = null">Batal</button>
                                                <button type="submit" class="btn btn-primary">Simpan
                                                    Perubahan</button>
                                            </footer>
                                        </form>
                                    </section>
                                </div>
                            </template>
                        @endif
                    @empty
                        <tr>
                            <td colspan="{{ $canUpdateSupplier || $canDeleteSupplier ? 8 : 7 }}"
                                class="text-center text-slate-500">
                                Belum ada data supplier.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($suppliers->hasPages())
            <div class="mt-4">{{ $suppliers->links() }}</div>
        @endif
    </div>

    @if ($canCreateSupplier)
        <template x-teleport="body">
            <div class="modal-backdrop master-barang-modal-scope" x-show="modal === 'supplier-create'" x-cloak
                x-transition @click.self="modal = null">
                <section class="modal-card" role="dialog" aria-modal="true" aria-labelledby="create-supplier-title"
                    style="max-width: 540px; width: 100%;">
                    <header class="modal-header">
                        <h2 id="create-supplier-title" class="modal-title">Tambah Supplier</h2>
                        <button type="button" class="modal-close" aria-label="Tutup dialog"
                            @click="modal = null">&times;</button>
                    </header>
                    <form action="{{ route('master.supplier.store') }}" method="POST">
                        @csrf
                        <input type="hidden" name="_modal" value="supplier-create">
                        <div class="modal-body">
                            <div class="grid grid-cols-1 gap-x-4 md:grid-cols-2">
                                <div class="form-group md:col-span-2">
                                    <label class="form-label" for="create-supplier-nama">Nama Supplier <span
                                            aria-hidden="true">*</span></label>
                                    <input id="create-supplier-nama" name="nama" class="form-control"
                                        value="{{ old('nama') }}" maxlength="180" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="create-supplier-kontak">Kontak</label>
                                    <input id="create-supplier-kontak" name="kontak" class="form-control"
                                        value="{{ old('kontak') }}" maxlength="120">
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="create-supplier-telepon">Telepon</label>
                                    <input id="create-supplier-telepon" name="telepon" class="form-control"
                                        value="{{ old('telepon') }}" maxlength="40">
                                </div>
                                <div class="form-group md:col-span-2">
                                    <label class="form-label" for="create-supplier-email">Email</label>
                                    <input id="create-supplier-email" type="email" name="email"
                                        class="form-control" value="{{ old('email') }}" maxlength="150">
                                </div>
                                <div class="form-group md:col-span-2">
                                    <label class="form-label" for="create-supplier-alamat">Alamat</label>
                                    <textarea id="create-supplier-alamat" name="alamat" class="form-control" rows="2" maxlength="1000">{{ old('alamat') }}</textarea>
                                </div>
                            </div>
                        </div>
                        <footer class="modal-footer">
                            <button type="button" class="btn btn-outline" @click="modal = null">Batal</button>
                            <button type="submit" class="btn btn-primary">Simpan Supplier</button>
                        </footer>
                    </form>
                </section>
            </div>
        </template>
    @endif
</section>
