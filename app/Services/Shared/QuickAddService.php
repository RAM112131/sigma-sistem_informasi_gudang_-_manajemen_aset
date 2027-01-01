<?php

declare(strict_types=1);

namespace App\Services\Shared;

use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\Satuan;
use App\Models\Supplier;
use App\Services\MasterData\KategoriService;
use App\Services\MasterData\MasterBarangService;
use App\Services\MasterData\SatuanService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class QuickAddService
{
    public function __construct(
        private MasterBarangService $masterBarangService,
        private SatuanService $satuanService,
        private KategoriService $kategoriService,
    ) {}

    public function findSimilarItems(string $name): array
    {
        $trimmedName = trim($name);
        if (mb_strlen($trimmedName) < 2) {
            return [];
        }

        $keywords = array_filter(
            explode(' ', Str::lower($trimmedName)),
            static fn (string $word): bool => mb_strlen($word) >= 3,
        );

        $similarItems = Barang::query()
            ->with(['kategori:id_kategori,nama', 'satuan:id_satuan,nama'])
            ->where('is_aktif', true)
            ->where(function (Builder $query) use ($trimmedName, $keywords): void {
                $query->where('nama', 'like', "%{$trimmedName}%");
                foreach ($keywords as $keyword) {
                    $query->orWhere('nama', 'like', "%{$keyword}%");
                }
            })
            ->limit(5)
            ->get(['id', 'kode', 'nama', 'kategori_id', 'satuan_id']);

        return $similarItems->map(static fn (Barang $item): array => [
            'id' => $item->id,
            'kode' => $item->kode,
            'nama' => $item->nama,
            'kategori' => $item->kategori?->nama ?? 'Umum',
            'satuan' => $item->satuan?->nama ?? 'unit',
        ])->all();
    }

    public function registerBarang(array $validated, array $unitBisnisIds): array
    {
        $minimumStok = (int) ($validated['minimum_stok'] ?? 10);

        $barang = $this->masterBarangService->resolveOrCreateFromInput(
            input: [
                'nama' => $validated['nama'],
                'kode' => $validated['kode'] ?? null,
                'kategori_id' => (int) $validated['kategori_id'],
                'satuan_id' => (int) $validated['satuan_id'],
                'deskripsi' => $validated['deskripsi'] ?? null,
            ],
            unitBisnisIds: $unitBisnisIds,
            minimumStok: $minimumStok,
            generateCodeIfEmpty: true,
        );

        $barang->loadMissing(['kategori:id_kategori,nama', 'satuan:id_satuan,nama']);

        return [
            'id' => $barang->id,
            'kode' => $barang->kode,
            'nama' => $barang->nama,
            'kategori_id' => $barang->kategori_id,
            'kategori_nama' => $barang->kategori?->nama ?? 'Umum',
            'satuan_id' => $barang->satuan_id,
            'satuan_nama' => $barang->satuan?->nama ?? 'unit',
            'minimum_stok' => $minimumStok,
        ];
    }

    public function findOrCreateKategori(string $nama): KategoriBarang
    {
        return $this->kategoriService->findOrCreateActive($nama);
    }

    public function findOrCreateSatuan(string $nama, ?string $namaPanjang = null): Satuan
    {
        $names = SatuanService::resolveNames($nama, $namaPanjang);
        $short = mb_strtolower(trim($names['nama']));
        $long = mb_strtolower(trim($names['nama_panjang']));

        return DB::transaction(function () use ($names, $short, $long): Satuan {
            $satuan = Satuan::withTrashed()
                ->where(function ($query) use ($short, $long): void {
                    $query->whereRaw('LOWER(TRIM(nama)) = ?', [$short])
                        ->orWhereRaw('LOWER(TRIM(nama)) = ?', [$long])
                        ->orWhereRaw('LOWER(TRIM(nama_panjang)) = ?', [$short])
                        ->orWhereRaw('LOWER(TRIM(nama_panjang)) = ?', [$long]);
                })
                ->lockForUpdate()
                ->first();

            if ($satuan instanceof Satuan) {
                if ($satuan->trashed() || ! $satuan->is_aktif) {
                    throw ValidationException::withMessages([
                        'nama' => "Satuan “{$satuan->nama}” sedang nonaktif.",
                    ]);
                }

                return $satuan;
            }

            return $this->satuanService->create([
                'nama' => $names['nama'],
                'nama_panjang' => $names['nama_panjang'],
                'is_aktif' => true,
            ]);
        });
    }

    public function findOrCreateSupplier(string $nama): Supplier
    {
        $trimmed = trim($nama);
        $normalized = mb_strtolower($trimmed);

        return DB::transaction(function () use ($trimmed, $normalized): Supplier {
            $existing = Supplier::withTrashed()
                ->whereRaw('LOWER(TRIM(nama)) = ?', [$normalized])
                ->lockForUpdate()
                ->first();

            if ($existing instanceof Supplier) {
                if ($existing->trashed() || ! $existing->is_aktif) {
                    throw ValidationException::withMessages([
                        'nama' => "Supplier “{$existing->nama}” sedang nonaktif. Aktifkan kembali di Master Supplier.",
                    ]);
                }

                return $existing;
            }

            return Supplier::query()->create([
                'nama' => $trimmed,
                'is_aktif' => true,
            ]);
        });
    }
}
