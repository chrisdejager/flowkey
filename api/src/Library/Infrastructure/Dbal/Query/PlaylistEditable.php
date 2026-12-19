<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal\Query;

/**
 * Whether Flowkey may insert into and remove from a playlist, as the read models show it: she owns it or collaborates
 * on it, and it holds no entry the index leaves out (Playlist::holdsOtherEntries). Playlist::assertCanInsert and
 * assertCanRemove refuse a change to any other playlist.
 */
final class PlaylistEditable
{
    public const string COLUMN = '(editable AND NOT holds_other_entries)';
}
