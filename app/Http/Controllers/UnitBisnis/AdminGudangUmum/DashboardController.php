<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\AdminGudangUmum;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\AdminGudangUmumService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

final class DashboardController extends Controller
{
    public function __construct(
        private readonly AdminGudangUmumService $adminService,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function __invoke(Request $request): View|JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($unit === null, 404, 'Unit Gudang Umum tidak ditemukan.');

        $validator = Validator::make($request->query(), [
            'period' => ['nullable', 'in:week,month,custom'],
            'start_date' => ['exclude_unless:period,custom', 'required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'end_date' => ['exclude_unless:period,custom', 'required', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before_or_equal:today'],
        ], [
            'period.in' => 'Pilihan periode grafik tidak valid.',
            'start_date.required' => 'Tanggal awal wajib dipilih untuk rentang kustom.',
            'start_date.date_format' => 'Format tanggal awal tidak valid.',
            'start_date.before_or_equal' => 'Tanggal awal tidak boleh melewati hari ini.',
            'end_date.required' => 'Tanggal akhir wajib dipilih untuk rentang kustom.',
            'end_date.date_format' => 'Format tanggal akhir tidak valid.',
            'end_date.after_or_equal' => 'Tanggal akhir harus sama dengan atau setelah tanggal awal.',
            'end_date.before_or_equal' => 'Tanggal akhir tidak boleh melewati hari ini.',
        ]);
        $validator->after(static function ($validator): void {
            $data = $validator->getData();

            if (
                ($data['period'] ?? null) !== 'custom'
                || $validator->errors()->has('start_date')
                || $validator->errors()->has('end_date')
                || empty($data['start_date'])
                || empty($data['end_date'])
            ) {
                return;
            }

            if (Carbon::parse($data['start_date'])->diffInDays(Carbon::parse($data['end_date'])) > 89) {
                $validator->errors()->add('end_date', 'Rentang grafik paling lama 90 hari.');
            }
        });
        $isChartFilterInvalid = $validator->fails();
        $chartFilterErrors = $validator->errors()->all();

        if ($isChartFilterInvalid && $request->expectsJson()) {
            return response()->json([
                'message' => 'Rentang tanggal tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($isChartFilterInvalid) {
            $chartPeriod = 'week';
            $chartStartDate = today()->subDays(6)->toDateString();
            $chartEndDate = today()->toDateString();
        } else {
            $validated = $validator->validated();
            $chartPeriod = $validated['period'] ?? 'week';
            $chartStartDate = match ($chartPeriod) {
                'custom' => $validated['start_date'],
                'month' => today()->subDays(29)->toDateString(),
                default => today()->subDays(6)->toDateString(),
            };
            $chartEndDate = $chartPeriod === 'custom'
                ? $validated['end_date']
                : today()->toDateString();
        }

        $chartRange = [
            'period' => $chartPeriod,
            'start_date' => $chartStartDate,
            'end_date' => $chartEndDate,
            'errors' => $chartFilterErrors,
        ];

        if ($request->expectsJson()) {
            return response()->json([
                'chartRange' => $chartRange,
                'movements' => $this->adminService->getMovementChartData(
                    $unit,
                    $chartStartDate,
                    $chartEndDate,
                    $chartPeriod,
                ),
            ]);
        }

        $dashboardData = $this->adminService->getDashboardData(
            $unit,
            $chartStartDate,
            $chartEndDate,
            $chartPeriod,
        );

        return view('unit-bisnis.admin-gudang-umum.dashboard', [
            'user' => $user,
            'unit' => $unit,
            'chartRange' => $chartRange,
            ...$dashboardData,
        ]);
    }
}
