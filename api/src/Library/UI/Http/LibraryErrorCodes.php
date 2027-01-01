<?php

declare(strict_types=1);

namespace App\Library\UI\Http;

use App\Library\Application\Port\ChangeRefused;
use App\Library\Application\Port\PermissionMissing;
use App\Library\Domain\Label\InvalidLabelName;
use App\Library\Domain\Label\LabelNameTaken;
use App\Library\Domain\Label\UnknownLabel;
use App\Library\Domain\Playlist\InvalidPlaylistName;
use App\Library\Domain\Playlist\NoItemAtPosition;
use App\Library\Domain\Playlist\PlaylistChanged;
use App\Library\Domain\Playlist\PlaylistHoldsOtherEntries;
use App\Library\Domain\Playlist\PlaylistNotEditable;
use App\Library\Domain\Playlist\PositionOutOfRange;
use App\Library\Domain\Playlist\UnknownPlaylist;
use App\Shared\UI\ErrorCodeMap;

/** The Library's refusals as the API answers them. */
final class LibraryErrorCodes implements ErrorCodeMap
{
    public function map(): array
    {
        return [
            UnknownPlaylist::class => [404, 'unknown_playlist'],
            NoItemAtPosition::class => [404, 'no_item_at_position'],
            PositionOutOfRange::class => [400, 'invalid_command'],
            PlaylistChanged::class => [409, 'playlist_changed'],
            PlaylistNotEditable::class => [409, 'playlist_not_editable'],
            PlaylistHoldsOtherEntries::class => [409, 'playlist_holds_other_entries'],
            ChangeRefused::class => [409, 'change_refused'],
            PermissionMissing::class => [409, 'permission_missing'],
            UnknownLabel::class => [404, 'unknown_label'],
            LabelNameTaken::class => [409, 'label_name_taken'],
            InvalidLabelName::class => [400, 'invalid_label_name'],
            InvalidPlaylistName::class => [400, 'invalid_playlist_name'],
        ];
    }
}
