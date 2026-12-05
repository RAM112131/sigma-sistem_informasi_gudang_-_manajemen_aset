<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreQuickAddBarangRequest;
use App\Http\Requests\Api\StoreQuickAddKategoriRequest;
use App\Http\Requests\Api\StoreQuickAddSatuanRequest;
use App\Services\Shared\QuickAddService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class QuickAddController extends Controller
{
    public function __construct(
        private readonly QuickAddService $quickAddService,
    ) {}

    public function checkSimilarity(Request $request): JsonResponse
    {
        $name = trim((string) $request->query('nama', ''));
        if (mb_strlen($name) < 2) {
            return response()->json(['has_similar' => false, 'similar_items' => []]);
        }

        $scope = $this->resolveScope($request);
        $similarItems = $this->quickAddService->findSimilarItems($scope, $name);

        return response()->json([
            'has_similar' => $similarItems !== [],
            'similar_items' => $similarItems,
        ]);
    }

    public function storeBarang(StoreQuickAddBarangRequest $request): JsonResponse
    {
        $scope = $this->resolveScope($request);
        $barang = $this->quickAddService->registerBarang($scope, $request->validated());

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
            'kategori' => ['id' => $kategori->id, 'nama' => $kategori->nama],
        ]);
    }

    public function storeSatuan(StoreQuickAddSatuanRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $satuan = $this->quickAddService->findOrCreateSatuan($validated['kode'], $validated['nama'] ?? null);

        return response()->json([
            'success' => true,
            'message' => "Satuan '{$satuan->nama}' ({$satuan->kode}) berhasil dibuat.",
            'satuan' => ['id' => $satuan->id, 'kode' => $satuan->kode, 'nama' => $satuan->nama],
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
