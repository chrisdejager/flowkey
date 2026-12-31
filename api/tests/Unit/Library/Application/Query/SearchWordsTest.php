<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Application\Query;

use App\Library\Application\Query\SearchWords;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SearchWordsTest extends TestCase
{
    /** @return iterable<string, array{string, list<string>}> */
    public static function searches(): iterable
    {
        yield 'nothing' => ['', []];
        yield 'only spaces' => [" \t ", []];
        yield 'words, whatever the spaces' => ["  nomad \u{00A0} track\n", ['nomad', 'track']];
        yield 'artists as the app shows them' => ['Mebel Nelo, The Barefoot Pines', ['Mebel', 'Nelo', 'The', 'Barefoot', 'Pines']];
        yield 'artist and title with a dash' => ['Mebel Nelo - Unfold – Towards', ['Mebel', 'Nelo', 'Unfold', 'Towards']];
        yield 'punctuation around words' => ['“Unfold” (feat. ‘Lune’) [Live]!', ['Unfold', 'feat', 'Lune', 'Live']];
        yield 'punctuation inside words stays' => ['AC/DC Don\'t P!nk a_b', ['AC/DC', 'Don\'t', 'P!nk', 'a_b']];
        yield 'signs that belong to a word stay' => ['100% (C#)', ['100%', 'C#']];
        yield 'a digit makes a word' => ['7 -', ['7']];
        yield 'letters outside ASCII make a word' => ['Ő &', ['Ő']];
        yield 'signs count when there is nothing else' => ['%', ['%']];
        yield 'also with punctuation' => ['!!! -', ['!!!', '-']];
        yield 'each word once' => ['rain (rain) deep rain', ['rain', 'deep']];
    }

    /** @param list<string> $words */
    #[Test]
    #[DataProvider('searches')]
    public function the_words_that_count(string $search, array $words): void
    {
        self::assertSame($words, SearchWords::of($search));
    }

    #[Test]
    public function at_most_twenty_different_words(): void
    {
        $words = array_map(static fn (int $n): string => 'word'.$n, range(1, 21));

        self::assertSame(\array_slice($words, 0, 20), SearchWords::of('word1 word1 '.implode(' ', $words)));
    }
}
