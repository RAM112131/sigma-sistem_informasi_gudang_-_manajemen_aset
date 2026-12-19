<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

final class ActivityLogChangeFormatter
{
    /**
     * @var array<string, string>
     */
    private const array LABELS = [
        'id' => 'ID',
        'name' => 'Nama',
        'nama' => 'Nama',
        'username' => 'Username',
        'password' => 'Kata Sandi',
        'is_aktif' => 'Status Aktif',
        'roles' => 'Role',
        'unit_bisnis' => 'Unit Bisnis',
        'unit_bisnis_ids' => 'ID Unit Bisnis',
        'recording_scopes' => 'Cakupan Recording',
        'permissions' => 'Permission',
        'description' => 'Keterangan',
        'kode' => 'Kode',
        'created_count' => 'Permission Baru',
        'discovered_count' => 'Total Permission Terdeteksi',
        'created_at' => 'Dibuat Pada',
        'updated_at' => 'Diperbarui Pada',
        'deleted_at' => 'Dihapus Pada',
    ];

    /**
     * @return array{rows: array<int, array<string, mixed>>, field_count: int, summary: string}
     */
    public static function format(mixed $changes): array
    {
        $changes = self::decodeChanges($changes);

        if ($changes === []) {
            return [
                'rows' => [],
                'field_count' => 0,
                'summary' => 'Tanpa rincian perubahan',
            ];
        }

        $hasComparison = array_key_exists('sebelum', $changes) || array_key_exists('sesudah', $changes);
        $before = $hasComparison ? self::toComparableArray($changes['sebelum'] ?? null) : [];
        $after = $hasComparison
            ? self::toComparableArray($changes['sesudah'] ?? null)
            : self::toComparableArray($changes);

        $rows = [];
        $keys = array_keys($before + $after);

        foreach ($keys as $key) {
            $key = (string) $key;
            $existsBefore = array_key_exists($key, $before);
            $existsAfter = array_key_exists($key, $after);
            $beforeValue = $existsBefore ? $before[$key] : null;
            $afterValue = $existsAfter ? $after[$key] : null;

            if ($hasComparison && $existsBefore && $existsAfter && $beforeValue == $afterValue) {
                continue;
            }

            $status = match (true) {
                ! $existsBefore => 'added',
                ! $existsAfter => 'removed',
                default => 'changed',
            };

            $rows[] = [
                'key' => $key,
                'label' => self::labelForKey($key),
                'before' => $existsBefore ? self::normalizeValue($beforeValue, $key) : null,
                'after' => $existsAfter ? self::normalizeValue($afterValue, $key) : null,
                'status' => $status,
                'status_label' => match ($status) {
                    'added' => 'Ditambahkan',
                    'removed' => 'Dihapus',
                    default => 'Diubah',
                },
            ];
        }

        $count = count($rows);

        return [
            'rows' => $rows,
            'field_count' => $count,
            'summary' => self::summaryFor($rows),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function decodeChanges(mixed $changes): array
    {
        if (is_string($changes)) {
            $decoded = json_decode($changes, true);

            if (json_last_error() === JSON_ERROR_NONE) {
                $changes = $decoded;
            }
        }

        if (is_object($changes)) {
            $changes = (array) $changes;
        }

        return is_array($changes) ? $changes : [];
    }

    /**
     * @return array<string, mixed>
     */
    private static function toComparableArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if ($value === null || $value === '') {
            return [];
        }

        return ['nilai' => $value];
    }

    /**
     * @return array{type: string, items: array<int, string>, tone?: string}
     */
    private static function normalizeValue(mixed $value, string $key): array
    {
        if ($value === null || $value === '') {
            return ['type' => 'empty', 'items' => []];
        }

        if (is_bool($value)) {
            if ($key === 'is_aktif') {
                return [
                    'type' => 'boolean',
                    'tone' => $value ? 'success' : 'critical',
                    'items' => [$value ? 'Aktif' : 'Nonaktif'],
                ];
            }

            return [
                'type' => 'boolean',
                'tone' => $value ? 'success' : 'neutral',
                'items' => [$value ? 'Ya' : 'Tidak'],
            ];
        }

        if (is_array($value)) {
            $items = [];
            $isList = array_is_list($value);

            foreach ($value as $itemKey => $itemValue) {
                $text = self::stringify($itemValue);

                if ($text === '') {
                    continue;
                }

                $items[] = $isList
                    ? $text
                    : self::labelForKey((string) $itemKey).': '.$text;
            }

            if ($items === []) {
                return ['type' => 'empty', 'items' => []];
            }

            return ['type' => 'list', 'items' => $items];
        }

        if (is_object($value)) {
            $text = self::stringify((array) $value);

            return $text === ''
                ? ['type' => 'empty', 'items' => []]
                : ['type' => 'text', 'items' => [$text]];
        }

        return ['type' => 'text', 'items' => [(string) $value]];
    }

    private static function stringify(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'Ya' : 'Tidak';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        if (is_object($value)) {
            $value = (array) $value;
        }

        if (! is_array($value)) {
            return '';
        }

        $parts = [];
        $isList = array_is_list($value);

        foreach ($value as $key => $item) {
            $text = self::stringify($item);

            if ($text === '') {
                continue;
            }

            $parts[] = $isList
                ? $text
                : self::labelForKey((string) $key).': '.$text;
        }

        return implode(', ', $parts);
    }

    private static function labelForKey(string $key): string
    {
        return self::LABELS[$key] ?? Str::headline($key);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private static function summaryFor(array $rows): string
    {
        $count = count($rows);

        if ($count === 0) {
            return 'Tidak ada perubahan nilai';
        }

        $statuses = array_unique(array_column($rows, 'status'));

        if ($statuses === ['added']) {
            return $count.' data ditambahkan';
        }

        if ($statuses === ['removed']) {
            return $count.' data dihapus';
        }

        return $count.' field diubah';
    }
}
