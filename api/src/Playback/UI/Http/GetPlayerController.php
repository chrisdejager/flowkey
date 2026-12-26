<?php

declare(strict_types=1);

namespace App\Playback\UI\Http;

use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Query\LibraryTrackQuery;
use App\Library\Application\Query\PlaylistsQuery;
use App\Library\Application\Query\PlaylistSummary;
use App\Playback\Application\Query\GetPlayerHandler;
use App\Playback\Domain\NowPlaying;
use App\Shared\UI\InvalidQuery;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * What her player plays (PlayerView), asked at her moment: `reason` is focus or track_end, anything else answers 400
 * invalid_query. Playback answers in source terms; her view of the track and the playlist of hers it plays in come from
 * Library here, as PlayController looks up a playlist. One `player.synced` line per question, for the success metric: how often the bar asks and what
 * Spotify played (its state and context as Spotify reports them, whatever the bar is answered).
 */
#[Route('/api/player', name: 'player', methods: ['GET'])]
final readonly class GetPlayerController
{
    public function __construct(
        private GetPlayerHandler $player,
        private LibraryTrackQuery $tracks,
        private PlaylistsQuery $playlists,
        private CurrentUser $user,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $reason = SyncReason::tryFrom($request->query->getString('reason')) ?? throw new InvalidQuery('reason is focus or track_end.');
        $now = ($this->player)();
        $reference = $now?->item->track;
        $track = null === $reference ? null : $this->tracks->byReference($this->user->id(), $reference->source, $reference->externalId);
        $this->logger->info('player.synced', [
            'reason' => $reason->value,
            'state' => null === $now ? 'nothing' : ($now->playing ? 'playing' : 'paused'),
            'in_library' => null === $now ? null : null !== $track,
            'context' => self::context($now),
            'device_kind' => null,
        ]);

        return new JsonResponse(PlayerView::of($now, $track, null === $track ? null : $this->playlist($now)));
    }

    /** The playlist of hers it plays in, asked only for a track of hers (else nothing plays); null without a playlist context. */
    private function playlist(?NowPlaying $now): ?PlaylistSummary
    {
        $in = $now?->in;

        return null === $in ? null : $this->playlists->byReference($this->user->id(), $in->source, $in->externalId);
    }

    /** Where Spotify plays it from, for the log: a playlist, another context (an album, her Liked songs), or none. */
    private static function context(?NowPlaying $now): string
    {
        if (null === $now || (null === $now->in && !$now->inAnotherContext)) {
            return 'none';
        }

        return null === $now->in ? 'other' : 'playlist';
    }
}
