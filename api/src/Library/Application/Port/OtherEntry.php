<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

use App\Library\Domain\InvalidValue;
use App\Library\Domain\Position;

/**
 * An entry of a playlist in its source that is no track of it, at its position there (counted over every entry, as
 * the source counts). Not a playlist item (a playlist only holds tracks of its own source): the index keeps it as a
 * row to show, greyed and inert, between the tracks. A local file or an episode has the name the source gives and who
 * made it (a local file's artists, an episode's show), either null when the source has none; an unavailable one
 * has neither.
 */
final readonly class OtherEntry
{
    public function __construct(public Position $position, public OtherEntryKind $kind, public ?string $name, public ?string $by)
    {
        if (OtherEntryKind::Unavailable === $kind && (null !== $name || null !== $by)) {
            throw new InvalidValue('An unavailable entry has no name.');
        }
    }
}
