<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/**
 * The words of a search in the DJ's library: text as the app shows it ("Mebel Nelo, The Barefoot Pines", "Artist -
 * Title") finds the track, so the punctuation around a word does not count.
 */
final class SearchWords
{
    /** Each word is looked for in every track of the DJ's library, so a pasted text must not hold hundreds. */
    private const int MAX = 20;
    private const string AROUND_A_WORD = ',.;:!?()[]{}"“”„«»\'‘’–—-';

    /** @return list<string> the different words, at most 20; signs without a letter or digit only when there is nothing else */
    public static function of(string $search): array
    {
        preg_match_all('/\S+/u', $search, $matches);
        $signs = $matches[0];
        $words = array_filter($signs, static fn (string $word): bool => 1 === preg_match('/[\p{L}\p{N}]/u', $word));
        $words = array_map(static fn (string $word): string => mb_trim($word, self::AROUND_A_WORD), $words);

        return \array_slice(array_unique([] === $words ? $signs : $words), 0, self::MAX);
    }
}
