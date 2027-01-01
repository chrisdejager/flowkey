<?php

declare(strict_types=1);

namespace App\Tests\Api\Library;

use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakeMusicSource;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Library\Infrastructure\Fake\FakeTrack;
use App\Tests\Api\ApiTestCase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;

/** POST /api/commands/like-track: a track that plays but is not in the DJ's library goes into their Liked songs. */
final class LikeTrackTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot(); // one container for all requests of a test, as in the app: the fake source stays
        $this->service(FakeSourceStore::class)->save(new FakeSourceState(
            [new FakePlaylist('p1', 'Flowing 2025', true, 's1', [new FakeItem('copper', '2025-01-01T12:00:00+00:00')])],
            [new FakeTrack('copper', 'Copper Wire', ['Nordvik Collective'], 200000, null, null, null, null),
                new FakeTrack('sunday', 'Sunday Bells', ['Ama Lindqvist'], 305000, null, null, null, null)],
        ));
        $this->readLibrary();
    }

    #[Test]
    public function it_is_in_the_source_s_liked_songs_and_in_the_djs_library_at_once(): void
    {
        $this->like('sunday');

        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $this->client->getResponse()->getContent());
        self::assertSame(['sunday'], $this->likedInTheSource());
        $this->client->request('GET', '/api/index');
        self::assertSame(2, $this->json()['tracks']);
        self::assertSame(1, $this->service(Connection::class)->fetchOne(
            'SELECT count(*) FROM found_on f JOIN source_reference sr ON sr.recording_id = f.recording_id WHERE sr.external_id = ?', ['sunday']));
    }

    #[Test]
    public function the_same_track_again_changes_nothing(): void
    {
        $this->like('sunday');
        $this->like('sunday');

        self::assertResponseStatusCodeSame(204);
        self::assertSame(['sunday'], $this->likedInTheSource());
        self::assertSame(1, $this->likedInTheIndex());
    }

    #[Test]
    public function a_login_from_before_the_permission_answers_409_and_changes_nothing(): void
    {
        $this->service(FakeMusicSource::class)->missPermissionNext();

        $this->like('sunday');

        $this->assertRefused('permission_missing');
    }

    #[Test]
    public function a_track_the_source_refuses_answers_409_and_changes_nothing(): void
    {
        $this->service(FakeMusicSource::class)->refuseNextChange();
        $this->like('sunday');
        $this->assertRefused('change_refused');

        $this->like('unknown');
        $this->assertRefused('change_refused');
    }

    #[Test]
    public function a_source_flowkey_does_not_know_answers_400(): void
    {
        $this->client->request('POST', '/api/commands/like-track', server: ['CONTENT_TYPE' => 'application/json'], content: '{"source":"vinyl","reference":"sunday"}');

        self::assertResponseStatusCodeSame(400);
    }

    private function assertRefused(string $code): void
    {
        self::assertResponseStatusCodeSame(409);
        self::assertSame($code, $this->json()['error']);
        self::assertSame([], $this->likedInTheSource());
        self::assertSame(0, $this->likedInTheIndex());
    }

    private function like(string $reference): void
    {
        $this->client->request('POST', '/api/commands/like-track', server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['source' => 'fake', 'reference' => $reference], \JSON_THROW_ON_ERROR));
    }

    /** @return list<string> */
    private function likedInTheSource(): array
    {
        return array_map(static fn (FakeItem $item): string => $item->track, $this->service(FakeSourceStore::class)->load()->likedSongs);
    }

    private function likedInTheIndex(): mixed
    {
        return $this->service(Connection::class)->fetchOne('SELECT count(*) FROM liked_song');
    }
}
