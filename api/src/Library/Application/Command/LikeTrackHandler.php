<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

use App\Library\Application\Lookup\AudioLookupQueue;
use App\Library\Application\Port\ChangeRefused;
use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Port\MusicSource;
use App\Library\Application\Port\PermissionMissing;
use App\Library\Application\Sync\EarliestAddedAt;
use App\Library\Application\Sync\FoundOnStore;
use App\Library\Application\Sync\LikedSongStore;
use App\Library\Application\Sync\RecordingResolver;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use App\Shared\Application\Transaction;
use Psr\Clock\ClockInterface;

/**
 * The source first, then the index, as for every change: the track is in the pool at once, and its key and BPM are
 * looked up like any new recording's. The same command again changes nothing. A library read that had just fetched the
 * Liked songs can still drop it from the index; the next read brings it back.
 */
final readonly class LikeTrackHandler
{
    public function __construct(
        private CurrentUser $user,
        private MusicSource $source,
        private RecordingResolver $recordings,
        private LikedSongStore $likedSongs,
        private FoundOnStore $foundOn,
        private AudioLookupQueue $audioLookup,
        private Transaction $transaction,
        private ClockInterface $clock,
    ) {
    }

    /** @throws ChangeRefused|PermissionMissing */
    public function __invoke(LikeTrack $command): void
    {
        $user = $this->user->id();
        $track = $this->source->like(new TrackReference(Source::from($command->source), $command->reference), $this->clock->now());
        $this->transaction->run(function () use ($user, $track): void {
            $earliest = new EarliestAddedAt();
            $earliest->add($this->recordings->resolveAll([$track])[0], $track->addedAt);
            $this->likedSongs->add($user, $track);
            $this->foundOn->recordEarliest($user, $earliest->byRecording());
        });
        $this->audioLookup->queue();
    }
}
