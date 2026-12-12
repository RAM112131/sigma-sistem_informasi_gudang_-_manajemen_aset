<?php

declare(strict_types=1);

namespace App\Http\Controllers\Shared;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetActiveUnitBisnis;
use App\Models\UnitBisnis;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class GudangContextController extends Controller
{
    public function switchUnit(Request $request, UnitBisnis $unitBisnis): RedirectResponse
    {
        $user = $request->user();

        if ($user !== null) {
            $user->loadMissing(['unitBisnis' => static fn ($query) => $query
                ->where('is_aktif', true)
                ->orderBy('unit_bisnis.id')]);

            abort_unless($user->unitBisnis->contains('id', $unitBisnis->id), 403);
        }

        $request->session()->put(SetActiveUnitBisnis::SESSION_KEY, $unitBisnis->id);

        return redirect()->back(fallback: route('gudang.stok.index'));
    }

    public function stok(Request $request): RedirectResponse
    {
        $unit = $request->attributes->get('activeUnitBisnis');

        if ($unit instanceof UnitBisnis && str_contains(mb_strtolower($unit->nama), 'store')) {
            return redirect()->route('store.stok.index', $request->query());
        }

        return redirect()->route('unit-bisnis.stok.index', $request->query());
    }
}
