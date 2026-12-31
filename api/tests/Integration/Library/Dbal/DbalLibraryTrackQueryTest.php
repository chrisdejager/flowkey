<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Dbal;

use App\Library\Application\Query\LibraryTrack;
use App\Library\Application\Sync\PlaylistIndexSync;
use App\Library\Infrastructure\Dbal\Query\DbalLibraryTrackQuery;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Shared\Domain\UserId;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\FakeSource;
use App\Tests\Support\TestUser;
use App\Tests\Support\Worker;
use PHPUnit\Framework\Attributes\Test;

final class DbalLibraryTrackQueryTest extends DatabaseTestCase
{
    #[Test]
    public function a_track_of_the_djs_playlist_as_the_dj_sees_it(): void
    {
        $this->given(['set' => ['copper']]);

        self::assertEquals(new LibraryTrack($this->recordingOf('copper'), 'Copper Wire', ['Nordvik Collective'], '8A', 104.0, 1.0, 200000), $this->byReference('copper'));
    }

    #[Test]
    public function with_the_djs_bpm_correction(): void
    {
        $this->given(['set' => ['copper']]);
        $this->connection()->insert('bpm_correction', ['user_id' => TestUser::ID, 'recording_id' => $this->recordingOf('copper'), 'factor' => 2.0]);

        $track = $this->byReference('copper');

        self::assertNotNull($track);
        self::assertSame(208.0, $track->bpm);
        self::assertSame(2.0, $track->bpmFactor);
    }

    #[Test]
    public function a_track_without_key_and_bpm_has_none(): void
    {
        $this->given(['set' => ['unknown']]);

        $track = $this->byReference('unknown');

        self::assertNotNull($track);
        self::assertNull($track->key);
        self::assertNull($track->bpm);
    }

    #[Test]
    public function a_liked_song_is_in_the_djs_library(): void
    {
        $this->given([], liked: ['copper']);

        self::assertSame('Copper Wire', $this->byReference('copper')?->title);
    }

    #[Test]
    public function a_reference_the_dj_does_not_have_is_none(): void
    {
        $this->given(['set' => ['copper']]);

        self::assertNull($this->byReference('elsewhere'));
        self::assertNull(new DbalLibraryTrackQuery($this->connection())->byReference(TestUser::id(), 'spotify', 'copper'), 'another source');
    }

    #[Test]
    public function a_track_only_in_someone_else_s_playlist_is_not_in_the_djs_library(): void
    {
        $this->given(['theirs' => ['copper']]);
        $this->connection()->insert('app_user', ['id' => self::OTHER_USER, 'display_name' => 'Other DJ']);
        $this->connection()->update('playlist', ['user_id' => self::OTHER_USER], ['external_id' => 'theirs']);

        self::assertNull($this->byReference('copper'));
        self::assertNotNull(new DbalLibraryTrackQuery($this->connection())->byReference(UserId::fromString(self::OTHER_USER), 'fake', 'copper'));
    }

    private function byReference(string $externalId): ?LibraryTrack
    {
        return new DbalLibraryTrackQuery($this->connection())->byReference(TestUser::id(), 'fake', $externalId);
    }

    private function recordingOf(string $externalId): string
    {
        $id = $this->connection()->fetchOne('SELECT recording_id FROM source_reference WHERE external_id = :id', ['id' => $externalId]);
        self::assertIsString($id, $externalId);

        return $id;
    }

    /**
     * @param array<string, list<string>> $playlists by id
     * @param list<string>                $liked     the DJ's Liked songs
     */
    private function given(array $playlists, array $liked = []): void
    {
        $store = self::getContainer()->get(FakeSourceStore::class);
        $sync = self::getContainer()->get(PlaylistIndexSync::class);
        self::assertInstanceOf(FakeSourceStore::class, $store);
        self::assertInstanceOf(PlaylistIndexSync::class, $sync);
        $store->save(new FakeSourceState(
            array_map(static fn (string $id, array $tracks): FakePlaylist => new FakePlaylist($id, $id, true, 's-'.$id, FakeSource::items($tracks)), array_keys($playlists), $playlists),
            [
                FakeSource::track('copper', bpm: 104.0, title: 'Copper Wire', artist: 'Nordvik Collective'),
                FakeSource::track('unknown', key: null, bpm: null),
                FakeSource::track('elsewhere'),
            ],
            FakeSource::items($liked),
        ));
        $sync->syncAll(TestUser::id());
        Worker::run(self::getContainer());
    }
}
