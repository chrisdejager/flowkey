<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal\Query;

/**
 * Whether Flowkey may insert into, remove from and move in a playlist, as the read models show it: the DJ owns it or
 * collaborates on it, and it holds no entry the index leaves out (Playlist::holdsOtherEntries). Playlist::assertCanInsert,
 * assertCanRemove and assertCanMove refuse a change to any other playlist.
 */
final class PlaylistEditable
{
    public const string COLUMN = '(editable AND NOT holds_other_entries)';
}
