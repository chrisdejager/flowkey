<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

use App\Library\Domain\Bpm;
use App\Library\Domain\CamelotKey;
use App\Library\Domain\Matching\LabelFilter;
use App\Library\Domain\Matching\Matcher;
use App\Library\Domain\Matching\SuggestionSort;
use App\Library\Domain\Playlist\NoItemAtPosition;
use App\Library\Domain\Playlist\UnknownPlaylist;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\Position;
use App\Library\Domain\UserId;

/** Mode Suggestions: the matches for the track at a position of the source playlist (program design, Call stack). */
final readonly class GetSuggestions
{
    public function __construct(private PlaylistDetailQuery $playlists, private SuggestionCandidates $candidates)
    {
    }

    /** @throws UnknownPlaylist|NoItemAtPosition */
    public function __invoke(UserId $user, PlaylistId $source, Position $selected, LabelFilter $filter, SuggestionSort $sort): SuggestionsView
    {
        $item = $this->itemAt($this->playlists->get($user, $source), $source, $selected);
        if (null === $item->key || null === $item->bpm) {
            return SuggestionsView::noKeyOrBpm();
        }

        $bpm = new Bpm($item->bpm);
        $keys = CamelotKey::fromString($item->key)->neighbours();
        $window = $bpm->window();
        $matches = new Matcher()->rank($bpm, $this->candidates->find($user, $source, $keys, $window), $filter, $sort);

        return new SuggestionsView(
            null,
            array_map(static fn (CamelotKey $key): string => $key->toString(), $keys),
            new BpmRange($window->low, $window->high),
            array_map(SuggestionView::of(...), $matches),
        );
    }

    private function itemAt(PlaylistDetail $playlist, PlaylistId $id, Position $position): PlaylistItemView
    {
        foreach ($playlist->items as $item) {
            if ($item->position === $position->value) {
                return $item;
            }
        }

        throw new NoItemAtPosition($id, $position);
    }
}
