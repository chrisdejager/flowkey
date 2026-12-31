<?php

declare(strict_types=1);

namespace App\Tests\Api\Account;

use App\Account\UI\Console\DemoReset;
use App\Account\UI\Schedule\ResetDemo;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Library\Infrastructure\Fake\Sample\SampleLibrary;
use App\Shared\Application\CommandBus;
use App\Tests\Api\ApiTestCase;
use App\Tests\Support\Worker;
use Doctrine\DBAL\Connection;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The demo's nightly reset, whole (flowkey:demo:reset, and ResetDemo from the schedule `demo` in the worker): whatever
 * the visitors changed, the demo goes back to the made-up library as it was seeded, read for Test DJ, without labels; a
 * visitor who had it open is logged out and logs in again. Every reset reads the whole made-up library (seconds), so
 * these tests count for no coverage: Infection would skip the mutants they cover as too slow. The parts are covered
 * in tests/Integration/Account/Console/DemoResetCommandTest, with a stand-in read.
 */
#[CoversNothing]
final class DemoResetTest extends ApiTestCase
{
    private const string LABEL = '019ab0c0-2222-7000-8000-0000000000d1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->logOut();
        $this->client->disableReboot();
    }

    #[Test]
    public function a_reset_takes_back_what_the_dj_inserted_removed_and_labelled_and_logs_the_dj_out(): void
    {
        $this->reset();
        $seeded = $this->library();
        $this->demoLogin();
        $set = $this->playlistOf(SampleLibrary::CASES_SET);
        $this->command('insert-track', ['playlistId' => $set, 'snapshotId' => $this->snapshotOf($set), 'position' => 0, 'source' => 'fake', 'reference' => $this->trackNotIn($set)]);
        $this->command('remove-track', ['playlistId' => $set, 'snapshotId' => $this->snapshotOf($set), 'position' => 3, 'source' => 'fake', 'reference' => $this->itemAt($set, 3)]);
        $this->command('create-label', ['labelId' => self::LABEL, 'name' => 'Flowing']);
        $this->command('link-label-playlist', ['labelId' => self::LABEL, 'playlistId' => $set]);
        self::assertNotEquals($seeded, $this->library(), 'their changes are in the library');

        // By hand, as on the server: the console command.
        self::assertNotNull(self::$kernel);
        $command = new CommandTester(new Application(self::$kernel)->find('flowkey:demo:reset'));
        self::assertSame(0, $command->execute([]));

        self::assertEquals(SampleLibrary::madeUp()->toArray(), $this->service(FakeSourceStore::class)->load()->toArray(), 'the fake source as seeded');
        self::assertSame($seeded, $this->library());
        self::assertSame(0, $this->db()->fetchOne('SELECT count(*) FROM label'));
        self::assertSame([['state' => 'done', 'trigger' => 'first_login']], $this->db()->fetchAllAssociative('SELECT state, trigger FROM sync_run'));

        $this->client->request('GET', '/api/me');
        self::assertResponseStatusCodeSame(401, 'the visitor who had it open is logged out');
        $this->demoLogin();
        $this->client->request('GET', '/api/me');
        self::assertResponseIsSuccessful();
        self::assertSame(0, Worker::queued(self::getContainer()), 'their library is read already');
    }

    #[Test]
    public function two_resets_in_a_row_give_the_same_demo_the_second_from_the_schedule(): void
    {
        $this->reset();
        $once = $this->library();

        // As every night: the schedule's message, through the command bus as the worker hands it on.
        $this->service(CommandBus::class)->dispatch(new ResetDemo());

        self::assertSame($once, $this->library());
        self::assertEquals(SampleLibrary::madeUp()->toArray(), $this->service(FakeSourceStore::class)->load()->toArray());
        self::assertSame(1, $this->db()->fetchOne('SELECT count(*) FROM sync_run'));
    }

    /**
     * A read the DJ queued just before (Refresh) loses its run to the reset: the worker drops its step as gone, the way
     * it drops any read the purge removed, and it brings nothing of the old demo back.
     */
    #[Test]
    public function a_read_queued_before_the_reset_is_dropped_as_gone(): void
    {
        $this->reset();
        $seeded = $this->library();
        $this->demoLogin();
        $this->client->jsonRequest('POST', '/api/commands/refresh-index');
        self::assertResponseStatusCodeSame(204);
        $queued = $this->db()->fetchOne("SELECT id FROM sync_run WHERE trigger = 'refresh'");
        self::assertSame(1, Worker::queued(self::getContainer()));
        $log = $this->log();

        $this->reset();

        self::assertSame([['read' => $queued]], array_values(array_map(static fn ($record): array => $record->context,
            array_filter($log->getRecords(), static fn ($record): bool => 'library_read.gone' === $record->message))));
        self::assertSame(0, Worker::queued(self::getContainer()));
        self::assertSame([['state' => 'done', 'trigger' => 'first_login']], $this->db()->fetchAllAssociative('SELECT state, trigger FROM sync_run'));
        self::assertSame($seeded, $this->library());
    }

    private function reset(): void
    {
        self::assertSame('done', $this->service(DemoReset::class)()->state);
    }

    /** The demo login: "Log in with Spotify" on the fake source and its callback. */
    private function demoLogin(): void
    {
        $this->client->request('GET', '/api/auth/login');
        $this->client->request('GET', (string) $this->client->getResponse()->headers->get('Location'));
        self::assertResponseRedirects('/');
    }

    /** @param array<string, mixed> $body */
    private function command(string $name, array $body): void
    {
        $this->client->request('POST', '/api/commands/'.$name, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($body, \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(204, $name);
    }

    /** @return list<array<string, mixed>> every playlist in the index with its items in order, by the source's ids */
    private function library(): array
    {
        /** @var list<array<string, mixed>> */
        return $this->db()->fetchAllAssociative(<<<'SQL'
            SELECT p.external_id, p.name, p.snapshot_id, p.track_count,
                   coalesce(string_agg(i.external_id, ' ' ORDER BY i.position), '') AS items,
                   (SELECT count(*) FROM liked_song l WHERE l.user_id = p.user_id) AS liked_songs
            FROM playlist p LEFT JOIN playlist_item i ON i.playlist_id = p.id
            GROUP BY p.id ORDER BY p.external_id
            SQL);
    }

    private function playlistOf(string $externalId): string
    {
        $id = $this->db()->fetchOne('SELECT id FROM playlist WHERE external_id = :id', ['id' => $externalId]);
        self::assertIsString($id);

        return $id;
    }

    private function snapshotOf(string $playlist): string
    {
        $snapshot = $this->db()->fetchOne('SELECT snapshot_id FROM playlist WHERE id = :id', ['id' => $playlist]);
        self::assertIsString($snapshot);

        return $snapshot;
    }

    private function itemAt(string $playlist, int $position): string
    {
        $reference = $this->db()->fetchOne('SELECT external_id FROM playlist_item WHERE playlist_id = :id AND position = :position', ['id' => $playlist, 'position' => $position]);
        self::assertIsString($reference);

        return $reference;
    }

    private function trackNotIn(string $playlist): string
    {
        $reference = $this->db()->fetchOne(
            "SELECT external_id FROM source_reference WHERE source = 'fake' AND external_id NOT IN (SELECT external_id FROM playlist_item WHERE playlist_id = :id) ORDER BY external_id LIMIT 1",
            ['id' => $playlist],
        );
        self::assertIsString($reference);

        return $reference;
    }

    /** The app's log from here on (it logs at warning and up to a file in tests). */
    private function log(): TestHandler
    {
        $logger = self::getContainer()->get('logger');
        self::assertInstanceOf(Logger::class, $logger);
        $log = new TestHandler();
        $logger->pushHandler($log);

        return $log;
    }

    private function db(): Connection
    {
        return $this->service(Connection::class);
    }
}
