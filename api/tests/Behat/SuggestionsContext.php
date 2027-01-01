<?php

declare(strict_types=1);

namespace App\Tests\Behat;

use App\Library\Infrastructure\Fake\FakeItem;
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

/**
 * US4 and US12 on a small fake source: the source playlist "Perjantaitanssit 42" holds the selected track, "Track A"; the
 * steps add Liked songs and playlists. The first Then of US4, or the search of US12, syncs the index (refresh-index) and
 * asks the API for the suggestions or the tracks found, as the set page does.
 */
final class SuggestionsContext implements Context
{
    private const string SOURCE_PLAYLIST = 'perjantaitanssit_42';
    private const string ADDED_AT = '2026-11-20T20:00:00+00:00';

    /** @var array<string, FakeTrack> by id (= title) */
    private array $tracks = [];
    /** @var array<string, list<FakeItem>> by playlist name, the source playlist first */
    private array $playlists = [];
    /** @var list<string> names of the playlists the DJ follows but cannot edit */
    private array $followed = [];
    /** @var list<FakeItem> */
    private array $likedSongs = [];
    /** @var list<array{title: string, key: string, bpm: float, foundYear: int|null}>|null */
    private ?array $suggestions = null;
    /** @var array<string, array{title: string, source: string, reference: string, inPlaylist: bool}> what the search found, by title */
    private array $found = [];

    public function __construct(private FakeSourceStore $source, private Connection $connection, private TestApi $api)
    {
    }

    #[BeforeScenario]
    public function anEmptyIndexAndTheSourcePlaylist(): void
    {
        Database::empty($this->connection);
        $this->tracks = $this->playlists = $this->likedSongs = $this->followed = [];
        $this->suggestions = null;
        $this->found = [];
        $this->select('8A', 110.0);
    }

    #[Given('the selected track is :key at :bpm BPM')]
    public function selectedTrackIs(string $key, float $bpm): void
    {
        $this->select($key, $bpm);

        // Liked songs around every limit: each key of the wheel and BPMs on and just past both limits.
        foreach (['8A', '7A', '9A', '8B', '6A', '10A', '7B', '9B', '3A', '2B'] as $other) {
            foreach ([$bpm - 10.01, $bpm - 10, $bpm, $bpm + 10, $bpm + 10.01] as $tempo) {
                $this->liked($this->track(\sprintf('%s at %s', $other, $tempo), $other, $tempo), self::ADDED_AT);
            }
        }
    }

    #[Given('/^"([^"]+)" was found on (\d{1,2} [A-Z][a-z]+ \d{4}) and "([^"]+)" on (\d{1,2} [A-Z][a-z]+ \d{4})$/')]
    public function wereFoundOn(string $l, string $foundL, string $m, string $foundM): void
    {
        $this->liked($this->track($l, '1A', 50.0), self::date($foundL));
        $this->liked($this->track($m, '1A', 50.0), self::date($foundM));
    }

    #[Given('both match the selected track')]
    public function bothMatch(): void
    {
        $selected = $this->tracks['Track A'];
        foreach ($this->tracks as $id => $track) {
            if ('1A' === $track->key) { // the tracks of the step before
                $this->track($id, $selected->key, $selected->bpm);
            }
        }
    }

    #[Given('":title" was added to ":first" in :firstYear and to ":second" in :secondYear')]
    public function wasAddedTo(string $title, string $first, int $firstYear, string $second, int $secondYear): void
    {
        $selected = $this->tracks['Track A'];
        $this->track($title, $selected->key, $selected->bpm);
        $this->playlists[$first][] = new FakeItem($title, \sprintf('%d-04-10T10:00:00+00:00', $firstYear));
        $this->playlists[$second][] = new FakeItem($title, \sprintf('%d-02-14T10:00:00+00:00', $secondYear));
        $this->liked($title, \sprintf('%d-02-14T10:00:00+00:00', $secondYear));
    }

    #[Given('":title" matches but is in none of my playlists and not in my Liked songs')]
    public function matchesButIsNowhere(string $title): void
    {
        $selected = $this->tracks['Track A'];
        $this->track($title, $selected->key, $selected->bpm);
    }

    #[Given('":title" matches and is only in a playlist I follow')]
    public function matchesAndIsOnlyInAFollowedPlaylist(string $title): void
    {
        $selected = $this->tracks['Track A'];
        $this->track($title, $selected->key, $selected->bpm);
        $this->playlists['Followed mix'][] = new FakeItem($title, self::ADDED_AT);
        $this->followed[] = 'Followed mix';
    }

    #[Given('":title" by ":artist" is in my library, in :key at :bpm BPM')]
    public function isInMyLibrary(string $title, string $artist, string $key, float $bpm): void
    {
        $this->liked($this->track($title, $key, $bpm, $artist), self::ADDED_AT);
    }

    #[Given('":title" is in the source playlist')]
    public function isInTheSourcePlaylist(string $title): void
    {
        $this->playlists[self::SOURCE_PLAYLIST][] = new FakeItem($this->track($title, '8A', 110.0), self::ADDED_AT);
    }

    #[When('I search my library for ":query"')]
    public function iSearchMyLibraryFor(string $query): void
    {
        /** @var array{tracks: list<array{title: string, source: string, reference: string, inPlaylist: bool}>} $body */
        $body = $this->ask('library-tracks?q='.rawurlencode($query));
        $this->found = array_column($body['tracks'], null, 'title');
    }

    #[Then('I see ":title"')]
    public function iSee(string $title): void
    {
        Assert::assertSame([$title], array_keys($this->found));
    }

    #[Then('I can make it the candidate')]
    public function iCanMakeItTheCandidate(): void
    {
        $track = array_first($this->found);
        Assert::assertNotNull($track);
        Assert::assertSame(['fake', $track['title']], [$track['source'], $track['reference']], 'what the insert slots send');
    }

    #[Then('":title" says it is in the source playlist')]
    public function saysItIsInTheSourcePlaylist(string $title): void
    {
        Assert::assertArrayHasKey($title, $this->found);
        Assert::assertTrue($this->found[$title]['inPlaylist']);
    }

    #[Then('":title" is in the suggestions')]
    public function isInTheSuggestions(string $title): void
    {
        Assert::assertContains($title, array_column($this->suggestions(), 'title'));
    }

    #[Then('":title" is not in the suggestions')]
    public function isNotInTheSuggestions(string $title): void
    {
        Assert::assertNotContains($title, array_column($this->suggestions(), 'title'));
    }

    #[Then('the suggestions only contain tracks in :a, :b, :c or :d')]
    public function onlyKeys(string $a, string $b, string $c, string $d): void
    {
        $keys = array_values(array_unique(array_column($this->suggestions(), 'key')));
        sort($keys);
        $expected = [$a, $b, $c, $d];
        sort($expected);

        Assert::assertSame($expected, $keys, 'every allowed key is there, and no other');
    }

    #[Then('only tracks between :low and :high BPM')]
    public function onlyBpm(float $low, float $high): void
    {
        $bpms = array_column($this->suggestions(), 'bpm');

        if ([] === $bpms) {
            Assert::fail('no suggestions at all');
        }
        Assert::assertSame($low, min($bpms), 'the lower limit is included');
        Assert::assertSame($high, max($bpms), 'the upper limit is included');
    }

    #[Then('":above" is above ":below"')]
    public function isAbove(string $above, string $below): void
    {
        $titles = array_column($this->suggestions(), 'title');

        Assert::assertContains($above, $titles);
        Assert::assertContains($below, $titles);
        Assert::assertLessThan(array_search($below, $titles, true), array_search($above, $titles, true));
    }

    #[Then('":title" counts as found in :year')]
    public function countsAsFoundIn(string $title, int $year): void
    {
        $shown = array_values(array_filter($this->suggestions(), static fn (array $suggestion): bool => $title === $suggestion['title']));

        Assert::assertCount(1, $shown, $title);
        Assert::assertSame($year, $shown[0]['foundYear']);
    }

    /** @return list<array{title: string, key: string, bpm: float, foundYear: int|null}> */
    private function suggestions(): array
    {
        if (null === $this->suggestions) {
            /** @var array{suggestions: list<array{title: string, key: string, bpm: float|int, foundYear: int|null}>} $body */
            $body = $this->ask('items/0/suggestions');
            $this->suggestions = array_map(static fn (array $s): array => ['title' => $s['title'], 'key' => $s['key'], 'bpm' => (float) $s['bpm'],
                'foundYear' => $s['foundYear']], $body['suggestions']);
        }

        return $this->suggestions;
    }

    /**
     * Reads the source the steps noted into the DJ's index, then asks the API about the source playlist.
     *
     * @return array<mixed>
     */
    private function ask(string $path): array
    {
        $this->source->save(new FakeSourceState(
            array_map(fn (string $name, array $items): FakePlaylist => new FakePlaylist(self::id($name), $name, !\in_array($name, $this->followed, true), 'snapshot-'.self::id($name), $items),
                array_keys($this->playlists), array_values($this->playlists)),
            array_values($this->tracks),
            $this->likedSongs,
        ));
        $this->api->readLibrary();
        $playlist = $this->connection->fetchOne('SELECT id FROM playlist WHERE external_id = :id', ['id' => self::SOURCE_PLAYLIST]);
        Assert::assertIsString($playlist);

        $response = $this->api->handle(Request::create(\sprintf('/api/playlists/%s/%s', $playlist, $path)));
        Assert::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $body = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        Assert::assertIsArray($body);

        return $body;
    }

    /** "Track A" is the only track of the source playlist, and selected. */
    private function select(string $key, float $bpm): void
    {
        $this->track('Track A', $key, $bpm);
        $this->playlists[self::SOURCE_PLAYLIST] = [new FakeItem('Track A', self::ADDED_AT)];
    }

    private function track(string $title, ?string $key, ?float $bpm, string $artist = 'Fixture DJ'): string
    {
        $this->tracks[$title] = new FakeTrack($title, $title, [$artist], 200000, null, null, $key, $bpm);

        return $title;
    }

    private function liked(string $track, string $addedAt): void
    {
        $this->likedSongs[] = new FakeItem($track, $addedAt);
    }

    private static function id(string $name): string
    {
        return strtolower((string) preg_replace('/\W+/', '_', $name));
    }

    /** "3 March 2026" → ISO 8601 */
    private static function date(string $date): string
    {
        $parsed = \DateTimeImmutable::createFromFormat('!j F Y', $date, new \DateTimeZone('UTC'));
        Assert::assertNotFalse($parsed, $date);

        return $parsed->format(\DATE_ATOM);
    }
}
