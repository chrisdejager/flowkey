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
 * US10 on a small fake source: the source playlist "Perjantaitanssit 42" holds the selected track, and "Flowing 2026"
 * the track she corrects. The second Given builds the source and indexes it; then everything goes through the API as
 * the set page does: the suggestions for the selected track, and correct-bpm with the recording id the playlist hands out.
 */
final class BpmCorrectionContext implements Context
{
    private const string SET = 'perjantaitanssit_42';
    private const string FLOWING = 'flowing_2026';

    /** @var array{title: string, key: string, bpm: float}|null */
    private ?array $selected = null;

    public function __construct(
        private FakeSourceStore $source,
        private CommandBus $bus,
        private Connection $connection,
        private HttpKernelInterface $kernel,
    ) {
    }

    #[Given('":title" is selected at :key and :bpm BPM')]
    public function isSelectedAt(string $title, string $key, float $bpm): void
    {
        $this->selected = ['title' => $title, 'key' => $key, 'bpm' => $bpm];
    }

    #[Given('":title" is in :key at :bpm BPM, half its real tempo')]
    public function isInAtHalfItsTempo(string $title, string $key, float $bpm): void
    {
        $selected = $this->selected ?? throw new \LogicException('the selected track comes first');
        Database::empty($this->connection);
        $this->source->save(new FakeSourceState(
            [
                new FakePlaylist(self::SET, 'Perjantaitanssit 42', true, 's0', [new FakeItem($selected['title'], null)]),
                new FakePlaylist(self::FLOWING, 'Flowing 2026', true, 's1', [new FakeItem($title, '2026-11-20T20:00:00+00:00')]),
            ],
            [self::track($selected['title'], $selected['key'], $selected['bpm']), self::track($title, $key, $bpm)],
            [],
        ));
        $this->bus->dispatch(new RefreshIndex());
    }

    #[Then('":title" is no match')]
    public function isNoMatch(string $title): void
    {
        Assert::assertNull($this->match($title));
    }

    #[When('I double the BPM of ":title"')]
    public function iDoubleTheBpmOf(string $title): void
    {
        $items = array_values(array_filter($this->get('/api/playlists/'.$this->playlist(self::FLOWING))['items'], static fn (array $item): bool => $title === $item['title']));
        Assert::assertCount(1, $items, $title);
        $response = $this->kernel->handle(Request::create('/api/commands/correct-bpm', 'POST', server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['recordingId' => $items[0]['recordingId'], 'factor' => 2], \JSON_THROW_ON_ERROR)));
        Assert::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode(), (string) $response->getContent());
    }

    #[Then('":title" is a match at :bpm BPM, marked as corrected')]
    public function isAMatchAtMarkedAsCorrected(string $title, float $bpm): void
    {
        $match = $this->match($title);
        Assert::assertNotNull($match, \sprintf('%s is a match', $title));
        Assert::assertEqualsWithDelta($bpm, $match['bpm'], 0.001);
        Assert::assertEquals(2, $match['bpmFactor'], 'marked: the page shows a marker for any factor but 1');
    }

    /** @return array{title: string, recordingId: string, bpm: float|int, bpmFactor: float|int}|null the suggestion for the selected track with this title */
    private function match(string $title): ?array
    {
        $body = $this->get(\sprintf('/api/playlists/%s/items/0/suggestions', $this->playlist(self::SET)));
        foreach ($body['suggestions'] as $suggestion) {
            if ($title === $suggestion['title']) {
                return $suggestion;
            }
        }

        return null;
    }

    /** @return array{items: list<array{title: string, recordingId: string}>, suggestions: list<array{title: string, recordingId: string, bpm: float|int, bpmFactor: float|int}>} */
    private function get(string $path): array
    {
        $response = $this->kernel->handle(Request::create($path));
        Assert::assertSame(Response::HTTP_OK, $response->getStatusCode(), (string) $response->getContent());
        /** @var array{items: list<array{title: string, recordingId: string}>, suggestions: list<array{title: string, recordingId: string, bpm: float|int, bpmFactor: float|int}>} */
        return json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    private function playlist(string $externalId): string
    {
        $id = $this->connection->fetchOne('SELECT id FROM playlist WHERE external_id = :id', ['id' => $externalId]);
        Assert::assertIsString($id, $externalId);

        return $id;
    }

    private static function track(string $title, string $key, float $bpm): FakeTrack
    {
        return new FakeTrack($title, $title, ['Fixture DJ'], 200000, null, null, $key, $bpm);
    }
}
