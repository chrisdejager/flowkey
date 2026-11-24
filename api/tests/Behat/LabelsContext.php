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
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * US2 on a small fake source: the source playlist "Perjantaitanssit 42" holds "Track A" (8A, 110 BPM), and the label
 * playlists hold tracks she also likes. The steps note what she does; the track's step builds the source, indexes it
 * and then does it through the API (create-label, link-label-playlist), as the labels screen does. A track "shows the
 * label" when the set page's suggestions for "Track A" list it with that label.
 */
final class LabelsContext implements Context
{
    private const string SET = 'perjantaitanssit_42';

    /** @var array{name: string, playlists: list<string>}|null */
    private ?array $label = null;
    /** @var array<string, list<string>> the tracks of each label playlist by its name */
    private array $playlists = [];

    public function __construct(
        private FakeSourceStore $source,
        private CommandBus $bus,
        private Connection $connection,
        private HttpKernelInterface $kernel,
    ) {
    }

    #[BeforeScenario]
    public function nothingNoted(): void
    {
        $this->label = null;
        $this->playlists = [];
    }

    #[Given('the label ":label" is linked to ":first" and ":second"')]
    public function theLabelIsLinkedTo(string $label, string $first, string $second): void
    {
        $this->label = ['name' => $label, 'playlists' => [$first, $second]];
        $this->playlists = [$first => ['Filler 1'], $second => ['Filler 2']];
    }

    #[Given('":track" is only in ":playlist"')]
    public function isOnlyIn(string $track, string $playlist): void
    {
        Assert::assertNotNull($this->label, 'the label comes first');
        Assert::assertArrayHasKey($playlist, $this->playlists);
        $this->playlists[$playlist][] = $track;
        $this->build($track);
        $this->linkThePlaylists();

        $holding = array_keys(array_filter($this->source->load()->playlists, static fn (FakePlaylist $p): bool => \in_array($track, array_map(
            static fn (FakeItem $item): string => $item->track, $p->items), true)));
        Assert::assertCount(1, $holding, \sprintf('%s is in one playlist of hers', $track));
        Assert::assertSame($playlist, $this->source->load()->playlists[$holding[0]]->name);
    }

    #[Then('":track" shows the label ":label"')]
    public function showsTheLabel(string $track, string $label): void
    {
        $suggestions = $this->suggestions();
        $found = array_values(array_filter($suggestions, static fn (array $s): bool => $track === $s['title']));

        Assert::assertCount(1, $found, \sprintf('%s is among the suggestions for Track A', $track));
        Assert::assertSame([$label], $found[0]['labels']);
    }

    /** The source: Track A in the set, the playlists with their tracks, and every track liked, so each can be suggested. */
    private function build(string $track): void
    {
        Database::empty($this->connection);
        $tracks = [new FakeTrack('Track A', 'Track A', ['Fixture DJ'], 200000, null, null, '8A', 110.0)];
        $liked = [];
        $playlists = [new FakePlaylist(self::SET, 'Perjantaitanssit 42', true, 's0', $this->items(['Track A']))];
        foreach ($this->playlists as $name => $titles) {
            foreach ($titles as $title) {
                $tracks[] = new FakeTrack($title, $title, ['Fixture DJ'], 200000, null, null, 'Track K' === $title ? '9A' : '8A', 111.0);
                $liked[] = $title;
            }
            $playlists[] = new FakePlaylist(strtolower(str_replace(' ', '_', $name)), $name, true, 's1', $this->items($titles));
        }
        Assert::assertContains($track, $liked);
        $this->source->save(new FakeSourceState($playlists, $tracks, $this->items($liked)));
        $this->bus->dispatch(new RefreshIndex());
    }

    private function linkThePlaylists(): void
    {
        $label = $this->label ?? throw new \LogicException('the label comes first');
        $id = '019ab0c0-2222-7000-8000-000000000001';
        $this->post('create-label', ['labelId' => $id, 'name' => $label['name']]);
        foreach ($label['playlists'] as $playlist) {
            $playlistId = $this->connection->fetchOne('SELECT id FROM playlist WHERE name = :name', ['name' => $playlist]);
            Assert::assertIsString($playlistId);
            $this->post('link-label-playlist', ['labelId' => $id, 'playlistId' => $playlistId]);
        }
    }

    /** @param array<string, string> $body */
    private function post(string $command, array $body): void
    {
        $response = $this->kernel->handle(Request::create('/api/commands/'.$command, 'POST', server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode($body, \JSON_THROW_ON_ERROR)));
        Assert::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode(), (string) $response->getContent());
    }

    /** @return list<array{title: string, labels: list<string>}> what the page lists for the selected track (position 0) */
    private function suggestions(): array
    {
        $set = $this->connection->fetchOne('SELECT id FROM playlist WHERE external_id = :id', ['id' => self::SET]);
        Assert::assertIsString($set);
        $response = $this->kernel->handle(Request::create(\sprintf('/api/playlists/%s/items/0/suggestions', $set)));
        Assert::assertSame(Response::HTTP_OK, $response->getStatusCode(), (string) $response->getContent());
        $body = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        Assert::assertIsArray($body);
        /** @var list<array{title: string, labels: list<string>}> */
        return $body['suggestions'];
    }

    /**
     * @param list<string> $tracks
     *
     * @return list<FakeItem>
     */
    private function items(array $tracks): array
    {
        return array_map(static fn (string $track): FakeItem => new FakeItem($track, '2026-11-20T20:00:00+00:00'), $tracks);
    }
}
