<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\SemanticSearchService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;

class GenerateVectorEmbedding implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    protected Model $model;

    protected string $textToEmbed;

    public function __construct(Model $model, string $textToEmbed)
    {
        $this->model = $model;
        $this->textToEmbed = $textToEmbed;
    }

    public function handle(SemanticSearchService $semanticSearch): void
    {
        if (trim($this->textToEmbed) === '') {
            return;
        }

        $this->model->embedding_search = $semanticSearch->generateVector($this->textToEmbed);
        $this->model->saveQuietly();
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 30, 60];
    }
}
