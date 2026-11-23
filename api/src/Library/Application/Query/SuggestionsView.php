<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/** GET /api/playlists/{id}/items/{position}/suggestions. */
final readonly class SuggestionsView
{
    public const string NO_KEY_OR_BPM = 'no_key_or_bpm';

    /**
     * @param string|null          $reason      why there are no suggestions at all: no_key_or_bpm; null otherwise
     * @param list<string>         $keys        the Camelot codes a match may have
     * @param BpmRange|null        $bpm         the BPM a match may have, limits included
     * @param list<SuggestionView> $suggestions sorted
     */
    public function __construct(public ?string $reason, public array $keys, public ?BpmRange $bpm, public array $suggestions)
    {
    }

    /** The selected track has no key or no BPM, so it gets no suggestions (spec, Matching rules). */
    public static function noKeyOrBpm(): self
    {
        return new self(self::NO_KEY_OR_BPM, [], null, []);
    }
}
