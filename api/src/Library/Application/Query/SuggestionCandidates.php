<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

use App\Library\Domain\BpmWindow;
use App\Library\Domain\CamelotKey;
use App\Library\Domain\Matching\Candidate;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\UserId;

interface SuggestionCandidates
{
    /**
     * Her Liked songs in the source playlist's source with a key in $keys and a BPM in $window, not in the source
     * playlist (also not under another reference of the same recording), with found on. One per recording.
     *
     * @param list<CamelotKey> $keys
     *
     * @return list<Candidate>
     */
    public function find(UserId $user, PlaylistId $source, array $keys, BpmWindow $window): array;
}
