<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\GenerateVectorEmbedding;
use App\Models\AuditLog;
use App\Models\UnitBisnis;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Laravel\Ai\Embeddings;
use RuntimeException;

final class SemanticSearchService
{
    private const int DEFAULT_SUGGEST_LIMIT = 8;

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public function apply(Builder $query, string $table, string $search, string $inputKey = 'q'): Builder
    {
        $target = $this->targetConfig($table);
        $search = trim($search);

        if ($search === '') {
            return $query;
        }

        if (($target['mode'] ?? 'vector') !== 'vector'
            || ! $this->isProviderConfigured()
            || ! $this->hasVectorColumn($table)) {
            return $this->applyTextSearch($query, $target, $search);
        }

        try {
            $embedding = $this->generateVector($search);
        } catch (\Throwable $exception) {
            report($exception);

            return $this->applyTextSearch($query, $target, $search);
        }

        $column = $table.'.embedding_search';
        $threshold = (float) config('semantic_search.distance_threshold', 0.65);

        if ($table === 'audit_logs') {
            $pattern = '%'.$search.'%';
            $query->where(function (Builder $matching) use ($column, $embedding, $threshold, $pattern): void {
                $matching->where(function (Builder $vectorQuery) use ($column, $embedding, $threshold): void {
                    $vectorQuery->whereNotNull($column)
                        ->whereRaw("({$column} <=> ?::vector) <= ?", [$embedding, $threshold]);
                })
                    ->orWhere('action', 'like', $pattern)
                    ->orWhere('description', 'like', $pattern)
                    ->orWhere('ip_address', 'like', $pattern)
                    ->orWhereRaw('CAST(changes AS TEXT) LIKE ?', [$pattern]);
            })->orderByRaw(
                'CASE WHEN action LIKE ? OR description LIKE ? OR ip_address LIKE ? OR CAST(changes AS TEXT) LIKE ? THEN 0 ELSE 1 END',
                [$pattern, $pattern, $pattern, $pattern],
            );
        } else {
            $query->where(function (Builder $matching) use ($column, $embedding, $threshold, $target, $search): void {
                $matching->where(function (Builder $vectorQuery) use ($column, $embedding, $threshold): void {
                    $vectorQuery->whereNotNull($column)
                        ->whereRaw("({$column} <=> ?::vector) <= ?", [$embedding, $threshold]);
                })->orWhere(fn (Builder $fallback) => $this->applyTextSearch($fallback, $target, $search));
            });
        }

        return $query->whereVectorSimilarTo($column, $embedding);
    }

    /**
     * Centralized driver-aware text filter for QueryBuilder and custom Eloquent queries.
     *
     * @template TBuilder of Builder<Model>|QueryBuilder
     *
     * @param  TBuilder  $query
     * @param  list<string>  $columns
     * @param  array<string, list<string>>  $relations
     * @return TBuilder
     */
    public function applyTextSearchColumns(
        Builder|QueryBuilder $query,
        string $search,
        array $columns,
        array $relations = [],
    ): Builder|QueryBuilder {
        $search = trim($search);

        if ($search === '' || ($columns === [] && $relations === [])) {
            return $query;
        }

        $pattern = '%'.$search.'%';
        $operator = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';

        return $query->where(function (Builder|QueryBuilder $matching) use ($columns, $relations, $pattern, $operator): void {
            $hasCondition = false;

            foreach ($columns as $column) {
                $method = $hasCondition ? 'orWhere' : 'where';
                $matching->{$method}($column, $operator, $pattern);
                $hasCondition = true;
            }

            if ($matching instanceof Builder) {
                foreach ($relations as $relation => $relationColumns) {
                    $method = $hasCondition ? 'orWhereHas' : 'whereHas';
                    $matching->{$method}($relation, function (Builder $relationQuery) use ($relationColumns, $pattern, $operator): void {
                        foreach ($relationColumns as $index => $relColumn) {
                            $relMethod = $index === 0 ? 'where' : 'orWhere';
                            $relationQuery->{$relMethod}($relColumn, $operator, $pattern);
                        }
                    });
                    $hasCondition = true;
                }
            }
        });
    }

    public function generateVector(string $text): string
    {
        if (trim($text) === '') {
            throw new RuntimeException('Teks untuk embedding tidak boleh kosong.');
        }

        $dimensions = (int) config('semantic_search.dimensions', 1536);
        $provider = (string) config('semantic_search.provider', 'openai');
        $model = (string) config('semantic_search.model', 'text-embedding-3-small');
        $cacheTtl = (int) config('semantic_search.cache_ttl', 86400);
        $timeout = (int) config('semantic_search.timeout', 5);

        if ($dimensions < 1 || $timeout < 1 || $cacheTtl < 0 || $provider === '' || $model === '') {
            throw new InvalidArgumentException('Konfigurasi provider embedding tidak valid.');
        }

        $cacheKey = 'semantic_vector:'.hash('sha256', $provider.':'.$model.':'.$dimensions.':'.$text);

        if ($cacheTtl > 0) {
            $cached = Cache::get($cacheKey);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $response = Embeddings::for([$text])
            ->dimensions($dimensions)
            ->cache($cacheTtl, individually: true)
            ->timeout($timeout)
            ->generate(provider: $provider, model: $model);

        $embedding = $response->first();
        if (count($embedding) !== $dimensions) {
            throw new RuntimeException('Penyedia embedding mengembalikan vektor dengan dimensi yang tidak valid.');
        }

        foreach ($embedding as $value) {
            if (! is_finite($value)) {
                throw new RuntimeException('Penyedia embedding mengembalikan nilai vektor yang tidak valid.');
            }
        }

        $vectorString = '['.implode(',', $embedding).']';

        if ($cacheTtl > 0) {
            Cache::put($cacheKey, $vectorString, now()->addSeconds($cacheTtl));
        }

        return $vectorString;
    }

    public function isProviderConfigured(): bool
    {
        $provider = (string) config('semantic_search.provider', 'openai');

        if ($provider === '') {
            return false;
        }

        $providerKey = config("ai.providers.{$provider}.key");

        return $provider !== 'openai' || ! empty($providerKey);
    }

    public function hasVectorColumn(string $table): bool
    {
        $targets = config('semantic_search.targets', []);

        if (! isset($targets[$table])
            || ($targets[$table]['mode'] ?? 'vector') !== 'vector'
            || DB::connection()->getDriverName() !== 'pgsql') {
            return false;
        }

        static $columnAvailability = [];
        $connectionName = DB::getDefaultConnection();
        $cacheKey = $connectionName.':'.$table;

        if (array_key_exists($cacheKey, $columnAvailability)) {
            return $columnAvailability[$cacheKey];
        }

        $dimensions = (int) config('semantic_search.dimensions', 1536);

        return $columnAvailability[$cacheKey] = (bool) Cache::remember(
            'semantic_vector_col:'.$cacheKey,
            3600,
            static function () use ($table, $dimensions): bool {
                $column = DB::selectOne(
                    'SELECT format_type(attribute.atttypid, attribute.atttypmod) AS type
                     FROM pg_attribute AS attribute
                     WHERE attribute.attrelid = to_regclass(?)
                       AND attribute.attname = ?
                       AND NOT attribute.attisdropped',
                    [$table, 'embedding_search'],
                );

                return ($column->type ?? null) === "vector({$dimensions})";
            },
        );
    }

    /**
     * Live suggestions for any registered table.
     *
     * @return list<array{id: int, primary: string, secondary: string}>
     */
    public function suggest(string $table, string $query, int $limit = self::DEFAULT_SUGGEST_LIMIT): array
    {
        $target = $this->targetConfig($table);
        /** @var class-string<Model> $modelClass */
        $modelClass = $target['model'];

        $builder = $modelClass::query();

        if ($table === 'users') {
            $builder->select(['id', 'name', 'username'])
                ->with('roles:id,name')
                ->orderBy('name');
        } elseif ($table === 'unit_bisnis') {
            $builder->select(['id', 'nama', 'alamat', 'is_aktif'])
                ->orderBy('nama');
        } elseif ($table === 'audit_logs') {
            $builder->select(['id', 'causer_type', 'causer_id', 'action', 'subject_type', 'description', 'created_at'])
                ->with('causer:id,name,username')
                ->orderByDesc('created_at');
        } elseif (($target['eager'] ?? []) !== []) {
            $builder->with($target['eager']);
        }

        $results = $this->apply($builder, $table, $query)
            ->limit($limit)
            ->get();

        return $results->map(static function (Model $item) use ($table): array {
            if ($item instanceof User) {
                return [
                    'id' => (int) $item->id,
                    'primary' => $item->name,
                    'secondary' => trim($item->username.' · '.$item->roles->pluck('name')->join(', '), ' ·'),
                ];
            }

            if ($item instanceof UnitBisnis) {
                return [
                    'id' => (int) $item->id,
                    'primary' => $item->nama,
                    'secondary' => trim(implode(' · ', array_filter([
                        $item->alamat,
                        $item->is_aktif ? 'Aktif' : 'Nonaktif',
                    ]))),
                ];
            }

            if ($item instanceof AuditLog) {
                return [
                    'id' => (int) $item->id,
                    'primary' => $item->description ?: $item->action,
                    'secondary' => trim(implode(' · ', array_filter([
                        $item->action,
                        $item->causer?->name,
                        $item->created_at?->format('Y-m-d H:i'),
                    ]))),
                ];
            }

            $columns = config("semantic_search.targets.{$table}.columns", ['nama']);
            $primaryCol = $columns[0] ?? 'id';
            $secondaryCol = $columns[1] ?? null;

            return [
                'id' => (int) $item->getKey(),
                'primary' => (string) ($item->getAttribute($primaryCol) ?? ''),
                'secondary' => $secondaryCol !== null ? (string) ($item->getAttribute($secondaryCol) ?? '') : '',
            ];
        })->all();
    }

    /**
     * Queue missing embeddings for all registered vector targets.
     *
     * @return array{queued: int, skipped: list<string>}
     */
    public function reindex(int $chunkSize = 100): array
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return ['queued' => 0, 'skipped' => []];
        }

        $queued = 0;
        $skipped = [];
        $targets = config('semantic_search.targets', []);

        foreach ($targets as $table => $config) {
            if (($config['mode'] ?? 'vector') !== 'vector') {
                continue;
            }

            if (! $this->hasVectorColumn($table)) {
                $skipped[] = $table;

                continue;
            }

            /** @var class-string<Model> $modelClass */
            $modelClass = $config['model'];
            $relations = $config['eager'] ?? [];

            $modelClass::query()
                ->with($relations)
                ->whereNull('embedding_search')
                ->chunkById(max(1, $chunkSize), static function ($models) use (&$queued): void {
                    foreach ($models as $model) {
                        if (! method_exists($model, 'getSemanticText')) {
                            continue;
                        }

                        GenerateVectorEmbedding::dispatch($model, $model->getSemanticText());
                        $queued++;
                    }
                });
        }

        return ['queued' => $queued, 'skipped' => $skipped];
    }

    /**
     * @return array{mode?: string, model: class-string<Model>, columns: list<string>, relations?: array<string, list<string>>, eager?: list<string>}
     */
    private function targetConfig(string $table): array
    {
        $targets = config('semantic_search.targets', []);

        if (! isset($targets[$table])) {
            throw new InvalidArgumentException("Tabel '{$table}' tidak terdaftar pada semantic_search.targets.");
        }

        return $targets[$table];
    }

    /**
     * @param  Builder<Model>  $query
     * @param  array{columns: list<string>, relations?: array<string, list<string>>}  $target
     * @return Builder<Model>
     */
    private function applyTextSearch(Builder $query, array $target, string $search): Builder
    {
        return $this->applyTextSearchColumns(
            $query,
            $search,
            $target['columns'] ?? [],
            $target['relations'] ?? [],
        );
    }
}
