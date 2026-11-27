<?php

declare(strict_types=1);

namespace App\Tests\Behat;

use App\Library\Application\Command\RefreshIndex;
use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Library\Infrastructure\Fake\FakeTrack;
use App\Shared\Application\CommandBus;
use App\Tests\Support\Database;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * US9 on a small fake source, through the API as the set page uses it: the page shows the source playlist, the DJ
 * changes it in Spotify (the fake source, behind the app's back), and on focus the page sends refresh-source-playlist
 * and reads the playlist (SetStore.refresh; its own specs prove the page does that).
 */
final class SyncContext implements Context
{
    private const string SET = 'perjantaitanssit_21_11';

    private ?string $playlistId = null;
    /** @var list<string> the titles in the source playlist as the page shows them */
    private array $shown = [];
    private ?string $snapshot = null;
    private ?Response $answer = null;

    public function __construct(
        private FakeSourceStore $source,
        private CommandBus $bus,
        private Connection $connection,
        private HttpKernelInterface $kernel,
    ) {
    }

    #[Given('I removed ":title" from the source playlist in Spotify')]
    public function iRemovedFromSpotify(string $title): void
    {
        Database::empty($this->connection);
        $titles = ['Track A', 'Track B', 'Track C', 'Track D', 'Track E'];
        $items = array_map(static fn (string $track): FakeItem => new FakeItem($track, '2026-11-20T20:00:00+00:00'), $titles);
        $this->source->save(new FakeSourceState(
            [new FakePlaylist(self::SET, 'Perjantaitanssit 21.11', true, FakePlaylist::snapshotOf($items), $items)],
            array_map(static fn (string $track): FakeTrack => new FakeTrack($track, $track, ['Fixture DJ'], 200000, null, null, '8A', 110.0), $titles),
        ));
        $this->bus->dispatch(new RefreshIndex());
        $id = $this->connection->fetchOne('SELECT id FROM playlist WHERE external_id = :id', ['id' => self::SET]);
        Assert::assertIsString($id);
        $this->playlistId = $id;
        $this->reload();
        Assert::assertContains($title, $this->shown, 'the page shows it before she removes it');

        $this->source->change(static function (FakeSourceState $state) use ($title): FakeSourceState {
            $set = $state->playlist(self::SET);
            $items = array_values(array_filter($set->items, static fn (FakeItem $item): bool => $title !== $item->track));

            return $state->withPlaylist(new FakePlaylist($set->id, $set->name, $set->editable, FakePlaylist::snapshotOf($items), $items));
        });
        Assert::assertContains($title, $this->shown, 'the page does not know yet');
    }

    #[When('I switch back to the app')]
    public function iSwitchBack(): void
    {
        $this->answer = $this->kernel->handle(Request::create('/api/commands/refresh-source-playlist', 'POST', server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['playlistId' => $this->playlistId], \JSON_THROW_ON_ERROR)));
        Assert::assertSame(204, $this->answer->getStatusCode(), (string) $this->answer->getContent());
        $this->reload();
    }

    #[Then('the app compares the playlist snapshot with Spotify')]
    public function theAppComparesTheSnapshot(): void
    {
        Assert::assertSame($this->source->load()->playlist(self::SET)->snapshot, $this->snapshot);
    }

    #[Then('":title" is no longer in the source playlist')]
    public function isNoLongerInTheSourcePlaylist(string $title): void
    {
        Assert::assertNotContains($title, $this->shown);
        Assert::assertCount(4, $this->shown, 'nothing else changed');
    }

    private function reload(): void
    {
        $response = $this->kernel->handle(Request::create(\sprintf('/api/playlists/%s', (string) $this->playlistId)));
        Assert::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        /** @var array{snapshotId: string, items: list<array{title: string}>} $playlist */
        $playlist = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        $this->snapshot = $playlist['snapshotId'];
        $this->shown = array_column($playlist['items'], 'title');
    }
}
