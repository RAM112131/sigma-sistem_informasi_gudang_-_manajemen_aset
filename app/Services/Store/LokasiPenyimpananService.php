<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Models\LokasiPenyimpanan;
use App\Models\Stok;
use App\Models\UnitBisnis;
use App\Services\SemanticSearchService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class LokasiPenyimpananService
{
    public function __construct(
        private ?SemanticSearchService $semanticSearch = null,
    ) {}

    /**
     * @return Collection<int, LokasiPenyimpanan>
     */
    public function listForUnit(int $unitBisnisId, string $search = '', ?bool $onlyActive = null): Collection
    {
        $query = LokasiPenyimpanan::query()
            ->where('unit_bisnis_id', $unitBisnisId)
            ->withCount([
                'stoks as stok_items_count' => static fn ($q) => $q->where('is_aktif', true),
            ]);

        if ($onlyActive !== null) {
            $query->where('is_aktif', $onlyActive);
        }

        if ($search !== '') {
            ($this->semanticSearch ?? app(SemanticSearchService::class))
                ->applyTextSearchColumns($query, $search, ['kode', 'nama', 'keterangan']);
        }

        return $query->orderBy('kode')->orderBy('nama')->get();
    }

    /**
     * @param  array{kode?: ?string, nama: string, keterangan?: ?string, is_aktif?: bool}  $attributes
     */
    public function create(UnitBisnis $unit, array $attributes): LokasiPenyimpanan
    {
        $nama = trim($attributes['nama']);
        $kode = $this->resolveCreateCode($unit, $nama, $attributes['kode'] ?? null);
        $keterangan = $this->normalizeKeterangan($attributes['keterangan'] ?? null);
        $isAktif = (bool) ($attributes['is_aktif'] ?? true);

        $duplicate = LokasiPenyimpanan::withTrashed()
            ->where('unit_bisnis_id', $unit->id)
            ->whereRaw('UPPER(TRIM(kode)) = ?', [$kode])
            ->first();

        if ($duplicate instanceof LokasiPenyimpanan) {
            if (! $duplicate->trashed()) {
                throw ValidationException::withMessages([
                    'kode' => "Kode rak '{$kode}' sudah digunakan di {$unit->nama}.",
                ]);
            }

            return DB::transaction(static function () use ($duplicate, $kode, $nama, $keterangan, $isAktif): LokasiPenyimpanan {
                $duplicate->restore();
                $duplicate->update([
                    'kode' => $kode,
                    'nama' => $nama,
                    'keterangan' => $keterangan,
                    'is_aktif' => $isAktif,
                ]);

                return $duplicate;
            });
        }

        return DB::transaction(static fn (): LokasiPenyimpanan => LokasiPenyimpanan::query()->create([
            'unit_bisnis_id' => $unit->id,
            'kode' => $kode,
            'nama' => $nama,
            'keterangan' => $keterangan,
            'is_aktif' => $isAktif,
        ]));
    }

    /**
     * @param  array{kode?: ?string, nama: string, keterangan?: ?string, is_aktif?: bool}  $attributes
     */
    public function update(LokasiPenyimpanan $lokasi, UnitBisnis $unit, array $attributes): LokasiPenyimpanan
    {
        $this->assertBelongsToUnit($lokasi, $unit);

        $rawKode = trim((string) ($attributes['kode'] ?? ''));
        $kode = $rawKode !== '' ? strtoupper($rawKode) : (string) $lokasi->kode;
        $nama = trim($attributes['nama']);
        $keterangan = $this->normalizeKeterangan($attributes['keterangan'] ?? null);
        $isAktif = (bool) ($attributes['is_aktif'] ?? $lokasi->is_aktif);

        $this->assertUniqueCode($unit, $kode, $lokasi->id);

        return DB::transaction(static function () use ($lokasi, $kode, $nama, $keterangan, $isAktif): LokasiPenyimpanan {
            $lokasi->update([
                'kode' => $kode,
                'nama' => $nama,
                'keterangan' => $keterangan,
                'is_aktif' => $isAktif,
            ]);

            return $lokasi;
        });
    }

    public function toggle(LokasiPenyimpanan $lokasi, UnitBisnis $unit): LokasiPenyimpanan
    {
        $this->assertBelongsToUnit($lokasi, $unit);

        return DB::transaction(static function () use ($lokasi): LokasiPenyimpanan {
            $lokasi->update(['is_aktif' => ! $lokasi->is_aktif]);

            return $lokasi;
        });
    }

    public function delete(LokasiPenyimpanan $lokasi, UnitBisnis $unit): void
    {
        $this->assertBelongsToUnit($lokasi, $unit);

        $inUse = Stok::query()
            ->where('lokasi_id', $lokasi->id)
            ->where(static fn ($q) => $q->where('qty', '>', 0)->orWhere('is_aktif', true))
            ->exists();

        if ($inUse) {
            throw ValidationException::withMessages([
                'lokasi' => "Rak '{$lokasi->nama}' masih dipakai oleh stok barang aktif. Pindahkan rak barang terlebih dahulu atau nonaktifkan rak.",
            ]);
        }

        DB::transaction(static function () use ($lokasi): void {
            // Only inactive/empty rows can remain here because rows with stock
            // are blocked above; drop them instead of violating the balance key.
            Stok::query()->where('lokasi_id', $lokasi->id)->delete();
            $lokasi->delete();
        });
    }

    private function assertBelongsToUnit(LokasiPenyimpanan $lokasi, UnitBisnis $unit): void
    {
        if ((int) $lokasi->unit_bisnis_id !== (int) $unit->id) {
            abort(403, 'Lokasi penyimpanan tidak sesuai dengan unit bisnis aktif.');
        }
    }

    private function assertUniqueCode(UnitBisnis $unit, string $kode, int $ignoreId): void
    {
        $duplicateExists = LokasiPenyimpanan::withTrashed()
            ->where('unit_bisnis_id', $unit->id)
            ->where('id', '!=', $ignoreId)
            ->whereRaw('UPPER(TRIM(kode)) = ?', [$kode])
            ->exists();

        if ($duplicateExists) {
            throw ValidationException::withMessages([
                'kode' => "Kode rak '{$kode}' sudah digunakan di {$unit->nama}.",
            ]);
        }
    }

    private function normalizeKeterangan(?string $keterangan): ?string
    {
        $trimmed = trim((string) $keterangan);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function resolveCreateCode(UnitBisnis $unit, string $nama, ?string $rawKode): string
    {
        $explicit = strtoupper(trim((string) $rawKode));
        if ($explicit !== '') {
            return $explicit;
        }

        $base = strtoupper(Str::slug($nama));
        $base = $base !== '' ? substr($base, 0, 24) : 'RAK';
        $candidate = $base;
        $suffix = 2;

        while (
            LokasiPenyimpanan::withTrashed()
                ->where('unit_bisnis_id', $unit->id)
                ->whereRaw('UPPER(TRIM(kode)) = ?', [$candidate])
                ->exists()
        ) {
            $candidate = substr($base, 0, 20).'-'.$suffix;
            $suffix++;
        }

        return $candidate;
    }
}
