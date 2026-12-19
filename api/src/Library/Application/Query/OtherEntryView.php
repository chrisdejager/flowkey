<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/**
 * An other entry of a PlaylistDetail (a local file, an episode, a track Spotify removed): a greyed row at its own
 * position, never played, changed or labelled.
 */
final readonly class OtherEntryView
{
    /**
     * @param int         $sourcePosition its position in the source (0-based), where it shows between the items
     * @param string      $kind           local_file, episode or unavailable (OtherEntryKind)
     * @param string|null $name           the name the source gives; null when none, and always for an unavailable one
     * @param string|null $by             a local file's artists or an episode's show; null when none
     */
    public function __construct(public int $sourcePosition, public string $kind, public ?string $name, public ?string $by)
    {
    }
}
