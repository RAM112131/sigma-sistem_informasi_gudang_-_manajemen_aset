<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\RecordingGudangUmum;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UnitBisnis\RecordingGudangUmumService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class DashboardController extends Controller
{
    public function __construct(
        private readonly RecordingGudangUmumService $recordingService,
    ) {}

    /**
     * Display the operational daily task dashboard for Recording Gudang Umum.
     */
    public function __invoke(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        if (in_array($request->query('panel'), ['cek-stok', 'stok-barang', 'stok'], true)) {
            return redirect()->route('unit-bisnis.recording-gu.stok.index');
        }

        return view('unit-bisnis.recording-gudang-umum.dashboard', [
            'user' => $user,
            ...$this->recordingService->getDashboardData(),
        ]);
    }
}
