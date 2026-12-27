<?php

declare(strict_types=1);

namespace App\Services\MasterData;

use App\Models\Satuan;
use App\Services\SemanticSearchService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SatuanService
{
    public function __construct(
        private readonly ?SemanticSearchService $semanticSearch = null,
    ) {}

    /**
     * Alias singkatan/varian ke nama panjang baku.
     *
     * @var array<string, string>
     */
    private const array UNIT_ALIASES = [
        'liter' => 'Liter',
        'litre' => 'Liter',
        'liters' => 'Liter',
        'litres' => 'Liter',
        'ltr' => 'Liter',
        'kilogram' => 'Kilogram',
        'kilograms' => 'Kilogram',
        'kg' => 'Kilogram',
        'gram' => 'Gram',
        'gr' => 'Gram',
        'g' => 'Gram',
        'meter' => 'Meter',
        'metre' => 'Meter',
        'mtr' => 'Meter',
        'm' => 'Meter',
        'centimeter' => 'Centimeter',
        'centimetre' => 'Centimeter',
        'cm' => 'Centimeter',
        'millimeter' => 'Millimeter',
        'millimetre' => 'Millimeter',
        'mm' => 'Millimeter',
        'mililiter' => 'Mililiter',
        'milliliter' => 'Mililiter',
        'ml' => 'Mililiter',
        'buah' => 'Buah',
        'bh' => 'Buah',
        'bungkus' => 'Bungkus',
        'bks' => 'Bungkus',
        'box' => 'Box',
        'bx' => 'Box',
        'botol' => 'Botol',
        'btl' => 'Botol',
        'buku' => 'Buku',
        'dus' => 'Dus',
        'dos' => 'Dus',
        'ekor' => 'Ekor',
        'galon' => 'Galon',
        'gln' => 'Galon',
        'kaleng' => 'Kaleng',
        'klg' => 'Kaleng',
        'pack' => 'Pack',
        'pak' => 'Pack',
        'pieces' => 'Pieces',
        'piece' => 'Pieces',
        'pcs' => 'Pieces',
        'pc' => 'Pieces',
        'pasang' => 'Pasang',
        'psg' => 'Pasang',
        'rim' => 'Rim',
        'roll' => 'Roll',
        'rol' => 'Roll',
        'set' => 'Set',
        'tabung' => 'Tabung',
        'balok' => 'Balok',
        'lembar' => 'Lembar',
        'lbr' => 'Lembar',
        'batang' => 'Batang',
        'btg' => 'Batang',
    ];

    /**
     * @return array<string, array{nama:string, nama_panjang:string}>
     */
    public static function aliases(): array
    {
        $aliases = [];

        foreach (self::UNIT_ALIASES as $alias => $longName) {
            $aliases[$alias] = [
                'nama' => $longName,
                'nama_panjang' => $longName,
            ];
        }

        return $aliases;
    }

    /**
     * @return array{nama:string, nama_panjang:string}
     */
    public static function normalizeInput(string $value): array
    {
        $normalizedValue = trim((string) preg_replace('/\s+/u', ' ', $value));
        $lookup = mb_strtolower($normalizedValue);

        if (isset(self::UNIT_ALIASES[$lookup])) {
            $longName = self::UNIT_ALIASES[$lookup];

            return [
                'nama' => $longName,
                'nama_panjang' => $longName,
            ];
        }

        $displayName = mb_convert_case($normalizedValue, MB_CASE_TITLE, 'UTF-8');

        return [
            'nama' => $displayName,
            'nama_panjang' => $displayName,
        ];
    }

    public static function isKnownAlias(string $value): bool
    {
        $normalizedValue = trim((string) preg_replace('/\s+/u', ' ', $value));

        return isset(self::UNIT_ALIASES[mb_strtolower($normalizedValue)]);
    }

    public static function canonicalName(string $value): string
    {
        return self::normalizeInput($value)['nama'];
    }

    /**
     * Singkatan dan nama panjang selalu memakai nama panjang baku.
     *
     * @return array{nama:string, nama_panjang:string}
     */
    public static function resolveNames(string $value, ?string $providedLongName = null): array
    {
        $normalized = self::normalizeInput($value);

        if (self::isKnownAlias($value)) {
            return $normalized;
        }

        $provided = trim((string) $providedLongName);
        $longName = $provided !== '' ? $provided : $normalized['nama_panjang'];

        return [
            'nama' => $longName,
            'nama_panjang' => $longName,
        ];
    }

    public function getListingData(
        string $search = '',
        string|int|null $status = null,
        int $perPage = 20,
    ): LengthAwarePaginator {
        $query = Satuan::query()
            ->withCount('barangs as master_barangs_count');

        if ($search !== '') {
            ($this->semanticSearch ?? app(SemanticSearchService::class))->apply($query, 'satuans', $search);
        }

        if ($status !== null && $status !== '') {
            $query->where('is_aktif', (bool) $status);
        }

        return $query->latest()->paginate($perPage)->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Satuan
    {
        $names = $this->resolveAttributeNames($attributes);
        $this->ensureUniqueNames($names);

        return DB::transaction(static fn (): Satuan => Satuan::create([
            'nama' => $names['nama'],
            'nama_panjang' => $names['nama_panjang'],
            'is_aktif' => (bool) ($attributes['is_aktif'] ?? true),
        ]));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Satuan $satuan, array $attributes): Satuan
    {
        if ($satuan->isPlaceholder()) {
            throw ValidationException::withMessages([
                'satuan' => 'Satuan bawaan sistem "Belum Ditentukan" tidak dapat diubah.',
            ]);
        }

        $names = $this->resolveAttributeNames($attributes, $satuan);
        $this->ensureUniqueNames($names, (int) $satuan->getKey());

        return DB::transaction(static function () use ($satuan, $attributes, $names): Satuan {
            $satuan->update([
                'nama' => $names['nama'],
                'nama_panjang' => $names['nama_panjang'],
                'is_aktif' => (bool) ($attributes['is_aktif'] ?? $satuan->is_aktif),
            ]);

            return $satuan;
        });
    }

    public function toggle(Satuan $satuan): Satuan
    {
        if ($satuan->isPlaceholder() && $satuan->is_aktif) {
            throw ValidationException::withMessages([
                'satuan' => 'Satuan bawaan sistem "Belum Ditentukan" tidak dapat dinonaktifkan.',
            ]);
        }

        return DB::transaction(static function () use ($satuan): Satuan {
            $satuan->update(['is_aktif' => ! $satuan->is_aktif]);

            return $satuan;
        });
    }

    public function delete(Satuan $satuan): void
    {
        if ($satuan->isPlaceholder()) {
            throw ValidationException::withMessages([
                'satuan' => 'Satuan bawaan sistem "Belum Ditentukan" tidak dapat dihapus.',
            ]);
        }

        DB::transaction(static function () use ($satuan): void {
            if ($satuan->barangs()->exists()) {
                throw ValidationException::withMessages([
                    'satuan' => "Satuan '{$satuan->nama}' masih digunakan oleh data barang sehingga tidak dapat dihapus. Nonaktifkan satuan tersebut.",
                ]);
            }

            $satuan->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{nama:string, nama_panjang:string}
     */
    private function resolveAttributeNames(array $attributes, ?Satuan $existing = null): array
    {
        $rawValue = null;
        $providedLongName = null;

        if (isset($attributes['satuan_input']) && trim((string) $attributes['satuan_input']) !== '') {
            $rawValue = (string) $attributes['satuan_input'];
            $providedLongName = isset($attributes['nama_panjang'])
                ? (string) $attributes['nama_panjang']
                : (isset($attributes['nama']) ? (string) $attributes['nama'] : null);
        } elseif (isset($attributes['nama']) && trim((string) $attributes['nama']) !== '') {
            $rawValue = (string) $attributes['nama'];
            $providedLongName = isset($attributes['nama_panjang'])
                ? (string) $attributes['nama_panjang']
                : null;
        } elseif (isset($attributes['kode']) && trim((string) $attributes['kode']) !== '') {
            $rawValue = (string) $attributes['kode'];
            $providedLongName = isset($attributes['nama']) ? (string) $attributes['nama'] : null;
        } elseif ($existing instanceof Satuan) {
            $rawValue = $existing->nama;
            $providedLongName = $existing->nama_panjang;
        }

        if ($rawValue === null || trim($rawValue) === '') {
            throw ValidationException::withMessages([
                'nama' => 'Nama satuan wajib diisi.',
            ]);
        }

        return self::resolveNames($rawValue, $providedLongName);
    }

    /**
     * @param  array{nama:string, nama_panjang:string}  $names
     */
    private function ensureUniqueNames(array $names, ?int $ignoreId = null): void
    {
        $normalizedShort = mb_strtolower(trim($names['nama']));
        $normalizedLong = mb_strtolower(trim($names['nama_panjang']));

        $query = Satuan::withTrashed()
            ->where(function ($query) use ($normalizedShort, $normalizedLong): void {
                $query->whereRaw('LOWER(TRIM(nama)) = ?', [$normalizedShort])
                    ->orWhereRaw('LOWER(TRIM(nama)) = ?', [$normalizedLong])
                    ->orWhereRaw('LOWER(TRIM(nama_panjang)) = ?', [$normalizedShort])
                    ->orWhereRaw('LOWER(TRIM(nama_panjang)) = ?', [$normalizedLong]);
            });

        if ($ignoreId !== null) {
            $query->whereKeyNot($ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'nama' => 'Satuan sudah terdaftar.',
            ]);
        }
    }
}
