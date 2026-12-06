<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Models\LokasiPenyimpanan;
use App\Models\Stok;
use App\Models\UnitBisnis;
use App\Services\SemanticSearchService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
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
     * @param  array{kode: string, nama: string, keterangan?: ?string, is_aktif?: bool}  $attributes
     */
    public function create(UnitBisnis $unit, array $attributes): LokasiPenyimpanan
    {
        $kode = strtoupper(trim($attributes['kode']));
        $nama = trim($attributes['nama']);

        $duplicate = LokasiPenyimpanan::withTrashed()
            ->where('unit_bisnis_id', $unit->id)
            ->whereRaw('UPPER(TRIM(kode)) = ?', [$kode])
            ->first();

        if ($duplicate instanceof LokasiPenyimpanan && $duplicate->trashed()) {
            return DB::transaction(static function () use ($duplicate, $kode, $nama, $attributes): LokasiPenyimpanan {
                $duplicate->restore();
                $duplicate->update([
                    'kode' => $kode,
                    'nama' => $nama,
                    'keterangan' => isset($attributes['keterangan']) ? trim((string) $attributes['keterangan']) ?: null : null,
                    'is_aktif' => (bool) ($attributes['is_aktif'] ?? true),
                ]);

                return $duplicate;
            });
        }

        if ($duplicate instanceof LokasiPenyimpanan) {
            throw ValidationException::withMessages([
                'kode' => "Kode rak '{$kode}' sudah digunakan di {$unit->nama}.",
            ]);
        }

        return DB::transaction(static fn (): LokasiPenyimpanan => LokasiPenyimpanan::query()->create([
            'unit_bisnis_id' => $unit->id,
            'kode' => $kode,
            'nama' => $nama,
            'keterangan' => isset($attributes['keterangan']) ? trim((string) $attributes['keterangan']) ?: null : null,
            'is_aktif' => (bool) ($attributes['is_aktif'] ?? true),
        ]));
    }

    /**
     * @param  array{kode: string, nama: string, keterangan?: ?string, is_aktif?: bool}  $attributes
     */
    public function update(LokasiPenyimpanan $lokasi, UnitBisnis $unit, array $attributes): LokasiPenyimpanan
    {
        if ((int) $lokasi->unit_bisnis_id !== (int) $unit->id) {
            abort(403, 'Lokasi penyimpanan tidak sesuai dengan unit bisnis aktif.');
        }

        $kode = strtoupper(trim($attributes['kode']));
        $nama = trim($attributes['nama']);

        $duplicate = LokasiPenyimpanan::withTrashed()
            ->where('unit_bisnis_id', $unit->id)
            ->where('id', '!=', $lokasi->id)
            ->whereRaw('UPPER(TRIM(kode)) = ?', [$kode])
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'kode' => "Kode rak '{$kode}' sudah digunakan di {$unit->nama}.",
            ]);
        }

        return DB::transaction(static function () use ($lokasi, $kode, $nama, $attributes): LokasiPenyimpanan {
            $lokasi->update([
                'kode' => $kode,
                'nama' => $nama,
                'keterangan' => isset($attributes['keterangan']) ? trim((string) $attributes['keterangan']) ?: null : null,
                'is_aktif' => (bool) ($attributes['is_aktif'] ?? $lokasi->is_aktif),
            ]);

            return $lokasi;
        });
    }

    public function toggle(LokasiPenyimpanan $lokasi, UnitBisnis $unit): LokasiPenyimpanan
    {
        if ((int) $lokasi->unit_bisnis_id !== (int) $unit->id) {
            abort(403, 'Lokasi penyimpanan tidak sesuai dengan unit bisnis aktif.');
        }

        return DB::transaction(static function () use ($lokasi): LokasiPenyimpanan {
            $lokasi->update(['is_aktif' => ! $lokasi->is_aktif]);

            return $lokasi;
        });
    }

    public function delete(LokasiPenyimpanan $lokasi, UnitBisnis $unit): void
    {
        if ((int) $lokasi->unit_bisnis_id !== (int) $unit->id) {
            abort(403, 'Lokasi penyimpanan tidak sesuai dengan unit bisnis aktif.');
        }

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
            Stok::query()->where('lokasi_id', $lokasi->id)->update(['lokasi_id' => null]);
            $lokasi->delete();
        });
    }
}
