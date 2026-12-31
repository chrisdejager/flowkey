<?php

declare(strict_types=1);

namespace App\Tests\Behat;

use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakeMusicSource;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Library\Infrastructure\Fake\FakeTrack;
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

/**
 * US8 insert, US6 taking over a sequence, US11 starting a playlist and US13 moving a track on a small fake source, through the API as the page uses it. The context plays the page: it holds
 * the selected position and the candidate, and after a successful insert it reloads the playlist, selects the
 * inserted track and drops the candidate, as SetStore does (its own tests prove the page does that; set.store.spec).
 * Positions in the steps count from 1, as the DJ sees them; the API counts from 0.
 */
final class InsertContext implements Context
{
    private const string SET = 'perjantaitanssit_21_11';
    /** The id the page makes for the playlist the DJ creates. */
    private const string NEW_PLAYLIST = '0193a0f0-0000-7000-8000-00000000c001';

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
        private Connection $connection,
        private TestApi $api,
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
        $this->api->readLibrary();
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
        $this->api->readLibrary();
        $id = $this->connection->fetchOne('SELECT id FROM playlist WHERE external_id = :id', ['id' => self::SET]);
        Assert::assertIsString($id);
        $this->playlistId = $id;
        $this->reload();
        $this->selected = 1;
        Assert::assertSame($title, $this->shown[1]['title']);

        // The DJ opens it from the alphabetical list of the selected track.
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
        Assert::assertCount(1, $found, $title.' is in the opened playlist, so the DJ can make it the candidate');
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

    #[When('I create the playlist ":name"')]
    public function createThePlaylist(string $name): void
    {
        Database::empty($this->connection);
        $liked = [$this->track('Track A', '8A', 110.0), $this->track('Track D', '9A', 114.0)];
        $this->source->save(new FakeSourceState([], array_values($this->tracks), self::items($liked)));
        $this->api->readLibrary();

        $this->answer = $this->api->handle(Request::create('/api/commands/create-playlist', 'POST', server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['playlistId' => self::NEW_PLAYLIST, 'name' => $name], \JSON_THROW_ON_ERROR)));
        Assert::assertSame(204, $this->answer->getStatusCode(), (string) $this->answer->getContent());

        // The page opens it right away.
        $this->playlistId = self::NEW_PLAYLIST;
        $this->reload();
    }

    #[Then('":name" is an empty playlist in Spotify')]
    public function isAnEmptyPlaylistInSpotify(string $name): void
    {
        Assert::assertSame([[$name, []]], array_map(static fn (FakePlaylist $playlist): array => [$playlist->name, $playlist->items], $this->source->load()->playlists));
    }

    #[Then('it is open as the source playlist')]
    public function isOpenAsTheSourcePlaylist(): void
    {
        Assert::assertSame([], $this->shown);
        Assert::assertSame($this->source->load()->playlists[0]->snapshot, $this->snapshot);
    }

    #[Then('I can pick a first track from my library')]
    public function canPickAFirstTrack(): void
    {
        Assert::assertSame(['Track A', 'Track D'], array_column($this->libraryTracks(), 'title'));
    }

    #[Given('the source playlist is empty')]
    public function theSourcePlaylistIsEmpty(): void
    {
        $this->createThePlaylist('Friday 9.1.2027');
        $this->isOpenAsTheSourcePlaylist();
    }

    #[When('I pick ":title"')]
    public function iPick(string $title): void
    {
        $found = array_values(array_filter($this->libraryTracks(), static fn (array $track): bool => $title === $track['title']));
        Assert::assertCount(1, $found);
        $this->candidate = ['title' => $title, 'source' => $found[0]['source'], 'reference' => $found[0]['reference']];

        $this->insert(0);
    }

    #[Then('":title" is at position :position in the Spotify playlist')]
    public function isAtPositionInTheSpotifyPlaylist(string $title, int $position): void
    {
        Assert::assertSame([$position - 1 => $title], array_map(static fn (FakeItem $item): string => $item->track, $this->source->load()->playlists[0]->items));
    }

    #[Given('":title" is the candidate')]
    public function isTheCandidate(string $title): void
    {
        $suggestions = $this->suggestions();
        $found = array_values(array_filter($suggestions['suggestions'], static fn (array $s): bool => $title === $s['title']));
        Assert::assertCount(1, $found, \sprintf('%s is among the suggestions, so the DJ can make it the candidate', $title));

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
        // also changed in Spotify behind the app's back, in a way the check before the change does not see (that
        // compares the tracks): the DJ changed its description there, which gave it a new snapshot id.
        $this->source->change(static function (FakeSourceState $state): FakeSourceState {
            $set = $state->playlist(self::SET);

            return $state->withPlaylist(new FakePlaylist($set->id, $set->name, $set->editable, $set->snapshot.'-described', $set->items));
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

    #[Given('the source playlist holds ":a", ":b" and ":c" in that order')]
    public function theSourcePlaylistHolds(string $a, string $b, string $c): void
    {
        Database::empty($this->connection);
        $items = self::items([$this->track($a, '8A', 110.0), $this->track($b, '9A', 112.0), $this->track($c, '8B', 114.0)]);
        $this->source->save(new FakeSourceState([new FakePlaylist(self::SET, 'Perjantaitanssit 21.11', true, FakePlaylist::snapshotOf($items), $items)],
            array_values($this->tracks), []));
        $this->api->readLibrary();
        $id = $this->connection->fetchOne('SELECT id FROM playlist WHERE external_id = :id', ['id' => self::SET]);
        Assert::assertIsString($id);
        $this->playlistId = $id;
        $this->reload();
        $this->selected = 1;
    }

    #[Given('":title" was removed in Spotify after I opened the source playlist')]
    public function wasRemovedInSpotify(string $title): void
    {
        $this->theSourcePlaylistHolds('Track A', $title, 'Track C');
        $this->source->change(static function (FakeSourceState $state) use ($title): FakeSourceState {
            $set = $state->playlist(self::SET);

            return $state->withPlaylist($set->withoutItemAt((int) array_search($title, array_column($set->items, 'track'), true)));
        });
    }

    #[When('I move ":title" to position :position')]
    public function move(string $title, int $position): void
    {
        $from = array_search($title, array_column($this->shown, 'title'), true);
        Assert::assertIsInt($from);
        $selected = $this->shown[$this->selected()]['title'];
        $this->answer = $this->api->handle(Request::create('/api/commands/move-track', 'POST', server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['playlistId' => $this->playlistId, 'snapshotId' => $this->snapshot, 'from' => $from, 'to' => $position - 1,
                'source' => 'fake', 'reference' => $this->shown[$from]['reference']], \JSON_THROW_ON_ERROR)));

        if (204 === $this->answer->getStatusCode()) {
            $this->reload();
            $this->selected = (int) array_search($selected, array_column($this->shown, 'title'), true);
        }
    }

    #[Then('the Spotify playlist holds ":a", ":b" and ":c" in that order')]
    public function theSpotifyPlaylistHolds(string $a, string $b, string $c): void
    {
        Assert::assertSame([$a, $b, $c], array_map(static fn (FakeItem $item): string => $item->track, $this->source->load()->playlist(self::SET)->items));
    }

    #[Then('the selected track is still selected')]
    public function theSelectedTrackIsStillSelected(): void
    {
        $this->isTheSelectedTrack('Track B');
        Assert::assertSame(2, $this->selected(), 'one place further down');
    }

    #[Then('I see that the playlist changed and that I can try again')]
    public function thePlaylistChanged(): void
    {
        $answer = $this->answer();
        Assert::assertSame(409, $answer->getStatusCode());
        // The page shows a message for this code (set-page.move.spec).
        Assert::assertSame('playlist_changed', self::decode($answer)['error'] ?? null);
    }

    /** POST insert-track for the candidate; on success the page reloads, selects the inserted track, drops the candidate. */
    private function insert(int $position): void
    {
        Assert::assertNotNull($this->candidate, 'the insert slots are only there with a candidate');
        $this->answer = $this->api->handle(Request::create('/api/commands/insert-track', 'POST', server: ['CONTENT_TYPE' => 'application/json'],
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
        $response = $this->api->handle(Request::create(\sprintf('/api/playlists/%s/items/%d/playlists', (string) $this->playlistId, $this->selected())));
        Assert::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        /** @var list<array{id: string, name: string, position: int, trackCount: int}> */
        return self::decode($response);
    }

    private function loadOpened(): void
    {
        $response = $this->api->handle(Request::create(\sprintf('/api/playlists/%s', (string) $this->openedId)));
        Assert::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        /** @var array{items: list<array{position: int, title: string, source: string, reference: string}>} $playlist */
        $playlist = self::decode($response);
        $this->opened = array_map(static fn (array $item): array => ['position' => $item['position'], 'title' => $item['title'],
            'source' => $item['source'], 'reference' => $item['reference']], $playlist['items']);
    }

    private function reload(): void
    {
        $response = $this->api->handle(Request::create(\sprintf('/api/playlists/%s', (string) $this->playlistId)));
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
        $response = $this->api->handle(Request::create(\sprintf('/api/playlists/%s/items/%d/suggestions', (string) $this->playlistId, $this->selected())));
        Assert::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        /** @var array{keys: list<string>, suggestions: list<array{title: string, source: string, reference: string}>} */
        return self::decode($response);
    }

    /** @return list<array{title: string, source: string, reference: string}> what "Pick a first track" shows before the DJ types */
    private function libraryTracks(): array
    {
        $response = $this->api->handle(Request::create(\sprintf('/api/playlists/%s/library-tracks', (string) $this->playlistId)));
        Assert::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        /** @var array{tracks: list<array{title: string, source: string, reference: string}>} $body */
        $body = self::decode($response);

        return $body['tracks'];
    }

    private function selected(): int
    {
        Assert::assertNotNull($this->selected, 'a track is selected');

        return $this->selected;
    }

    private function answer(): Response
    {
        Assert::assertNotNull($this->answer, 'the DJ changed the playlist');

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
