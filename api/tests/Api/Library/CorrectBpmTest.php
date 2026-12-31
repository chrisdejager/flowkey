<?php

declare(strict_types=1);

namespace App\Tests\Api\Library;

use App\Tests\Api\ApiTestCase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * POST /api/commands/correct-bpm on the fixture sample, read back through the playlist and the suggestions: Copper Wire
 * (8A, 112.11 BPM) at position 5 of the set, Iron Lattice (9A, 117.02 BPM) one of its matches.
 */
final class CorrectBpmTest extends ApiTestCase
{
    private const string SET = 'Perjantaitanssit 21.11.2026';

    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();
        $this->givenTheSample();
    }

    #[Test]
    public function doubling_answers_204_and_the_playlist_shows_the_doubled_bpm_and_its_factor(): void
    {
        self::assertSame(['bpm' => 112.11, 'bpmFactor' => 1], $this->bpmOfCopperWire());

        $this->correct($this->recordingId('Copper Wire'), 2);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $this->client->getResponse()->getContent());
        self::assertSame(['bpm' => 224.22, 'bpmFactor' => 2], $this->bpmOfCopperWire());
    }

    #[Test]
    public function halving_then_the_original_brings_back_the_providers_bpm(): void
    {
        $this->correct($this->recordingId('Copper Wire'), 0.5);
        self::assertSame(['bpm' => 56.055, 'bpmFactor' => 0.5], $this->bpmOfCopperWire());

        $this->correct($this->recordingId('Copper Wire'), 1);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(['bpm' => 112.11, 'bpmFactor' => 1], $this->bpmOfCopperWire());
        self::assertSame(0, $this->corrections());
    }

    #[Test]
    public function the_same_correction_twice_is_saved_once(): void
    {
        $this->correct($this->recordingId('Copper Wire'), 2);
        $this->correct($this->recordingId('Copper Wire'), 2);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(1, $this->corrections());
        self::assertSame(1, $this->connection()->fetchOne('SELECT version FROM bpm_correction'), 'no second write');
    }

    #[Test]
    public function the_other_factor_replaces_the_correction(): void
    {
        $this->correct($this->recordingId('Copper Wire'), 2);
        $this->correct($this->recordingId('Copper Wire'), 0.5);

        self::assertSame(['bpm' => 56.055, 'bpmFactor' => 0.5], $this->bpmOfCopperWire());
        self::assertSame(1, $this->corrections());
    }

    #[Test]
    public function the_original_of_a_bpm_the_dj_never_corrected_changes_nothing(): void
    {
        $this->correct($this->recordingId('Copper Wire'), 1);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->corrections());
    }

    #[Test]
    public function a_correction_of_someone_else_does_not_show(): void
    {
        $other = '019ab0c0-0000-7000-8000-0000000000ff';
        $this->connection()->insert('app_user', ['id' => $other, 'display_name' => 'Other DJ']);
        $this->connection()->insert('bpm_correction', ['user_id' => $other, 'recording_id' => $this->recordingId('Copper Wire'), 'factor' => 2]);

        self::assertSame(['bpm' => 112.11, 'bpmFactor' => 1], $this->bpmOfCopperWire());
    }

    #[Test]
    public function the_selected_tracks_corrected_bpm_sets_the_limits_of_its_matches(): void
    {
        $this->correct($this->recordingId('Copper Wire'), 0.5);

        $this->client->request('GET', $this->suggestionsUrl());

        self::assertResponseIsSuccessful();
        self::assertSame(['low' => 46.055, 'high' => 66.055], $this->json()['bpm']);
    }

    #[Test]
    public function a_match_shows_its_recording_and_corrected_bpm_and_drops_out_when_the_correction_takes_it_out_of_the_limits(): void
    {
        $ironLattice = $this->recordingId('Iron Lattice');
        $this->client->request('GET', $this->suggestionsUrl());
        self::assertSame(['recordingId' => $ironLattice, 'bpm' => 117.02, 'bpmFactor' => 1], $this->bpmOfMatch('Iron Lattice'));

        $this->correct($ironLattice, 0.5);
        $this->client->request('GET', $this->suggestionsUrl());

        self::assertNull($this->bpmOfMatch('Iron Lattice'), 'at 58.51 BPM it is no match for 112.11');
    }

    /** @return iterable<string, array{string}> */
    public static function malformedBodies(): iterable
    {
        yield 'a missing factor' => ['{"recordingId": "019ab0c0-3333-7000-8000-000000000001"}'];
        yield 'a factor as a string' => ['{"recordingId": "019ab0c0-3333-7000-8000-000000000001", "factor": "2"}'];
        yield 'a factor of 3' => ['{"recordingId": "019ab0c0-3333-7000-8000-000000000001", "factor": 3}'];
        yield 'a factor of a quarter' => ['{"recordingId": "019ab0c0-3333-7000-8000-000000000001", "factor": 0.25}'];
        yield 'a factor as a boolean' => ['{"recordingId": "019ab0c0-3333-7000-8000-000000000001", "factor": true}'];
        yield 'a recording id that is no uuid' => ['{"recordingId": "abc", "factor": 2}'];
    }

    #[Test]
    #[DataProvider('malformedBodies')]
    public function a_malformed_body_answers_400_invalid_command(string $body): void
    {
        $this->client->request('POST', '/api/commands/correct-bpm', server: ['CONTENT_TYPE' => 'application/json'], content: $body);

        self::assertResponseStatusCodeSame(400);
        self::assertSame('invalid_command', $this->json()['error']);
        self::assertSame(0, $this->corrections());
    }

    #[Test]
    public function a_recording_the_index_does_not_know_is_a_bug_and_changes_nothing(): void
    {
        $this->correct('019ab0c0-3333-7000-8000-0000000000ff', 2);

        self::assertResponseStatusCodeSame(500);
        self::assertSame(0, $this->corrections());
    }

    private function correct(string $recording, int|float $factor): void
    {
        $this->client->request('POST', '/api/commands/correct-bpm', server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['recordingId' => $recording, 'factor' => $factor], \JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private function bpmOfCopperWire(): array
    {
        $this->client->request('GET', '/api/playlists/'.$this->playlistId(self::SET));
        $items = $this->json()['items'];
        self::assertIsArray($items);
        $item = $items[5];
        self::assertIsArray($item);
        self::assertSame(['Copper Wire', $this->recordingId('Copper Wire')], [$item['title'], $item['recordingId']]);

        return array_intersect_key($item, ['bpm' => 0, 'bpmFactor' => 0]);
    }

    /** @return array<string, mixed>|null */
    private function bpmOfMatch(string $title): ?array
    {
        $suggestions = $this->json()['suggestions'];
        self::assertIsArray($suggestions);
        foreach ($suggestions as $suggestion) {
            if (\is_array($suggestion) && $title === $suggestion['title']) {
                return array_intersect_key($suggestion, ['recordingId' => 0, 'bpm' => 0, 'bpmFactor' => 0]);
            }
        }

        return null;
    }

    private function suggestionsUrl(): string
    {
        return \sprintf('/api/playlists/%s/items/5/suggestions', $this->playlistId(self::SET));
    }

    private function corrections(): int
    {
        $count = $this->connection()->fetchOne('SELECT count(*) FROM bpm_correction');
        self::assertIsInt($count);

        return $count;
    }

    private function connection(): Connection
    {
        return $this->service(Connection::class);
    }
}
