<?php

declare(strict_types=1);

namespace App\Traits;

use App\Jobs\GenerateVectorEmbedding;
use App\Services\SemanticSearchService;

trait HasSemanticSearch
{
    protected static function bootHasSemanticSearch(): void
    {
        static::saved(function ($model): void {
            $searchService = app(SemanticSearchService::class);

            if (! $searchService->isProviderConfigured()) {
                return;
            }

            if (method_exists($model, 'getSemanticText')
                && $searchService->hasVectorColumn($model->getTable())) {
                GenerateVectorEmbedding::dispatch($model, $model->getSemanticText())->afterCommit();
            }
        });
    }
}
