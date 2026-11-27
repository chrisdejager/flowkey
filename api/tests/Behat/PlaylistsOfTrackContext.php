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
use Behat\Hook\BeforeScenario;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * US6 on a small fake source: the source playlist "Perjantaitanssit 21.11.2026" holds the selected track; the steps add
 * the other playlists that hold it, each at a position of its own. Selecting the track asks the API for its
 * playlists, as mode Playlists does.
 */
final class PlaylistsOfTrackContext implements Context
{
    private const string SOURCE = 'Perjantaitanssit 21.11.2026';

    /** @var array<string, array{position: int, count: int}> by playlist name: where the track is (1-based, as she sees it) and the count */
    private array $expected = [];
    /** @var list<array{name: string, position: int, trackCount: int}>|null */
    private ?array $shown = null;

    public function __construct(private FakeSourceStore $source, private CommandBus $bus, private Connection $connection, private HttpKernelInterface $kernel)
    {
    }

    #[BeforeScenario]
    public function nothingShown(): void
    {
        $this->expected = [];
        $this->shown = null;
    }

    #[Given('":title" is in ":first", ":second" and ":third"')]
    public function isIn(string $title, string $first, string $second, string $third): void
    {
        Database::empty($this->connection);
        $tracks = [new FakeTrack($title, $title, ['Fixture DJ'], 200000, null, null, '8A', 110.0)];
        $playlists = [new FakePlaylist(self::id(self::SOURCE), self::SOURCE, true, 's0', [new FakeItem($title, null)])];
        // A different place and length in each, so the position and the count can be told apart.
        foreach ([[$first, 3, 5], [$second, 10, 22], [$third, 1, 2]] as [$name, $position, $count]) {
            $items = [];
            for ($n = 1; $n <= $count; ++$n) {
                $track = $n === $position ? $title : \sprintf('%s filler %d', $name, $n);
                if ($n !== $position) {
                    $tracks[] = new FakeTrack($track, $track, ['Fixture DJ'], 200000, null, null, '1A', 70.0);
                }
                $items[] = new FakeItem($track, null);
            }
            $playlists[] = new FakePlaylist(self::id($name), $name, true, FakePlaylist::snapshotOf($items), $items);
            $this->expected[$name] = ['position' => $position, 'count' => $count];
        }
        $this->source->save(new FakeSourceState($playlists, $tracks, []));
        $this->bus->dispatch(new RefreshIndex());
    }

    #[When('I select ":title" in mode ":mode"')]
    public function iSelect(string $title, string $mode): void
    {
        Assert::assertSame('Playlists', $mode);
        $source = $this->connection->fetchOne('SELECT id FROM playlist WHERE name = :name', ['name' => self::SOURCE]);
        Assert::assertIsString($source);
        $position = $this->connection->fetchOne(<<<'SQL'
            SELECT i.position FROM playlist_item i JOIN source_reference sr ON sr.source = i.source AND sr.external_id = i.external_id
            JOIN recording r ON r.id = sr.recording_id WHERE i.playlist_id = :playlist AND r.title = :title
            SQL, ['playlist' => $source, 'title' => $title]);
        Assert::assertIsInt($position, $title.' is in the source playlist');

        $response = $this->kernel->handle(Request::create(\sprintf('/api/playlists/%s/items/%d/playlists', $source, $position)));
        Assert::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        /** @var list<array{name: string, position: int, trackCount: int}> $body */
        $body = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        $this->shown = $body;
    }

    #[Then('I see :count playlists in this order: ":first", ":second", ":third"')]
    public function iSeeInOrder(int $count, string $first, string $second, string $third): void
    {
        Assert::assertCount($count, $this->shown());
        Assert::assertSame([$first, $second, $third], array_column($this->shown(), 'name'));
    }

    #[Then('each shows the position of ":title" and its track count')]
    public function eachShows(string $title): void
    {
        foreach ($this->shown() as $playlist) {
            Assert::assertSame($this->expected[$playlist['name']]['position'], $playlist['position'] + 1, \sprintf('where %s is in %s', $title, $playlist['name']));
            Assert::assertSame($this->expected[$playlist['name']]['count'], $playlist['trackCount'], 'the track count of '.$playlist['name']);
        }
    }

    /** @return list<array{name: string, position: int, trackCount: int}> */
    private function shown(): array
    {
        Assert::assertNotNull($this->shown, 'a track was selected in mode Playlists');

        return $this->shown;
    }

    private static function id(string $name): string
    {
        return strtolower((string) preg_replace('/\W+/', '_', $name));
    }
}
