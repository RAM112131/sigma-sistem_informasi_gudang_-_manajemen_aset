<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreQuickAddBarangRequest;
use App\Http\Requests\Api\StoreQuickAddKategoriRequest;
use App\Http\Requests\Api\StoreQuickAddSatuanRequest;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Shared\QuickAddService;
use App\Services\Shared\UnitBisnisContextResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class QuickAddController extends Controller
{
    public function __construct(
        private readonly QuickAddService $quickAddService,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function checkSimilarity(Request $request): JsonResponse
    {
        $name = trim((string) $request->query('nama', ''));
        if (mb_strlen($name) < 2) {
            return response()->json(['has_similar' => false, 'similar_items' => []]);
        }

        $similarItems = $this->quickAddService->findSimilarItems($name);

        return response()->json([
            'has_similar' => $similarItems !== [],
            'similar_items' => $similarItems,
        ]);
    }

    public function storeBarang(StoreQuickAddBarangRequest $request): JsonResponse
    {
        $user = $request->user();
        $unitBisnisIds = $this->resolveTargetUnitIds(
            $user instanceof User ? $user : null,
            $this->resolveScope($request),
            $request->filled('unit_bisnis_id') ? (int) $request->input('unit_bisnis_id') : null,
        );

        $barang = $this->quickAddService->registerBarang($request->validated(), $unitBisnisIds);

        return response()->json([
            'success' => true,
            'message' => "Barang '{$barang['nama']}' berhasil didaftarkan.",
            'barang' => $barang,
        ]);
    }

    public function storeKategori(StoreQuickAddKategoriRequest $request): JsonResponse
    {
        $kategori = $this->quickAddService->findOrCreateKategori($request->validated('nama'));

        return response()->json([
            'success' => true,
            'message' => "Kategori '{$kategori->nama}' berhasil dibuat.",
            'kategori' => [
                'id_kategori' => $kategori->getKey(),
                'nama' => $kategori->nama,
            ],
        ]);
    }

    public function storeSatuan(StoreQuickAddSatuanRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $satuan = $this->quickAddService->findOrCreateSatuan(
            $validated['nama'],
            $validated['nama_panjang'] ?? null,
        );

        return response()->json([
            'success' => true,
            'message' => "Satuan '{$satuan->nama}' berhasil disiapkan.",
            'satuan' => [
                'id_satuan' => $satuan->getKey(),
                'nama' => $satuan->nama,
                'nama_panjang' => $satuan->nama_panjang,
            ],
        ]);
    }

    public function storeSupplier(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nama' => ['required', 'string', 'min:2', 'max:150'],
        ]);

        $supplier = $this->quickAddService->findOrCreateSupplier($validated['nama']);

        return response()->json([
            'success' => true,
            'message' => "Supplier '{$supplier->nama}' berhasil didaftarkan.",
            'supplier' => [
                'id_supplier' => $supplier->getKey(),
                'nama' => $supplier->nama,
            ],
        ]);
    }

    /**
     * @return array<int, int>
     */
    private function resolveTargetUnitIds(?User $user, string $scope, ?int $requestedUnitId): array
    {
        if (! $user instanceof User) {
            throw ValidationException::withMessages([
                'unit_bisnis_ids' => 'Akun Anda belum terhubung ke Unit Bisnis aktif.',
            ]);
        }

        if (! $user->hasAnyRole(['Super Admin', 'super_admin'])) {
            $assignedIds = $this->unitResolver->assignedUnitIds($user);
            $unitIds = UnitBisnis::query()
                ->whereIn('id', $assignedIds)
                ->where('is_aktif', true)
                ->orderBy('id')
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->values()
                ->all();

            if ($unitIds === []) {
                throw ValidationException::withMessages([
                    'unit_bisnis_ids' => 'Akun Anda belum terhubung ke Unit Bisnis aktif.',
                ]);
            }

            return $unitIds;
        }

        if ($requestedUnitId !== null) {
            $requested = UnitBisnis::query()
                ->whereKey($requestedUnitId)
                ->where('is_aktif', true)
                ->first();

            if (! $requested instanceof UnitBisnis) {
                throw ValidationException::withMessages([
                    'unit_bisnis_ids' => 'Unit bisnis aktif yang dipilih tidak ditemukan.',
                ]);
            }

            return [(int) $requested->id];
        }

        throw ValidationException::withMessages([
            'unit_bisnis_ids' => 'Super Admin wajib memilih minimal satu Unit Bisnis.',
        ]);
    }

    private function resolveScope(Request $request): string
    {
        $scope = (string) $request->input('scope', '');
        if (in_array($scope, ['store', 'unit_bisnis'], true)) {
            return $scope;
        }

        $referer = (string) $request->headers->get('referer', '');

        return str_contains($referer, '/unit-bisnis') ? 'unit_bisnis' : 'store';
    }
}
