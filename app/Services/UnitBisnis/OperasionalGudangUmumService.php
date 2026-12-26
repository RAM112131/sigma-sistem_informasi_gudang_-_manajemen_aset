<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\AuditLog;
use App\Models\DivisiPeminta;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Pengembalian;
use App\Models\Stok;
use App\Models\StokOpname;
use App\Models\UnitBisnis;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class OperasionalGudangUmumService
{
    private const REPORT_ACTION = 'gu.physical.report';

    private const REVIEW_ACTION = 'gu.physical.review';

    private const REPORT_SUBJECT_TYPE = 'operasional_report';

    private const CLOSED_STATUSES = ['ditolak', 'selesai_dicatat'];

    public function getReports(UnitBisnis $unit, array $filters = []): LengthAwarePaginator
    {
        $search = is_scalar($filters['search'] ?? null) ? trim((string) $filters['search']) : '';
        $status = is_string($filters['status'] ?? null) ? $filters['status'] : '';
        $query = AuditLog::query()
            ->with('causer:id,name')
            ->where('unit_bisnis_id', $unit->id)
            ->where('action', self::REPORT_ACTION)
            ->when(
                is_array($filters['allowed_jenis'] ?? null),
                static function (Builder $query) use ($filters): void {
                    $allowedTypes = $filters['allowed_jenis'];
                    if ($allowedTypes === []) {
                        $query->whereRaw('1 = 0');

                        return;
                    }

                    $query->whereIn('changes->jenis', $allowedTypes);
                },
            )
            ->when(
                in_array($filters['jenis'] ?? null, ['penerimaan', 'pengeluaran', 'pengembalian', 'opname'], true),
                static fn (Builder $query): Builder => $query->where('changes->jenis', $filters['jenis']),
            )
            ->when($search !== '', function (Builder $query) use ($search): void {
                $term = '%'.$search.'%';
                $query->where(static function (Builder $searchQuery) use ($term): void {
                    $searchQuery->where('description', 'like', $term)
                        ->orWhereExists(static function ($reviewQuery) use ($term): void {
                            $reviewQuery->selectRaw('1')
                                ->from('audit_logs as report_review')
                                ->whereColumn('report_review.subject_id', 'audit_logs.id')
                                ->where('report_review.subject_type', self::REPORT_SUBJECT_TYPE)
                                ->where('report_review.action', self::REVIEW_ACTION)
                                ->where('report_review.changes->nomor_transaksi_wms', 'like', $term);
                        });
                });
            });

        $this->applyStatusFilter($query, $unit, $status);

        $reports = $query
            ->latest('id')
            ->paginate(10, ['*'], 'laporan_fisik_page')
            ->withQueryString();

        $reportIds = $reports->getCollection()->modelKeys();
        $latestReviews = $reportIds === []
            ? collect()
            : AuditLog::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('action', self::REVIEW_ACTION)
                ->where('subject_type', self::REPORT_SUBJECT_TYPE)
                ->whereIn('subject_id', $reportIds)
                ->orderBy('id')
                ->get(['id', 'subject_id', 'changes'])
                ->keyBy('subject_id');

        return $reports->through(function (AuditLog $report) use ($latestReviews): object {
            $data = $report->changes ?? [];
            $review = $latestReviews->get($report->id);
            $reviewData = $review?->changes ?? [];
            $status = (string) ($reviewData['status'] ?? 'dilaporkan');

            return (object) [
                'id' => $report->id,
                'jenis' => (string) ($data['jenis'] ?? ''),
                'tanggal' => isset($data['tanggal']) ? Carbon::parse($data['tanggal']) : null,
                'nomor_bukti_asal' => $data['nomor_bukti_asal'] ?? null,
                'pihak_terkait' => $data['pihak_terkait'] ?? null,
                'items' => is_array($data['items'] ?? null) ? $data['items'] : [],
                'catatan' => $data['catatan'] ?? null,
                'status' => $status,
                'status_label' => $this->statusLabel($status),
                'catatan_admin' => $reviewData['catatan_admin'] ?? null,
                'nomor_transaksi_wms' => $reviewData['nomor_transaksi_wms'] ?? null,
                'pelapor' => $report->causer,
                'created_at' => $report->created_at,
            ];
        });
    }

    public function countOpenReports(UnitBisnis $unit): int
    {
        return AuditLog::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('action', self::REPORT_ACTION)
            ->whereNotExists(static function ($query): void {
                $query->selectRaw('1')
                    ->from('audit_logs as report_review')
                    ->whereColumn('report_review.subject_id', 'audit_logs.id')
                    ->where('report_review.subject_type', self::REPORT_SUBJECT_TYPE)
                    ->where('report_review.action', self::REVIEW_ACTION)
                    ->whereIn('report_review.changes->status', self::CLOSED_STATUSES);
            })
            ->count();
    }

    public function getRecentReports(UnitBisnis $unit, int $limit = 4): array
    {
        $limit = max(1, min($limit, 10));
        $reports = AuditLog::query()
            ->with('causer:id,name')
            ->where('unit_bisnis_id', $unit->id)
            ->where('action', self::REPORT_ACTION)
            ->latest('id')
            ->limit($limit)
            ->get(['id', 'causer_type', 'causer_id', 'changes', 'created_at']);

        $reportIds = $reports->modelKeys();
        $latestReviews = $reportIds === []
            ? collect()
            : AuditLog::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('action', self::REVIEW_ACTION)
                ->where('subject_type', self::REPORT_SUBJECT_TYPE)
                ->whereIn('subject_id', $reportIds)
                ->orderBy('id')
                ->get(['id', 'subject_id', 'changes'])
                ->keyBy('subject_id');

        return $reports
            ->map(function (AuditLog $report) use ($latestReviews): array {
                $data = $report->changes ?? [];
                $status = (string) ($latestReviews->get($report->id)?->changes['status'] ?? 'dilaporkan');

                return [
                    'document' => $this->jenisLabel((string) ($data['jenis'] ?? '')),
                    'source' => (string) ($report->causer?->name ?? 'Recording GU'),
                    'status' => $status,
                    'status_label' => $this->statusLabel($status),
                    'date' => isset($data['tanggal'])
                        ? Carbon::parse((string) $data['tanggal'])->format('d/m/Y')
                        : ($report->created_at?->format('d/m/Y') ?? '-'),
                ];
            })
            ->values()
            ->all();
    }

    public function reportPhysicalActivity(UnitBisnis $unit, User $reporter, array $validated): AuditLog
    {
        $items = $validated['items'];
        $barangIds = collect($items)->pluck('barang_id')->map(static fn (mixed $id): int => (int) $id)->unique();

        $stocks = Stok::query()
            ->with(['barang.satuan'])
            ->where('unit_bisnis_id', $unit->id)
            ->where('is_aktif', true)
            ->whereIn('barang_id', $barangIds)
            ->whereHas('barang', static fn (Builder $query): Builder => $query->where('is_aktif', true))
            ->get()
            ->keyBy('barang_id');

        if ($stocks->count() !== $barangIds->count()) {
            throw ValidationException::withMessages([
                'items' => 'Pilih barang yang memiliki akses stok aktif pada unit Gudang Umum ini.',
            ]);
        }

        $divisiIds = collect($items)
            ->pluck('divisi_peminta_id')
            ->filter(static fn (mixed $id): bool => $id !== null && $id !== '')
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique();

        $divisis = $divisiIds->isEmpty()
            ? collect()
            : DivisiPeminta::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('is_aktif', true)
                ->whereIn('id_divisi_peminta', $divisiIds)
                ->get(['id_divisi_peminta', 'nama'])
                ->keyBy('id_divisi_peminta');

        if ($divisis->count() !== $divisiIds->count()) {
            throw ValidationException::withMessages([
                'items' => 'Divisi peminta harus aktif dan terdaftar pada unit Gudang Umum ini.',
            ]);
        }

        $allowedDivisiIds = $reporter->allowedRecordingDivisiIds();
        $allowedCategories = $reporter->allowedRecordingKategoriPenggunaan();

        $reportItems = collect($items)->map(function (array $item) use (
            $validated,
            $stocks,
            $divisis,
            $allowedDivisiIds,
            $allowedCategories,
        ): array {
            $barangId = (int) $item['barang_id'];
            $stock = $stocks->get($barangId);
            $barang = $stock->barang;
            $divisiId = isset($item['divisi_peminta_id']) && $item['divisi_peminta_id'] !== ''
                ? (int) $item['divisi_peminta_id']
                : null;
            $category = (string) ($item['kategori_penggunaan'] ?? 'belum_diklasifikasikan');

            if ($validated['jenis'] === 'pengeluaran'
                && $allowedDivisiIds !== []
                && ($divisiId === null || ! in_array($divisiId, $allowedDivisiIds, true))) {
                throw new InvalidArgumentException('Divisi peminta berada di luar cakupan akun Recording Anda.');
            }

            if ($validated['jenis'] === 'pengeluaran'
                && $allowedCategories !== []
                && ! in_array($category, $allowedCategories, true)) {
                throw new InvalidArgumentException('Klasifikasi penggunaan berada di luar cakupan akun Recording Anda.');
            }

            return [
                'barang_id' => $barangId,
                'kode_barang' => $barang->kode,
                'nama_barang' => $barang->nama,
                'satuan' => $barang->satuan?->nama,
                'qty' => (float) $item['qty'],
                'divisi_peminta_id' => $divisiId,
                'divisi_peminta' => $divisiId === null ? null : $divisis->get($divisiId)?->nama,
                'kategori_penggunaan' => $validated['jenis'] === 'pengeluaran' ? $category : null,
                'kondisi' => $item['kondisi'] ?? null,
                'qty_layak_pakai' => isset($item['qty_layak_pakai']) ? (float) $item['qty_layak_pakai'] : null,
                'qty_rusak' => isset($item['qty_rusak']) ? (float) $item['qty_rusak'] : null,
                'catatan' => $item['catatan'] ?? null,
            ];
        })->values()->all();

        $itemDescription = collect($reportItems)
            ->map(static fn (array $item): string => implode(' ', array_filter([
                $item['kode_barang'],
                $item['nama_barang'],
                $item['divisi_peminta'],
            ])))
            ->implode(', ');

        return AuditLog::query()->create([
            'causer_type' => User::class,
            'causer_id' => $reporter->id,
            'unit_bisnis_id' => $unit->id,
            'action' => self::REPORT_ACTION,
            'description' => implode(' · ', array_filter([
                'Laporan '.$this->jenisLabel((string) $validated['jenis']),
                $reporter->name,
                $validated['nomor_bukti_asal'] ?? null,
                $validated['pihak_terkait'] ?? null,
                $itemDescription,
            ])),
            'changes' => [
                'jenis' => $validated['jenis'],
                'tanggal' => $validated['tanggal'],
                'nomor_bukti_asal' => $validated['nomor_bukti_asal'] ?? null,
                'pihak_terkait' => $validated['pihak_terkait'] ?? null,
                'items' => $reportItems,
                'catatan' => $validated['catatan'] ?? null,
            ],
        ]);
    }

    public function updateReportStatus(
        UnitBisnis $unit,
        User $adminGu,
        int $reportId,
        array $validated,
    ): void {
        DB::transaction(function () use ($unit, $adminGu, $reportId, $validated): void {
            $report = AuditLog::query()
                ->whereKey($reportId)
                ->where('unit_bisnis_id', $unit->id)
                ->where('action', self::REPORT_ACTION)
                ->lockForUpdate()
                ->firstOrFail();

            $latestReview = AuditLog::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('action', self::REVIEW_ACTION)
                ->where('subject_type', self::REPORT_SUBJECT_TYPE)
                ->where('subject_id', $report->id)
                ->latest('id')
                ->first();
            $currentStatus = (string) ($latestReview?->changes['status'] ?? 'dilaporkan');

            if (in_array($currentStatus, self::CLOSED_STATUSES, true)) {
                throw new InvalidArgumentException('Laporan yang sudah ditutup tidak dapat diubah.');
            }

            $transactionNumber = trim((string) ($validated['nomor_transaksi_wms'] ?? ''));
            if ($validated['status'] === 'selesai_dicatat'
                && ! $this->officialTransactionExists($report, $unit, $transactionNumber)) {
                throw ValidationException::withMessages([
                    'nomor_transaksi_wms' => 'Nomor transaksi resmi tidak ditemukan pada unit ini atau jenis transaksinya tidak cocok.',
                ]);
            }

            AuditLog::query()->create([
                'causer_type' => User::class,
                'causer_id' => $adminGu->id,
                'unit_bisnis_id' => $unit->id,
                'action' => self::REVIEW_ACTION,
                'subject_type' => self::REPORT_SUBJECT_TYPE,
                'subject_id' => $report->id,
                'description' => 'Tindak lanjut Admin GU: '.$this->statusLabel((string) $validated['status']),
                'changes' => [
                    'status' => $validated['status'],
                    'catatan_admin' => trim((string) ($validated['catatan_admin'] ?? '')) ?: null,
                    'nomor_transaksi_wms' => $transactionNumber !== '' ? $transactionNumber : null,
                ],
            ]);
        });
    }

    public function statusLabel(string $status): string
    {
        return match ($status) {
            'dilaporkan' => 'Menunggu Admin GU',
            'ditinjau' => 'Sedang Ditinjau',
            'perlu_koreksi' => 'Perlu Koreksi',
            'ditolak' => 'Ditolak',
            'selesai_dicatat' => 'Sudah Dicatat di WMS',
            default => str($status)->replace('_', ' ')->title()->toString(),
        };
    }

    public function jenisLabel(string $jenis): string
    {
        return match ($jenis) {
            'penerimaan' => 'Penerimaan Fisik',
            'pengeluaran' => 'Pengeluaran Fisik',
            'pengembalian' => 'Pengembalian Fisik',
            'opname' => 'Hasil Opname Fisik',
            default => 'Aktivitas Fisik',
        };
    }

    private function applyStatusFilter(Builder $query, UnitBisnis $unit, string $status): void
    {
        if (! in_array($status, ['dilaporkan', 'ditinjau', 'perlu_koreksi', ...self::CLOSED_STATUSES], true)) {
            return;
        }

        if ($status === 'dilaporkan') {
            $query->whereNotExists(static function ($review): void {
                $review->selectRaw('1')
                    ->from('audit_logs as report_review')
                    ->whereColumn('report_review.subject_id', 'audit_logs.id')
                    ->where('report_review.subject_type', self::REPORT_SUBJECT_TYPE)
                    ->where('report_review.action', self::REVIEW_ACTION);
            });

            return;
        }

        $query->whereExists(static function ($review) use ($status, $unit): void {
            $review->selectRaw('1')
                ->from('audit_logs as report_review')
                ->whereColumn('report_review.subject_id', 'audit_logs.id')
                ->where('report_review.subject_type', self::REPORT_SUBJECT_TYPE)
                ->where('report_review.unit_bisnis_id', $unit->id)
                ->where('report_review.action', self::REVIEW_ACTION)
                ->where('report_review.changes->status', $status)
                ->whereNotExists(static function ($laterReview): void {
                    $laterReview->selectRaw('1')
                        ->from('audit_logs as later_report_review')
                        ->whereColumn('later_report_review.subject_id', 'report_review.subject_id')
                        ->whereColumn('later_report_review.id', '>', 'report_review.id')
                        ->where('later_report_review.subject_type', self::REPORT_SUBJECT_TYPE)
                        ->where('later_report_review.action', self::REVIEW_ACTION);
                });
        });
    }

    private function officialTransactionExists(AuditLog $report, UnitBisnis $unit, string $number): bool
    {
        if ($number === '') {
            return false;
        }

        return match ($report->changes['jenis'] ?? null) {
            'penerimaan' => Penerimaan::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('nomor_penerimaan', $number)
                ->exists(),
            'pengeluaran' => Pengeluaran::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('nomor_pengeluaran', $number)
                ->exists(),
            'pengembalian' => Pengembalian::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('nomor_pengembalian', $number)
                ->exists(),
            'opname' => StokOpname::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('nomor_opname', $number)
                ->exists(),
            default => false,
        };
    }
}
