<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

use App\Library\Application\Port\MusicSource;
use App\Library\Application\Port\SourcePlaylist;
use App\Library\Application\Port\SourceTrack;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\ReleaseDate;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use Psr\Log\LoggerInterface;

/**
 * The music source of phase 1: a real adapter of the port, on a FakeSourceStore. Every call is logged at info
 * (fake_source.*), so a session's log shows what Spotify would have received.
 */
final readonly class FakeMusicSource implements MusicSource
{
    public function __construct(private FakeSourceStore $store, private LoggerInterface $logger)
    {
    }

    public function playlists(): array
    {
        $playlists = array_map(static fn (FakePlaylist $playlist): SourcePlaylist => new SourcePlaylist(
            new PlaylistReference(Source::Fake, $playlist->id),
            $playlist->name,
            new SnapshotId($playlist->snapshot),
            $playlist->editable,
            true, // the fake holds the items of every playlist
            \count($playlist->items),
        ), $this->store->load()->playlists);

        $this->logger->info('fake_source.playlists', ['count' => \count($playlists)]);

        return $playlists;
    }

    public function items(PlaylistReference $playlist): array
    {
        if (Source::Fake !== $playlist->source) {
            throw new \LogicException(\sprintf('The fake source has no %s playlists.', $playlist->source->value));
        }
        $state = $this->store->load();
        $items = $this->tracks($state, $state->playlist($playlist->externalId)->items);

        $this->logger->info('fake_source.items', ['playlist' => $playlist->externalId, 'count' => \count($items)]);

        return $items;
    }

    public function likedSongs(): array
    {
        $state = $this->store->load();
        $likedSongs = $this->tracks($state, $state->likedSongs);

        $this->logger->info('fake_source.liked_songs', ['count' => \count($likedSongs)]);

        return $likedSongs;
    }

    /**
     * @param list<FakeItem> $items
     *
     * @return list<SourceTrack>
     */
    private function tracks(FakeSourceState $state, array $items): array
    {
        return array_map(static function (FakeItem $item) use ($state): SourceTrack {
            $track = $state->track($item->track);

            return new SourceTrack(
                new TrackReference(Source::Fake, $track->id),
                $track->title,
                $track->artists,
                $track->durationMs,
                $track->isrc,
                null === $track->released ? null : ReleaseDate::fromSourceString($track->released),
                null === $item->addedAt ? null : new \DateTimeImmutable($item->addedAt),
            );
        }, $items);
    }
}
