<?php

declare(strict_types=1);

namespace App\Library\Domain\Matching;

/** The order the DJ picks for the suggestions (spec, Matching rules); the value is what the API takes as `sort`. */
enum SuggestionSort: string
{
    case NewestFound = 'found';
    case NewestRelease = 'release';
    case ClosestBpm = 'bpm';
}
