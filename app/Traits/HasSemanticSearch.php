<?php

declare(strict_types=1);

namespace App\Traits;

use App\Jobs\GenerateVectorEmbedding;
use App\Services\SemanticSearchService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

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
                $text = $model->getSemanticText();
                $modelType = $model::class;
                $modelId = $model->getKey();

                DB::afterCommit(static function () use ($model, $text, $modelType, $modelId): void {
                    try {
                        GenerateVectorEmbedding::dispatch($model, $text);
                    } catch (Throwable $exception) {
                        Log::warning('Gagal menjadwalkan pembuatan embedding semantik.', [
                            'model_type' => $modelType,
                            'model_id' => $modelId,
                            'exception' => $exception->getMessage(),
                        ]);
                    }
                });
            }
        });
    }
}
