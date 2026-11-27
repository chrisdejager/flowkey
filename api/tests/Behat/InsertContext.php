<?php

declare(strict_types=1);

namespace App\Tests\Behat;

use App\Library\Application\Command\RefreshIndex;
use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakeMusicSource;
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
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * US8 insert and US6 taking over a sequence on a small fake source, through the API as the set page uses it. The context plays the page: it holds
 * the selected position and the candidate, and after a successful insert it reloads the playlist, selects the
 * inserted track and drops the candidate, as SetStore does (its own tests prove the page does that; set.store.spec).
 * Positions in the steps count from 1, as she sees them; the API counts from 0.
 */
final class InsertContext implements Context
{
    private const string SET = 'perjantaitanssit_21_11';

    /** @var array<string, FakeTrack> by id (= title) */
    private array $tracks = [];
    private ?string $playlistId = null;
    /** @var list<array{position: int, title: string, reference: string}> the source playlist as the page shows it */
    private array $shown = [];
    private ?string $snapshot = null;
    private ?int $selected = null;
    /** @var array{title: string, source: string, reference: string}|null */
    private ?array $candidate = null;
    private ?Response $answer = null;
    /** The playlist open in mode Playlists (US6): its id, and its items as the page shows them. */
    private ?string $openedId = null;
    /** @var list<array{position: int, title: string, source: string, reference: string}> */
    private array $opened = [];

    public function __construct(
        private FakeSourceStore $source,
        private FakeMusicSource $fakeSource,
        private CommandBus $bus,
        private Connection $connection,
        private HttpKernelInterface $kernel,
    ) {
    }

    #[BeforeScenario]
    public function nothingOpened(): void
    {
        $this->tracks = $this->shown = [];
        $this->playlistId = $this->selected = $this->candidate = $this->answer = $this->openedId = null;
        $this->opened = [];
    }

    #[Given('":title" is at position :position and is selected')]
    public function isAtPositionAndSelected(string $title, int $position): void
    {
        Database::empty($this->connection);
        $items = [];
        for ($n = 1; $n < $position; ++$n) {
            $items[] = $this->track(\sprintf('Opener %d', $n), '1A', 70.0);
        }
        $items[] = $this->track($title, '8A', 110.0);
        $items[] = $this->track('Closer', '3B', 60.0);
        // Liked songs: "Track D" matches the selected track; "Track E" matches only "Track D" (10A is no neighbour of 8A).
        $liked = [$this->track('Track D', '9A', 114.0), $this->track('Track E', '10A', 118.0)];

        $this->source->save(new FakeSourceState(
            [new FakePlaylist(self::SET, 'Perjantaitanssit 21.11', true, FakePlaylist::snapshotOf(self::items($items)), self::items($items))],
            array_values($this->tracks),
            self::items($liked),
        ));
        $this->bus->dispatch(new RefreshIndex());
        $id = $this->connection->fetchOne('SELECT id FROM playlist WHERE external_id = :id', ['id' => self::SET]);
        Assert::assertIsString($id);
        $this->playlistId = $id;
        $this->reload();
        $this->selected = $position - 1;
        Assert::assertSame($title, $this->shown[$this->selected]['title']);
    }

    #[Given('":playlist" is open around ":title"')]
    public function isOpenAround(string $playlist, string $title): void
    {
        Database::empty($this->connection);
        $set = [$this->track('Opener', '1A', 70.0), $this->track($title, '8A', 110.0), $this->track('Closer', '3B', 60.0)];
        // The earlier set: the track with "Track E" and "Track F" after it.
        $earlier = [$this->track('Quiet', '1A', 70.0), $title, $this->track('Track E', '10A', 118.0), $this->track('Track F', '11A', 120.0), $this->track('Last', '2B', 65.0)];
        $this->source->save(new FakeSourceState(
            [
                new FakePlaylist(self::SET, 'Perjantaitanssit 21.11', true, FakePlaylist::snapshotOf(self::items($set)), self::items($set)),
                new FakePlaylist('earlier', $playlist, true, FakePlaylist::snapshotOf(self::items($earlier)), self::items($earlier)),
            ],
            array_values($this->tracks),
            [],
        ));
        $this->bus->dispatch(new RefreshIndex());
        $id = $this->connection->fetchOne('SELECT id FROM playlist WHERE external_id = :id', ['id' => self::SET]);
        Assert::assertIsString($id);
        $this->playlistId = $id;
        $this->reload();
        $this->selected = 1;
        Assert::assertSame($title, $this->shown[1]['title']);

        // She opens it from the alphabetical list of the selected track.
        $listed = array_values(array_filter($this->playlistsOfSelected(), static fn (array $p): bool => $playlist === $p['name']));
        Assert::assertCount(1, $listed, $playlist.' is in the list of the selected track');
        $this->openedId = $listed[0]['id'];
        $this->loadOpened();
    }

    #[Given('":first" and ":second" follow ":title" there')]
    public function follow(string $first, string $second, string $title): void
    {
        $titles = array_column($this->opened, 'title');
        $at = array_search($title, $titles, true);

        Assert::assertNotFalse($at);
        Assert::assertSame([$first, $second], \array_slice($titles, $at + 1, 2));
    }

    #[When('I insert ":title" below ":anchor"')]
    public function insertBelow(string $title, string $anchor): void
    {
        Assert::assertSame($anchor, $this->shown[$this->selected()]['title'], 'the slots are around the selected track');
        $found = array_values(array_filter($this->opened, static fn (array $item): bool => $title === $item['title']));
        Assert::assertCount(1, $found, $title.' is in the opened playlist, so she can make it the candidate');
        $this->candidate = ['title' => $title, 'source' => $found[0]['source'], 'reference' => $found[0]['reference']];

        $this->insert($this->selected() + 1);
        Assert::assertSame(204, $this->answer()->getStatusCode());
    }

    #[Then('":playlist" stays open around ":title"')]
    public function staysOpenAround(string $playlist, string $title): void
    {
        // After the insert the page asks for the playlists of the new selected track and keeps the opened one if it is there.
        $listed = array_values(array_filter($this->playlistsOfSelected(), fn (array $p): bool => $this->openedId === $p['id']));
        Assert::assertCount(1, $listed, $playlist.' is still in the list of the selected track');
        $this->loadOpened();

        Assert::assertSame($title, $this->opened[$listed[0]['position']]['title'], 'the window is around the selected track');
    }

    #[Then('the source playlist contains ":a", ":b", ":c" in that order')]
    public function sourceContainsInOrder(string $a, string $b, string $c): void
    {
        $titles = array_map(static fn (FakeItem $item): string => $item->track, $this->source->load()->playlist(self::SET)->items);

        Assert::assertSame([$a, $b, $c], array_values(array_intersect($titles, [$a, $b, $c])));
    }

    #[Given('":title" is the candidate')]
    public function isTheCandidate(string $title): void
    {
        $suggestions = $this->suggestions();
        $found = array_values(array_filter($suggestions['suggestions'], static fn (array $s): bool => $title === $s['title']));
        Assert::assertCount(1, $found, \sprintf('%s is among the suggestions, so she can make it the candidate', $title));

        $this->candidate = ['title' => $title, 'source' => $found[0]['source'], 'reference' => $found[0]['reference']];
    }

    #[When('I click the insert slot below ":title"')]
    public function clickTheSlotBelow(string $title): void
    {
        Assert::assertSame($title, $this->shown[$this->selected()]['title'], 'the slots are around the selected track');
        $this->insert($this->selected() + 1);
    }

    #[When('I click an insert slot')]
    public function clickAnInsertSlot(): void
    {
        $this->insert($this->selected() + 1);
    }

    #[Then('":title" is at position :position in the Spotify playlist without a manual sync')]
    public function isAtPositionInSpotify(string $title, int $position): void
    {
        $items = $this->source->load()->playlist(self::SET)->items;

        Assert::assertSame($title, $items[$position - 1]->track ?? null);
        Assert::assertCount(\count($this->shown), $items, 'one track was added, nothing else');
    }

    #[Then('":title" is the selected track')]
    public function isTheSelectedTrack(string $title): void
    {
        Assert::assertSame($title, $this->shown[$this->selected()]['title']);
    }

    #[Then('there is no candidate and no insert slot')]
    public function noCandidate(): void
    {
        Assert::assertNull($this->candidate, 'the insert slots are only there with a candidate');
    }

    #[Then('I see suggestions for ":title"')]
    public function suggestionsFor(string $title): void
    {
        $suggestions = $this->suggestions();

        Assert::assertSame($this->tracks[$title]->key, $suggestions['keys'][0], 'the suggestions are for the key of '.$title);
        Assert::assertContains('Track E', array_column($suggestions['suggestions'], 'title'));
    }

    #[Given('Spotify refuses the change')]
    public function spotifyRefuses(): void
    {
        $this->isAtPositionAndSelected('Track A', 5);
        $this->isTheCandidate('Track D');

        // Why Spotify refuses does not matter; that the app shows the playlist as Spotify has it does. So the playlist
        // also changed in Spotify behind the app's back: she removed the first track there.
        $this->source->change(static function (FakeSourceState $state): FakeSourceState {
            $set = $state->playlist(self::SET);
            $items = \array_slice($set->items, 1);

            return $state->withPlaylist(new FakePlaylist($set->id, $set->name, $set->editable, FakePlaylist::snapshotOf($items), $items));
        });
        $this->fakeSource->refuseNextChange();
    }

    #[Then('I see an error message')]
    public function anErrorMessage(): void
    {
        $answer = $this->answer();
        Assert::assertSame(409, $answer->getStatusCode());
        // The page shows a message for this code (set-page.component.spec).
        Assert::assertSame('change_refused', self::decode($answer)['error'] ?? null);
    }

    #[Then('the source playlist in the app equals the Spotify playlist')]
    public function theAppEqualsSpotify(): void
    {
        $this->reload();
        $spotify = $this->source->load()->playlist(self::SET);

        Assert::assertSame(array_map(static fn (FakeItem $item): string => $item->track, $spotify->items), array_column($this->shown, 'reference'));
        Assert::assertSame($spotify->snapshot, $this->snapshot);
    }

    /** POST insert-track for the candidate; on success the page reloads, selects the inserted track, drops the candidate. */
    private function insert(int $position): void
    {
        Assert::assertNotNull($this->candidate, 'the insert slots are only there with a candidate');
        $this->answer = $this->kernel->handle(Request::create('/api/commands/insert-track', 'POST', server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['playlistId' => $this->playlistId, 'snapshotId' => $this->snapshot, 'position' => $position,
                'source' => $this->candidate['source'], 'reference' => $this->candidate['reference']], \JSON_THROW_ON_ERROR)));

        if (204 === $this->answer->getStatusCode()) {
            $this->reload();
            $this->selected = $position;
            $this->candidate = null;
        }
    }

    /** @return list<array{id: string, name: string, position: int, trackCount: int}> */
    private function playlistsOfSelected(): array
    {
        $response = $this->kernel->handle(Request::create(\sprintf('/api/playlists/%s/items/%d/playlists', (string) $this->playlistId, $this->selected())));
        Assert::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        /** @var list<array{id: string, name: string, position: int, trackCount: int}> */
        return self::decode($response);
    }

    private function loadOpened(): void
    {
        $response = $this->kernel->handle(Request::create(\sprintf('/api/playlists/%s', (string) $this->openedId)));
        Assert::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        /** @var array{items: list<array{position: int, title: string, source: string, reference: string}>} $playlist */
        $playlist = self::decode($response);
        $this->opened = array_map(static fn (array $item): array => ['position' => $item['position'], 'title' => $item['title'],
            'source' => $item['source'], 'reference' => $item['reference']], $playlist['items']);
    }

    private function reload(): void
    {
        $response = $this->kernel->handle(Request::create(\sprintf('/api/playlists/%s', (string) $this->playlistId)));
        Assert::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        /** @var array{snapshotId: string, items: list<array{position: int, title: string, reference: string}>} $playlist */
        $playlist = self::decode($response);
        $this->snapshot = $playlist['snapshotId'];
        $this->shown = array_map(static fn (array $item): array => ['position' => $item['position'], 'title' => $item['title'],
            'reference' => $item['reference']], $playlist['items']);
    }

    /** @return array{keys: list<string>, suggestions: list<array{title: string, source: string, reference: string}>} */
    private function suggestions(): array
    {
        $response = $this->kernel->handle(Request::create(\sprintf('/api/playlists/%s/items/%d/suggestions', (string) $this->playlistId, $this->selected())));
        Assert::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        /** @var array{keys: list<string>, suggestions: list<array{title: string, source: string, reference: string}>} */
        return self::decode($response);
    }

    private function selected(): int
    {
        Assert::assertNotNull($this->selected, 'a track is selected');

        return $this->selected;
    }

    private function answer(): Response
    {
        Assert::assertNotNull($this->answer, 'an insert slot was clicked');

        return $this->answer;
    }

    private function track(string $title, string $key, float $bpm): string
    {
        $this->tracks[$title] = new FakeTrack($title, $title, ['Fixture DJ'], 200000, null, null, $key, $bpm);

        return $title;
    }

    /**
     * @param list<string> $tracks
     *
     * @return list<FakeItem>
     */
    private static function items(array $tracks): array
    {
        return array_map(static fn (string $track): FakeItem => new FakeItem($track, '2026-11-20T20:00:00+00:00'), $tracks);
    }

    /** @return array<mixed> */
    private static function decode(Response $response): array
    {
        $body = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        Assert::assertIsArray($body);

        return $body;
    }
}
