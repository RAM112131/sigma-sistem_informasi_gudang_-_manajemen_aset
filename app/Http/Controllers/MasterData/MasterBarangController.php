<?php

declare(strict_types=1);

namespace App\Http\Controllers\MasterData;

use App\Exports\MasterData\MasterBarangTemplateExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\AnalyzeMasterBarangImportRequest;
use App\Http\Requests\MasterData\ConfirmMasterBarangImportRequest;
use App\Http\Requests\MasterData\ImportMasterBarangExcelRequest;
use App\Http\Requests\MasterData\IndexMasterBarangRequest;
use App\Http\Requests\MasterData\StoreMasterBarangRequest;
use App\Http\Requests\MasterData\UpdateMasterBarangRequest;
use App\Models\MasterBarang;
use App\Models\User;
use App\Services\MasterData\MasterBarangService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class MasterBarangController extends Controller
{
    public function __construct(private readonly MasterBarangService $masterBarangService) {}

    public function index(IndexMasterBarangRequest $request): View
    {
        $filters = $request->validated();
        $user = $request->user();

        return view('master-data.index', $this->masterBarangService->getPageData(
            $filters,
            $user instanceof User ? $user : null,
        ));
    }

    public function importIndex(): RedirectResponse
    {
        return redirect()->route('master.barang.index', [
            'tab' => 'barang',
            'barang_view' => 'import',
        ]);
    }

    public function downloadImportTemplate(): BinaryFileResponse
    {
        return Excel::download(new MasterBarangTemplateExport, 'template_master_barang.xlsx');
    }

    public function parseImportExcel(ImportMasterBarangExcelRequest $request): StreamedResponse
    {
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422, 'Pilih file template Excel yang sudah diisi.');

        $parsed = $this->masterBarangService->readExcel($file);
        $stream = $parsed['stream'];

        return response()->stream(function () use ($stream): void {
            try {
                while (($line = fgets($stream)) !== false) {
                    echo $line;

                    if (connection_aborted()) {
                        break;
                    }
                }
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }, headers: [
            'Content-Type' => 'application/x-ndjson; charset=UTF-8',
            'Cache-Control' => 'no-store',
            'X-Import-Total' => (string) $parsed['total'],
        ]);
    }

    public function analyzeImport(AnalyzeMasterBarangImportRequest $request): JsonResponse
    {
        $analysis = $this->masterBarangService->analyzeRows($request->validated('rows'));

        return response()->json($analysis);
    }

    public function confirmImport(ConfirmMasterBarangImportRequest $request): JsonResponse
    {
        $result = $this->masterBarangService->confirmRows(
            $request->validated('rows'),
            $request->validated('unit_bisnis_ids', []) ?? [],
        );

        return response()->json($result);
    }

    public function store(StoreMasterBarangRequest $request): RedirectResponse
    {
        $masterBarang = $this->masterBarangService->create($request->validated());
        $redirect = $request->boolean('return_to_add')
            ? route('master.barang.index', ['tab' => 'barang', 'barang_view' => 'add'])
            : route('master.barang.index');

        return redirect($redirect)
            ->with('success', "Master barang '{$masterBarang->nama}' berhasil dibuat.");
    }

    public function update(UpdateMasterBarangRequest $request, MasterBarang $masterBarang): RedirectResponse
    {
        $this->masterBarangService->update($masterBarang, $request->validated());

        return redirect()->route('master.barang.index')->with('success', 'Master barang berhasil diperbarui.');
    }

    public function toggle(MasterBarang $masterBarang): RedirectResponse
    {
        $masterBarang = $this->masterBarangService->toggle($masterBarang);
        $status = $masterBarang->is_aktif ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->route('master.barang.index')
            ->with('success', "Master barang {$masterBarang->nama} berhasil {$status}.");
    }

    public function destroy(MasterBarang $masterBarang): RedirectResponse
    {
        $name = $this->masterBarangService->delete($masterBarang);

        return redirect()->route('master.barang.index')
            ->with('success', "Master barang '{$name}' berhasil dihapus.");
    }
}
