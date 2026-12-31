<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal\Query;

/** Text as a search compares it, in SQL, for what the DJ types and for what the DJ has: without case and accents, ’ as '. */
final class FoldedText
{
    /** The expression $sql folded: NFD writes an accent as a character of its own (U+0300 to U+036F), which then goes. */
    public static function of(string $sql): string
    {
        return "regexp_replace(normalize(lower(replace({$sql}, '’', '''')), NFD), U&'[\\0300-\\036f]', '', 'g')";
    }
}
