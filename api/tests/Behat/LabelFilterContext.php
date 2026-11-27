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
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * US5, the label filter, on a small fake source: the source playlist "Perjantaitanssit 42" holds "Track A" (8A, 110
 * BPM); every other track is liked, matches Track A, and is in the label playlist of its label or in none. The Given
 * steps only note this; choosing the labels builds the source, indexes it, creates the labels through the API
 * (create-label, link-label-playlist) and asks for the suggestions of "Track A" with those labels.
 */
final class LabelFilterContext implements Context
{
    private const string SET = 'perjantaitanssit_42';

    /** @var array<string, string|null> the label of each liked track, null for none */
    private array $labelOf = [];
    /** @var list<array{title: string, labels: list<string>}>|null */
    private ?array $suggestions = null;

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
        $this->labelOf = [];
        $this->suggestions = null;
    }

    #[Given('":track" is in a label playlist of ":label"')]
    public function isInALabelPlaylistOf(string $track, string $label): void
    {
        $this->labelOf[$track] = $label;
    }

    #[Given('":track" is in no label playlist')]
    public function isInNoLabelPlaylist(string $track): void
    {
        $this->labelOf[$track] = null;
    }

    #[When('I select the labels ":first" and ":second" in the filter')]
    public function iSelectTheLabels(string $first, string $second): void
    {
        $ids = $this->build();
        $this->suggestions = $this->suggestionsFor([$ids[$first], $ids[$second]]);
    }

    #[Then('the suggestions only contain tracks with ":first" or ":second"')]
    public function theSuggestionsOnlyContain(string $first, string $second): void
    {
        $titles = array_column($this->suggestions ?? [], 'title');
        sort($titles);
        Assert::assertSame(['Track E', 'Track G'], $titles, 'the tracks of Flowing and Lyrisch, no others');
        foreach ($this->suggestions ?? [] as $suggestion) {
            Assert::assertNotSame([], array_intersect([$first, $second], $suggestion['labels']), $suggestion['title'].' has one of the labels');
        }
    }

    #[Then('tracks without a label are hidden')]
    public function tracksWithoutALabelAreHidden(): void
    {
        foreach ($this->suggestions ?? [] as $suggestion) {
            Assert::assertNotSame([], $suggestion['labels'], $suggestion['title'].' has a label');
        }
        Assert::assertNotContains('Track F', array_column($this->suggestions ?? [], 'title'));
    }

    /**
     * Builds the source and the labels, and returns the label ids by name.
     *
     * @return array<string, string>
     */
    private function build(): array
    {
        Database::empty($this->connection);
        $tracks = [new FakeTrack('Track A', 'Track A', ['Fixture DJ'], 200000, null, null, '8A', 110.0)];
        $playlists = [new FakePlaylist(self::SET, 'Perjantaitanssit 42', true, 's0', $this->items(['Track A']))];
        $labels = array_values(array_unique(array_filter($this->labelOf)));
        foreach (array_keys($this->labelOf) as $title) {
            $tracks[] = new FakeTrack($title, $title, ['Fixture DJ'], 200000, null, null, '8A', 111.0);
        }
        foreach ($labels as $label) {
            $titles = array_keys(array_filter($this->labelOf, static fn (?string $of): bool => $of === $label));
            $playlists[] = new FakePlaylist(strtolower($label).'_2026', $label.' 2026', true, 's1', $this->items($titles));
        }
        $this->source->save(new FakeSourceState($playlists, $tracks, $this->items(array_keys($this->labelOf))));
        $this->bus->dispatch(new RefreshIndex());

        $ids = [];
        foreach ($labels as $index => $label) {
            $ids[$label] = \sprintf('019ab0c0-2222-7000-8000-%012d', $index + 1);
            $this->post('create-label', ['labelId' => $ids[$label], 'name' => $label]);
            $playlistId = $this->connection->fetchOne('SELECT id FROM playlist WHERE name = :name', ['name' => $label.' 2026']);
            Assert::assertIsString($playlistId);
            $this->post('link-label-playlist', ['labelId' => $ids[$label], 'playlistId' => $playlistId]);
        }

        return $ids;
    }

    /** @param array<string, string> $body */
    private function post(string $command, array $body): void
    {
        $response = $this->kernel->handle(Request::create('/api/commands/'.$command, 'POST', server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode($body, \JSON_THROW_ON_ERROR)));
        Assert::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode(), (string) $response->getContent());
    }

    /**
     * @param list<string> $labelIds
     *
     * @return list<array{title: string, labels: list<string>}>
     */
    private function suggestionsFor(array $labelIds): array
    {
        $set = $this->connection->fetchOne('SELECT id FROM playlist WHERE external_id = :id', ['id' => self::SET]);
        Assert::assertIsString($set);
        $response = $this->kernel->handle(Request::create(\sprintf('/api/playlists/%s/items/0/suggestions?labels=%s', $set, implode(',', $labelIds))));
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
