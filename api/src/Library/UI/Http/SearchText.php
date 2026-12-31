<?php

declare(strict_types=1);

namespace App\Library\UI\Http;

use App\Shared\UI\InvalidQuery;
use Symfony\Component\HttpFoundation\Request;

/** The text the DJ searches for, in the query parameter `q` of every endpoint that searches; '' without one. */
final class SearchText
{
    /** Valid UTF-8 without a NUL byte, which the database refuses or cuts at; anything else answers 400 invalid_query. */
    public static function in(Request $request): string
    {
        $search = $request->query->getString('q');

        return mb_check_encoding($search, 'UTF-8') && !str_contains($search, "\0")
            ? $search
            : throw new InvalidQuery('q is text (UTF-8) without a NUL byte.');
    }
}
