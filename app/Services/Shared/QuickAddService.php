<?php

declare(strict_types=1);

namespace App\Services\Shared;

use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\Satuan;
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
            ->with(['kategori:id,nama', 'satuan:id,nama'])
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

        $barang->loadMissing(['kategori:id,nama', 'satuan:id,nama']);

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
        $trimmedNama = trim($nama);

        return DB::transaction(static function () use ($trimmedNama): KategoriBarang {
            $kategori = KategoriBarang::query()
                ->whereRaw('LOWER(nama) = ?', [Str::lower($trimmedNama)])
                ->where('is_aktif', true)
                ->first();

            if ($kategori instanceof KategoriBarang) {
                return $kategori;
            }

            return KategoriBarang::create([
                'nama' => $trimmedNama,
                'is_aktif' => true,
            ]);
        });
    }

    public function findOrCreateSatuan(string $kode, ?string $nama = null): Satuan
    {
        $normalized = SatuanService::normalizeInput($kode);
        if ($normalized['kode'] === '' || mb_strlen($normalized['kode']) > 20) {
            throw ValidationException::withMessages([
                'kode' => 'Kode satuan otomatis harus berisi 1-20 karakter. Gunakan satuan yang lebih singkat.',
            ]);
        }

        return DB::transaction(function () use ($normalized, $kode, $nama): Satuan {
            $satuan = Satuan::query()
                ->where('kode', $normalized['kode'])
                ->first();

            if ($satuan instanceof Satuan) {
                return $satuan;
            }

            return $this->satuanService->create([
                'kode' => $kode,
                'nama' => $nama ?? '',
                'is_aktif' => true,
            ]);
        });
    }
}
