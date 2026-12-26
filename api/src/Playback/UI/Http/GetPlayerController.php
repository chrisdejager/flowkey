<?php

declare(strict_types=1);

namespace App\Playback\UI\Http;

use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Query\LibraryTrackQuery;
use App\Playback\Application\Query\GetPlayerHandler;
use App\Shared\UI\InvalidQuery;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * What her player plays (PlayerView), asked at her moment: `reason` is focus or track_end, anything else answers 400
 * invalid_query. Playback answers in source terms; her view of the track comes from Library here, as PlayController
 * looks up a playlist. One `player.synced` line per question, for the success metric: how often the bar asks and what
 * Spotify played.
 */
#[Route('/api/player', name: 'player', methods: ['GET'])]
final readonly class GetPlayerController
{
    public function __construct(private GetPlayerHandler $player, private LibraryTrackQuery $tracks, private CurrentUser $user, private LoggerInterface $logger)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $reason = SyncReason::tryFrom($request->query->getString('reason')) ?? throw new InvalidQuery('reason is focus or track_end.');
        $now = ($this->player)();
        $reference = $now?->item->track;
        $track = null === $reference ? null : $this->tracks->byReference($this->user->id(), $reference->source, $reference->externalId);
        $view = PlayerView::of($now, $track);
        $this->logger->info('player.synced', [
            'reason' => $reason->value,
            'state' => $view->state,
            'in_library' => null === $now ? null : null !== $track,
            'context' => 'nothing' === $view->state ? 'none' : 'other',
            'device_kind' => null,
        ]);

        return new JsonResponse($view);
    }
}
