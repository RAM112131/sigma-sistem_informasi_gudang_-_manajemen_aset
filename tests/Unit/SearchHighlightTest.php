<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\SearchHighlight;
use PHPUnit\Framework\TestCase;

final class SearchHighlightTest extends TestCase
{
    public function test_returns_a_single_plain_segment_when_query_is_empty(): void
    {
        self::assertSame(
            [['text' => 'Budi Santoso', 'match' => false]],
            SearchHighlight::segments('Budi Santoso', ''),
        );
    }

    public function test_splits_case_insensitive_match_into_segments(): void
    {
        self::assertSame([
            ['text' => 'Budi ', 'match' => false],
            ['text' => 'Santo', 'match' => true],
            ['text' => 'so', 'match' => false],
        ], SearchHighlight::segments('Budi Santoso', 'SANTO'));
    }

    public function test_highlights_every_occurrence_of_the_query(): void
    {
        self::assertSame([
            ['text' => 'ab', 'match' => true],
            ['text' => ' ', 'match' => false],
            ['text' => 'ab', 'match' => true],
        ], SearchHighlight::segments('ab ab', 'ab'));
    }

    public function test_supports_multibyte_characters(): void
    {
        self::assertSame([
            ['text' => 'Gudang ', 'match' => false],
            ['text' => 'Sukahati', 'match' => true],
        ], SearchHighlight::segments('Gudang Sukahati', 'sukahati'));
    }

    public function test_keeps_the_value_intact_when_nothing_matches(): void
    {
        self::assertSame(
            [['text' => 'Budi Santoso', 'match' => false]],
            SearchHighlight::segments('Budi Santoso', 'zzzzz'),
        );
    }
}
