<?php

declare(strict_types=1);

namespace App\Tests\Api\Library;

use App\Library\Infrastructure\Fake\FakeMusicSource;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Tests\Api\ApiTestCase;
use Doctrine\DBAL\Connection;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** POST /api/commands/create-playlist on the fixture sample: "Friday 9.1.2027", a name no other test uses. */
final class CreatePlaylistTest extends ApiTestCase
{
    private const string ID = '0193a0f0-0000-7000-8000-00000000c001';
    private const string OTHER_ID = '0193a0f0-0000-7000-8000-00000000c002';
    private const string OTHER_USER = '019ab0c0-0000-7000-8000-0000000000ff';
    private const string NAME = 'Friday 9.1.2027';
    private const string BASALT_CHOIR = 'En4g7xwXRfYqPjzGOVHUxw'; // the reference in her Liked songs

    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot(); // one container for all requests of a test, as in the app: the fake source stays
        $this->givenTheSample();
    }

    #[Test]
    public function create_answers_204_and_an_empty_playlist_is_in_the_source_and_in_her_library(): void
    {
        $this->create(self::ID, '  '.self::NAME.' ');

        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $this->client->getResponse()->getContent());
        self::assertSame([[self::NAME, true, []]], array_map(static fn (FakePlaylist $made): array => [$made->name, $made->editable, $made->items], $this->made()));
        self::assertSame(['id' => self::ID, 'name' => self::NAME, 'snapshotId' => $this->made()[0]->snapshot, 'editable' => true, 'holdsOtherEntries' => false,
            'itemsKnown' => true, 'items' => [], 'otherEntries' => []], $this->playlist());
        $this->client->request('GET', '/api/playlists?q=friday+9');
        self::assertSame([['id' => self::ID, 'name' => self::NAME, 'trackCount' => 0, 'editable' => true]], $this->json()['items']);
    }

    #[Test]
    public function the_same_id_again_makes_no_second_playlist_also_under_another_name(): void
    {
        $this->create(self::ID, self::NAME);
        $this->create(self::ID, self::NAME);
        self::assertResponseStatusCodeSame(204);
        $this->create(self::ID, 'Saturday');
        self::assertResponseStatusCodeSame(204);

        self::assertCount(1, $this->made());
        self::assertSame(self::NAME, $this->playlist()['name']);
    }

    #[Test]
    public function two_playlists_may_have_the_same_name_as_in_spotify(): void
    {
        $this->create(self::ID, self::NAME);
        $this->create(self::OTHER_ID, self::NAME);

        self::assertResponseStatusCodeSame(204);
        self::assertCount(2, $this->made());
    }

    #[Test]
    public function the_first_focus_refresh_changes_nothing_and_a_first_track_goes_in_at_the_start(): void
    {
        $this->create(self::ID, self::NAME);
        $before = $this->playlist();

        $this->command('refresh-source-playlist', ['playlistId' => self::ID]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame($before, $this->playlist());

        $this->command('insert-track', ['playlistId' => self::ID, 'snapshotId' => $before['snapshotId'], 'position' => 0, 'source' => 'fake', 'reference' => self::BASALT_CHOIR]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([self::BASALT_CHOIR], array_map(static fn ($item): string => $item->track, $this->made()[0]->items));
        $items = $this->playlist()['items'];
        self::assertIsArray($items);
        self::assertSame(['Basalt Choir'], array_column($items, 'title'));
    }

    #[Test]
    public function the_next_library_read_gives_it_its_place_and_keeps_its_id(): void
    {
        $this->create(self::ID, self::NAME);

        $this->readLibrary();

        self::assertSame([['id' => self::ID, 'source_position' => 0]],
            $this->service(Connection::class)->fetchAllAssociative('SELECT id, source_position FROM playlist WHERE name = :name', ['name' => self::NAME]));
    }

    /** @return iterable<string, array{string, string}> */
    public static function badNames(): iterable
    {
        yield 'empty' => ['', 'invalid_command'];
        yield 'only spaces' => ['   ', 'invalid_playlist_name'];
        yield '101 characters' => [str_repeat('a', 101), 'invalid_playlist_name'];
        yield 'a NUL' => ["Fri\0day", 'invalid_playlist_name'];
    }

    #[Test]
    #[DataProvider('badNames')]
    public function a_bad_name_answers_400_and_makes_nothing(string $name, string $error): void
    {
        $before = $this->service(FakeSourceStore::class)->load();

        $this->create(self::ID, $name);

        self::assertResponseStatusCodeSame(400);
        self::assertSame($error, $this->json()['error']);
        self::assertSame($before, $this->service(FakeSourceStore::class)->load());
        $this->assertNotIndexed();
    }

    #[Test]
    public function a_source_that_refuses_answers_409_and_one_that_is_busy_503_and_the_same_id_can_try_again(): void
    {
        $source = $this->service(FakeMusicSource::class);

        $source->refuseNextChange();
        $this->create(self::ID, self::NAME);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('change_refused', $this->json()['error']);
        $this->assertNotIndexed();

        $source->busyNext(new \DateTimeImmutable('2099-01-01T12:00:00+00:00'));
        $this->create(self::ID, self::NAME);
        self::assertResponseStatusCodeSame(503);
        self::assertSame(['source_unavailable', '2099-01-01T12:00:00+00:00'], [$this->json()['error'], $this->json()['retryAt']]);
        self::assertCount(0, $this->made());
        $this->assertNotIndexed();

        $this->create(self::ID, self::NAME);
        self::assertResponseStatusCodeSame(204);
        self::assertCount(1, $this->made());
    }

    #[Test]
    public function her_name_for_it_is_in_no_log_line_whether_it_is_made_refused_busy_or_fails(): void
    {
        $log = $this->logOfEveryChannel();
        $source = $this->service(FakeMusicSource::class);

        $this->create(self::ID, self::NAME);
        self::assertResponseStatusCodeSame(204);
        $source->refuseNextChange();
        $this->create(self::OTHER_ID, self::NAME);
        self::assertResponseStatusCodeSame(409);
        $source->busyNext();
        $this->create(self::OTHER_ID, self::NAME);
        self::assertResponseStatusCodeSame(503);
        $this->create(self::OTHER_ID, self::NAME.str_repeat('.', 100));
        self::assertResponseStatusCodeSame(400);
        // An error nobody expected: the index refuses the row, as the id is another user's already.
        $db = $this->service(Connection::class);
        $db->insert('app_user', ['id' => self::OTHER_USER, 'display_name' => 'Other DJ']);
        $db->insert('playlist', ['id' => self::OTHER_ID, 'user_id' => self::OTHER_USER, 'source' => 'fake', 'external_id' => 'theirs', 'name' => 'Their set',
            'snapshot_id' => 's1', 'editable' => 'true', 'items_known' => 'true', 'track_count' => 0]);
        $this->create(self::OTHER_ID, self::NAME);
        self::assertResponseStatusCodeSame(500);

        $lines = array_map(static fn ($record): string => \is_string($record->formatted) ? $record->formatted : self::fail('not formatted'), $log->getRecords());
        self::assertCount(5, array_filter($lines, static fn (string $line): bool => str_contains($line, '"command":"CreatePlaylist"') && str_contains($line, '(not logged)')));
        self::assertNotEmpty(array_filter($lines, static fn (string $line): bool => str_contains($line, 'fake_source.create')));
        self::assertNotEmpty(array_filter($lines, static fn (string $line): bool => str_contains($line, 'UniqueConstraintViolationException')));
        self::assertSame([], array_values(array_filter($lines, static fn (string $line): bool => str_contains($line, 'Friday'))));
    }

    #[Test]
    public function a_body_without_a_uuid_answers_400(): void
    {
        $this->create('new', self::NAME);

        self::assertResponseStatusCodeSame(400);
        self::assertSame('invalid_command', $this->json()['error']);
    }

    private function create(string $id, string $name): void
    {
        $this->command('create-playlist', ['playlistId' => $id, 'name' => $name]);
    }

    /** @param array<string, mixed> $body */
    private function command(string $name, array $body): void
    {
        $this->client->request('POST', '/api/commands/'.$name, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($body, \JSON_THROW_ON_ERROR));
    }

    /** @return array<mixed> */
    private function playlist(): array
    {
        $this->client->request('GET', '/api/playlists/'.self::ID);
        self::assertResponseIsSuccessful();

        return $this->json();
    }

    /** @return list<FakePlaylist> the playlists of that name in the fake source */
    private function made(): array
    {
        return array_values(array_filter($this->service(FakeSourceStore::class)->load()->playlists, static fn (FakePlaylist $playlist): bool => self::NAME === $playlist->name));
    }

    private function assertNotIndexed(): void
    {
        self::assertSame(0, $this->service(Connection::class)->fetchOne('SELECT count(*) FROM playlist WHERE id = :id', ['id' => self::ID]));
    }

    /** What every channel logs from here on, at the level and in the format of production (config/packages/monolog.yaml). */
    private function logOfEveryChannel(): TestHandler
    {
        $log = new TestHandler(Level::Info);
        $log->setFormatter(new JsonFormatter());
        foreach (['', '.request', '.messenger', '.doctrine', '.security', '.php'] as $channel) {
            $logger = self::getContainer()->get('monolog.logger'.$channel);
            self::assertInstanceOf(Logger::class, $logger);
            $logger->pushHandler($log);
        }

        return $log;
    }
}
