<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\SemanticSearchService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ReindexStoreSemanticSearch extends Command
{
    protected $signature = 'store:semantic-search-reindex {--chunk=100 : Jumlah record per batch}';

    protected $description = 'Buat embedding untuk seluruh target semantic search yang belum terindeks.';

    public function handle(SemanticSearchService $semanticSearch): int
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->info('Database bukan PostgreSQL; pencarian teks fallback tetap aktif dan tidak memerlukan reindex vector.');

            return self::SUCCESS;
        }

        $chunkSize = max(1, (int) $this->option('chunk'));
        $result = $semanticSearch->reindex($chunkSize);

        foreach ($result['skipped'] as $table) {
            $this->warn("Melewati {$table}: kolom vector tidak tersedia; pencarian teks fallback tetap aktif.");
        }

        $this->info("Berhasil memasukkan {$result['queued']} pekerjaan embedding ke antrean.");

        return self::SUCCESS;
    }
}
