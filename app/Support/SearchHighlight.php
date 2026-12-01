<?php

declare(strict_types=1);

namespace App\Support;

final class SearchHighlight
{
    /**
     * Split a value into plain and matching segments so Blade can render the
     * matches with <mark> without ever injecting unescaped HTML.
     *
     * @return list<array{text: string, match: bool}>
     */
    public static function segments(string $value, string $query): array
    {
        $query = trim($query);

        if ($query === '') {
            return [['text' => $value, 'match' => false]];
        }

        $length = mb_strlen($value);
        $needleLength = mb_strlen($query);
        $haystack = mb_strtolower($value);
        $needle = mb_strtolower($query);
        $segments = [];
        $offset = 0;

        while (($position = mb_strpos($haystack, $needle, $offset)) !== false) {
            if ($position > $offset) {
                $segments[] = [
                    'text' => mb_substr($value, $offset, $position - $offset),
                    'match' => false,
                ];
            }

            $segments[] = [
                'text' => mb_substr($value, $position, $needleLength),
                'match' => true,
            ];

            $offset = $position + $needleLength;
        }

        if ($offset < $length) {
            $segments[] = [
                'text' => mb_substr($value, $offset),
                'match' => false,
            ];
        }

        return $segments === [] ? [['text' => $value, 'match' => false]] : $segments;
    }
}
