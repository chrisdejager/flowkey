<?php

declare(strict_types=1);

namespace App\Tests\Api\Account;

use App\Library\Application\Sync\PlaylistIndexSync;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Shared\Domain\UserId;
use App\Tests\Api\ApiTestCase;
use App\Tests\Support\FakeSource;
use App\Tests\Support\TestUser;
use App\Tests\Support\Worker;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;

/**
 * Two DJs, each logged in with the DJ's own account: each sees only their own playlists, labels and BPM corrections,
 * also where they share a recording, and cannot touch the other's playlists.
 */
final class UserSeparationTest extends ApiTestCase
{
    private const string OTHER = '019ab0c0-0000-7000-8000-0000000000bb';
    private const string LABEL = '019ab0c0-2222-7000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();
        TestUser::insert($this->service(Connection::class), self::OTHER, 'Other DJ');
        // The fake source is one library: the DJ reads it with their set, then it changes and the other DJ reads
        // theirs.
        $this->readAs(TestUser::ID, 'dj-set', 'DJ set');
        $this->readAs(self::OTHER, 'other-set', 'Other set');
    }

    #[Test]
    public function each_sees_only_the_djs_own_playlists(): void
    {
        self::assertSame(['DJ set'], $this->playlistNames());

        $this->logIn(self::OTHER, 'Other DJ');

        self::assertSame(['Other set'], $this->playlistNames());
    }

    #[Test]
    public function each_sees_only_the_djs_own_labels(): void
    {
        $this->client->jsonRequest('POST', '/api/commands/create-label', ['labelId' => self::LABEL, 'name' => 'Flowing']);
        self::assertResponseStatusCodeSame(204);

        $this->logIn(self::OTHER, 'Other DJ');
        $this->client->request('GET', '/api/labels');

        self::assertSame([], $this->json());
    }

    #[Test]
    public function a_bpm_correction_is_the_djs_only_on_a_recording_both_have(): void
    {
        $this->client->jsonRequest('POST', '/api/commands/correct-bpm', ['recordingId' => $this->recordingId('shared'), 'factor' => 2]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([2, 1], $this->factorsIn('DJ set'));

        $this->logIn(self::OTHER, 'Other DJ');

        self::assertSame([1, 1], $this->factorsIn('Other set'));
    }

    #[Test]
    public function a_command_on_the_others_playlist_is_an_unknown_playlist(): void
    {
        $own = $this->playlistId('DJ set');
        $this->logIn(self::OTHER, 'Other DJ');

        $this->client->jsonRequest('POST', '/api/commands/refresh-source-playlist', ['playlistId' => $own]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('unknown_playlist', $this->json()['error']);
        $this->client->request('GET', '/api/playlists/'.$own);
        self::assertResponseStatusCodeSame(404);
        $this->client->jsonRequest('POST', '/api/commands/play', ['source' => 'fake', 'reference' => 'shared', 'positionMs' => 0, 'playlistId' => $own]);
        self::assertResponseStatusCodeSame(404);
        self::assertSame('unknown_playlist', $this->json()['error']);
    }

    private function readAs(string $user, string $id, string $name): void
    {
        $this->service(FakeSourceStore::class)->save(new FakeSourceState(
            [new FakePlaylist($id, $name, true, 'snap-'.$id, FakeSource::items(['shared', $id.'-own']))],
            [FakeSource::track('shared'), FakeSource::track($id.'-own')],
        ));
        $this->service(PlaylistIndexSync::class)->syncAll(UserId::fromString($user));
        Worker::run(static::getContainer());
    }

    /** @return list<mixed> */
    private function playlistNames(): array
    {
        $this->client->request('GET', '/api/playlists');
        $items = $this->json()['items'];
        self::assertIsArray($items);

        return array_column($items, 'name');
    }

    /** @return list<mixed> */
    private function factorsIn(string $playlist): array
    {
        $this->client->request('GET', '/api/playlists/'.$this->playlistId($playlist));
        $items = $this->json()['items'];
        self::assertIsArray($items);

        return array_column($items, 'bpmFactor');
    }
}
